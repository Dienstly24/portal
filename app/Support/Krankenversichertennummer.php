<?php

namespace App\Support;

/**
 * Krankenversichertennummer (KVNR, unveraenderbarer Teil, Paragraph 290 SGB V):
 * 1 Grossbuchstabe + 8 Ziffern + 1 Pruefziffer.
 *
 * Pruefziffer: der Buchstabe wird zweistellig (A = 01 ... Z = 26), dazu die
 * 8 Ziffern; die 10 Stellen werden abwechselnd mit 1 und 2 gewichtet, von
 * jedem Produkt die Quersumme gebildet; die Summe modulo 10 ist die
 * Pruefziffer.
 *
 * WARUM (Betreiber-Meldung 04.12.2026, Familie mit vier DAK-Karten): auf
 * Kartenfotos verliest die OCR einzelne Zeichen ("I424938176" als
 * "1424938176", "F193262063" auf der Rueckseite als "FJ93262d63"). Ohne
 * Pruefung fiel die Nummer weg - oder schlimmer: eine verlesene Nummer
 * landete in der Akte. Repariert wird NUR, was die Pruefziffer danach
 * bestaetigt, und nur, wenn GENAU EINE Lesart passt.
 */
final class Krankenversichertennummer
{
    /** Verwechslungen an einer ZIFFERN-Stelle. */
    private const ZIFFER = [
        'O' => '0', 'o' => '0', 'D' => '0', 'Q' => '0', 'd' => '0',
        'I' => '1', 'l' => '1', 'i' => '1', 'J' => '1', '|' => '1', 'L' => '1',
        'Z' => '2', 'z' => '2', 'S' => '5', 's' => '5', 'G' => '6', 'b' => '6',
        'T' => '7', 'B' => '8', 'g' => '9', 'q' => '9',
    ];

    /** Verwechslungen an der BUCHSTABEN-Stelle (erste Stelle). */
    private const BUCHSTABE = [
        '1' => 'I', 'l' => 'I', '|' => 'I', '0' => 'O', '5' => 'S', '8' => 'B',
        '2' => 'Z', '6' => 'G', 'r' => 'F',
    ];

    /** Hoechstens so viele Zeichen werden zurueckgesetzt. */
    private const MAX_REPARATUREN = 2;

    public static function gueltig(?string $nummer): bool
    {
        $n = (string) $nummer;
        if (! preg_match('/^[A-Z]\d{9}$/', $n)) {
            return false;
        }
        $ziffern = str_pad((string) (ord($n[0]) - 64), 2, '0', STR_PAD_LEFT).substr($n, 1, 8);
        $summe = 0;
        for ($i = 0; $i < 10; $i++) {
            $p = (int) $ziffern[$i] * ($i % 2 === 0 ? 1 : 2);
            $summe += intdiv($p, 10) + $p % 10;
        }

        return $summe % 10 === (int) $n[9];
    }

    /**
     * Ein Wort (genau 10 Zeichen, Leerzeichen entfernt) als KVNR lesen:
     * unveraendert, wenn gueltig; sonst die EINE Reparatur, die die
     * Pruefziffer bestaetigt. Null, wenn keine oder mehrere Lesarten passen.
     */
    public static function reparieren(string $wort): ?string
    {
        $w = (string) preg_replace('/\s+/', '', $wort);
        if (mb_strlen($w) !== 10) {
            return null;
        }
        if (self::gueltig($w)) {
            return $w;
        }

        $stellen = [];
        foreach (mb_str_split($w) as $i => $z) {
            $karte = $i === 0 ? self::BUCHSTABE : self::ZIFFER;
            $passt = $i === 0 ? ctype_upper($z) : ctype_digit($z);
            if ($passt) {
                $stellen[] = [$z];
            } elseif (isset($karte[$z])) {
                $stellen[] = [$karte[$z]];
            } else {
                return null;
            }
        }
        $kandidat = implode('', array_map(fn ($s) => $s[0], $stellen));
        $reparaturen = 0;
        foreach (mb_str_split($w) as $i => $z) {
            if ($z !== $kandidat[$i]) {
                $reparaturen++;
            }
        }
        if ($reparaturen === 0 || $reparaturen > self::MAX_REPARATUREN) {
            return null;
        }

        return self::gueltig($kandidat) ? $kandidat : null;
    }

    /**
     * Alle KVNR in einem Text: zuerst die gueltigen Nummern, wie sie dastehen,
     * dann reparierte Lesarten 10-stelliger Woerter. Bevorzugt wird die
     * Reihenfolge im Text. Nummern ohne gueltige Pruefziffer zaehlen nicht.
     *
     * @return list<string>
     */
    public static function alleImText(string $text): array
    {
        $treffer = [];
        if (preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9|]{10}(?![A-Za-z0-9])/u', $text, $m)) {
            foreach ($m[0] as $wort) {
                // Reine Ziffernfolgen ohne verwechselbare erste Stelle
                // (Traeger-Kennnummer, Kartennummer) sind nie eine KVNR.
                if (ctype_digit($wort) && ! in_array($wort[0], ['1', '0', '5', '8', '2', '6'], true)) {
                    continue;
                }
                if (($kvnr = self::reparieren($wort)) !== null && ! in_array($kvnr, $treffer, true)) {
                    $treffer[] = $kvnr;
                }
            }
        }

        return $treffer;
    }
}
