<?php

namespace App\Support;

/**
 * Persoenliche Kennungen, die sich SELBST pruefen: IBAN (Mod 97),
 * Rentenversicherungsnummer (Pruefziffer + eingebautes Geburtsdatum) und
 * steuerliche Identifikationsnummer (ISO 7064 MOD 11,10).
 *
 * Grundsatz der universellen Erkennung: eine Kennung wird nur mit gueltiger
 * Pruefziffer als "sicher" uebernommen. Eine verlesene Ziffer faellt so auf,
 * statt in die Kundenakte zu wandern. Die Krankenversichertennummer hat ihre
 * eigene Klasse (Krankenversichertennummer).
 */
final class Kennung
{
    /** IBAN mit gueltiger Pruefziffer (Leerzeichen erlaubt). */
    public static function iban(string $iban): bool
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban)) {
            return false;
        }
        if (str_starts_with($iban, 'DE') && strlen($iban) !== 22) {
            return false;
        }
        $umgestellt = substr($iban, 4).substr($iban, 0, 4);
        $zahl = '';
        foreach (str_split($umgestellt) as $z) {
            $zahl .= ctype_alpha($z) ? (string) (ord($z) - 55) : $z;
        }
        $rest = 0;
        foreach (str_split($zahl) as $ziffer) {
            $rest = ($rest * 10 + (int) $ziffer) % 97;
        }

        return $rest === 1;
    }

    /**
     * Alle gueltigen deutschen IBAN im Text (Gruppen mit Leerzeichen erlaubt),
     * ohne Doppelte.
     *
     * @return list<string>
     */
    public static function ibansImText(string $text): array
    {
        $gefunden = [];
        if (preg_match_all('/\bDE\s?\d{2}(?:\s?\d){18}\b/u', $text, $m)) {
            foreach ($m[0] as $roh) {
                $iban = (string) preg_replace('/\s+/', '', $roh);
                if (self::iban($iban) && ! in_array($iban, $gefunden, true)) {
                    $gefunden[] = $iban;
                }
            }
        }

        return $gefunden;
    }

    /**
     * Rentenversicherungs-/Sozialversicherungsnummer: 2 Ziffern Bereich,
     * 6 Ziffern Geburtsdatum (TTMMJJ), Anfangsbuchstabe des Geburtsnamens,
     * 2 Ziffern Seriennummer, 1 Pruefziffer.
     */
    public static function rentenversicherungsnummer(string $nummer): bool
    {
        $nummer = strtoupper((string) preg_replace('/\s+/', '', $nummer));
        if (! preg_match('/^(\d{2})([0-3]\d)([01]\d)(\d{2})([A-Z])(\d{2})(\d)$/', $nummer, $m)) {
            return false;
        }
        $ziffern = $m[1].$m[2].$m[3].$m[4].str_pad((string) (ord($m[5]) - 64), 2, '0', STR_PAD_LEFT).$m[6];
        $gewichte = [2, 1, 2, 5, 7, 1, 2, 1, 2, 1, 2, 1];
        $summe = 0;
        foreach ($gewichte as $i => $g) {
            $p = (int) $ziffern[$i] * $g;
            $summe += intdiv($p, 10) + $p % 10;
        }

        return $summe % 10 === (int) $m[7];
    }

    /**
     * Gueltige Rentenversicherungsnummern im Text.
     *
     * @return list<string>
     */
    public static function rentenversicherungsnummernImText(string $text): array
    {
        $gefunden = [];
        // Gedruckt auch gruppiert: "13 140397 M 014" (Bereich, Datum,
        // Buchstabe, Serie+Pruefziffer) - je Gruppe hoechstens EIN Leerzeichen.
        if (preg_match_all('/(?<![A-Z0-9])(\d{2} ?\d{6} ?[A-Z] ?\d{3})(?![A-Z0-9])/u', strtoupper($text), $m)) {
            foreach (array_map(fn ($r) => str_replace(' ', '', $r), $m[1]) as $nr) {
                if (self::rentenversicherungsnummer($nr) && ! in_array($nr, $gefunden, true)) {
                    $gefunden[] = $nr;
                }
            }
        }

        return $gefunden;
    }

    /** Das in der Rentenversicherungsnummer enthaltene Geburtsdatum als TTMMJJ. */
    public static function geburtsdatumAusRvnr(string $rvnr): ?string
    {
        return preg_match('/^\d{2}(\d{6})[A-Z]/', strtoupper($rvnr), $m) ? $m[1] : null;
    }

    /** Steuerliche Identifikationsnummer (11 Ziffern, Pruefziffer MOD 11,10). */
    public static function steuerId(string $nummer): bool
    {
        $nummer = (string) preg_replace('/\s+/', '', $nummer);
        if (! preg_match('/^[1-9]\d{10}$/', $nummer)) {
            return false;
        }
        $produkt = 10;
        for ($i = 0; $i < 10; $i++) {
            $summe = ((int) $nummer[$i] + $produkt) % 10;
            if ($summe === 0) {
                $summe = 10;
            }
            $produkt = (2 * $summe) % 11;
        }
        $pruef = 11 - $produkt;

        return ($pruef === 10 ? 0 : $pruef) === (int) $nummer[10];
    }

    /**
     * Steuer-ID im Text - nur hinter ihrer Beschriftung (eine beliebige
     * 11-stellige Zahl mit zufaellig passender Pruefziffer ist keine).
     */
    public static function steuerIdImText(string $text): ?string
    {
        $muster = '/(?:Steuer[\s\-]*(?:identifikations)?[\s\-]*(?:nummer|Nr\.?|ID)|IdNr\.?|Identifikationsnummer)[^0-9\n]{0,30}((?:\d\s?){11})(?!\d)/iu';
        if (preg_match_all($muster, $text, $m)) {
            foreach ($m[1] as $roh) {
                $nr = (string) preg_replace('/\s+/', '', $roh);
                if (self::steuerId($nr)) {
                    return $nr;
                }
            }
        }

        // Tabellen-Layout: die Beschriftung steht in der Kopfzeile, der Wert
        // eine Zeile tiefer. Dann zaehlt nur GENAU EIN gueltiger Kandidat
        // im Text - zwei waeren geraten.
        if (! preg_match('/Steuer[\s\-]*(?:identifikations)?[\s\-]*(?:nummer|ID)|IdNr/iu', $text)) {
            return null;
        }
        $kandidaten = [];
        if (preg_match_all('/(?<![\d,.])(\d{2}\s?\d{3}\s?\d{3}\s?\d{3})(?![\d,])/u', $text, $m)) {
            foreach ($m[1] as $roh) {
                $nr = (string) preg_replace('/\s+/', '', $roh);
                if (self::steuerId($nr)) {
                    $kandidaten[$nr] = true;
                }
            }
        }

        return count($kandidaten) === 1 ? (string) array_key_first($kandidaten) : null;
    }
}
