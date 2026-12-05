<?php

namespace App\Services\Gkv\Pdf;

use App\Services\Pdf\PdfDocument;
use App\Services\Pdf\PdfSyntax;

/**
 * Liest die Widget-Felder eines AcroForm-PDF: voller Feldname, Seite,
 * Rechteck in ANZEIGE-Koordinaten (Ursprung oben links, wie PdfStamp) und
 * bei Ankreuz-/Optionsfeldern die Namen der Zustaende (/AP /N).
 *
 * Bewusst NUR lesend. Die Werte werden nicht in /V geschrieben, sondern
 * als Overlay gestempelt (GkvPdfEngine) - so gilt EIN Weg fuer AcroForm,
 * flache und gescannte Formulare, und das Original bleibt Byte fuer Byte
 * erhalten.
 */
class GkvPdfFeldleser
{
    /**
     * @return list<array{name: string, seite: int, x: float, y: float, w: float, h: float, zustaende: list<string>}>
     */
    public static function felder(PdfDocument $doc): array
    {
        $out = [];
        foreach ($doc->pages() as $page) {
            $annots = $doc->resolve($doc->dict($page->objectNumber)['Annots'] ?? null);
            if ($annots === null || ! str_starts_with(ltrim($annots), '[')) {
                continue;
            }
            preg_match_all('/(\d+)\s+\d+\s+R/', $annots, $m);
            foreach ($m[1] as $nr) {
                $d = $doc->dict((int) $nr);
                if (($d['Subtype'] ?? '') !== '/Widget' || ! isset($d['Rect'])) {
                    continue;
                }
                $name = self::vollerName($doc, $d);
                if ($name === '') {
                    continue;
                }
                $r = PdfSyntax::numbers($doc->resolve($d['Rect']) ?? '');
                if (count($r) !== 4) {
                    continue;
                }
                [$x1, $y1, $x2, $y2] = [min($r[0], $r[2]), min($r[1], $r[3]), max($r[0], $r[2]), max($r[1], $r[3])];
                $mb = $page->mediaBox;
                $out[] = [
                    'name' => $name,
                    'seite' => $page->index,
                    'x' => $x1 - $mb[0],
                    'y' => $page->displayHeight() - ($y2 - $mb[1]),
                    'w' => $x2 - $x1,
                    'h' => $y2 - $y1,
                    'zustaende' => self::zustaende($doc, $d),
                ];
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function namen(PdfDocument $doc): array
    {
        return array_values(array_unique(array_map(fn ($f) => $f['name'], self::felder($doc))));
    }

    /** @param  array<string, string>  $d */
    private static function vollerName(PdfDocument $doc, array $d): string
    {
        $teile = [];
        $guard = 0;
        while ($guard++ < 16) {
            if (isset($d['T'])) {
                $teile[] = self::text($doc->resolve($d['T']) ?? '');
            }
            if (! isset($d['Parent'])) {
                break;
            }
            $nr = PdfSyntax::referenceNumber($d['Parent']);
            if ($nr === null) {
                break;
            }
            $d = $doc->dict($nr);
        }

        return implode('.', array_reverse(array_filter($teile, fn ($t) => $t !== '')));
    }

    /** @param  array<string, string>  $d */
    private static function zustaende(PdfDocument $doc, array $d): array
    {
        $ap = $doc->resolve($d['AP'] ?? null);
        if ($ap === null) {
            return [];
        }
        $n = $doc->resolve(PdfSyntax::dictEntries($ap)['N'] ?? null);
        if ($n === null || ! str_starts_with(ltrim($n), '<<')) {
            return [];
        }

        return array_values(array_filter(array_keys(PdfSyntax::dictEntries($n)), fn ($k) => $k !== 'Off'));
    }

    /** PDF-Textstring "(...)" bzw. "<...>" in Klartext. */
    private static function text(string $raw): string
    {
        $raw = trim($raw);
        if (str_starts_with($raw, '(') && str_ends_with($raw, ')')) {
            $s = substr($raw, 1, -1);
            $s = preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', function ($m) {
                $c = $m[1];
                if (ctype_digit($c)) {
                    return chr(octdec($c));
                }

                return ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"][$c] ?? $c;
            }, $s) ?? $s;
        } elseif (str_starts_with($raw, '<') && str_ends_with($raw, '>')) {
            $s = (string) hex2bin(preg_replace('/[^0-9A-Fa-f]/', '', substr($raw, 1, -1)) ?? '');
        } else {
            return '';
        }
        if (str_starts_with($s, "\xFE\xFF")) {
            $s = (string) mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
        } elseif (! mb_check_encoding($s, 'UTF-8')) {
            $s = (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }

        return trim($s);
    }
}
