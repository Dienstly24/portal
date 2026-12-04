<?php

namespace App\Services\Ai\TemplateParsers;

use App\Services\Ai\Concerns\ValidatesExtractedFields;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Support\PersonenName;

/**
 * Heirats-/Eheurkunde - deutsche Urkunde UND beglaubigte Uebersetzung einer
 * auslaendischen (Betreiber-Upload 04.12.2026: syrische Heiratsurkunde,
 * uebersetzt, zweite Seite ein ELStAM-Schreiben des Finanzamts). Vorher
 * stufte die Heuristik das Dokument als "Rechnung" ein; keiner der beiden
 * Ehegatten wurde gelesen.
 *
 * KEINE Vorlage, sondern das gemeinsame Vokabular aller Bauformen:
 *  - ABSCHNITTE ("Ehemann"/"Ehefrau"/"Ehegatte 1"/"Ehegatte 2" je auf einer
 *    eigenen Zeile, darunter Familienname/Vorname(n)/Geburtsdatum ...) wie
 *    in der deutschen Eheurkunde;
 *  - SPALTEN (Kopfzeile "Ehemann  Ehefrau", darunter je Zeile Beschriftung
 *    und zwei Werte) wie in uebersetzten Urkunden.
 *
 * NIE RATEN: in der OCR stehen beide Namen mit EINEM Leerzeichen in einer
 * Zeile ("Sharkoo Almhamad Khaoula Al Awad"). Getrennt wird nur, wenn genau
 * EINE Trennstelle zwei gueltige Namen ergibt (kein Name beginnt oder endet
 * mit einem Partikel wie "Al"); sonst bleiben die Namen leer und die
 * Zusammenfassung bittet um Pruefung.
 *
 * Gelesen wird NUR die Seite der Urkunde - eine angeheftete Folgeseite
 * (Steuerbescheid, Meldebescheinigung) gehoert nicht dazu.
 */
class HeiratsurkundeParser implements DocumentTemplateParser
{
    use ValidatesExtractedFields;

    private const TITEL = '/^\W{0,6}(?:Heiratsurkunde|Eheurkunde|Heiratsbescheinigung|Auszug aus dem Eheregister|Ehebescheinigung)\b/imu';

    private const DATUM = '(\d{2})\.(\d{2})\.(\d{4})';

    /** @var list<string> */
    private array $lines = [];

    public function parse(string $text): ?array
    {
        $seite = $this->urkundenSeite($text);
        if ($seite === null) {
            return null;
        }
        $this->lines = array_map('rtrim', preg_split('/\R/', $seite) ?: []);

        $ergebnis = $this->spaltenForm() ?? $this->abschnittsForm();
        if ($ergebnis === null) {
            return null;
        }
        [$eins, $zwei, $hinweise] = $ergebnis;

        $heirat = null;
        if (preg_match('/(?:Datum|Tag)\s+der\s+Eheschlie(?:ß|ss|B)ung\s*:?\s*'.self::DATUM.'/u', $seite, $m)) {
            $heirat = $m[1].'.'.$m[2].'.'.$m[3];
        }

        $person = $this->validatedPerson($eins);
        $partner = $this->validatedPersons([array_filter($zwei + ['relation' => 'ehepartner'])]);
        $hatPartner = ($partner[0]['first_name'] ?? null) !== null || ($partner[0]['last_name'] ?? null) !== null;
        if (($person['last_name'] ?? null) === null && ! $hatPartner) {
            return null;
        }

        $name = fn (array $p) => trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? ''));

        return [
            'type' => 'heiratsurkunde',
            'confidence' => 70,
            'summary' => 'Heiratsurkunde'
                .($name($person) !== '' || $hatPartner ? ' - '.trim($name($person).' und '.($hatPartner ? $name($partner[0]) : '?'), ' ') : '')
                .($heirat !== null ? ' - Eheschliessung '.$heirat : '')
                .($hinweise !== [] ? ' - '.implode(' ', $hinweise) : '')
                .' - Felder gratis aus der Urkunde gelesen (ohne KI).',
            'title' => 'Heiratsurkunde'.($name($person) !== '' ? ' '.$name($person) : ''),
            'data' => [
                'person' => $person,
                'versicherung' => [],
                'kfz' => [],
                'gesundheit' => [],
                'bank' => [],
                'personen' => $hatPartner ? $partner : [],
                'energie' => [],
            ],
        ];
    }

    /** Die Seite (Form-Feed-getrennt), die die Urkunde traegt - oder null. */
    private function urkundenSeite(string $text): ?string
    {
        foreach (explode("\f", $text) as $seite) {
            if (preg_match(self::TITEL, $seite)
                && preg_match('/\bEhe(?:mann|frau|gatte|gattin)\b/u', $seite)) {
                return $seite;
            }
        }

        return null;
    }

    /**
     * Uebersetzte Urkunde: Kopfzeile "Ehemann  Ehefrau", darunter zwei Werte je Zeile.
     *
     * @return array{0: array<string,mixed>, 1: array<string,mixed>, 2: list<string>}|null
     */
    private function spaltenForm(): ?array
    {
        $kopf = null;
        $mannZuerst = true;
        foreach ($this->lines as $i => $line) {
            if (preg_match('/Ehemann\b.*\bEhefrau\b/u', $line)) {
                $kopf = $i;
                break;
            }
            if (preg_match('/Ehefrau\b.*\bEhemann\b/u', $line)) {
                $kopf = $i;
                $mannZuerst = false;
                break;
            }
        }
        if ($kopf === null) {
            return null;
        }

        $a = ['gender' => $mannZuerst ? 'male' : 'female'];
        $b = ['gender' => $mannZuerst ? 'female' : 'male'];
        $hinweise = [];

        // Namenszeile: die erste Zeile nach der Kopfzeile (vor den Eltern),
        // die nach Abzug von Beschriftung und Rauschen aus Namen besteht.
        $namen = null;
        for ($i = $kopf + 1; $i < min(count($this->lines), $kopf + 6); $i++) {
            if (preg_match('/Vater|Mutter|Eltern/u', $this->lines[$i])) {
                break;
            }
            $namen = $this->namenszeile($this->lines[$i]);
            if ($namen !== null) {
                break;
            }
        }
        if ($namen === 'mehrdeutig') {
            $hinweise[] = 'Die Namen beider Ehegatten stehen in einer Zeile und lassen sich nicht eindeutig trennen - bitte pruefen.';
        } elseif (is_array($namen)) {
            [$links, $rechts] = $namen;
            $a += $this->vorNach($links);
            $b += $this->vorNach($rechts);
        }

        // Geburtsdatum und -ort: zwei Paare "Ort, TT.MM.JJJJ" in einer Zeile.
        foreach ($this->lines as $line) {
            if (! preg_match('/Geburt/u', $line)) {
                continue;
            }
            $wert = (string) preg_replace('/^.*?Geburts\S*(?:\s+und\s+-?\S+)?\s*/u', '', $line);
            if (preg_match_all('/(?:^|[|,;]\s*|\s{2,})(\p{Lu}[\p{L}\-]*(?:[ \-]\p{L}[\p{L}\-]*){0,3}),\s*'.self::DATUM.'/u', $wert, $m, PREG_SET_ORDER)
                && count($m) === 2) {
                foreach ([0 => &$a, 1 => &$b] as $k => &$p) {
                    $p['birth_place'] = trim($m[$k][1]);
                    $p['birth_date'] = $m[$k][4].'-'.$m[$k][3].'-'.$m[$k][2];
                }
                unset($p);
                break;
            }
        }

        // Staatsangehoerigkeit: zwei Werte hinter der Beschriftung.
        foreach ($this->lines as $line) {
            if (preg_match('/(?:Nationalit(?:ä|ae)t|Staatsangeh(?:ö|oe)rigkeit)\s*:?\s+(\p{L}+)\s+(\p{L}+)\s*$/u', $line, $m)) {
                $a['nationality'] = $m[1];
                $b['nationality'] = $m[2];
                break;
            }
        }

        return [$a, $b, $hinweise];
    }

    /**
     * Deutsche Eheurkunde: Abschnitte je Ehegatte.
     *
     * @return array{0: array<string,mixed>, 1: array<string,mixed>, 2: list<string>}|null
     */
    private function abschnittsForm(): ?array
    {
        $koepfe = [];
        foreach ($this->lines as $i => $line) {
            if (preg_match('/^\W{0,4}(?:\d\.\s*)?(Ehemann|Ehefrau|Ehegatte|Ehegattin)(?:\s*\d)?\s*$/u', trim($line), $m)) {
                $koepfe[] = [$i, $m[1]];
            }
        }
        if (count($koepfe) !== 2) {
            return null;
        }
        $ende = count($this->lines);
        foreach ($this->lines as $i => $line) {
            if ($i > $koepfe[1][0] && preg_match('/Eheschlie|Urkundsperson|Standesbeamt/u', $line)) {
                $ende = $i;
                break;
            }
        }

        $personen = [];
        foreach ($koepfe as $k => [$von, $rolle]) {
            $bis = $koepfe[$k + 1][0] ?? $ende;
            $p = [
                'last_name' => $this->wert('Familienname', $von, $bis),
                'first_name' => $this->wert('Vorname', $von, $bis),
                'birth_place' => $this->wert('Geburtsort', $von, $bis),
            ];
            $datum = $this->wert('Geburtsdatum', $von, $bis) ?? $this->wert('Tag der Geburt', $von, $bis);
            if ($datum !== null && preg_match('/'.self::DATUM.'/', $datum, $m)) {
                $p['birth_date'] = $m[3].'-'.$m[2].'-'.$m[1];
            }
            $p['gender'] = match ($rolle) {
                'Ehemann' => 'male',
                'Ehefrau', 'Ehegattin' => 'female',
                default => null,
            };
            $personen[] = array_filter($p, fn ($v) => $v !== null && $v !== '');
        }

        return [$personen[0], $personen[1], []];
    }

    /**
     * Zwei Namen aus einer Zeile: entweder ueber den Spaltenabstand
     * (Textebene) oder ueber die EINZIGE gueltige Trennstelle (OCR).
     *
     * @return array{0: list<string>, 1: list<string>}|'mehrdeutig'|null
     */
    private function namenszeile(string $line): array|string|null
    {
        $line = (string) preg_replace('/Vor-?\s*u[.,]?\s*Nachname|Vor-?\s*und\s*Nachname|Name\b/u', ' ', $line);
        $zellen = array_values(array_filter(array_map('trim', preg_split('/\s{2,}|\s*\|\s*/', trim($line)) ?: []),
            fn ($z) => $this->istNamenText($z)));
        if (count($zellen) === 2 && count(explode(' ', $zellen[0])) >= 2 && count(explode(' ', $zellen[1])) >= 2) {
            return [explode(' ', $zellen[0]), explode(' ', $zellen[1])];
        }

        // OCR: Rauschen vorn abstreifen (Tabellenrand, Stempelreste).
        $woerter = preg_split('/\s+/u', trim($line)) ?: [];
        while ($woerter !== [] && ! preg_match('/^\p{Lu}\p{Ll}{2,}$/u', $woerter[0])) {
            array_shift($woerter);
        }
        if (count($woerter) < 4) {
            return null;
        }
        foreach ($woerter as $w) {
            if (! preg_match('/^\p{Lu}[\p{L}\-\']*$/u', $w) && ! PersonenName::istPartikel($w)) {
                return null;
            }
        }

        $gueltig = [];
        for ($k = 2; $k <= count($woerter) - 2; $k++) {
            $links = array_slice($woerter, 0, $k);
            $rechts = array_slice($woerter, $k);
            if ($this->gueltigerName($links) && $this->gueltigerName($rechts)) {
                $gueltig[] = [$links, $rechts];
            }
        }

        return match (count($gueltig)) {
            1 => $gueltig[0],
            0 => null,
            default => 'mehrdeutig',
        };
    }

    /** @param list<string> $teile */
    private function gueltigerName(array $teile): bool
    {
        return count($teile) >= 2
            && ! PersonenName::istPartikel($teile[0])
            && ! PersonenName::istPartikel($teile[count($teile) - 1]);
    }

    private function istNamenText(string $z): bool
    {
        return (bool) preg_match('/^\p{Lu}[\p{L}\-\']*(?: [\p{L}\-\']+){1,4}$/u', $z);
    }

    /**
     * @param  list<string>  $teile
     * @return array{first_name: string, last_name: string}
     */
    private function vorNach(array $teile): array
    {
        $nachname = (string) array_pop($teile);

        return ['first_name' => implode(' ', $teile), 'last_name' => $nachname];
    }

    /** Wert hinter einer Beschriftung innerhalb [$von, $bis). */
    private function wert(string $label, int $von, int $bis): ?string
    {
        for ($i = $von; $i < min($bis, count($this->lines)); $i++) {
            if (preg_match('/^\s*'.preg_quote($label, '/').'(?:\(n\))?\s*:?\s+(\S.*?)\s*$/u', $this->lines[$i], $m)) {
                $wert = trim((string) preg_replace('/\s{2,}.*$/u', '', $m[1]));

                return $wert === '' ? null : $wert;
            }
        }

        return null;
    }
}
