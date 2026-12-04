<?php

namespace App\Services\Ai\Universal;

use App\Models\Document;
use App\Support\FieldRecognition;
use App\Support\Kennung;
use App\Support\Krankenversichertennummer;

/**
 * Universelle Dokumentenerkennung (Phase 3, Betreiber-Auftrag 04.12.2026).
 *
 * Zwei Aufgaben:
 *
 * 1. ohneVorlage(): ein Dokument, fuer das KEIN Vorlagen-Parser greift, wird
 *    nach Punkten klassifiziert (UniverselleKlassifikation) und ueber das
 *    Beschriftungs-Vokabular gelesen (UniverselleFelder). Ein unbekannter
 *    Typ bleibt "sonstiges" - mit Sicherheit "unbekannt", Vorschlaegen und
 *    dem Hinweis "Unbekannter Dokumenttyp - manuelle Pruefung".
 *
 * 2. umschlag(): JEDES Ergebnis (Vorlage, universell, KI) bekommt denselben
 *    Umschlag data.erkennung - Typ, Sicherheit, Quelle, Alternativen,
 *    Seiten mit Rolle (Vorder-/Rueckseite), Feldstatus, Layout-Kennung,
 *    Hinweise und - falls vorhanden - Vorschlaege aus frueheren
 *    Mitarbeiter-Korrekturen (KorrekturWissen; NIE automatisch angewandt).
 *
 * Die Vorlagen-Parser bleiben unveraendert die spezialisierten Module davor.
 */
final class UniversalDocumentRecognizer
{
    public const SCHLUESSEL = 'erkennung';

    /** Sicherheit, nachdem ein Mitarbeiter den Typ bestaetigt/korrigiert hat. */
    public const BESTAETIGT = 'bestaetigt';

    public const HINWEIS_UNBEKANNT = 'Unbekannter Dokumenttyp - manuelle Pruefung.';

    public function __construct(
        private UniverselleKlassifikation $klassifikation = new UniverselleKlassifikation,
        private Seitenanalyse $seiten = new Seitenanalyse,
        private UniverselleFelder $felder = new UniverselleFelder,
        private ?KorrekturWissen $korrekturen = null,
    ) {}

    /**
     * Ergebnis fuer ein Dokument ohne Vorlagen-Treffer. Die Heuristik
     * (E-Mail, FIN, Kennzeichen, Zaehlerstand) bleibt Zulieferer.
     *
     * @param  array<string,mixed>|null  $heuristik
     * @return array{type: string, confidence: int, summary: string, title: ?string, data: array<string,mixed>}
     */
    public function ohneVorlage(string $text, bool $ausOcr, ?array $heuristik): array
    {
        $k = $this->klassifikation->klassifiziere($text);
        $typ = $k['typ'];
        $sicherheit = $k['sicherheit'];
        // Unbekannt nach Punkten, aber die Heuristik kennt ein STRUKTUR-
        // Merkmal (Zaehlerfoto, Fahrzeugschein ...): ihr Typ bleibt - als
        // Vermutung, nie als "erkannt".
        $heurTyp = (string) ($heuristik['type'] ?? 'sonstiges');
        if ($sicherheit === UniverselleKlassifikation::UNBEKANNT && $heurTyp !== 'sonstiges') {
            $typ = $heurTyp;
            $sicherheit = UniverselleKlassifikation::VERMUTET;
        }
        if (! isset(Document::AI_TYPES[$typ])) {
            $typ = 'sonstiges';
            $sicherheit = UniverselleKlassifikation::UNBEKANNT;
        }

        $felder = $this->felder->lies($text, $ausOcr);
        $data = is_array($heuristik['data'] ?? null) ? $heuristik['data'] : [];
        $data['person'] = ($data['person'] ?? []) + $felder['person'];
        $data['gesundheit'] = ($data['gesundheit'] ?? []) ?: $felder['gesundheit'];
        $data['bank'] = ($data['bank'] ?? []) ?: $felder['bank'];
        $data += ['versicherung' => [], 'kfz' => [], 'energie' => [], 'personen' => []];
        $data[FieldRecognition::KEY] = $felder['feldstatus'];

        $label = Document::AI_TYPES[$typ]['label'];
        $name = trim(($data['person']['first_name'] ?? '').' '.($data['person']['last_name'] ?? ''));

        return [
            'type' => $typ,
            'confidence' => match ($sicherheit) {
                UniverselleKlassifikation::ERKANNT => 60,
                UniverselleKlassifikation::VERMUTET => 40,
                default => 20,
            },
            'summary' => match ($sicherheit) {
                UniverselleKlassifikation::ERKANNT => $label.' (universell erkannt)',
                UniverselleKlassifikation::VERMUTET => $label.' (vermutet - bitte bestaetigen)',
                default => self::HINWEIS_UNBEKANNT,
            }.($name !== '' ? ' - '.$name : '').' - ohne KI gelesen.',
            'title' => $sicherheit === UniverselleKlassifikation::UNBEKANNT ? null : $label.($name !== '' ? ' '.$name : ''),
            'data' => $data,
            self::SCHLUESSEL => ['sicherheit' => $sicherheit, 'alternativen' => $k['alternativen']],
        ];
    }

    /**
     * Den Umschlag data.erkennung an ein fertiges Ergebnis haengen.
     *
     * @param  array<string,mixed>  $ergebnis  inkl. 'source' (template|ocr|ai)
     * @return array<string,mixed>
     */
    public function umschlag(array $ergebnis, string $text, bool $ausOcr): array
    {
        $typ = (string) ($ergebnis['type'] ?? 'sonstiges');
        $quelle = match ($ergebnis['source'] ?? null) {
            'template' => 'vorlage',
            'ai' => 'ki',
            default => 'universell',
        };
        $vorab = is_array($ergebnis[self::SCHLUESSEL] ?? null) ? $ergebnis[self::SCHLUESSEL] : [];
        unset($ergebnis[self::SCHLUESSEL]);

        $k = $text !== '' ? $this->klassifikation->klassifiziere($text) : null;
        $sicherheit = $vorab['sicherheit'] ?? match ($quelle) {
            'vorlage' => UniverselleKlassifikation::ERKANNT,
            'ki' => ($ergebnis['confidence'] ?? 0) >= 70 ? UniverselleKlassifikation::ERKANNT : UniverselleKlassifikation::VERMUTET,
            default => $k !== null && $k['typ'] === $typ ? $k['sicherheit'] : UniverselleKlassifikation::VERMUTET,
        };
        if ($typ === 'sonstiges') {
            $sicherheit = UniverselleKlassifikation::UNBEKANNT;
        }
        $alternativen = $vorab['alternativen'] ?? ($k['alternativen'] ?? []);
        if ($k !== null && $k['typ'] !== $typ && $k['typ'] !== 'sonstiges') {
            array_unshift($alternativen, ['typ' => $k['typ'], 'punkte' => $k['punkte'], 'grund' => 'universelle Klassifikation']);
        }
        $alternativen = array_values(array_filter($alternativen, fn ($a) => ($a['typ'] ?? null) !== $typ));

        $data = is_array($ergebnis['data'] ?? null) ? $ergebnis['data'] : [];
        $layout = $text !== '' ? self::layoutKennung($text) : null;

        $hinweise = [];
        if ($sicherheit === UniverselleKlassifikation::UNBEKANNT) {
            $hinweise[] = self::HINWEIS_UNBEKANNT;
        } elseif ($sicherheit === UniverselleKlassifikation::VERMUTET) {
            $hinweise[] = 'Dokumenttyp vermutet - bitte bestaetigen.';
        }

        $data[self::SCHLUESSEL] = array_filter([
            'typ' => $typ,
            'sicherheit' => $sicherheit,
            'quelle' => $quelle,
            'alternativen' => array_slice($alternativen, 0, 3),
            'seiten' => $text !== '' ? $this->seiten->analysiere($text) : [],
            'felder' => $this->feldstatus($data, $quelle, $ausOcr),
            'layout' => $layout,
            'hinweise' => $hinweise,
            'vorschlaege' => $layout !== null && $this->korrekturen !== null ? $this->korrekturen->vorschlaege($layout, $typ) : [],
        ], fn ($v) => $v !== null && $v !== []);
        $data[self::SCHLUESSEL]['typ'] = $typ;
        $data[self::SCHLUESSEL]['sicherheit'] = $sicherheit;

        $ergebnis['data'] = $data;

        return $ergebnis;
    }

    /**
     * Kennung des LAYOUTS ohne Personendaten: welche Woerter des
     * Signatur-Vokabulars im Dokument stehen, plus die Seitenzahl. Zwei
     * Dokumente derselben Bauform haben dieselbe Kennung - Namen, Nummern
     * und Betraege fliessen nicht ein.
     */
    public static function layoutKennung(string $text): string
    {
        $norm = UniverselleKlassifikation::normalisiere($text);
        $gefunden = [];
        foreach (DokumentSignaturen::SIGNATUREN as $sig) {
            foreach ([...$sig['titel'], ...array_keys($sig['woerter'])] as $wort) {
                if (preg_match('/(?<![a-z])'.preg_quote((string) $wort, '/').'(?![a-z])/u', $norm)) {
                    $gefunden[(string) $wort] = true;
                }
            }
        }
        $woerter = array_keys($gefunden);
        sort($woerter);

        return sha1(implode('|', $woerter).'#'.(substr_count($text, "\f") + 1));
    }

    /**
     * Feldstatus: was der Parser selbst gemeldet hat, gilt. Sonst nach Quelle:
     * Vorlage auf sauberer Textebene = sicher, aus OCR oder KI = pruefen.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,array{status:string,hinweis:?string}>
     */
    private function feldstatus(array $data, string $quelle, bool $ausOcr): array
    {
        $vorhanden = is_array($data[FieldRecognition::KEY] ?? null) ? $data[FieldRecognition::KEY] : [];
        $status = $quelle === 'vorlage' && ! $ausOcr ? FieldRecognition::SICHER : FieldRecognition::PRUEFEN;
        $hinweis = match (true) {
            $quelle === 'ki' => 'Von der KI gelesen - bitte pruefen.',
            $ausOcr => 'Aus Foto/Scan gelesen - bitte pruefen.',
            default => null,
        };
        $out = $vorhanden;
        foreach (['person', 'gesundheit', 'bank'] as $gruppe) {
            foreach ((array) ($data[$gruppe] ?? []) as $feld => $wert) {
                if (! is_scalar($wert) || $wert === '' || isset($out[$gruppe.'.'.$feld])) {
                    continue;
                }
                // Eine Kennung mit gueltiger Pruefziffer ist sicher - auch aus
                // einem Foto: eine verlesene Ziffer haette die Pruefung nicht
                // bestanden.
                $geprueft = ($gruppe.'.'.$feld === 'bank.iban' && Kennung::iban((string) $wert))
                    || ($gruppe.'.'.$feld === 'gesundheit.health_insurance_number' && Krankenversichertennummer::gueltig((string) $wert));
                $out[$gruppe.'.'.$feld] = $geprueft
                    ? ['status' => FieldRecognition::SICHER, 'hinweis' => 'Pruefziffer gueltig.']
                    : ['status' => $status, 'hinweis' => $hinweis];
            }
        }

        return $out;
    }
}
