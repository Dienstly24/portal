<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvKrankenkasse;

/**
 * Ist eine Kasse fertig eingerichtet? Eine Kasse wird erst AKTIV
 * geschaltet, wenn hier nichts mehr fehlt - und die Oberflaeche zeigt
 * jederzeit, was noch fehlt (auch bei einer aktiven Kasse, deren
 * Einrichtung spaeter wieder unvollstaendig wurde).
 *
 * maengel() ist die harte Regel fuer das Aktivieren; schritte() ist
 * dieselbe Pruefung als gefuehrte Einrichtung in sechs Schritten
 * (UX-Auftrag 05.12.2026) - beide lesen dieselben Pruefungen, sie koennen
 * sich nicht widersprechen.
 */
class GkvKassenBereitschaft
{
    /** Reihenfolge und Ziel der Einrichtungsschritte (Reiter + Sprungmarke). */
    public const SCHRITTE = [
        1 => ['titel' => 'Stammdaten', 'tab' => 'stammdaten', 'anker' => null],
        2 => ['titel' => 'Vermittler-ID', 'tab' => 'vermittler', 'anker' => null],
        3 => ['titel' => 'Ansprechpartner & Versand', 'tab' => 'kontakte', 'anker' => 'versand'],
        4 => ['titel' => 'Mitgliedsantrag (PDF)', 'tab' => 'formulare', 'anker' => null],
        5 => ['titel' => 'Erforderliche Dokumente', 'tab' => 'formulare', 'anker' => 'unterlagen'],
        6 => ['titel' => 'Prüfen & Aktivieren', 'tab' => null, 'anker' => 'aktivieren'],
    ];

    /** @return list<string> fehlende Punkte in Klartext (leer = bereit) */
    public static function maengel(GkvKrankenkasse $kasse): array
    {
        return array_merge(
            self::vermittlerFehlt($kasse),
            self::versandFehlt($kasse),
            self::formularFehlt($kasse),
        );
    }

    public static function bereit(GkvKrankenkasse $kasse): bool
    {
        return self::maengel($kasse) === [];
    }

    /**
     * Die Einrichtung als Schritte. zustand: erledigt | offen | optional.
     * "optional" heisst: der Schritt sperrt das Aktivieren nicht.
     *
     * @return array<int, array{nr: int, titel: string, tab: string|null, anker: string|null, zustand: string, pflicht: bool, fehlt: list<string>, hinweise: list<string>}>
     */
    public static function schritte(GkvKrankenkasse $kasse): array
    {
        $hinweise1 = [];
        if (trim((string) $kasse->ik_nummer) === '') {
            $hinweise1[] = 'IK-Nummer noch nicht eingetragen (empfohlen).';
        }
        $fehlt1 = trim((string) $kasse->name) === '' ? ['Name der Kasse fehlt.'] : [];

        $hinweise3 = [];
        if (! $kasse->kontakte()->where('aktiv', true)->exists()) {
            $hinweise3[] = 'Noch kein aktiver Ansprechpartner hinterlegt.';
        }

        $regeln = GkvUnterlagen::regelnDerKasse($kasse);
        $hinweise5 = $regeln === []
            ? ['Keine Unterlagen festgelegt – die Prüfliste verlangt dann keine Anhänge.']
            : [count($regeln).' '.(count($regeln) === 1 ? 'Regel' : 'Regeln').' festgelegt.'];

        $roh = [
            1 => ['pflicht' => true, 'fehlt' => $fehlt1, 'hinweise' => $hinweise1],
            2 => ['pflicht' => true, 'fehlt' => self::vermittlerFehlt($kasse), 'hinweise' => []],
            3 => ['pflicht' => true, 'fehlt' => self::versandFehlt($kasse), 'hinweise' => $hinweise3],
            4 => ['pflicht' => true, 'fehlt' => self::formularFehlt($kasse), 'hinweise' => []],
            5 => ['pflicht' => false, 'fehlt' => [], 'hinweise' => $hinweise5, 'optional' => $regeln === []],
        ];
        $vorherOffen = array_filter($roh, fn ($s) => $s['fehlt'] !== []);
        $roh[6] = [
            'pflicht' => true,
            'fehlt' => $kasse->aktiv ? [] : ($vorherOffen !== []
                ? ['Erst möglich, wenn Schritt '.implode(', ', array_keys($vorherOffen)).' erledigt '.(count($vorherOffen) === 1 ? 'ist' : 'sind').'.']
                : ['Alles vorbereitet – die Kasse kann jetzt aktiviert werden.']),
            'hinweise' => $kasse->aktiv ? ['Die Kasse ist aktiv und für neue Anträge wählbar.'] : [],
        ];

        $out = [];
        foreach (self::SCHRITTE as $nr => $def) {
            $s = $roh[$nr];
            $zustand = $s['fehlt'] !== [] ? 'offen' : (($s['optional'] ?? false) ? 'optional' : 'erledigt');
            $out[$nr] = ['nr' => $nr, 'titel' => $def['titel'], 'tab' => $def['tab'], 'anker' => $def['anker'],
                'zustand' => $zustand, 'pflicht' => $s['pflicht'], 'fehlt' => $s['fehlt'], 'hinweise' => $s['hinweise']];
        }

        return $out;
    }

    /** Der erste noch offene Schritt (Ziel von "Einrichtung fortsetzen"), null = fertig. */
    public static function naechsterSchritt(GkvKrankenkasse $kasse): ?array
    {
        foreach (self::schritte($kasse) as $s) {
            if ($s['zustand'] === 'offen') {
                return $s;
            }
        }

        return null;
    }

    /** @return array{erledigt: int, gesamt: int} Fortschritt der Pflichtschritte */
    public static function fortschritt(GkvKrankenkasse $kasse): array
    {
        $pflicht = array_filter(self::schritte($kasse), fn ($s) => $s['pflicht']);

        return ['erledigt' => count(array_filter($pflicht, fn ($s) => $s['zustand'] === 'erledigt')), 'gesamt' => count($pflicht)];
    }

    /** @return list<string> */
    private static function vermittlerFehlt(GkvKrankenkasse $kasse): array
    {
        return $kasse->vermittlerId() === null ? ['Vermittler-ID fehlt (Reiter „Vermittler-ID").'] : [];
    }

    /** @return list<string> */
    private static function versandFehlt(GkvKrankenkasse $kasse): array
    {
        $m = [];
        if ($kasse->versandweg === 'email' && ! $kasse->kontaktFuer('antrag') && trim((string) $kasse->antrag_email) === '') {
            $m[] = 'Kein Empfänger für neue Anträge (Kontakt „Antragseingang" oder Antrags-Adresse unter „Ansprechpartner & Versand").';
        }
        if ($kasse->versandweg === 'portal' && trim((string) $kasse->portal_url) === '') {
            $m[] = 'Versandweg Portal ohne Portal-Adresse.';
        }

        return $m;
    }

    /** @return list<string> */
    private static function formularFehlt(GkvKrankenkasse $kasse): array
    {
        $formular = GkvFormular::with('aktiveVersion')->where('krankenkasse_id', $kasse->id)->where('form_type', 'mitgliedsantrag')->first();
        if (! $formular || ! $formular->aktiveVersion) {
            return ['Kein freigegebener Mitgliedsantrag (Reiter „Formulare & Unterlagen": hochladen, testen, freigeben).'];
        }
        if ($formular->aktiveVersion->abgelaufen()) {
            return ['Der freigegebene Mitgliedsantrag ist abgelaufen (gültig bis '.$formular->aktiveVersion->gueltig_bis?->format('d.m.Y').').'];
        }

        return [];
    }
}
