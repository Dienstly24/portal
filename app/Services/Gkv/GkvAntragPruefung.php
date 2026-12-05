<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\Gkv\GkvFormularVersion;

/**
 * Pruefliste eines Antrags (Abschnitt 28 B und D): fehlende Angaben, von der
 * Kasse verlangte Unterlagen, ungepruefte/abgelaufene/unlesbare Anhaenge und
 * die technischen Grenzen der Kasse. Die Liste entscheidet nichts allein -
 * sie sagt dem Menschen, was fehlt, und sperrt Freigabe und Versand, solange
 * etwas fehlt.
 */
class GkvAntragPruefung
{
    /**
     * @param  int|null  $nurVon  Sicht eines Erfassers OHNE Akteneinsicht: es
     *                            zaehlen nur SEINE Anhaenge. Was der Innendienst
     *                            (etwa aus der Kundenakte) ergaenzt, bleibt fuer ihn
     *                            unsichtbar - auch nicht als Dateiname, Anzahl oder
     *                            "Unterlage liegt vor" (das verriete Bestandsdaten).
     * @return array{
     *   fehlende_angaben: list<string>,
     *   unterlagen: list<array{typ: string, label: string, grund: string, erfuellt: bool, geprueft: bool}>,
     *   anhaenge: list<array{anhang: GkvAntragDokument, warnungen: list<string>}>,
     *   versand: array{dateien: list<array{name: string, bytes: int, format: string}>, bytes: int, max_mb: int, formate: list<string>, weg: string},
     *   probleme: list<string>,
     *   vollstaendig: bool
     * }
     */
    public static function fuer(GkvAntrag $antrag, ?int $nurVon = null): array
    {
        $antrag->loadMissing(['krankenkasse', 'dokumente.dokument', 'pdfDokument']);
        $erfassung = (array) ($antrag->erfassung ?? []);
        $probleme = [];

        $fehlend = GkvErfassung::fehlend($erfassung, self::formularPflicht($antrag), $antrag->beginn_datum?->format('Y-m-d'));
        if ($erfassung === []) {
            // Altbestand ohne Erfassung: das Formular liest die Kundenakte
            $fehlend = [];
        }
        foreach ($fehlend as $f) {
            $probleme[] = 'Fehlende Angabe: '.$f;
        }

        $aktiv = $antrag->dokumente->filter(fn (GkvAntragDokument $a) => $a->aktiv() && $a->dokument
            && ($nurVon === null || (int) $a->hinzugefuegt_von === $nurVon));
        $unterlagen = [];
        foreach (GkvUnterlagen::benoetigt($antrag) as $typ => $grund) {
            $passend = $aktiv->filter(fn (GkvAntragDokument $a) => $a->dokumenttyp === $typ && $a->status !== 'abgelehnt');
            $geprueft = $passend->contains(fn (GkvAntragDokument $a) => $a->status === 'geprueft' && $a->mitsenden);
            $unterlagen[] = ['typ' => $typ, 'label' => GkvUnterlagen::TYPEN[$typ], 'grund' => $grund, 'erfuellt' => $passend->isNotEmpty(), 'geprueft' => $geprueft];
            if ($passend->isEmpty()) {
                $probleme[] = 'Fehlende Unterlage: '.GkvUnterlagen::TYPEN[$typ];
            } elseif (! $geprueft) {
                $probleme[] = 'Unterlage noch nicht geprüft: '.GkvUnterlagen::TYPEN[$typ];
            }
        }

        $grenzen = GkvUnterlagen::anhangGrenzen($antrag->krankenkasse);
        $anhaenge = [];
        $dateien = [];
        if ($antrag->pdfDokument) {
            $dateien[] = ['name' => (string) $antrag->pdfDokument->file_name, 'bytes' => (int) $antrag->pdfDokument->file_size, 'format' => 'pdf'];
        }
        foreach ($aktiv as $a) {
            $doc = $a->dokument;
            $warn = GkvDokumentService::warnungen($doc, $a->dokumenttyp);
            $format = match (strtolower(pathinfo((string) $doc->file_name, PATHINFO_EXTENSION))) {
                'pdf' => 'pdf', 'jpg', 'jpeg' => 'jpg', 'png' => 'png', default => 'unbekannt',
            };
            if ($a->status === 'ungeprueft') {
                $warn[] = 'noch nicht geprüft';
            }
            $anhaenge[] = ['anhang' => $a, 'warnungen' => $warn];
            if ($a->mitsenden && $a->status !== 'abgelehnt') {
                if ($a->status !== 'geprueft') {
                    $probleme[] = 'Anhang „'.$doc->file_name.'" ist nicht geprüft.';
                }
                if ($doc->gueltig_bis && $doc->gueltig_bis->isPast()) {
                    $probleme[] = 'Anhang „'.$doc->file_name.'" ist abgelaufen.';
                }
                if (! in_array($format, $grenzen['formate'], true)) {
                    $probleme[] = 'Anhang „'.$doc->file_name.'": Format '.strtoupper($format).' nimmt diese Kasse nicht an.';
                }
                $dateien[] = ['name' => (string) $doc->file_name, 'bytes' => (int) $doc->file_size, 'format' => $format];
            }
        }
        $bytes = array_sum(array_column($dateien, 'bytes'));
        if ($bytes > $grenzen['max_mb'] * 1024 * 1024) {
            $probleme[] = 'Anhänge zusammen '.round($bytes / 1048576, 1).' MB - die Kasse nimmt höchstens '.$grenzen['max_mb'].' MB an.';
        }

        return [
            'fehlende_angaben' => $fehlend,
            'unterlagen' => $unterlagen,
            'anhaenge' => $anhaenge,
            'versand' => ['dateien' => $dateien, 'bytes' => $bytes, 'max_mb' => $grenzen['max_mb'], 'formate' => $grenzen['formate'], 'weg' => (string) ($antrag->krankenkasse->versandweg ?? 'email')],
            'probleme' => array_values(array_unique($probleme)),
            'vollstaendig' => $probleme === [],
        ];
    }

    /** Wirft, solange die Pruefliste offen ist. */
    public static function verlangeVollstaendig(GkvAntrag $antrag, string $wofuer): void
    {
        $p = self::fuer($antrag);
        if (! $p['vollstaendig']) {
            throw new GkvFehler($wofuer.' nicht möglich: '.implode(' · ', array_slice($p['probleme'], 0, 6)).(count($p['probleme']) > 6 ? ' …' : ''));
        }
    }

    /** @return list<string> Quellen, die das Formular als Pflicht markiert */
    private static function formularPflicht(GkvAntrag $antrag): array
    {
        $version = $antrag->pdf_vorlage_id ? GkvFormularVersion::find($antrag->pdf_vorlage_id) : null;
        $out = [];
        foreach ((array) (((array) ($version->field_mapping ?? []))['felder'] ?? []) as $f) {
            if (is_array($f) && ! empty($f['pflicht']) && is_string($f['quelle'] ?? null) && ! str_contains($f['quelle'], '{n}')) {
                $out[] = $f['quelle'];
            }
        }

        return $out;
    }
}
