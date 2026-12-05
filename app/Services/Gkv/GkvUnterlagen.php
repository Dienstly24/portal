<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;

/**
 * Unterlagen-Katalog und Regeln JE KASSE (config.unterlagen). Nicht jeder
 * Antrag braucht jedes Dokument: eine Unterlage wird nur verlangt, wenn die
 * Kasse sie hinterlegt hat UND ihre Bedingung fuer diesen Antrag zutrifft.
 * Ohne Regeln verlangt das System gar nichts (keine erfundenen Pflichten).
 *
 * config.anhang haelt die technischen Grenzen der Kasse (Dateigroesse,
 * Formate) - geprueft vor dem Versand.
 */
class GkvUnterlagen
{
    public const TYPEN = [
        'ausweis' => 'Personalausweis oder Reisepass',
        'aufenthaltstitel' => 'Aufenthaltstitel',
        'meldebescheinigung' => 'Meldebescheinigung / Adressnachweis',
        'sv_nachweis' => 'Nachweis Sozialversicherungsnummer',
        'kuendigungsbestaetigung' => 'Kündigungsbestätigung der bisherigen Kasse',
        'arbeitsvertrag' => 'Arbeitsvertrag / Arbeitgeberbescheinigung',
        'einkommensnachweis' => 'Einkommensnachweis',
        'immatrikulation' => 'Immatrikulationsbescheinigung',
        'rentenbescheid' => 'Rentenbescheid / Rentenantrag',
        'heiratsurkunde' => 'Heirats- / Lebenspartnerschaftsurkunde',
        'geburtsurkunde' => 'Geburtsurkunde der Kinder',
        'familie_einkommen' => 'Einkommensnachweis der Familienangehörigen',
        'sonstiges' => 'Sonstiger Nachweis',
    ];

    /** Bedingungen - ausgewertet gegen Erfassung und Antragsangaben. */
    public const REGELN = [
        'immer' => 'bei jedem Antrag',
        'nicht_deutsch' => 'wenn die Staatsangehörigkeit nicht deutsch ist',
        'familie' => 'wenn Familienversicherung beantragt wird',
        'ehepartner' => 'wenn ein Ehe-/Lebenspartner mitversichert wird',
        'kinder' => 'wenn Kinder mitversichert werden',
        'beschaeftigt' => 'bei Status „beschäftigt"',
        'selbststaendig' => 'bei Status „selbstständig"',
        'student' => 'bei Status „Student/in"',
        'rentner' => 'bei Status „Rentner/in"',
        'wechsel' => 'wenn eine bisherige Kasse angegeben ist',
    ];

    /** Unterlagentyp -> Kategorie der Kundenakte. */
    public const KATEGORIE = [
        'ausweis' => 'identity', 'aufenthaltstitel' => 'identity', 'meldebescheinigung' => 'identity',
        'sv_nachweis' => 'identity', 'heiratsurkunde' => 'identity', 'geburtsurkunde' => 'identity',
    ];

    /** Typen, die nach einiger Zeit als veraltet gelten (Monate). */
    public const VERALTET_NACH_MONATEN = ['meldebescheinigung' => 6, 'einkommensnachweis' => 6, 'immatrikulation' => 6, 'familie_einkommen' => 6];

    /** Vorgabe, solange die Kasse nichts anderes hinterlegt. */
    public const ANHANG_STANDARD = ['max_mb' => 10, 'formate' => ['pdf', 'jpg', 'png']];

    public const FORMATE = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];

    /**
     * Regeln der Kasse, bereinigt.
     *
     * @return list<array{typ: string, regel: string}>
     */
    public static function regelnDerKasse(?GkvKrankenkasse $kasse): array
    {
        $out = [];
        foreach ((array) (($kasse->config ?? [])['unterlagen'] ?? []) as $r) {
            if (is_array($r) && isset(self::TYPEN[$r['typ'] ?? '']) && isset(self::REGELN[$r['regel'] ?? ''])) {
                $out[] = ['typ' => (string) $r['typ'], 'regel' => (string) $r['regel']];
            }
        }

        return $out;
    }

    /** @return array{max_mb: int, formate: list<string>} */
    public static function anhangGrenzen(?GkvKrankenkasse $kasse): array
    {
        $a = (array) (($kasse->config ?? [])['anhang'] ?? []);
        $mb = (int) ($a['max_mb'] ?? self::ANHANG_STANDARD['max_mb']);
        $formate = array_values(array_intersect((array) ($a['formate'] ?? self::ANHANG_STANDARD['formate']), array_keys(self::FORMATE)));

        return ['max_mb' => max(1, min(50, $mb)), 'formate' => $formate !== [] ? $formate : self::ANHANG_STANDARD['formate']];
    }

    /**
     * Fuer DIESEN Antrag benoetigte Unterlagen.
     *
     * @return array<string, string> typ => Grund
     */
    public static function benoetigt(GkvAntrag $antrag): array
    {
        $e = (array) ($antrag->erfassung ?? []);
        $d = (array) ($antrag->antrag_daten ?? []);
        $familie = (array) ($e['familie'] ?? []);
        $hat = fn (string $rolle) => collect($familie)->contains(fn ($m) => is_array($m) && ($m['rolle'] ?? '') === $rolle);
        $staat = mb_strtolower(trim((string) ($e['staatsangehoerigkeit'] ?? '')));
        $status = (string) ($d['versicherungsstatus'] ?? '');

        $trifft = [
            'immer' => true,
            'nicht_deutsch' => $staat !== '' && ! in_array($staat, ['deutsch', 'deutschland', 'de', 'deu'], true),
            'familie' => ($d['familienversicherung'] ?? '') === 'ja' || $familie !== [],
            'ehepartner' => $hat('ehepartner'),
            'kinder' => $hat('kind'),
            'beschaeftigt' => $status === 'beschaeftigt',
            'selbststaendig' => $status === 'selbststaendig',
            'student' => $status === 'student',
            'rentner' => $status === 'rentner',
            'wechsel' => trim((string) ($d['bisherige_kasse'] ?? '')) !== '',
        ];

        $out = [];
        foreach (self::regelnDerKasse($antrag->krankenkasse) as $r) {
            if (($trifft[$r['regel']] ?? false) && ! isset($out[$r['typ']])) {
                $out[$r['typ']] = self::REGELN[$r['regel']];
            }
        }

        return $out;
    }
}
