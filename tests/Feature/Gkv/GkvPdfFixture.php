<?php

namespace Tests\Feature\Gkv;

/**
 * Kleines Kassenformular als AcroForm-PDF: Textfelder, ein Ankreuzfeld,
 * eine Optionsgruppe (Geschlecht m/w) und drei Kinder-Zeilen.
 */
final class GkvPdfFixture
{
    public static function acroform(): string
    {
        $o = [];
        $o[1] = '<< /Type /Catalog /Pages 2 0 R /AcroForm << /Fields [20 0 R 21 0 R 22 0 R 23 0 R 24 0 R 25 0 R 26 0 R] >> >>';
        $o[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $o[20] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Name) /Rect [100 700 300 716] /P 10 0 R >>';
        $o[21] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Geburtsdatum) /Rect [100 670 200 686] /P 10 0 R >>';
        $o[22] = '<< /Type /Annot /Subtype /Widget /FT /Btn /T (FamV) /Rect [100 640 112 652] /AP << /N << /Ja 30 0 R /Off 30 0 R >> >> /P 10 0 R >>';
        $o[23] = '<< /FT /Btn /T (Geschlecht) /Kids [27 0 R 28 0 R] >>';
        $o[24] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Kind1_Vorname) /Rect [100 600 250 614] /P 10 0 R >>';
        $o[25] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Kind2_Vorname) /Rect [100 580 250 594] /P 10 0 R >>';
        $o[26] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Beginn) /Rect [300 670 400 686] /P 10 0 R >>';
        $o[27] = '<< /Type /Annot /Subtype /Widget /Parent 23 0 R /Rect [300 640 312 652] /AP << /N << /m 30 0 R /Off 30 0 R >> >> /P 10 0 R >>';
        $o[28] = '<< /Type /Annot /Subtype /Widget /Parent 23 0 R /Rect [340 640 352 652] /AP << /N << /w 30 0 R /Off 30 0 R >> >> /P 10 0 R >>';
        $o[30] = "<< /Length 0 >>\nstream\n\nendstream";
        $text = "BT /F1 12 Tf 72 760 Td (Mitgliedsantrag) Tj ET\n";
        $o[11] = '<< /Length '.strlen($text)." >>\nstream\n".$text.'endstream';
        $o[10] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents 11 0 R /Annots [20 0 R 21 0 R 22 0 R 24 0 R 25 0 R 26 0 R 27 0 R 28 0 R] >>';
        $o[2] = '<< /Type /Pages /Kids [10 0 R] /Count 1 >>';

        return self::datei($o);
    }

    /** Flaches PDF ohne Felder (Koordinaten-Mapping). */
    public static function flach(): string
    {
        $o = [];
        $o[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $o[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $text = "BT /F1 12 Tf 72 760 Td (Antrag) Tj ET\n";
        $o[11] = '<< /Length '.strlen($text)." >>\nstream\n".$text.'endstream';
        $o[10] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents 11 0 R >>';
        $o[2] = '<< /Type /Pages /Kids [10 0 R] /Count 1 >>';

        return self::datei($o);
    }

    /** @return array<string, mixed> */
    public static function mapping(): array
    {
        return ['felder' => [
            ['quelle' => 'kunde.nachname', 'acro' => 'Name', 'pflicht' => true],
            ['quelle' => 'kunde.geburtsdatum', 'typ' => 'datum', 'acro' => 'Geburtsdatum', 'pflicht' => true],
            ['quelle' => 'antrag.familienversicherung', 'typ' => 'checkbox', 'acro' => 'FamV', 'wenn' => 'ja'],
            ['quelle' => 'kunde.geschlecht', 'typ' => 'radio', 'acro' => 'Geschlecht', 'optionen' => ['male' => 'm', 'female' => 'w']],
            ['quelle' => 'familie.kind.{n}.vorname', 'acro' => 'Kind{n}_Vorname', 'max' => 2,
                'bedingung' => ['quelle' => 'antrag.familienversicherung', 'gleich' => 'ja']],
            ['quelle' => 'antrag.beginn', 'typ' => 'datum', 'acro' => 'Beginn', 'pflicht' => true],
        ]];
    }

    /** @param  array<int, string>  $objekte */
    private static function datei(array $objekte): string
    {
        ksort($objekte);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($objekte as $n => $k) {
            $off[$n] = strlen($pdf);
            $pdf .= $n." 0 obj\n".$k."\nendobj\n";
        }
        $max = max(array_keys($objekte));
        $start = strlen($pdf);
        $pdf .= "xref\n0 ".($max + 1)."\n0000000000 65535 f \n";
        for ($n = 1; $n <= $max; $n++) {
            $pdf .= isset($off[$n]) ? sprintf("%010d 00000 n \n", $off[$n]) : "0000000000 65535 f \n";
        }

        return $pdf."trailer\n<< /Size ".($max + 1)." /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF\n";
    }
}
