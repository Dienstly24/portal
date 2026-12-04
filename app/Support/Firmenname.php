<?php

namespace App\Support;

/**
 * Firmennamen: Rechtsform erkennen und einen Abgleich-Schluessel bilden
 * (Phase 3d, Arbeitgeber als eigene Einheit). "Muster Schutz GmbH & Co. KG",
 * "Muster Schutz GmbH & Co KG" und "MUSTER SCHUTZ GMBH & CO. KG" sind
 * derselbe Betrieb - der Schluessel laesst Rechtsform, Gross-/Kleinschreibung,
 * Umlaut-Schreibweise und Satzzeichen weg.
 */
final class Firmenname
{
    /**
     * Rechtsformen, laengste zuerst (sonst gewinnt "KG" vor "GmbH & Co. KG").
     *
     * @var list<string>
     */
    private const RECHTSFORMEN = [
        'GmbH & Co. KGaA', 'GmbH & Co. KG', 'UG (haftungsbeschränkt) & Co. KG', 'UG (haftungsbeschränkt)',
        'gGmbH', 'GmbH', 'mbH', 'KGaA', 'AG & Co. KG', 'AG', 'SE', 'OHG', 'KG', 'GbR', 'PartG mbB', 'PartG',
        'e.K.', 'e.Kfr.', 'e.Kfm.', 'e.V.', 'eG', 'UG', 'Ltd.', 'Ltd',
    ];

    /** Rechtsform am Ende des Namens, in der Standardschreibweise - sonst null. */
    public static function rechtsform(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        foreach (self::RECHTSFORMEN as $form) {
            if (preg_match('/(?:^|\s)'.self::muster($form).'$/iu', $name)) {
                return $form;
            }
        }

        return null;
    }

    /** Abgleich-Schluessel: Name ohne Rechtsform, klein, nur a-z0-9. */
    public static function schluessel(string $name): string
    {
        $s = trim($name);
        $form = self::rechtsform($s);
        if ($form !== null) {
            $s = (string) preg_replace('/\s*'.self::muster($form).'$/iu', '', $s);
        }
        $s = mb_strtolower($s);
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '&' => 'und']);

        return mb_substr((string) preg_replace('/[^a-z0-9]+/', '', $s), 0, 150);
    }

    /** Toleranz bei Punkten und Leerzeichen ("Co. KG" = "Co KG" = "Co.KG"). */
    private static function muster(string $form): string
    {
        $teile = preg_split('/\s+/', $form) ?: [];
        $teile = array_map(fn ($t) => str_replace('\\.', '\\.?', preg_quote($t, '/')), $teile);

        return implode('\s*', $teile);
    }
}
