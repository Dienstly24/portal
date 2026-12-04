<?php

namespace App\Support;

/**
 * Laendercodes (ISO 3166 alpha-3, wie in MRZ und auf Klebeetiketten)
 * -> Landname und Staatsangehoerigkeit (Master-Spezifikation 04.12.2026,
 * Abschnitt 6: "SYR" -> Code SYR, "Syrisch", Land "Syrien").
 *
 * Nur eindeutige Codes. Ein unbekannter Code wird NIE geraten - er bleibt
 * als Rohcode stehen. Wichtig: der Code einer Staatsangehoerigkeit sagt
 * NICHTS ueber den Geburtsort; der wird nie daraus abgeleitet.
 */
final class Laendercode
{
    /** @var array<string, array{land: string, adjektiv: string}> */
    public const CODES = [
        'SYR' => ['land' => 'Syrien', 'adjektiv' => 'Syrisch'],
        'IRQ' => ['land' => 'Irak', 'adjektiv' => 'Irakisch'],
        'TUR' => ['land' => 'Tuerkei', 'adjektiv' => 'Tuerkisch'],
        'AFG' => ['land' => 'Afghanistan', 'adjektiv' => 'Afghanisch'],
        'IRN' => ['land' => 'Iran', 'adjektiv' => 'Iranisch'],
        'RUS' => ['land' => 'Russland', 'adjektiv' => 'Russisch'],
        'UKR' => ['land' => 'Ukraine', 'adjektiv' => 'Ukrainisch'],
        'LBN' => ['land' => 'Libanon', 'adjektiv' => 'Libanesisch'],
        'EGY' => ['land' => 'Aegypten', 'adjektiv' => 'Aegyptisch'],
        'MAR' => ['land' => 'Marokko', 'adjektiv' => 'Marokkanisch'],
        'TUN' => ['land' => 'Tunesien', 'adjektiv' => 'Tunesisch'],
        'DZA' => ['land' => 'Algerien', 'adjektiv' => 'Algerisch'],
        'JOR' => ['land' => 'Jordanien', 'adjektiv' => 'Jordanisch'],
        'PSE' => ['land' => 'Palaestina', 'adjektiv' => 'Palaestinensisch'],
        'SOM' => ['land' => 'Somalia', 'adjektiv' => 'Somalisch'],
        'ERI' => ['land' => 'Eritrea', 'adjektiv' => 'Eritreisch'],
        'PAK' => ['land' => 'Pakistan', 'adjektiv' => 'Pakistanisch'],
        'IND' => ['land' => 'Indien', 'adjektiv' => 'Indisch'],
        'DEU' => ['land' => 'Deutschland', 'adjektiv' => 'Deutsch'],
    ];

    public static function land(string $code): ?string
    {
        return self::CODES[strtoupper(trim($code))]['land'] ?? null;
    }

    public static function adjektiv(string $code): ?string
    {
        return self::CODES[strtoupper(trim($code))]['adjektiv'] ?? null;
    }

    /**
     * Code zu einem Landnamen ODER einer Staatsangehoerigkeit ("Syrien",
     * "syrisch", "Türkei", "SYR"). Nur bei eindeutigem Treffer - sonst null,
     * es wird nie geraten (Phase 3c: Staatsangehoerigkeitscode).
     */
    public static function code(?string $wert): ?string
    {
        $norm = self::normalisiere((string) $wert);
        if ($norm === '') {
            return null;
        }
        foreach (self::CODES as $code => $eintrag) {
            if ($norm === strtolower($code) || $norm === self::normalisiere($eintrag['land'])
                || $norm === self::normalisiere($eintrag['adjektiv'])) {
                return $code;
            }
        }

        return null;
    }

    private static function normalisiere(string $wert): string
    {
        $wert = mb_strtolower(trim($wert));

        return strtr($wert, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    }

    /** Ist der Wert ein (bekannter) Dreibuchstaben-Code? */
    public static function istCode(string $wert): bool
    {
        return isset(self::CODES[strtoupper(trim($wert))]) && preg_match('/^[A-Z]{3}$/', trim($wert));
    }
}
