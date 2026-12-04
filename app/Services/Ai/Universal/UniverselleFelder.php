<?php

namespace App\Services\Ai\Universal;

use App\Services\Ai\Concerns\ValidatesExtractedFields;
use App\Support\Anschrift;
use App\Support\FieldRecognition;
use App\Support\Kennung;
use App\Support\Krankenkassenname;
use App\Support\Krankenversichertennummer;
use App\Support\Laendercode;

/**
 * Felder aus einem Dokument OHNE Vorlage - ueber das BESCHRIFTUNGS-
 * VOKABULAR, das fast alle deutschen Formulare teilen ("Name", "Vorname",
 * "Familienname", "Geburtsdatum", "geboren am", "Anschrift" ...), und ueber
 * Kennungen, die sich selbst pruefen (KVNR, IBAN).
 *
 * Gelesen wird nur, was BESCHRIFTET ist: ein Name ohne Beschriftung kann
 * der Absender, der Sachbearbeiter oder ein Elternteil sein. Gelesen wird
 * nur in der Zeile der Beschriftung (oder direkt darunter, wenn sie allein
 * steht) - auf Spaltenabstaende ist in der OCR kein Verlass.
 *
 * Jeder Wert bekommt einen Feldstatus: Kennungen mit gueltiger Pruefziffer
 * sind "sicher", beschriftete Werte aus einer sauberen Textebene ebenfalls;
 * aus der OCR sind sie "pruefen". Nichts wird geraten.
 */
final class UniverselleFelder
{
    use ValidatesExtractedFields;

    private const NAME_WERT = '(\p{Lu}[\p{L}\'\-]+(?:[ \-][\p{L}\'\-]+){0,3})';

    private const DATUM = '(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})';

    /** @var list<string> */
    private array $zeilen = [];

    /**
     * @return array{person: array<string,mixed>, gesundheit: array<string,mixed>, bank: array<string,mixed>, feldstatus: array<string,array{status:string,hinweis:?string}>}
     */
    public function lies(string $text, bool $ausOcr): array
    {
        $this->zeilen = array_map('rtrim', preg_split('/\R/', str_replace("\f", "\n", $text)) ?: []);
        $status = new FieldRecognition;
        $beschriftet = $ausOcr ? FieldRecognition::PRUEFEN : FieldRecognition::SICHER;
        $hinweis = 'Aus der OCR gelesen - bitte pruefen.';

        $person = [];

        // "Name, Vorname: Muster, Max" - eine Zeile, zwei Felder.
        if (($w = $this->wert('Name,\s*Vorname(?:\(n\))?')) !== null
            && preg_match('/^'.self::NAME_WERT.',\s*'.self::NAME_WERT.'$/u', $w, $m)) {
            $person['last_name'] = $m[1];
            $person['first_name'] = $m[2];
        }
        $person['last_name'] ??= $this->namenswert('(?:Familienname|Nachname|Zuname|Name des Kindes|Surname)');
        $person['first_name'] ??= $this->namenswert('(?:Vorname(?:\(n\)|n)?|Given names?)');
        if (! isset($person['last_name'], $person['first_name'])) {
            // "Name: Max Mustermann" (ein Feld): letztes Wort = Nachname;
            // Partikel ("Al", "van") ordnet validatedPerson zu.
            $voll = $this->namenswert('Name');
            if ($voll !== null && str_contains($voll, ' ')) {
                $teile = explode(' ', $voll);
                $person['last_name'] ??= array_pop($teile);
                $person['first_name'] ??= implode(' ', $teile);
            }
        }

        // Geburtsdatum hinter seiner Beschriftung, plausibel (0-110 Jahre).
        $geb = $this->wert('(?:Geburtsdatum|Geb\.?-?\s?Datum|Geburtstag|geboren am|geb\.\s?am|Date of birth)');
        if ($geb === null) {
            foreach ($this->zeilen as $z) {
                if (preg_match('/\bgeb(?:oren|\.)\s*(?:am\s*)?'.self::DATUM.'/iu', $z, $m)) {
                    $geb = $m[1].'.'.$m[2].'.'.$m[3];
                    break;
                }
            }
        }
        if ($geb !== null && preg_match('/'.self::DATUM.'/', $geb, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])
            && (int) $m[3] >= (int) date('Y') - 110 && (int) $m[3] <= (int) date('Y')) {
            $person['birth_date'] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        // "Geburtsort: Aleppo; SYR" (Aufenthaltsgestattung): der Code nach
        // dem Semikolon ist das GEBURTSLAND und gehoert nicht in den Ort.
        $ort = $this->wert('(?:Geburtsort|Place of birth)');
        if ($ort !== null && preg_match('/^(.+?)\s*[;,]\s*([A-Z]{3})$/u', $ort, $om) && Laendercode::istCode($om[2])) {
            $ort = $om[1];
        }
        if ($ort !== null && preg_match('/^'.self::NAME_WERT.'$/u', $ort)) {
            $person['birth_place'] = $ort;
        }
        if (($nat = $this->wert('(?:Staatsangeh(?:ö|oe)rigkeit|Nationalit(?:ä|ae)t|Nationality)')) !== null
            && preg_match('/^\p{L}[\p{L}\-]{2,40}$/u', $nat)) {
            // Dreibuchstaben-Code wie in der Akte ueblich als Landname
            // (ReisepassMrzParser, Ausweiskarten); unbekannter Code bleibt roh.
            $person['nationality'] = Laendercode::istCode($nat) ? (string) Laendercode::land($nat) : $nat;
        }

        // Anschrift nur hinter ihrer Beschriftung: "Anschrift: Musterweg 7,
        // 12345 Musterstadt" oder Strasse/PLZ in den zwei Zeilen darunter.
        $anschrift = $this->anschrift();
        $person += $anschrift;

        $person = $this->validatedPerson(array_filter($person, fn ($v) => $v !== null && $v !== ''));
        foreach ($person as $feld => $wert) {
            $status->set('person.'.$feld, $beschriftet, $ausOcr ? $hinweis : null);
        }

        // Kennungen, die sich selbst pruefen.
        $gesundheit = [];
        $kvnr = Krankenversichertennummer::alleImText($text);
        if (count($kvnr) === 1 && preg_match('/Versicherten(?:nummer|-?Nr)|KV-?Nr|Krankenversichertennummer/iu', $text)) {
            $gesundheit['health_insurance_number'] = $kvnr[0];
            $status->sicher('gesundheit.health_insurance_number');
        }
        if (($kasse = Krankenkassenname::imText($text)) !== null) {
            $gesundheit['health_insurance_company'] = $kasse;
            $status->pruefen('gesundheit.health_insurance_company', 'Kassenname im Text gefunden - bitte pruefen, ob es die Kasse dieser Person ist.');
        }
        $gesundheit = $this->validatedHealth($gesundheit);

        $bank = [];
        $ibans = Kennung::ibansImText($text);
        if (count($ibans) === 1) {
            $bank['iban'] = $ibans[0];
            $status->sicher('bank.iban');
            if (($inhaber = $this->namenswert('(?:Kontoinhaber(?:in)?|Account holder)')) !== null) {
                $bank['account_holder'] = $inhaber;
                $status->set('bank.account_holder', $beschriftet, $ausOcr ? $hinweis : null);
            }
        } elseif (count($ibans) > 1) {
            $status->widerspruch('bank.iban', 'Mehrere Bankverbindungen im Dokument - keine uebernommen.');
        }
        $bank = $this->validatedBank($bank);

        return ['person' => $person, 'gesundheit' => $gesundheit, 'bank' => $bank, 'feldstatus' => $status->toArray()];
    }

    /**
     * Wert hinter einer Beschriftung am ZEILENANFANG (mit ":" oder Abstand),
     * sonst die naechste Zeile, wenn die Beschriftung allein steht.
     */
    private function wert(string $label): ?string
    {
        $werte = [];
        foreach ($this->zeilen as $i => $z) {
            $wert = null;
            if (preg_match('/^\W{0,3}'.$label.'\s*(?::\s*|\s{2,}|\s(?=\S))(\S.*?)\s*$/iu', $z, $m)) {
                // Der Wert endet an der naechsten Spalte (Textebene).
                $wert = trim((string) preg_replace('/\s{3,}.*$/u', '', $m[1]));
            } elseif (preg_match('/^\W{0,3}'.$label.'\s*:?\s*$/iu', $z)) {
                $naechste = trim($this->zeilen[$i + 1] ?? '');
                $wert = $naechste !== '' ? trim((string) preg_replace('/\s{3,}.*$/u', '', $naechste)) : null;
            }
            if ($wert !== null && $wert !== '') {
                $werte[mb_strtolower($wert)] = $wert;
            }
        }

        // Dieselbe Beschriftung mit VERSCHIEDENEN Werten = mehrere Personen
        // (Kind, Mutter, Vater). Ohne Rolle ist keiner davon "der" Wert -
        // nichts uebernehmen, statt den ersten zu raten.
        return count($werte) === 1 ? (string) reset($werte) : null;
    }

    private function namenswert(string $label): ?string
    {
        $w = $this->wert($label);
        if ($w === null) {
            return null;
        }
        // Klammerzusatz und Rauschen am Ende ("Muster (geb. X)", "Max |").
        $w = trim((string) preg_replace('/\s*(?:\(.*|\|.*)$/u', '', $w));

        return preg_match('/^'.self::NAME_WERT.'$/u', $w) && ! preg_match('/\d/', $w) ? $w : null;
    }

    /** @return array<string,string> */
    private function anschrift(): array
    {
        foreach ($this->zeilen as $i => $z) {
            if (! preg_match('/^\W{0,3}(?:Anschrift|Wohnanschrift|Adresse|Wohnort|Wohnhaft|Address)\b\s*:?\s*(.*)$/iu', $z, $m)) {
                continue;
            }
            $kandidat = trim($m[1].' '.($this->zeilen[$i + 1] ?? '').' '.($this->zeilen[$i + 2] ?? ''));
            if (preg_match('/^(?<strasse>\p{Lu}[\p{L}.\- ]{2,60}?\s\d{1,4}\s?[a-zA-Z]?)\s*,?\s+(?<plz>\d{5})\s+(?<ort>\p{Lu}[\p{L}\- ]{1,50}?)(?:\s{2,}|$|\s+\p{Ll})/u', $kandidat, $a)) {
                [$strasse, $nr] = Anschrift::trenne(trim($a['strasse']), null);

                return array_filter([
                    'street' => $strasse,
                    'house_number' => $nr,
                    'zip' => $a['plz'],
                    'city' => trim($a['ort']),
                ]);
            }
        }

        return [];
    }
}
