<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularTest;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\User;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use App\Services\Gkv\Pdf\GkvPdfEngine;
use App\Services\Gkv\Pdf\GkvPdfFeldleser;
use App\Services\Pdf\PdfDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Formulare und ihre Fassungen. Regel: KEINE Fassung geht live ohne einen
 * Probelauf, den ein Mensch als "ok" bestaetigt hat. Eine aktive Fassung
 * gilt nur fuer NEUE Antraege - laufende behalten ihre (pdf_vorlage_id).
 */
class GkvFormularService
{
    public const DISK = 'local';

    public function __construct(private GkvPdfEngine $engine, private GkvKassenService $kassen)
    {
    }

    public function formular(GkvKrankenkasse $kasse, string $formType, string $bezeichnung, User $user): GkvFormular
    {
        $this->darfPflegen($user);
        if (! isset(GkvFormular::ARTEN[$formType])) {
            throw new GkvFehler('Unbekannte Formularart.');
        }
        $formular = GkvFormular::firstOrCreate(
            ['krankenkasse_id' => $kasse->id, 'form_type' => $formType],
            ['bezeichnung' => $bezeichnung],
        );
        if ($formular->bezeichnung !== $bezeichnung && trim($bezeichnung) !== '') {
            $formular->bezeichnung = $bezeichnung;
            $formular->save();
        }

        return $formular;
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @param  array{dateiname?: ?string, gueltig_ab?: ?string, gueltig_bis?: ?string}  $extra
     */
    public function neueVersion(GkvFormular $formular, string $pdf, array $mapping, string $typ, User $user, ?string $notiz = null, ?string $versionDate = null, array $extra = []): GkvFormularVersion
    {
        $this->darfPflegen($user);
        if (! str_starts_with(ltrim($pdf), '%PDF-')) {
            throw new GkvFehler('Die Datei ist kein PDF.');
        }
        if (! isset(GkvFormularVersion::TYPEN[$typ])) {
            throw new GkvFehler('Unbekannter Formulartyp.');
        }
        try {
            $doc = PdfDocument::open($pdf);
            $seiten = $doc->pageCount();
        } catch (Throwable) {
            throw new GkvFehler('Die Datei ist kein lesbares PDF.');
        }
        $namen = GkvPdfFeldleser::namen($doc);
        if ($typ === 'acroform' && $namen === []) {
            throw new GkvFehler('Das PDF hat keine ausfuellbaren Felder - Typ "flach" oder "scan" mit Koordinaten waehlen.');
        }
        $fehler = GkvPdfEngine::pruefe($mapping, $namen, $seiten);
        if ($fehler !== []) {
            throw new GkvFehler('Mapping fehlerhaft: '.implode(' ', $fehler));
        }

        if (! empty($extra['gueltig_ab']) && ! empty($extra['gueltig_bis']) && $extra['gueltig_bis'] < $extra['gueltig_ab']) {
            throw new GkvFehler('„Gültig bis" liegt vor „Gültig ab".');
        }

        $v = DB::transaction(function () use ($formular, $pdf, $mapping, $typ, $user, $notiz, $versionDate, $extra) {
            $nr = (int) GkvFormularVersion::where('formular_id', $formular->id)->lockForUpdate()->max('version_nr') + 1;
            $hash = hash('sha256', $pdf);
            $pfad = 'gkv/formulare/'.$formular->id.'/v'.$nr.'-'.substr($hash, 0, 12).'.pdf';
            Storage::disk(self::DISK)->put($pfad, $pdf);

            return GkvFormularVersion::create([
                'formular_id' => $formular->id, 'version_nr' => $nr, 'pdf_pfad' => $pfad, 'pdf_hash' => $hash,
                'pdf_typ' => $typ, 'field_mapping' => $mapping, 'version_date' => $versionDate ?: now()->toDateString(),
                'erstellt_von' => $user->id, 'notiz' => $notiz,
                'dateiname' => isset($extra['dateiname']) ? mb_substr(basename((string) $extra['dateiname']), 0, 190) : null,
                'gueltig_ab' => $extra['gueltig_ab'] ?? null, 'gueltig_bis' => $extra['gueltig_bis'] ?? null,
            ]);
        });
        $this->kassen->log($formular->krankenkasse, $user, 'formular', 'fassung_hochgeladen', null,
            ['art' => $formular->form_type, 'version' => $v->version_nr, 'typ' => $typ, 'datei' => $v->dateiname, 'hash' => $v->pdf_hash], $notiz, $v->id);

        return $v;
    }

    /**
     * Mapping aendern = NEUE Fassung mit derselben Original-PDF. Die alte
     * Fassung bleibt unveraendert (laufende Antraege zeigen auf sie).
     *
     * @param  array<string, mixed>  $mapping
     */
    public function mappingAendern(GkvFormularVersion $basis, array $mapping, User $user, ?string $notiz = null): GkvFormularVersion
    {
        return $this->neueVersion($basis->formular, $this->pdf($basis), $mapping, $basis->pdf_typ, $user,
            $notiz ?: 'Mapping geändert (Basis v'.$basis->version_nr.')', null,
            ['dateiname' => $basis->dateiname, 'gueltig_ab' => $basis->gueltig_ab?->toDateString(), 'gueltig_bis' => $basis->gueltig_bis?->toDateString()]);
    }

    /**
     * Probelauf mit Musterdaten (keine echten Personen).
     *
     * @return array{pdf: string, leere_felder: list<string>, gesetzt: int}
     */
    public function probelauf(GkvFormularVersion $version): array
    {
        return $this->engine->fuellen($this->pdf($version), (array) $version->field_mapping, GkvFeldWerte::muster());
    }

    /** @param  list<string>  $leereFelder */
    public function testErfassen(GkvFormularVersion $version, User $user, string $ergebnis, ?string $notiz, array $leereFelder = []): GkvFormularTest
    {
        $this->darfPflegen($user);
        if (! in_array($ergebnis, ['ok', 'fehler'], true)) {
            throw new GkvFehler('Ergebnis muss ok oder fehler sein.');
        }
        if ($ergebnis === 'fehler' && trim((string) $notiz) === '') {
            throw new GkvFehler('Bei einem Fehler bitte beschreiben, was falsch war.');
        }

        $test = GkvFormularTest::create([
            'version_id' => $version->id, 'getestet_von' => $user->id, 'ergebnis' => $ergebnis,
            'notiz' => $notiz, 'leere_felder' => $leereFelder,
        ]);
        $this->kassen->log($version->formular->krankenkasse, $user, 'formular', 'test_'.$ergebnis, null,
            ['art' => $version->formular->form_type, 'version' => $version->version_nr], $notiz, $version->id);

        return $test;
    }

    public function aktivieren(GkvFormularVersion $version, User $user): void
    {
        $this->darfPflegen($user);
        $letzter = $version->tests()->first();
        if (! $letzter || $letzter->ergebnis !== 'ok') {
            throw new GkvFehler('Erst nach einem bestandenen Probelauf aktivierbar (Pflichttest).');
        }
        if ($version->abgelaufen()) {
            throw new GkvFehler('Diese Fassung ist abgelaufen und kann nicht freigegeben werden.');
        }
        $vorher = GkvFormular::whereKey($version->formular_id)->value('aktive_version_id');
        DB::transaction(function () use ($version, $user) {
            if (! $version->freigegeben_at) {
                $version->forceFill(['freigegeben_at' => now(), 'freigegeben_von' => $user->id])->save();
            }
            GkvFormular::whereKey($version->formular_id)->update(['aktive_version_id' => $version->id]);
        });
        $this->kassen->log($version->formular->krankenkasse, $user, 'formular', 'freigegeben',
            ['aktive_version_id' => $vorher], ['aktive_version_id' => $version->id, 'version' => $version->version_nr, 'art' => $version->formular->form_type], null, $version->id);
    }

    public function pdf(GkvFormularVersion $version): string
    {
        $pdf = Storage::disk(self::DISK)->get($version->pdf_pfad);
        if ($pdf === null || hash('sha256', $pdf) !== $version->pdf_hash) {
            throw new GkvFehler('Die Formulardatei fehlt oder wurde veraendert.');
        }

        return $pdf;
    }

    private function darfPflegen(User $user): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_forms');
    }
}
