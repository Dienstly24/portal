<?php

namespace App\Support;

/**
 * Den NAMEN einer gesetzlichen Krankenkasse im Fliesstext finden - fuer
 * Dokumente, auf denen die Kasse nicht hinter einer sauberen Beschriftung
 * steht (Entgeltabrechnungen: "EK DAK Gesundheit" unter der Kopfzeile
 * "Krankenkasse  KK %", "Einzugsstelle 061 AOK Rheinland/Hamburg").
 *
 * Erkannt wird nur ein Name aus der Liste - eine Beschriftung oder ein
 * Prozentsatz ("KK % 8 PGRS") ist nie eine Kasse. Mehrere verschiedene
 * Kassen im Text = keine Aussage (nie raten).
 */
final class Krankenkassenname
{
    /** @var list<string> Muster je Kasse; der Treffer selbst ist der Name. */
    private const MUSTER = [
        '/\bAOK(?:[ \-](?:Baden-W(?:ü|ue)rttemberg|Bayern|Bremen\/Bremerhaven|Hessen|Niedersachsen|Nordost|NordWest|Nordwest|Plus|PLUS|Rheinland\/Hamburg|Rheinland-Pfalz\/Saarland|Sachsen-Anhalt))?\b/u',
        '/\bDAK(?:[\- ]Gesundheit)?\b/u',
        '/\bBARMER\b/iu',
        '/\bTechniker Krankenkasse\b/u',
        '/\bKKH(?: Kaufm(?:ä|ae)nnische Krankenkasse)?\b/u',
        '/\bIKK(?:[ \-](?:classic|gesund plus|Suedwest|Südwest|BB|Brandenburg und Berlin|innovationskasse))?\b/u',
        '/\b[\p{Lu}][\p{L}\-]+ BKK\b|\bBKK[ \-][\p{Lu}][\p{L}\-]+\b/u',
        '/\bnovitas bkk\b/iu',
        '/\bKnappschaft\b/u',
        '/\bhkk(?: Krankenkasse)?\b/u',
        '/\bHEK(?: - Hanseatische Krankenkasse)?\b/u',
        '/\bBIG direkt gesund\b/iu',
        '/\bmhplus\b/iu',
        '/\bSBK\b/u',
        '/\bVIACTIV\b/iu',
        '/\bpronova BKK\b/iu',
        '/\bSalus BKK\b/iu',
    ];

    public static function imText(string $text): ?string
    {
        $namen = [];
        foreach (self::MUSTER as $muster) {
            if (preg_match_all($muster, $text, $m)) {
                foreach ($m[0] as $name) {
                    $name = trim($name);
                    $schluessel = mb_strtolower((string) preg_replace('/[\s\-]+/', '', explode(' ', $name)[0]));
                    // Laengste Schreibweise je Kasse gewinnt ("DAK" < "DAK Gesundheit").
                    if (! isset($namen[$schluessel]) || mb_strlen($name) > mb_strlen($namen[$schluessel])) {
                        $namen[$schluessel] = $name;
                    }
                }
            }
        }

        return count($namen) === 1 ? (string) reset($namen) : null;
    }
}
