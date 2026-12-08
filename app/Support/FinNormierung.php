<?php

namespace App\Support;

/**
 * Eine FIN aus einem DOKUMENT (OCR, Textebene, KI) auf ISO 3779 bringen
 * (Betreiber-Vorgabe 08.12.2026, KI-149).
 *
 * Eine FIN enthaelt NIE I, O oder Q. Die OCR liest die Ziffer 0 aber oft als
 * "O" und die 1 als "I" - frueher wurde eine solche FIN deshalb komplett
 * verworfen. Diese beiden Ersetzungen sind durch die Norm eindeutig (an der
 * Stelle kann nur die Ziffer stehen) und werden vorgenommen, aber NIE STILL:
 * es entsteht ein Hinweis, der in der Zusammenfassung steht.
 *
 * Q hat keinen eindeutigen Ersatz (0? O? G?) - dann gibt es KEINE FIN, nur
 * den Hinweis zur manuellen Pruefung. Geraten wird nicht.
 *
 * Gilt NUR fuer Dokumente. Eine von Hand getippte FIN mit I/O/Q lehnt das
 * Vertragsformular weiterhin ab (`App\Rules\Fahrgestellnummer`, KI-108).
 */
final class FinNormierung
{
    /** @return array{fin: ?string, hinweis: ?string} */
    public static function ausDokument(?string $roh): array
    {
        $fin = strtoupper((string) preg_replace('/\s+/', '', (string) $roh));
        if ($fin === '') {
            return ['fin' => null, 'hinweis' => null];
        }
        if (str_contains($fin, 'Q')) {
            return ['fin' => null, 'hinweis' => 'FIN enthält Q – bitte manuell prüfen'];
        }

        $korrigiert = strtr($fin, ['O' => '0', 'I' => '1']);
        if (! preg_match('/^[A-HJ-NPR-Z0-9]{11,17}$/', $korrigiert)) {
            return ['fin' => null, 'hinweis' => null];
        }

        $ersetzt = [];
        if (str_contains($fin, 'O')) {
            $ersetzt[] = 'O als 0';
        }
        if (str_contains($fin, 'I')) {
            $ersetzt[] = 'I als 1';
        }

        return [
            'fin' => $korrigiert,
            'hinweis' => $ersetzt === [] ? null : 'FIN korrigiert ('.implode(', ', $ersetzt).' gelesen) – bitte prüfen',
        ];
    }
}
