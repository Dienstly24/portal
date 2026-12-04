<?php

namespace App\Services\Ai\Universal;

/**
 * Je Seite eines mehrseitigen Scans/PDFs: Typ und ROLLE.
 *
 * Rollen: vorderseite / rueckseite / vorder_und_rueckseite (beide Seiten
 * einer Karte auf EINER Aufnahme) / seite (erste Seite eines Dokuments) /
 * folgeseite (gehoert zum Dokument der Vorseite) / unbekannt.
 *
 * Die Rueckseite einer Ausweiskarte erkennt man an der MRZ, die der
 * Gesundheitskarte an der Europaeischen Krankenversicherungskarte (EHIC).
 * Seiten werden wie bei pdftotext und der OCR mit Form-Feed getrennt.
 */
final class Seitenanalyse
{
    private const KARTEN_MIT_MRZ = ['personalausweis', 'aufenthaltstitel'];

    public function __construct(private UniverselleKlassifikation $klassifikation = new UniverselleKlassifikation) {}

    /**
     * @return list<array{nr: int, typ: string, sicherheit: string, rolle: string}>
     */
    public function analysiere(string $text): array
    {
        $seiten = array_values(array_filter(explode("\f", $text), fn ($s) => trim($s) !== ''));
        $out = [];
        $vorher = null;
        foreach ($seiten as $i => $seite) {
            $k = $this->klassifikation->klassifiziere($seite);
            $typ = $k['typ'];
            $sicherheit = $k['sicherheit'];
            // Eine Folgeseite ohne eigene Ueberschrift (Seite 2 eines
            // Vertrags) gehoert zum Dokument davor.
            if ($sicherheit === UniverselleKlassifikation::UNBEKANNT && $vorher !== null) {
                $out[] = ['nr' => $i + 1, 'typ' => $vorher, 'sicherheit' => UniverselleKlassifikation::VERMUTET, 'rolle' => 'folgeseite'];

                continue;
            }
            $out[] = ['nr' => $i + 1, 'typ' => $typ, 'sicherheit' => $sicherheit, 'rolle' => $this->rolle($typ, $seite, $vorher)];
            $vorher = $sicherheit === UniverselleKlassifikation::UNBEKANNT ? $vorher : $typ;
        }

        return $out;
    }

    private function rolle(string $typ, string $seite, ?string $vorher): string
    {
        if (in_array($typ, self::KARTEN_MIT_MRZ, true)) {
            $mrz = Merkmale::hatMrz($seite);
            $vorne = (bool) preg_match('/Vorname|Given name|Geburtsdatum|Date of birth/iu', $seite);
            $hinten = (bool) preg_match('/Anschrift|Address|Augenfarbe|Eye colou?r|Gr(?:ö|oe)(?:ß|ss)e|Height/iu', $seite);

            return match (true) {
                $mrz && $vorne && $hinten => 'vorder_und_rueckseite',
                $mrz || $hinten => 'rueckseite',
                default => 'vorderseite',
            };
        }
        if ($typ === 'gesundheitskarte') {
            $ehic = (bool) preg_match('/European Health Insurance|Europ(?:ä|ae)ische Krankenversicherungskarte|EHIC|Kennnummer der Karte/iu', $seite);
            $vorne = (bool) preg_match('/Versichertennummer|Versicherung\b/iu', $seite);

            return match (true) {
                $ehic && $vorne && preg_match('/Gesundheitskarte/iu', $seite) => 'vorder_und_rueckseite',
                $ehic => 'rueckseite',
                default => 'vorderseite',
            };
        }

        return $vorher === $typ ? 'folgeseite' : 'seite';
    }
}
