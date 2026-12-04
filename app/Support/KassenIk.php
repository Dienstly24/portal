<?php

namespace App\Support;

/**
 * Institutionskennzeichen (IK) der Krankenkasse -> Kassenname.
 *
 * Die 9-stellige Nummer neben "Versicherung" bzw. "Kennnummer des Traegers"
 * ist bei ALLEN Versicherten derselben Kasse gleich. Sie ist die
 * verlaesslichste Angabe zur Kasse auf der Karte: das Logo ist eine Grafik,
 * und der Werbespruch daneben ("Ein Leben lang") kommt verlesen an.
 *
 * Die Tabelle enthaelt NUR Nummern, die auf echten, im Betrieb
 * hochgeladenen Karten zusammen mit dem Kassennamen standen - nie eine
 * geratene Nummer. Eine unbekannte Nummer bleibt unbekannt; dann gilt der
 * Kassenname, der auf der Karte steht. Neue Kasse = eine Zeile.
 */
final class KassenIk
{
    /** @var array<int, string> IK (als Zahl - PHP macht aus "105830016" ohnehin einen Integer-Schluessel) => Kassenname */
    public const KASSEN = [
        '105830016' => 'DAK-Gesundheit',
        '103501080' => 'BIG',
        '104491707' => 'novitas bkk',
    ];

    public static function name(?string $ik): ?string
    {
        return ctype_digit((string) $ik) ? (self::KASSEN[(int) $ik] ?? null) : null;
    }

    /** Erstes bekanntes IK im Text (9 Ziffern, frei stehend). */
    public static function imText(string $text): ?string
    {
        if (preg_match_all('/(?<!\d)(\d{9})(?!\d)/', $text, $m)) {
            foreach ($m[1] as $ik) {
                if (isset(self::KASSEN[(int) $ik])) {
                    return $ik;
                }
            }
        }

        return null;
    }
}
