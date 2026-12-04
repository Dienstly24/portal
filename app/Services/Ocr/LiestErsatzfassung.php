<?php

namespace App\Services\Ocr;

/**
 * Zweite, anders vorbereitete Lesung eines Scans/Fotos. Wird NUR genutzt,
 * wenn auf der normalen OCR-Lesung kein Vorlagen-Parser zugegriffen hat
 * (`DocumentAnalyzer`) - sie kostet also nur bei den Dokumenten Zeit, die
 * sonst als "Sonstiges" oder in der KI-Eskalation endeten.
 */
interface LiestErsatzfassung
{
    /** Text der Ersatzlesung oder '', wenn nichts gelesen werden konnte. */
    public function ersatzfassung(string $binary, string $mime): string;
}
