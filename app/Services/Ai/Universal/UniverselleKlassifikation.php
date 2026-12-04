<?php

namespace App\Services\Ai\Universal;

/**
 * Dokumenttyp nach PUNKTEN statt "erster Treffer gewinnt".
 *
 * Die alte Stichwort-Heuristik nahm den ersten Typ, dessen Wort irgendwo im
 * Text stand - eine uebersetzte Heiratsurkunde mit angeheftetem
 * Finanzamtsschreiben wurde so zur "Rechnung" (gemessen 04.12.2026). Hier
 * zaehlt jeder Typ seine Belege (Ueberschrift im Kopf, Fachwoerter,
 * Strukturmerkmale); entschieden wird mit SICHERHEIT:
 *
 *   erkannt    klare Punktzahl UND klarer Abstand zum Zweitbesten
 *   vermutet   genug Belege, aber knapp - der Mitarbeiter bestaetigt
 *   unbekannt  zu wenig - "Unbekannter Dokumenttyp - manuelle Pruefung",
 *              mit den naechstliegenden Vorschlaegen
 */
final class UniverselleKlassifikation
{
    public const ERKANNT = 'erkannt';
    public const VERMUTET = 'vermutet';
    public const UNBEKANNT = 'unbekannt';

    /** Zeilen, die als "Kopf" gelten (Ueberschrift). */
    private const KOPFZEILEN = 15;

    /**
     * @return array{typ: string, sicherheit: string, punkte: int, alternativen: list<array{typ: string, punkte: int, grund: string}>}
     */
    public function klassifiziere(string $text): array
    {
        $norm = self::normalisiere($text);
        $kopf = implode("\n", array_slice(explode("\n", $norm), 0, self::KOPFZEILEN));
        // Gesperrt gedruckte Ueberschriften ("M e l d e b e s t a e t i g u n g"):
        // nur Folgen EINZELNER Buchstaben werden zusammengezogen - sonst
        // stuende in "Abrechnung der ..." ploetzlich das Wort "rechnung".
        $kopfKompakt = (string) preg_replace_callback('/(?<![a-z])(?:[a-z] ){3,}[a-z](?![a-z])/u',
            fn ($m) => str_replace(' ', '', $m[0]), $kopf);
        $merkmale = Merkmale::finde($text);

        $wertung = [];
        foreach (DokumentSignaturen::SIGNATUREN as $typ => $sig) {
            $punkte = 0;
            $gruende = [];
            foreach ($sig['titel'] as $titel) {
                if (self::enthaelt($kopf, $titel) || self::enthaelt($kopfKompakt, $titel)) {
                    $punkte += 8;
                    $gruende[] = 'Ueberschrift "'.$titel.'"';
                    break;
                }
                if (self::enthaelt($norm, $titel)) {
                    $punkte += 3;
                    $gruende[] = '"'.$titel.'" im Text';
                    break;
                }
            }
            foreach ($sig['woerter'] as $wort => $gewicht) {
                if (self::enthaelt($norm, (string) $wort)) {
                    $punkte += $gewicht;
                    $gruende[] = (string) $wort;
                }
            }
            foreach ($sig['merkmale'] as $merkmal => $gewicht) {
                if (isset($merkmale[$merkmal])) {
                    $punkte += $gewicht;
                    $gruende[] = 'Merkmal '.$merkmal;
                }
            }
            if ($punkte > 0) {
                $wertung[$typ] = ['typ' => $typ, 'punkte' => $punkte, 'grund' => implode(', ', array_slice($gruende, 0, 5))];
            }
        }

        uasort($wertung, fn ($a, $b) => $b['punkte'] <=> $a['punkte']);
        $liste = array_values($wertung);
        $erster = $liste[0] ?? null;
        $zweiter = $liste[1]['punkte'] ?? 0;

        if ($erster === null || $erster['punkte'] < DokumentSignaturen::SCHWELLE_VERMUTET) {
            return [
                'typ' => 'sonstiges',
                'sicherheit' => self::UNBEKANNT,
                'punkte' => $erster['punkte'] ?? 0,
                'alternativen' => array_slice($liste, 0, 3),
            ];
        }

        $sicherheit = $erster['punkte'] >= DokumentSignaturen::SCHWELLE_ERKANNT
            && $erster['punkte'] - $zweiter >= DokumentSignaturen::ABSTAND
            ? self::ERKANNT
            : self::VERMUTET;

        return [
            'typ' => $erster['typ'],
            'sicherheit' => $sicherheit,
            'punkte' => $erster['punkte'],
            'alternativen' => array_slice($liste, 1, 3),
        ];
    }

    /** Klein, Umlaute ausgeschrieben, Silbentrennung am Zeilenende aufgeloest. */
    public static function normalisiere(string $text): string
    {
        $text = (string) preg_replace('/(\p{L})-\R(\p{Ll})/u', '$1$2', $text);
        $text = mb_strtolower($text);
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', "\u{00AD}" => '', '§' => ' ']);

        return (string) preg_replace('/[ \t]+/', ' ', $text);
    }

    private static function enthaelt(string $text, string $wort): bool
    {
        return (bool) preg_match('/(?<![a-z])'.preg_quote($wort, '/').'(?![a-z])/u', $text);
    }
}
