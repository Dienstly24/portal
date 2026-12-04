<?php

namespace App\Services\Ai\Universal;

use App\Models\Document;
use App\Models\ErkennungKorrektur;
use Illuminate\Support\Facades\Log;

/**
 * Korrekturen der Mitarbeiter als GEPRUEFTES Wissen (Betreiber-Vorgabe
 * 04.12.2026: "als geprüfte Informationen speichern, nicht als automatische
 * globale Regeln").
 *
 * erfasse()      speichert jede Korrektur mit Herkunft (Quelle, erkannter
 *                Typ, Layout-Kennung, Mitarbeiter). Werte verschluesselt.
 * vorschlaege()  liefert fuer ein neues Dokument mit DERSELBEN Layout-Kennung
 *                einen Hinweis ("bei diesem Layout wurde 3x X gewaehlt") -
 *                angezeigt, nie angewandt. Ab zwei uebereinstimmenden
 *                Korrekturen, damit ein einzelner Fehlklick nichts vorschlaegt.
 *
 * Das Speichern darf eine Zuordnung NIE scheitern lassen - jeder Fehler hier
 * wird protokolliert und geschluckt.
 */
final class KorrekturWissen
{
    public const MIN_GLEICHE = 2;

    public function erfasse(?Document $document, string $art, ?string $feld, mixed $alt, mixed $neu, ?int $userId): void
    {
        if ($this->gleich($alt, $neu)) {
            return;
        }
        try {
            $daten = $document?->getAttribute('ai_extracted');
            $erkennung = is_array($daten) && is_array($daten[UniversalDocumentRecognizer::SCHLUESSEL] ?? null)
                ? $daten[UniversalDocumentRecognizer::SCHLUESSEL] : [];
            ErkennungKorrektur::create([
                'document_id' => $document?->id,
                'user_id' => $userId,
                'art' => $art,
                'feld' => $feld,
                'quelle' => $erkennung['quelle'] ?? null,
                'erkannter_typ' => $document?->ai_type,
                'layout' => $erkennung['layout'] ?? null,
                'alter_wert' => $this->text($alt),
                'neuer_wert' => $this->text($neu),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Erkennungs-Korrektur nicht gespeichert: '.$e->getMessage());
        }
    }

    /**
     * @return list<array{art: string, typ: string, anzahl: int, text: string}>
     */
    public function vorschlaege(string $layout, string $typ): array
    {
        try {
            $korrekturen = ErkennungKorrektur::where('layout', $layout)
                ->where('art', ErkennungKorrektur::ART_TYP)
                ->latest('id')->limit(200)->get(['neuer_wert']);
        } catch (\Throwable) {
            return [];
        }
        $zaehler = [];
        foreach ($korrekturen as $k) {
            $neu = (string) $k->neuer_wert;
            if ($neu !== '' && $neu !== $typ && isset(Document::AI_TYPES[$neu])) {
                $zaehler[$neu] = ($zaehler[$neu] ?? 0) + 1;
            }
        }
        arsort($zaehler);
        $out = [];
        foreach ($zaehler as $neu => $anzahl) {
            if ($anzahl >= self::MIN_GLEICHE) {
                $out[] = [
                    'art' => ErkennungKorrektur::ART_TYP,
                    'typ' => $neu,
                    'anzahl' => $anzahl,
                    'text' => 'Bei Dokumenten mit diesem Aufbau haben Mitarbeiter '.$anzahl.'x "'
                        .Document::AI_TYPES[$neu]['label'].'" gewaehlt - bitte pruefen.',
                ];
            }
        }

        return array_slice($out, 0, 2);
    }

    private function gleich(mixed $a, mixed $b): bool
    {
        return mb_strtolower(trim((string) $this->text($a))) === mb_strtolower(trim((string) $this->text($b)));
    }

    private function text(mixed $wert): ?string
    {
        if ($wert === null || $wert === '') {
            return null;
        }

        return is_scalar($wert) ? (string) $wert : (string) json_encode($wert, JSON_UNESCAPED_UNICODE);
    }
}
