<?php

namespace App\Services\Gkv\Pdf;

use App\Services\Gkv\GkvFehler;
use App\Services\Pdf\PdfDocument;
use App\Services\Pdf\PdfStamp;
use App\Services\Pdf\PdfStamper;
use Carbon\Carbon;
use Throwable;

/**
 * Fuellt ein Kassenformular nach seinem field_mapping.
 *
 * Mapping (JSON, eine Fassung je Formular):
 * {"felder": [
 *   {"quelle": "kunde.nachname", "acro": "Name"},                         AcroForm-Feld
 *   {"quelle": "kunde.geburtsdatum", "typ": "datum", "pos": {"seite": 0, "x": 120, "y": 200, "w": 90, "h": 14}},
 *   {"quelle": "antrag.familienversicherung", "typ": "checkbox", "acro": "FamV", "wenn": "ja"},
 *   {"quelle": "kunde.geschlecht", "typ": "radio", "acro": "Geschlecht", "optionen": {"male": "m", "female": "w"}},
 *   {"quelle": "familie.kind.{n}.vorname", "acro": "Kind{n}_Vorname", "max": 3},
 *   {"quelle": "familie.kind.{n}.vorname", "pos": {...}, "max": 3, "schritt_y": 18},
 *   {"quelle": "antrag.vorversicherung", "acro": "Vorkasse", "bedingung": {"quelle": "antrag.status", "gleich": "wechsel"}},
 *   {"quelle": "antrag.beginn", "typ": "datum", "acro": "Beginn", "pflicht": true}
 * ]}
 *
 * Werte kommen AUSSCHLIESSLICH aus GkvFeldWerte (logische Felder, Whitelist)
 * - nie direkt aus Spalten. Ein leeres Pflichtfeld bricht nicht ab, es wird
 * gemeldet: der Mensch entscheidet, ob der Antrag so raus darf.
 */
class GkvPdfEngine
{
    public const TYPEN = ['text', 'datum', 'checkbox', 'radio'];

    /**
     * @param  array<string, mixed>  $mapping
     * @param  array<string, string|null>  $werte
     * @return array{pdf: string, leere_felder: list<string>, gesetzt: int}
     */
    public function fuellen(string $pdf, array $mapping, array $werte): array
    {
        try {
            $doc = PdfDocument::open($pdf);
        } catch (Throwable $e) {
            throw new GkvFehler('Das Formular-PDF ist nicht lesbar.');
        }
        $widgets = [];
        foreach (GkvPdfFeldleser::felder($doc) as $f) {
            $widgets[$f['name']][] = $f;
        }
        $stamper = new PdfStamper($doc);
        $leer = [];
        $gesetzt = 0;

        foreach (self::eintraege($mapping) as $e) {
            if (! $this->bedingungErfuellt($e, $werte)) {
                continue;
            }
            $wert = $werte[$e['quelle']] ?? null;
            $wert = is_string($wert) ? trim($wert) : null;
            $typ = $e['typ'] ?? 'text';

            if ($wert === null || $wert === '') {
                if (! empty($e['pflicht'])) {
                    $leer[] = $e['quelle'];
                }

                continue;
            }

            $ziel = $this->ziel($e, $widgets, $typ, $wert);
            if ($ziel === null) {
                if ($typ === 'text' || $typ === 'datum') {
                    $leer[] = $e['quelle'];
                }

                continue;
            }

            if ($typ === 'checkbox' || $typ === 'radio') {
                if (! $this->angekreuzt($e, $typ, $wert)) {
                    continue;
                }
                $groesse = max(6.0, min($ziel['h'], $ziel['w']) * 0.8);
                $stamper->add(PdfStamp::text($ziel['seite'], 'X', $ziel['x'] + max(0.0, ($ziel['w'] - $groesse * 0.6) / 2), $ziel['y'], $ziel['w'], $ziel['h'], $groesse));
            } else {
                $text = $typ === 'datum' ? self::datum($wert) : $wert;
                $schrift = (float) ($e['schrift'] ?? min(10.0, max(6.0, $ziel['h'] * 0.7)));
                $stamper->add(PdfStamp::text($ziel['seite'], $text, $ziel['x'] + 2, $ziel['y'], $ziel['w'], $ziel['h'], $schrift));
            }
            $gesetzt++;
        }

        return ['pdf' => $stamper->build(), 'leere_felder' => array_values(array_unique($leer)), 'gesetzt' => $gesetzt];
    }

    /**
     * Mapping pruefen, bevor eine Fassung gespeichert wird. Liefert Fehler.
     *
     * @param  array<string, mixed>  $mapping
     * @param  list<string>  $acroNamen
     * @return list<string>
     */
    public static function pruefe(array $mapping, array $acroNamen, int $seiten): array
    {
        $fehler = [];
        if (! isset($mapping['felder']) || ! is_array($mapping['felder']) || $mapping['felder'] === []) {
            return ['Das Mapping braucht eine nicht-leere Liste "felder".'];
        }
        foreach ($mapping['felder'] as $i => $f) {
            $nr = 'Feld '.($i + 1);
            if (! is_array($f) || ! is_string($f['quelle'] ?? null) || ! GkvFeldWerte::istErlaubt((string) $f['quelle'])) {
                $fehler[] = "{$nr}: unbekannte oder fehlende Quelle.";

                continue;
            }
            $typ = $f['typ'] ?? 'text';
            if (! in_array($typ, self::TYPEN, true)) {
                $fehler[] = "{$nr}: unbekannter Typ {$typ}.";
            }
            $wiederholt = str_contains($f['quelle'], '{n}');
            if ($wiederholt && (int) ($f['max'] ?? 0) < 1) {
                $fehler[] = "{$nr}: wiederholtes Feld braucht \"max\".";
            }
            if (isset($f['acro'])) {
                $namen = $wiederholt ? [str_replace('{n}', '1', (string) $f['acro'])] : [(string) $f['acro']];
                foreach ($namen as $n) {
                    if (! in_array($n, $acroNamen, true)) {
                        $fehler[] = "{$nr}: AcroForm-Feld \"{$n}\" gibt es im PDF nicht.";
                    }
                }
            } elseif (isset($f['pos']) && is_array($f['pos'])) {
                foreach (['seite', 'x', 'y', 'w', 'h'] as $k) {
                    if (! is_numeric($f['pos'][$k] ?? null)) {
                        $fehler[] = "{$nr}: Position braucht seite, x, y, w, h.";

                        break;
                    }
                }
                if ((int) ($f['pos']['seite'] ?? 0) >= $seiten) {
                    $fehler[] = "{$nr}: Seite gibt es nicht.";
                }
            } else {
                $fehler[] = "{$nr}: weder \"acro\" noch \"pos\" angegeben.";
            }
            if ($typ === 'radio' && ! is_array($f['optionen'] ?? null)) {
                $fehler[] = "{$nr}: Optionsfeld braucht \"optionen\".";
            }
            if (isset($f['bedingung']) && (! is_array($f['bedingung']) || ! GkvFeldWerte::istErlaubt((string) ($f['bedingung']['quelle'] ?? '')))) {
                $fehler[] = "{$nr}: Bedingung braucht eine gueltige \"quelle\".";
            }
        }

        return $fehler;
    }

    /**
     * Wiederholte Felder ({n}) zu Einzelfeldern ausrollen.
     *
     * @param  array<string, mixed>  $mapping
     * @return list<array<string, mixed>>
     */
    private static function eintraege(array $mapping): array
    {
        $out = [];
        foreach ((array) ($mapping['felder'] ?? []) as $f) {
            if (! is_array($f) || ! isset($f['quelle'])) {
                continue;
            }
            if (! str_contains((string) $f['quelle'], '{n}')) {
                $out[] = $f;

                continue;
            }
            $max = max(1, min(20, (int) ($f['max'] ?? 1)));
            for ($n = 1; $n <= $max; $n++) {
                $e = $f;
                $e['quelle'] = str_replace('{n}', (string) $n, (string) $f['quelle']);
                if (isset($f['acro'])) {
                    $e['acro'] = str_replace('{n}', (string) $n, (string) $f['acro']);
                }
                if (isset($f['pos']) && is_array($f['pos'])) {
                    $e['pos']['y'] = (float) $f['pos']['y'] + ($n - 1) * (float) ($f['schritt_y'] ?? 0);
                    $e['pos']['x'] = (float) $f['pos']['x'] + ($n - 1) * (float) ($f['schritt_x'] ?? 0);
                }
                $e['pflicht'] = false; // weitere Kinder sind nie Pflicht
                $out[] = $e;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $e
     * @param  array<string, list<array<string, mixed>>>  $widgets
     * @return array{seite: int, x: float, y: float, w: float, h: float}|null
     */
    private function ziel(array $e, array $widgets, string $typ, string $wert): ?array
    {
        if (isset($e['pos']) && is_array($e['pos'])) {
            $p = $e['pos'];
            if ($typ === 'radio' && isset($e['optionen'][$wert]) && is_array($e['optionen'][$wert])) {
                $p = array_merge($p, $e['optionen'][$wert]);
            }

            return ['seite' => (int) $p['seite'], 'x' => (float) $p['x'], 'y' => (float) $p['y'], 'w' => (float) $p['w'], 'h' => (float) $p['h']];
        }
        $liste = $widgets[(string) ($e['acro'] ?? '')] ?? [];
        if ($liste === []) {
            return null;
        }
        if ($typ === 'radio') {
            $zustand = $e['optionen'][$wert] ?? null;
            foreach ($liste as $w) {
                if (is_string($zustand) && in_array($zustand, $w['zustaende'], true)) {
                    return $w;
                }
            }

            return null;
        }

        return $liste[0];
    }

    /** @param  array<string, mixed>  $e */
    private function angekreuzt(array $e, string $typ, string $wert): bool
    {
        if ($typ === 'radio') {
            return isset($e['optionen'][$wert]);
        }
        if (isset($e['wenn'])) {
            return mb_strtolower($wert) === mb_strtolower((string) $e['wenn']);
        }

        return in_array(mb_strtolower($wert), ['1', 'ja', 'true', 'x', 'yes'], true);
    }

    /**
     * @param  array<string, mixed>  $e
     * @param  array<string, string|null>  $werte
     */
    private function bedingungErfuellt(array $e, array $werte): bool
    {
        if (! isset($e['bedingung']) || ! is_array($e['bedingung'])) {
            return true;
        }
        $b = $e['bedingung'];
        $ist = trim((string) ($werte[(string) ($b['quelle'] ?? '')] ?? ''));
        if (array_key_exists('gleich', $b)) {
            return mb_strtolower($ist) === mb_strtolower((string) $b['gleich']);
        }

        return $ist !== '' && ! in_array(mb_strtolower($ist), ['0', 'nein', 'false'], true);
    }

    private static function datum(string $wert): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $wert)) {
            try {
                return Carbon::parse(substr($wert, 0, 10))->format('d.m.Y');
            } catch (Throwable) {
            }
        }

        return $wert;
    }
}
