<?php

namespace App\Services\Ai\TemplateParsers;

use App\Models\ContractVehicleDetail;
use App\Services\Ai\Concerns\ValidatesExtractedFields;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Support\FinNormierung;

/**
 * Gratis-Parser fuer das FOTO eines Fahrzeugscheins (Zulassungsbescheinigung
 * Teil I).
 *
 * BETREIBER-VORGABE 08.12.2026 (KI-149) - ersetzt den Stand von KI-130:
 * gelesen werden AUSSCHLIESSLICH die Fahrzeugdaten
 *   FIN, Erstzulassung, HSN, TSN, Kraftstoff, Getriebe (falls vorhanden),
 *   Farbe, Hersteller, Modell (self::FELDER).
 * NICHT gelesen und NICHT gespeichert werden Kennzeichen, Datum der Zulassung
 * auf den aktuellen Halter (Feld I) und Name/Anschrift des Halters. Der
 * Kunde wird ueber die FIN gesucht; zugeordnet wird erst nach Bestaetigung
 * im Dokumenten-Eingang (`FahrzeugscheinController`). Fuer Ergebnisse aus
 * der KI gilt dieselbe Grenze: `nurFahrzeugdaten()` laeuft in
 * `AnalyzeDocumentJob` fuer JEDE Quelle.
 *
 * Mit Chromium + Tesseract an einer Nachbildung gemessen (PNG und
 * JPEG-komprimiert): die OCR liest die Werte gut, aber die drei Spalten des
 * Scheins kommen in WECHSELNDER Reihenfolge an, die Feldkennungen ("E",
 * "2.1", "C.1.2") fast nie sauber, und einmal fehlte die FIN ganz. Gelesen
 * wird deshalb nach der FORM der Werte, nicht nach Spalten oder Kennungen:
 * - FIN: das EINZIGE 17-stellige Zeichen-Wort mit Buchstaben UND Ziffern;
 *   O/I werden als 0/1 gelesen (ISO 3779, mit Hinweis), Q ergibt keine FIN.
 *   Zwei verschiedene -> keine FIN (nie raten).
 * - Erstzulassung + HSN/TSN: das Datum, auf das in DERSELBEN Zeile die
 *   4-stellige Herstellernummer folgt (Feld B, 2.1, 2.2).
 * - Hersteller: Feld 2 "FIAT (I)" (Kurzname + Laenderkennung), sonst genau
 *   EINE bekannte Marke; Modell = Handelsbezeichnung dahinter (Feld D.3).
 * - Farbe (Feld R): hinter "Farbe", sonst genau EIN Farbwort in Versalien.
 * - Getriebe: nur, wenn "Automatik"/"Schaltgetriebe" im Schein steht.
 */
class FahrzeugscheinParser implements DocumentTemplateParser
{
    use ValidatesExtractedFields;

    /**
     * Die EINZIGEN Felder, die aus einem Fahrzeugschein uebernommen werden.
     *
     * @var list<string>
     */
    public const FELDER = ['vin', 'first_registration', 'hsn', 'tsn', 'fuel_type', 'transmission', 'color', 'manufacturer', 'model'];

    /** Anzeigenamen in der Reihenfolge der Vorgabe. */
    public const BESCHRIFTUNGEN = [
        'vin' => 'FIN', 'first_registration' => 'Erstzulassung', 'hsn' => 'HSN', 'tsn' => 'TSN',
        'fuel_type' => 'Kraftstoff', 'transmission' => 'Getriebe', 'color' => 'Farbe',
        'manufacturer' => 'Hersteller', 'model' => 'Modell',
    ];

    /** Farbworte von Feld R (Versalien, wie gedruckt). */
    private const FARBEN = ['WEISS', 'WEIß', 'SCHWARZ', 'GRAU', 'SILBER', 'ROT', 'BLAU', 'GRUEN', 'GRÜN', 'GELB',
        'BRAUN', 'ORANGE', 'BEIGE', 'VIOLETT', 'LILA', 'GOLD', 'BRONZE', 'ANTHRAZIT'];

    /** Marken fuer Feld D.1, wenn Feld 2 ("FIAT (I)") nicht lesbar ist. */
    private const MARKEN = ['VOLKSWAGEN', 'MERCEDES-BENZ', 'AUDI', 'OPEL', 'FORD', 'SKODA', 'SEAT', 'CUPRA',
        'RENAULT', 'PEUGEOT', 'CITROEN', 'FIAT', 'TOYOTA', 'HYUNDAI', 'KIA', 'NISSAN', 'MAZDA', 'DACIA',
        'VOLVO', 'PORSCHE', 'MINI', 'SMART', 'TESLA', 'HONDA', 'SUZUKI', 'MITSUBISHI', 'JEEP', 'BMW'];

    /** @var list<string> */
    private array $lines = [];

    public function parse(string $text): ?array
    {
        $upper = mb_strtoupper($text);
        // "Teil I" kommt am Handyfoto als "Teil |" oder "Teil!" an (KI-132).
        $teil1 = (bool) preg_match('/ZULASSUNGSBESCHEINIGUNG\s+TEIL\s*[I1|!](?![I1|!])/u', $upper)
            || str_contains($upper, 'FAHRZEUGSCHEIN');
        if (preg_match('/ZULASSUNGSBESCHEINIGUNG\s+TEIL\s*(II|2)\b|FAHRZEUGBRIEF/u', $upper)) {
            return null;
        }
        // Erwaehnt ein Antrag/eine Police den Fahrzeugschein nur, fehlt das
        // Formularvokabular.
        $vokabular = (bool) preg_match('/KENNZEICHEN|C\.?1\.?1|VORNAME|ANSCHRIFT/u', $upper);
        // Am echten Handyfoto (KI-132) sind die kleinen Beschriftungen nicht
        // lesbar, die Ueberschrift oft zerrissen. Dann genuegt der Anfang
        // der Ueberschrift + eine FIN-artige Kennung + der Aufdruck des
        // Formulars - aber nie in einem Text, der von Versicherung, Beitrag
        // oder Antrag spricht.
        $foto = ! $vokabular
            && str_contains($upper, 'ZULASSUNGSBES')
            // FIN-artig: 17 Zeichen mit Ziffer; O/I/Q zaehlen mit (OCR, KI-149).
            && preg_match('/(?<![A-Z0-9])(?=[A-Z0-9]{0,16}\d)[A-Z0-9]{17}(?![A-Z0-9])/u', $upper)
            && preg_match('/DEUTSCHLAND|BUNDESREPUBLIK|GEMEINSCHAFT|PERSONENKRAFTWAGEN/u', $upper)
            && ! preg_match('/VERSICHERUNG|BEITRAG|ANTRAG/u', $upper);
        if (! ($teil1 && $vokabular) && ! $foto) {
            return null;
        }

        $zeilen = array_map(fn ($l) => trim((string) $l), preg_split('/\R/u', $text) ?: []);
        $this->lines = array_values(array_filter($zeilen, fn ($l) => $l !== ''));

        $vehicle = $this->parseVehicle($text);
        if (! isset($vehicle['vin']) && ! isset($vehicle['hsn']) && ! isset($vehicle['manufacturer'])) {
            return null; // ohne Fahrzeugdaten ist das Ergebnis wertlos
        }

        return self::nurFahrzeugdaten([
            'type' => 'fahrzeugschein',
            'confidence' => isset($vehicle['vin']) ? 70 : 55,
            'data' => ['kfz' => $vehicle],
        ], 'Felder gratis per OCR gelesen (ohne KI), bitte pruefen.');
    }

    /**
     * Grenze fuer JEDE Quelle (Parser, KI, Heuristik): aus einem
     * Fahrzeugschein bleiben nur die Fahrzeugfelder von self::FELDER.
     * Kennzeichen, Zulassung auf den Halter und Halterdaten werden
     * verworfen; Zusammenfassung und Titel werden NEU gebildet (eine
     * KI-Zusammenfassung koennte Name oder Kennzeichen nennen).
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public static function nurFahrzeugdaten(array $result, string $hinweis = 'Bitte pruefen.'): array
    {
        $kfz = is_array($result['data']['kfz'] ?? null) ? $result['data']['kfz'] : [];
        $finHinweis = is_string($kfz['vin_hinweis'] ?? null) ? $kfz['vin_hinweis'] : null;
        $kfz = array_intersect_key($kfz, array_flip(self::FELDER));
        // HSN = 4 Ziffern (Feld 2.1), TSN = die ersten 3 Zeichen von 2.2.
        if (isset($kfz['hsn']) && ! preg_match('/^\d{4}$/', (string) $kfz['hsn'])) {
            unset($kfz['hsn']);
        }
        if (isset($kfz['tsn'])) {
            $tsn = strtoupper(substr((string) $kfz['tsn'], 0, 3));
            if (preg_match('/^[A-Z0-9]{3}$/', $tsn)) {
                $kfz['tsn'] = $tsn;
            } else {
                unset($kfz['tsn']);
            }
        }

        $teile = [];
        foreach (self::BESCHRIFTUNGEN as $feld => $label) {
            if (! isset($kfz[$feld]) || $kfz[$feld] === '') {
                continue;
            }
            $wert = (string) $kfz[$feld];
            if ($feld === 'fuel_type') {
                $wert = ContractVehicleDetail::FUEL_TYPES[$wert] ?? $wert;
            } elseif ($feld === 'transmission') {
                $wert = ContractVehicleDetail::TRANSMISSIONS[$wert] ?? $wert;
            } elseif ($feld === 'first_registration' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $wert, $m)) {
                $wert = $m[3].'.'.$m[2].'.'.$m[1];
            }
            $teile[] = $label.' '.$wert;
        }

        $result['data'] = [
            // Der FIN-Hinweis reist mit, damit ein zweiter Durchlauf (Parser,
            // dann AnalyzeDocumentJob) ihn nicht verliert; gespeichert wird
            // er nicht (der Job entfernt ihn).
            'person' => [], 'versicherung' => [], 'kfz' => $kfz + ($finHinweis !== null ? ['vin_hinweis' => $finHinweis] : []), 'gesundheit' => [],
            'bank' => [], 'personen' => [], 'energie' => [],
        ];
        $result['summary'] = 'Fahrzeugschein (Zulassungsbescheinigung Teil I)'
            .($teile !== [] ? ' - '.implode(' - ', $teile) : '')
            .($finHinweis !== null ? ' - '.$finHinweis : (isset($kfz['vin']) ? '' : ' - FIN nicht lesbar'))
            .' - '.$hinweis;
        $result['title'] = 'Fahrzeugschein'.(isset($kfz['manufacturer'])
            ? ' '.trim($kfz['manufacturer'].' '.($kfz['model'] ?? '')) : '');

        return $result;
    }

    /** @return array<string,mixed> */
    private function parseVehicle(string $text): array
    {
        $raw = [];
        $upper = mb_strtoupper($text);

        // FIN-Kandidaten MIT I/O/Q suchen: die OCR liest 0/1 oft als O/I.
        // Zwei Lesarten derselben FIN ("...O12" / "...012") zaehlen einmal;
        // korrigiert wird in validatedVehicle (FinNormierung, mit Hinweis).
        $vins = [];
        $mitQ = null;
        if (preg_match_all('/(?<![A-Z0-9])([A-Z0-9]{17})(?![A-Z0-9])/u', $upper, $mm)) {
            foreach ($mm[1] as $kandidat) {
                if (! preg_match('/\d/', $kandidat) || preg_match_all('/[A-Z]/', $kandidat) < 2) {
                    continue;
                }
                $norm = FinNormierung::ausDokument($kandidat)['fin'];
                if ($norm !== null) {
                    // Eine sauber gelesene Fassung schlaegt die verlesene.
                    if (! isset($vins[$norm]) || $kandidat === $norm) {
                        $vins[$norm] = $kandidat;
                    }
                } elseif (str_contains($kandidat, 'Q')) {
                    $mitQ = $kandidat;
                }
            }
        }
        if (count($vins) === 1) {
            $raw['vin'] = reset($vins);
        } elseif ($vins === [] && $mitQ !== null) {
            $raw['vin'] = $mitQ; // ergibt keine FIN, aber den Hinweis
        }

        // Feld B (Erstzulassung) + 2.1 (HSN) + 2.2 (TSN) stehen in einer Zeile.
        foreach ($this->lines as $line) {
            if (! preg_match('/(\d{2})\.(\d{2})\.((?:19|20)\d{2})(.*)$/u', $line, $m)) {
                continue;
            }
            $rest = (string) preg_replace('/(?<!\d)2[.,]?[12](?!\d)/u', ' ', $m[4]);
            // TSN = die ersten DREI Zeichen von Feld 2.2 - sie darf rein
            // numerisch sein (BMW "733" aus "73301A"), dann muss der Rest
            // von 2.2 einen Buchstaben tragen (sonst ist es irgendeine Zahl).
            if (preg_match('/(?<![\d.])(\d{4})(?![\d.])\W{0,4}\s*([A-Z0-9]{3})([A-Z0-9]{0,8})/u', $rest, $h)
                && preg_match('/[A-Z]/', $h[2].$h[3])) {
                $raw['first_registration'] = $m[3].'-'.$m[2].'-'.$m[1];
                $raw['hsn'] = $h[1];
                $raw['tsn'] = $h[2];
                break;
            }
        }

        // Feld 2: "FIAT (I)" - Herstellerkurzname mit Laenderkennung; sonst
        // genau EINE bekannte Marke (Feld D.1 "VOLKSWAGEN").
        $marke = null;
        if (preg_match('/\b(\p{Lu}[\p{Lu}\-]{1,20}(?:\s\p{Lu}[\p{Lu}\-]{1,20})?)\s*\((?:[A-Z]{1,3})\)/u', $text, $m)) {
            $marke = $m[1];
        } else {
            $treffer = [];
            foreach (self::MARKEN as $name) {
                if (preg_match('/(?<![\p{L}\-])'.preg_quote($name, '/').'(?![\p{L}\-])/u', $text)) {
                    $treffer[] = $name;
                }
            }
            $marke = count($treffer) === 1 ? $treffer[0] : null;
        }
        if ($marke !== null) {
            $raw['manufacturer'] = $marke;
            // Feld D.3: "FIAT Ducato" / "VOLKSWAGEN GOLF" - Handelsbezeichnung
            // hinter der Marke; nie eine Rechtsform oder Laenderkennung.
            if (preg_match('/\b'.preg_quote($marke, '/').'\h+(\p{L}[\p{L}0-9\-]{1,20}(?:\h[\p{L}0-9\-]{1,15})?)/u', $text, $d)
                && ! preg_match('/^(AG|GMBH|SE|KG|S\.?P\.?A)\b/iu', $d[1])) {
                $raw['model'] = trim($d[1]);
            }
        }

        if (preg_match('/\b(Diesel|Benzin|Elektro|Hybrid\S*|Super)\b/iu', $text, $m)) {
            $raw['fuel_type'] = $m[1];
        }

        if (preg_match('/\b(Automatik\w*|Schaltgetriebe|Handschaltung)\b/iu', $text, $m)) {
            $raw['transmission'] = $m[1];
        }

        $raw['color'] = $this->farbe($upper);

        return $this->validatedVehicle($raw);
    }

    /** Feld R: hinter "Farbe", sonst genau EIN Farbwort in Versalien. */
    private function farbe(string $upper): ?string
    {
        $muster = implode('|', array_map(fn ($f) => preg_quote($f, '/'), self::FARBEN));
        if (preg_match('/FARBE[^\p{L}\n]{0,12}('.$muster.')(?!\p{L})/u', $upper, $m)) {
            return $m[1];
        }
        $gefunden = [];
        foreach ($this->lines as $line) {
            // Zeilen mit PLZ gehoeren zur Halter-Anschrift, nie zum Fahrzeug.
            if (preg_match('/\b\d{5}\b/', $line)) {
                continue;
            }
            if (preg_match_all('/(?<![\p{L}\-])('.$muster.')(?![\p{L}\-])/u', $line, $mm)) {
                foreach ($mm[1] as $f) {
                    $gefunden[str_replace(['WEIß', 'GRÜN'], ['WEISS', 'GRUEN'], $f)] = true;
                }
            }
        }

        return count($gefunden) === 1 ? (string) array_key_first($gefunden) : null;
    }
}
