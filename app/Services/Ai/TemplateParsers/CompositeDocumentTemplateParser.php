<?php

namespace App\Services\Ai\TemplateParsers;

use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Support\FamilienName;
use Illuminate\Support\Facades\Log;

/**
 * Buendelt mehrere Vorlagen-Parser (CHECK24-Kfz-Protokoll, KKH-Beitritts-
 * erklaerung, ...). Der erste Parser, der das Formular erkennt, gewinnt;
 * erkennt keiner es, liefert der Composite null und die Analyse laeuft normal
 * weiter (Heuristik/KI). So kommt ein neuer Formulartyp ohne Umbau des
 * Analyzers hinzu - nur ein weiterer Parser in der Liste (AppServiceProvider).
 */
class CompositeDocumentTemplateParser implements DocumentTemplateParser
{
    /** @param array<DocumentTemplateParser> $parsers */
    public function __construct(private readonly array $parsers)
    {
    }

    /**
     * Ausweis- und Kartentypen. Familien scannen die Karten einer Person
     * gern auf EINE Seite (Adobe Scan / CamScanner: Aufenthaltstitel oben,
     * Gesundheitskarte darunter). Frueher gewann der erste Treffer und die
     * zweite Karte ging verloren - mit ihr Geburtsdatum und Anschrift.
     */
    public const KARTEN = ['gesundheitskarte', 'aufenthaltstitel', 'personalausweis', 'reisepass'];

    public function parse(string $text): ?array
    {
        foreach ($this->parsers as $nr => $parser) {
            // Ein einzelner fehlerhafter Parser darf NICHT die gesamte
            // (kostenlose) Analyse eines JEDEN Dokuments zum Absturz bringen -
            // alle Parser laufen auf jedem Text, und ein Wurf hier wuerde das
            // Dokument auf 'failed' setzen und sogar die KI-Eskalation
            // verhindern. Deshalb jeden Parser isolieren: bei einem Fehler
            // protokollieren und mit dem naechsten Parser weitermachen.
            try {
                $result = $parser->parse($text);
            } catch (\Throwable $e) {
                Log::warning('Vorlagen-Parser '.$parser::class.' fehlgeschlagen: '.$e->getMessage());
                continue;
            }
            if ($result !== null) {
                return in_array($result['type'], self::KARTEN, true)
                    ? $this->weitereKarten($result, $text, $nr)
                    : $result;
            }
        }
        return null;
    }

    /**
     * Weitere Karten auf derselben Seite (siehe KARTEN): die uebrigen Parser
     * laufen auf demselben Text; zaehlt ein Ergebnis eines ANDEREN
     * Kartentyps, steht es unter data.weitere_karten. Ist es DIESELBE Person
     * (Vorname und Familienname gleich), ergaenzt es nur die LEEREN Felder
     * der Hauptperson - nie wird ein gelesener Wert ueberschrieben. Eine
     * andere Person bleibt eine eigene Karte (Familienerkennung liest sie).
     *
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function weitereKarten(array $result, string $text, int $ab): array
    {
        // Mehrseitige Scans: Vorder- und Rueckseite derselben Karte stehen
        // auf ZWEI Seiten; zusammen gelesen erkennt der Ausweis-Parser
        // keine der beiden (er sieht zwei Karten). Deshalb zusaetzlich jede
        // Seite einzeln.
        $seiten = array_values(array_filter(array_map('trim', explode("\f", $text)), fn ($t) => $t !== ''));
        $texte = count($seiten) > 1 ? [$text, ...$seiten] : [$text];

        $karten = [];
        foreach (array_slice($this->parsers, $ab + 1) as $parser) {
            foreach ($texte as $t) {
                try {
                    $weitere = $parser->parse($t);
                } catch (\Throwable $e) {
                    continue;
                }
                $typ = $weitere['type'] ?? null;
                if (! in_array($typ, self::KARTEN, true) || $typ === $result['type']) {
                    continue;
                }
                $person = array_filter($weitere['data']['person'] ?? [], fn ($v) => $v !== null && $v !== '');
                // Dieselbe Karte (Vorder- + Rueckseite, oder ganzer Text und
                // Einzelseite) ergaenzt sich; eine andere Person bleibt eine
                // eigene Karte.
                $gefunden = false;
                foreach ($karten as &$k) {
                    if ($k['type'] === $typ && $this->gleichePerson($k['person'], $person)) {
                        $k['person'] += $person;
                        $gefunden = true;
                        break;
                    }
                }
                unset($k);
                if (! $gefunden) {
                    $karten[] = ['type' => $typ, 'person' => $person, 'gesundheit' => $weitere['data']['gesundheit'] ?? [],
                        'title' => $weitere['title'] ?? $typ];
                }
            }
        }

        foreach ($karten as $k) {
            $haupt = $result['data']['person'] ?? [];
            if ($this->gleichePerson($haupt, $k['person'])) {
                $result['data']['person'] = $haupt + $k['person'];
            }
            $result['data']['weitere_karten'][] = ['type' => $k['type'], 'person' => $k['person'], 'gesundheit' => $k['gesundheit']];
            $result['summary'] = rtrim((string) ($result['summary'] ?? ''), '. ').' + '.$k['title'].' im selben Dokument.';
        }

        return $result;
    }

    /** @param array<string,mixed> $a @param array<string,mixed> $b */
    private function gleichePerson(array $a, array $b): bool
    {
        $vorname = fn (array $p) => mb_strtolower(trim((string) ($p['first_name'] ?? '')));
        if ($vorname($a) === '' || $vorname($a) !== $vorname($b)) {
            return false;
        }
        if (! empty($a['birth_date']) && ! empty($b['birth_date']) && $a['birth_date'] !== $b['birth_date']) {
            return false;
        }

        if (FamilienName::gleich($a['last_name'] ?? null, $b['last_name'] ?? null)) {
            return true;
        }

        // Familienname auf einer Seite nicht gelesen: nur mit GLEICHEM
        // Geburtsdatum dieselbe Person.
        return (empty($a['last_name']) || empty($b['last_name']))
            && ! empty($a['birth_date']) && ($a['birth_date'] === ($b['birth_date'] ?? null));
    }
}
