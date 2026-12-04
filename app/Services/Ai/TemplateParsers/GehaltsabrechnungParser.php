<?php

namespace App\Services\Ai\TemplateParsers;

use App\Services\Ai\Concerns\LiestSpalten;
use App\Services\Ai\Concerns\ValidatesExtractedFields;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Ai\KrankenkasseType;
use App\Support\Adresszeile;
use App\Support\Kennung;
use App\Support\Krankenkassenname;

/**
 * Gratis-Parser fuer die Entgelt-/Gehaltsabrechnung (Lohnabrechnung). Diese
 * Abrechnungen tragen die verlaesslichsten Personendaten des Arbeitnehmers
 * (Name, Anschrift, Geburtsdatum) - ideal, um das Dokument dem richtigen
 * Kunden zuzuordnen - sowie weitere wertvolle Angaben: die Krankenkasse, das
 * Ueberweisungskonto (IBAN des Arbeitnehmers) und die Einkommenshoehe
 * (Brutto/Netto), die der Betrieb bisher von Hand nachtragen musste.
 *
 * Das Layout ist zweispaltig: links der Arbeitnehmer-Anschriftenblock,
 * rechts die Steuer-/SV-Merkmale (Geburtsdatum, Krankenkasse ...). Alle Werte
 * durchlaufen die harte Feldvalidierung; unsichere Felder bleiben leer statt
 * falsch. Die Einkommenshoehe steht (mangels eigenem Feld) in der
 * Zusammenfassung; der ARBEITGEBER geht in die Kundenakte
 * (employer_name/employer_address, dieselben Felder wie beim Arbeitsvertrag).
 *
 * GELESEN WIRD AN DER SPALTENPOSITION, nicht an "der ersten Zelle der Zeile":
 * im Empfaengerblock bleibt regelmaessig eine Zeile leer, und dort steht dann
 * die Merkmalsspalte - "Telefon" waere zur Strasse geworden (dieselbe Lehre
 * wie beim Gruenwelt-Briefkopf und bei der eAT-Rueckseite). Und es gibt KEINE
 * Anrede: der Block wird ueber die FORM seiner Zellen gefunden (eine Zelle
 * "PLZ Ort", darueber Strasse und Name).
 */
class GehaltsabrechnungParser implements DocumentTemplateParser
{
    use LiestSpalten;
    use ValidatesExtractedFields;

    /**
     * Ueberschriften, unter denen eine Entgeltabrechnung erscheint. Jedes
     * Abrechnungsprogramm nennt sie anders - "Verdienstabrechnung" (gemessen
     * 30.09.2026), "Bezuegemitteilung" im oeffentlichen Dienst. Ein Wort, das
     * hier fehlt, laesst den Parser stumm bleiben, und es gibt dafuer keine
     * Fehlermeldung: das Dokument landet als "Sonstiges" im Eingang.
     *
     * @var list<string>
     */
    private const TITEL = [
        'ENTGELTABRECHNUNG', 'GEHALTSABRECHNUNG', 'LOHNABRECHNUNG',
        'ENTGELTBESCHEINIGUNG', 'VERDIENSTABRECHNUNG', 'VERDIENSTBESCHEINIGUNG',
        'ENTGELTNACHWEIS', 'BEZUEGEMITTEILUNG', 'BEZÜGEMITTEILUNG',
        'LOHN- UND GEHALTSABRECHNUNG', 'VERGUETUNGSABRECHNUNG', 'VERGÜTUNGSABRECHNUNG',
        // DATEV-Lohn ("Abrechnung der Brutto/Netto-Bezuege", Betreiber-Upload
        // 04.12.2026) - vorher griff der Parser nur zufaellig ueber
        // "Verdienstbescheinigung" im Kleingedruckten.
        'BRUTTO/NETTO-BEZÜGE', 'BRUTTO/NETTO-BEZUEGE', 'BRUTTO-NETTO-ABRECHNUNG',
    ];

    /** @var list<string> */
    private array $lines = [];

    public function parse(string $text): ?array
    {
        $text = (string) preg_replace('/\x{00ad}\s*/u', '', $text);
        $upper = mb_strtoupper($text);
        $erkannt = false;
        foreach (self::TITEL as $titel) {
            if (str_contains($upper, $titel)) {
                $erkannt = true;
                break;
            }
        }
        if (! $erkannt) {
            return null;
        }

        $this->lines = preg_split('/\R/', $text) ?: [];

        $person = $this->parsePerson();
        if (($person['first_name'] ?? null) === null && ($person['last_name'] ?? null) === null) {
            return null; // ohne Namen der normalen Analyse/KI ueberlassen
        }

        // Krankenkasse: zuerst ein bekannter KASSENNAME im Text ("EK DAK
        // Gesundheit", "Einzugsstelle 061 AOK Rheinland/Hamburg"). Der Wert
        // hinter der Beschriftung "Krankenkasse" ist in Tabellen-Layouts
        // oft die naechste KOPFZELLE ("KK % 8 PGRS", gemessen 04.12.2026) -
        // er zaehlt nur, wenn er sich als Kasse einordnen laesst.
        $health = [];
        $kk = Krankenkassenname::imText($this->text());
        if ($kk === null) {
            $kk = $this->labelValue('Krankenkasse');
            if ($kk !== null && (preg_match('/beitrag|%/i', $kk) || KrankenkasseType::resolve($kk) === null)) {
                $kk = null;
            }
        }
        if ($kk !== null) {
            $health['health_insurance_company'] = $kk;
            $health['health_insurance_type'] = 'gesetzlich';
        }
        $health = $this->validatedHealth($health);

        // Ueberweisungskonto = IBAN des Arbeitnehmers. Nur mit gueltiger
        // Pruefziffer. Zwischen "IBAN" und dem Wert steht je nach Programm
        // ") : ", ":" oder eine Kostenstelle ("IBAN\n0000000 DE89 ...");
        // manche Programme schreiben "Konto". Ohne eindeutige Beschriftung
        // gilt die IBAN nur, wenn sie die EINZIGE gueltige im Text ist.
        $bank = [];
        $iban = null;
        if (preg_match('/(?:IBAN|Konto)[^A-Z]{0,30}?(DE\s?\d{2}(?:\s?\d){18})\b/u', $this->text(), $m)
            && Kennung::iban($m[1])) {
            $iban = (string) preg_replace('/\s+/', '', $m[1]);
        } else {
            $alle = Kennung::ibansImText($this->text());
            $iban = count($alle) === 1 ? $alle[0] : null;
        }
        if ($iban !== null) {
            $bank['iban'] = $iban;
            $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
            if ($name !== '') {
                $bank['account_holder'] = $name;
            }
        }
        $bank = $this->validatedBank($bank);

        $employer = $person['employer_name'] ?? null;
        if ($employer === null) {
            $absender = $this->absenderzeile() ?? $this->employerByLegalForm();
            if ($absender !== null) {
                $employer = $absender['name'];
                $person['employer_name'] = $absender['name'];
                if ($absender['anschrift'] !== '') {
                    $person['employer_address'] = $absender['anschrift'];
                }
                $person = $this->validatedPerson($person);
            }
        }
        $brutto = $this->amountAfter('Gesamtbrutto') ?? $this->betragUnter('Gesamt-Brutto');
        $netto = $this->firstAmount(['Gesamtnetto', 'Gesetzliches Netto', 'Netto-Verdienst', 'Auszahlungsbetrag'])
            ?? $this->betragUnter('Netto-Verdienst');
        $month = $this->periodLabel();

        // Phase 3d: die drei Nummern STRENG getrennt (Spec Abschnitt 7) -
        // SV-Nummer (= Rentenversicherungsnummer) in gesundheit.pension_number,
        // Steuer-ID in person.tax_id, die KV-Nummer nennt eine Abrechnung nicht.
        $sv = $this->svNummer($person['birth_date'] ?? null);
        if ($sv !== null) {
            $health['pension_number'] = $sv;
            $health = $this->validatedHealth($health);
        }
        $steuerId = Kennung::steuerIdImText($this->text());
        if ($steuerId !== null) {
            $person['tax_id'] = $steuerId;
            $person = $this->validatedPerson($person);
        }
        $beschaeftigung = $this->validatedBeschaeftigung(
            $this->beschaeftigung($person, $brutto, $month)
        );

        $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
        return [
            'type' => 'gehaltsabrechnung',
            'confidence' => 72,
            'summary' => 'Entgeltabrechnung'
                .($month !== null ? ' '.$month : '')
                .($name !== '' ? ' - '.$name : '')
                .($employer !== null ? ' - Arbeitgeber '.$employer : '')
                .($brutto !== null ? ' - Brutto '.number_format($brutto, 2, ',', '.').' EUR' : '')
                .($netto !== null ? ' / Netto '.number_format($netto, 2, ',', '.').' EUR' : '')
                .(isset($health['health_insurance_company']) ? ' - Krankenkasse '.$health['health_insurance_company'] : '')
                .(isset($beschaeftigung['eintritt']) ? ' - Eintritt '.date('d.m.Y', (int) strtotime($beschaeftigung['eintritt'])) : '')
                .(isset($beschaeftigung['monatsstunden']) ? ' - '.number_format($beschaeftigung['monatsstunden'], 2, ',', '.').' Std.' : '')
                .' - Felder gratis aus der Abrechnung gelesen (ohne KI).',
            'title' => 'Entgeltabrechnung'.($name !== '' ? ' '.$name : ''),
            'data' => [
                'person' => $person,
                'versicherung' => [],
                'kfz' => [],
                'gesundheit' => $health,
                'bank' => $bank,
                'personen' => [],
                'energie' => [],
                'beschaeftigung' => $beschaeftigung,
            ],
        ];
    }

    /**
     * Beschaeftigungsdaten (Phase 3d): Personalnummer, Steuerklasse, Eintritt,
     * Austritt, Stunden, Abrechnungsmonat, Brutto und der Arbeitgeber als
     * eigener Block. Zwei Bauformen: beschriftet ("Steuerklasse: 1",
     * "Eintrittsdatum 01.04.2024") und die DATEV-Tabelle, in der der Wert
     * UNTER seiner Kopfzelle steht (Eintritt/Steuer-ID/Std.) oder als
     * Wertzeile unter der Kopfzeile "Personal-Nr. Geburtsdatum StKl".
     *
     * @param  array<string, mixed>  $person
     * @return array<string, mixed>
     */
    private function beschaeftigung(array $person, ?float $brutto, ?string $monat): array
    {
        $b = [];

        // DATEV-Wertzeile: "00101 140397 3". Die Werte stehen NICHT unter
        // ihren Kopfzellen (gemessen: StKl-Kopf Spalte 31, Wert Spalte 13) -
        // gelesen wird deshalb der Reihe nach, und nur, wenn das zweite Feld
        // das Geburtsdatum der Abrechnung ist (sonst waere die Zeile etwas
        // anderes). Die Spalten dahinter (Ki.Frbtr., Konfession) lassen sich
        // so nicht sicher zuordnen und bleiben leer.
        $zeile = $this->datevWertzeile();
        $geb = $person['birth_date'] ?? null;
        if ($zeile !== null && is_string($geb) && date('dmy', (int) strtotime($geb)) === $zeile[1]) {
            $b['personalnummer'] = $zeile[0];
            $b['steuerklasse'] = $zeile[2];
        }

        // Beschriftete Bauform.
        if (! isset($b['personalnummer'])
            && preg_match('/\bPers(?:onal)?\.?[\s\-]*(?:Nr\.?|Nummer)\s*[:.]?\s*(\d{1,10})\b/iu', $this->text(), $m)) {
            $b['personalnummer'] = $m[1];
        }
        if (! isset($b['steuerklasse'])
            && preg_match('/\b(?:Steuerklasse|StKl\.?)\s*[:.]?\s+([1-6])(?![\d,.])/iu', $this->text(), $m)) {
            $b['steuerklasse'] = $m[1];
        }

        $b['eintritt'] = $this->datumNach('Eintritt(?:sdatum)?|Beschäftigt seit|Betriebszugehörigkeit seit')
            ?? $this->datumUnter('Eintritt');
        $b['austritt'] = $this->datumNach('Austritt(?:sdatum)?') ?? $this->datumUnter('Austritt');

        // Stunden im Monat: DATEV "Bez. Std." / "Zeitlohn Std." (17700 =
        // 177,00), sonst die Menge der Lohnart "Std 177,00".
        $std = $this->wertUnter('Bez. Std.', '\d{1,5}(?:,\d{2})?') ?? $this->wertUnter('Zeitlohn Std.', '\d{1,5}(?:,\d{2})?');
        if ($std !== null) {
            $b['monatsstunden'] = str_contains($std, ',') ? (float) str_replace(',', '.', $std) : ((int) $std) / 100;
        } elseif (preg_match('/^\s*\d{2,4}\s+\p{L}[^\n]*?\s+Std\s+(\d{1,3},\d{2})\b/mu', $this->text(), $m)) {
            $b['monatsstunden'] = (float) str_replace(',', '.', $m[1]);
        }
        if (preg_match('/\b(?:Wochenstunden|Wöchentl(?:\.|iche)\s+Arbeitszeit|Std\.?\s*\/\s*Woche)\s*[:.]?\s+(\d{1,2}(?:,\d{1,2})?)\b/iu', $this->text(), $m)) {
            $b['wochenstunden'] = (float) str_replace(',', '.', $m[1]);
        }

        if ($monat !== null && preg_match('/^(\S+) (\d{4})$/u', $monat, $m)) {
            $nr = ['januar' => 1, 'februar' => 2, 'märz' => 3, 'maerz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6,
                'juli' => 7, 'august' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12][mb_strtolower($m[1])] ?? null;
            if ($nr !== null) {
                $b['monat'] = sprintf('%s-%02d', $m[2], $nr);
            }
        }
        $b['brutto'] = $brutto;

        $name = $person['employer_name'] ?? null;
        if (is_string($name) && $name !== '') {
            $b['arbeitgeber'] = ['name' => $name] + $this->anschriftTeile((string) ($person['employer_address'] ?? ''));
        }

        return $b;
    }

    /**
     * "Beispielstrasse 10 - 12, 40210 Duesseldorf" -> Strasse/Nr./PLZ/Ort.
     * Laesst sich die Zeile nicht sicher zerlegen, bleiben die Teile leer.
     *
     * @return array<string, string>
     */
    private function anschriftTeile(string $anschrift): array
    {
        if (! preg_match('/^(?<s>.+?),\s*(?<plz>\d{5})\s+(?<ort>\p{L}[\p{L} .\-\/]*)$/u', trim($anschrift), $m)) {
            return [];
        }
        $teile = ['plz' => $m['plz'], 'ort' => trim($m['ort'])];
        if (preg_match('/^(?<str>\p{L}[\p{L} .\-]*?)\s+(?<nr>\d{1,4}\s?[a-zA-Z]?(?:\s*[\-\/]\s*\d{1,4}\s?[a-zA-Z]?)?)$/u', trim($m['s']), $s)) {
            $teile['strasse'] = trim($s['str']);
            $teile['hausnummer'] = (string) preg_replace('/\s*([\-\/])\s*/', '$1', trim($s['nr']));
        }

        return $teile;
    }

    /**
     * SV-Nummer (Rentenversicherungsnummer): genau EINE gueltige im Text.
     * Ist das Geburtsdatum bekannt, muss die Nummer es tragen (Stelle 3-8,
     * TTMMJJ) - eine verlesene Ziffer faellt so auf, statt in die Akte zu
     * wandern (dieselbe Regel wie bei der Mitgliedsbescheinigung).
     */
    private function svNummer(mixed $geburtsdatum): ?string
    {
        $rvnr = Kennung::rentenversicherungsnummernImText($this->text());
        if (count($rvnr) !== 1) {
            return null;
        }
        // Vergleichsdatum: das gelesene Geburtsdatum, sonst die
        // Geburtsdatum-Spalte der DATEV-Wertzeile (TTMMJJ).
        $soll = is_string($geburtsdatum) && $geburtsdatum !== ''
            ? date('dmy', (int) strtotime($geburtsdatum))
            : ($this->datevWertzeile()[1] ?? null);
        if ($soll !== null && Kennung::geburtsdatumAusRvnr($rvnr[0]) !== $soll) {
            return null;
        }

        return $rvnr[0];
    }

    /**
     * DATEV-Wertzeile unter "Personal-Nr. Geburtsdatum StKl":
     * [Personalnummer, TTMMJJ, Steuerklasse] - oder null.
     *
     * @return array{0:string,1:string,2:string}|null
     */
    private function datevWertzeile(): ?array
    {
        foreach ($this->lines as $i => $line) {
            if (preg_match('/^\s*Personal-?Nr\.?\s+Geburtsdatum\s+StKl/iu', $line)) {
                return preg_match('/^\s*(\d{3,10})\s+(\d{6})\s+([1-6])(?!\S)/', $this->lines[$i + 1] ?? '', $m)
                    ? [$m[1], $m[2], $m[3]] : null;
            }
        }

        return null;
    }

    /** Datum hinter einer Beschriftung ("Eintritt: 01.04.2024"). */
    private function datumNach(string $labels): ?string
    {
        if (preg_match('/(?<![\p{L}\-])(?:'.$labels.')\s*[:.]?\s+(\d{1,2})\.(\d{1,2})\.(\d{4})\b/iu', $this->text(), $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }

    /**
     * Datum UNTER einer Kopfzelle (DATEV: "Eintritt" / darunter "050826").
     * Sechs Ziffern sind TTMMJJ; das Jahrhundert ergibt sich, weil ein
     * Eintritt nicht mehr als ein Jahr in der Zukunft liegt.
     */
    private function datumUnter(string $kopf): ?string
    {
        $wert = $this->wertUnter($kopf, '\d{6}|\d{2}\.\d{2}\.\d{2,4}');
        if ($wert === null) {
            return null;
        }
        $ziffern = (string) preg_replace('/\D/', '', $wert);
        if (strlen($ziffern) === 8) {
            return sprintf('%s-%s-%s', substr($ziffern, 4, 4), substr($ziffern, 2, 2), substr($ziffern, 0, 2));
        }
        $jj = (int) substr($ziffern, 4, 2);
        $jahr = 2000 + $jj > (int) date('Y') + 1 ? 1900 + $jj : 2000 + $jj;
        $datum = sprintf('%04d-%s-%s', $jahr, substr($ziffern, 2, 2), substr($ziffern, 0, 2));

        return checkdate((int) substr($ziffern, 2, 2), (int) substr($ziffern, 0, 2), $jahr) ? $datum : null;
    }

    /**
     * Wert, der in einer der zwei Folgezeilen UNTER der Kopfzelle beginnt
     * (Spaltenposition in Zeichen, nicht in Bytes, +-3 Zeichen Toleranz).
     * Die Kopfzelle muss als eigenes Wort stehen ("Eintritt", nicht
     * "Eintrittsdatum").
     */
    private function wertUnter(string $kopf, string $muster): ?string
    {
        foreach ($this->lines as $i => $line) {
            if (! preg_match('/(?<![\p{L}.\-])'.preg_quote($kopf, '/').'(?![\p{L}])/u', $line, $k, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $spalte = mb_strlen(substr($line, 0, $k[0][1]));
            for ($j = $i + 1; $j <= $i + 2 && isset($this->lines[$j]); $j++) {
                if (preg_match_all('/(?<!\S)('.$muster.')(?!\S)/u', $this->lines[$j], $w, PREG_OFFSET_CAPTURE)) {
                    foreach ($w[1] as [$text, $byte]) {
                        $pos = mb_strlen(substr($this->lines[$j], 0, $byte));
                        if (abs($pos - $spalte) <= 3) {
                            return $text;
                        }
                    }
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Betrag UNTER einer Beschriftung ("Gesamt-Brutto" / darunter
     * "2.832,00"), rechtsbuendig: er muss den Bereich der Beschriftung
     * ueberlappen.
     */
    private function betragUnter(string $label): ?float
    {
        foreach ($this->lines as $i => $line) {
            if (! preg_match('/'.preg_quote($label, '/').'/u', $line, $k, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $von = mb_strlen(substr($line, 0, $k[0][1]));
            $bis = $von + mb_strlen($label);
            for ($j = $i + 1; $j <= $i + 2 && isset($this->lines[$j]); $j++) {
                if (preg_match_all('/(?<!\S)(\d{1,3}(?:\.\d{3})*,\d{2})(?!\S)/u', $this->lines[$j], $w, PREG_OFFSET_CAPTURE)) {
                    foreach ($w[1] as [$text, $byte]) {
                        $start = mb_strlen(substr($this->lines[$j], 0, $byte));
                        $ende = $start + mb_strlen($text);
                        if ($ende >= $von && $start <= $bis + 2) {
                            return (float) str_replace(['.', ','], ['', '.'], $text);
                        }
                    }
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Arbeitnehmer-Anschrift UND Arbeitgeber aus dem Briefkopf.
     *
     * @return array<string,mixed>
     */
    private function parsePerson(): array
    {
        $raw = [];

        // Spalten von links nach rechts: der Empfaengerblock steht links.
        // Rechts steht auf der Abrechnung derselbe Aufbau fuer den
        // Arbeitgeber - wer "die erste passende Spalte" nimmt, macht sonst
        // den Arbeitgeber zum Kunden.
        foreach ($this->spalten() as $zellen) {
            $block = $this->empfaengerBlock($zellen);
            if ($block === null) {
                continue;
            }
            $raw = $block['person'];
            $arbeitgeber = $this->arbeitgeber($zellen, $block['index']);
            if ($arbeitgeber !== null) {
                $raw['employer_name'] = $arbeitgeber['name'];
                if ($arbeitgeber['anschrift'] !== '') {
                    $raw['employer_address'] = $arbeitgeber['anschrift'];
                }
            }
            break;
        }

        // Geburtsdatum aus der rechten Merkmalsspalte. Es traegt sich SELBST
        // (TT.MM.JJJJ) und haengt deshalb nicht am Spaltenabstand hinter der
        // Beschriftung - "Geburtsdatum: 12.03.1990" hat nur EIN Leerzeichen.
        if (preg_match('/Geburtsdatum\s*:?\s+(\d{2})\.(\d{2})\.(\d{4})/u', $this->text(), $m)) {
            $raw['birth_date'] = $m[3].'-'.$m[2].'-'.$m[1];
        } else {
            $raw['birth_date'] = $this->geburtsdatumMitRvnr();
        }

        return $this->validatedPerson(array_filter($raw, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * Der Empfaengerblock einer Spalte: eine Zelle "PLZ Ort", darueber
     * Strasse und Name. Eine Anrede ("Herrn"/"Frau") DARF davor stehen, muss
     * aber nicht - die gemessene Abrechnung hat keine.
     *
     * @param  list<array{zeile:int,spalte:int,text:string}>  $zellen
     * @return array{index:int,person:array<string,mixed>}|null
     */
    private function empfaengerBlock(array $zellen): ?array
    {
        foreach ($zellen as $k => $zelle) {
            if ($k < 2 || ! preg_match('/^(\d{5}) (\p{Lu}[\p{L}.\-]*(?:[ \-]\p{L}[\p{L}.\-]*)*)$/u', $zelle['text'], $o)) {
                continue;
            }
            $strasse = $zellen[$k - 1];
            $name = $zellen[$k - 2];

            // Der Block steht beieinander - sonst waeren es drei Zellen, die
            // zufaellig in derselben Spalte stehen.
            if ($zelle['zeile'] - $name['zeile'] > 6) {
                continue;
            }
            if (! preg_match('/^(?<s>\p{Lu}[\p{L}0-9 .\-]*?)[ ,]+(?<n>\d{1,4} ?[a-zA-Z]?)$/u', $strasse['text'], $st)) {
                continue;
            }
            if (! preg_match('/^\p{Lu}[\p{L}\-\x{2019}\']+(?: \p{Lu}?[\p{L}\-\x{2019}\']+)+$/u', $name['text'])) {
                continue;
            }

            $teile = preg_split('/\s+/', $name['text']) ?: [];
            $person = [
                'last_name' => array_pop($teile),
                'first_name' => implode(' ', $teile) ?: null,
                'street' => trim($st['s']),
                'house_number' => trim((string) preg_replace('/\s+/', ' ', $st['n'])),
                'zip' => $o[1],
                'city' => trim($o[2]),
            ];

            // Anrede eine Zelle darueber - wenn sie da ist.
            $anrede = $zellen[$k - 3]['text'] ?? '';
            if (preg_match('/^(Herrn|Herr|Frau)$/u', $anrede)) {
                $person['gender'] = mb_strtolower($anrede) === 'frau' ? 'female' : 'male';
            }

            return ['index' => $k - 2, 'person' => $person];
        }

        return null;
    }

    /**
     * Der Arbeitgeber steht im Briefkopf UEBER dem Empfaengerblock - als
     * einzeilige ABSENDERZEILE ("SHV KV OS Mitte Nord Holstenkamp 7b 24105
     * Kiel") oder als Block (Name, darunter die Anschrift).
     *
     * Welcher Fall gilt, entscheidet das UMFELD, nicht die Zeichenkette:
     * steht ueber der Anschrift-Zelle ein Name, ist die Zelle nur die
     * Anschrift. Steht dort nichts, traegt sie den Namen selbst.
     *
     * @param  list<array{zeile:int,spalte:int,text:string}>  $zellen
     * @return array{name:string,anschrift:string}|null
     */
    private function arbeitgeber(array $zellen, int $nameIndex): ?array
    {
        for ($k = $nameIndex - 1; $k >= 0 && $k >= $nameIndex - 5; $k--) {
            $text = $zellen[$k]['text'];
            if (preg_match('/^(Herrn|Herr|Frau)$/u', $text)) {
                continue;   // Anrede des Empfaengers
            }
            if (! preg_match('/\b\d{5}\b/', $text)) {
                continue;
            }

            $oben = $zellen[$k - 1] ?? null;
            if ($oben !== null && $zellen[$k]['zeile'] - $oben['zeile'] <= 2 && self::istName($oben['text'])) {
                $adresse = Adresszeile::anschrift($text);
                if ($adresse !== null) {
                    return ['name' => $oben['text'], 'anschrift' => $adresse['anschrift']];
                }
            }

            $mit = Adresszeile::mitName($text);
            if ($mit !== null) {
                return ['name' => $mit['name'], 'anschrift' => $mit['anschrift']];
            }

            // Anschrift ohne Namen und ohne Namen darueber: nichts behaupten.
            return null;
        }

        return null;
    }

    /** Sieht die Zelle nach einem Firmen-/Personennamen aus (und nicht nach einer Anschrift)? */
    private static function istName(string $text): bool
    {
        return (bool) preg_match('/^\p{Lu}[\p{L}0-9 .,&\-\/]{1,79}$/u', $text)
            && ! preg_match('/\b\d{5}\b/', $text)
            && ! preg_match('/\d{1,4} ?[a-zA-Z]?$/u', $text);
    }

    /**
     * Geburtsdatum in Tabellen-Layouts: die Beschriftung "Geburtsdatum"
     * steht in der Kopfzeile, der Wert darunter - und KURZ ("29.01.98",
     * DATEV gar "010193"). Ein zweistelliges Jahr wird NIE selbst ergaenzt:
     * es zaehlt nur, wenn die Rentenversicherungsnummer derselben
     * Abrechnung (Pruefziffer gueltig) GENAU dieses Datum traegt. Dann
     * stehen zwei unabhaengige Angaben dafuer; das Jahrhundert folgt aus dem
     * Alter (wer eine Abrechnung bekommt, ist mindestens 14).
     */
    private function geburtsdatumMitRvnr(): ?string
    {
        $rvnr = Kennung::rentenversicherungsnummernImText($this->text());
        if (count($rvnr) !== 1) {
            return null;
        }
        $ttmmjj = (string) Kennung::geburtsdatumAusRvnr($rvnr[0]);

        // Der Wert muss AUSSERHALB der RVNR noch einmal stehen.
        $ohneRvnr = str_replace($rvnr[0], ' ', strtoupper($this->text()));
        $muster = '/(?<![\d.,])'.substr($ttmmjj, 0, 2).'\.?'.substr($ttmmjj, 2, 2).'\.?(?:19|20)?'.substr($ttmmjj, 4, 2).'(?![\d,])/';
        if (! preg_match($muster, $ohneRvnr)) {
            return null;
        }
        $jj = (int) substr($ttmmjj, 4, 2);
        $jahr = 2000 + $jj > (int) date('Y') - 14 ? 1900 + $jj : 2000 + $jj;

        return sprintf('%04d-%s-%s', $jahr, substr($ttmmjj, 2, 2), substr($ttmmjj, 0, 2));
    }

    /**
     * Absenderzeile im Sichtfenster, durch Sternchen/Punkte getrennt:
     * "Muster Protect GmbH & Co. KG*Musterstrasse 82 - 84*40215 Duesseldorf"
     * (DATEV). Drei Teile, der letzte ist "PLZ Ort" - sonst nichts behaupten.
     *
     * @return array{name:string,anschrift:string}|null
     */
    private function absenderzeile(): ?array
    {
        foreach (array_slice($this->lines, 0, 30) as $line) {
            foreach ($this->columns($line) as $zelle) {
                $teile = array_map('trim', preg_split('/\s*[*·•|]\s*/u', $zelle) ?: []);
                if (count($teile) !== 3 || ! preg_match('/^\d{5} \p{Lu}/u', $teile[2])
                    || ! preg_match('/\d/', $teile[1]) || ! preg_match('/\p{L}{3}/u', $teile[0])) {
                    continue;
                }

                return ['name' => $teile[0], 'anschrift' => $teile[1].', '.$teile[2]];
            }
        }

        return null;
    }

    /**
     * Rueckfallebene fuer Layouts ohne Absenderzeile: erste Kopfzeile mit
     * Rechtsform. Viele Traeger fuehren KEINE Rechtsform im Namen - deshalb
     * ist das die Rueckfallebene und nicht mehr der Hauptweg. Die Anschrift
     * wird hier nicht gelesen (sie klebt im Foto gern an der Hausnummer).
     *
     * @return array{name:string,anschrift:string}|null
     */
    private function employerByLegalForm(): ?array
    {
        foreach (array_slice($this->lines, 0, 20) as $line) {
            $col = $this->columns($line)[0] ?? '';
            if (preg_match('/^[A-ZÄÖÜ][\p{L}0-9 .,&\-]{2,60}\s(GmbH|AG|KG|GbR|mbH|e\.K\.|OHG|SE|UG)\b/u', trim($col), $m)) {
                return ['name' => trim($m[0]), 'anschrift' => ''];
            }
        }

        return null;
    }

    /**
     * Zellen nach Spalten gruppiert - die Regel steht in LiestSpalten,
     * weil sie inzwischen fuer mehrere Briefarten gilt.
     *
     * @return list<list<array{zeile:int,spalte:int,text:string}>>
     */
    private function spalten(): array
    {
        return $this->spaltenAus($this->lines);
    }

    /** Betrag nach einem Label ("Gesamtbrutto ... 2.512,00") - der erste Wert. */
    private function amountAfter(string $label): ?float
    {
        if (preg_match('/'.preg_quote($label, '/').'\s+([\d.]+,\d{2})/u', $this->text(), $m)) {
            return (float) str_replace(['.', ','], ['', '.'], $m[1]);
        }
        return null;
    }

    /**
     * Der erste Betrag, den eine dieser Beschriftungen liefert. Die Programme
     * nennen das Netto verschieden ("Gesamtnetto", "Gesetzliches Netto").
     *
     * @param  list<string>  $labels
     */
    private function firstAmount(array $labels): ?float
    {
        foreach ($labels as $label) {
            $betrag = $this->amountAfter($label);
            if ($betrag !== null) {
                return $betrag;
            }
        }

        return null;
    }

    /** Abrechnungszeitraum ("Mai 2026") aus der Kopfzeile. */
    private function periodLabel(): ?string
    {
        if (preg_match('/\b(Januar|Februar|März|Maerz|April|Mai|Juni|Juli|August|September|Oktober|November|Dezember)\s+(\d{4})\b/u', $this->text(), $m)) {
            return $m[1].' '.$m[2];
        }
        return null;
    }

    /** Wert nach "Label" bis zur naechsten Spalte/Zeilenende (rechte Merkmalsspalte). */
    private function labelValue(string $label): ?string
    {
        $pattern = '/(?<![\p{L}\-])'.preg_quote($label, '/').'\s{2,}(\S.*?)(?:\s{2,}|$)/mu';
        return preg_match($pattern, $this->text(), $m) ? trim($m[1]) : null;
    }

    /** @return list<string> */
    private function columns(string $line): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\s{2,}/', trim($line)) ?: []),
            fn ($c) => $c !== ''
        ));
    }

    private function text(): string
    {
        return implode("\n", $this->lines);
    }
}
