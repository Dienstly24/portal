<?php

namespace App\Services\Ai\Universal;

use App\Support\KassenIk;
use App\Support\Kennung;
use App\Support\Krankenversichertennummer;

/**
 * Strukturmerkmale eines Textes - unabhaengig vom Layout. Jedes Merkmal
 * pruefst sich selbst (Pruefziffer, Norm-Aufbau); ein Merkmal ohne Beleg
 * gibt es nicht.
 */
final class Merkmale
{
    /** @return array<string,bool> */
    public static function finde(string $text): array
    {
        $mrz = strtoupper((string) preg_replace('/[ \t]+/', '', $text));

        return array_filter([
            // TD1-Ausweise: Zeile 1 beginnt "ID" (Personalausweis) bzw. "AR"/"AT"
            // (elektronischer Aufenthaltstitel), dann der Staat "D<<".
            'mrz_id' => (bool) preg_match('/^I[D<]D<</m', $mrz),
            'mrz_ar' => (bool) preg_match('/^A[RT]D<</m', $mrz),
            // TD3-Reisepass: "P<" + Staat, zweizeilig je 44 Zeichen.
            'mrz_td3' => (bool) preg_match('/^P[A-Z<][A-Z<]{3}[A-Z]+<<[A-Z<]{10,}/m', $mrz),
            // Klebeetikett der Aufenthaltsgestattung: "NAD<<NAME<<VORNAME".
            'mrz_gestattung' => (bool) preg_match('/^NAD<{1,2}[A-Z]+<<[A-Z]/m', $mrz),
            'kvnr' => Krankenversichertennummer::alleImText($text) !== [],
            'kassen_ik' => KassenIk::imText($text) !== null,
            'iban' => Kennung::ibansImText($text) !== [],
            'rvnr' => Kennung::rentenversicherungsnummernImText($text) !== [],
            'steuerid' => Kennung::steuerIdImText($text) !== null,
            // Mindestens fuenf Zeilen, die auf einen Geldbetrag enden.
            'betragstabelle' => preg_match_all('/\d{1,3}(?:\.\d{3})*,\d{2}\s*[-*]?\s*$/m', $text) >= 5,
        ]);
    }

    /** Hat der Text eine maschinenlesbare Zone (Ausweis-Rueckseite/Pass)? */
    public static function hatMrz(string $text): bool
    {
        $m = self::finde($text);

        return isset($m['mrz_id']) || isset($m['mrz_ar']) || isset($m['mrz_td3']);
    }
}
