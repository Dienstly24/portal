<?php

namespace App\Jobs;

use App\Models\AiDecision;
use App\Models\Customer;
use App\Models\Document;
use App\Services\Ai\DocumentAnalyzer;
use App\Services\Ai\TemplateParsers\FahrzeugscheinParser;
use App\Services\DocumentIntake\DocumentIntakeService;
use App\Services\Matching\KundenImTextFinder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * KI-Analyse eines hochgeladenen Dokuments (Smart Document Upload).
 * Ablauf: Datei an Claude (Vision/PDF) -> validiertes Ergebnis ->
 * Dokument kategorisieren + Daten speichern -> Kunde/Vertrag verknuepfen.
 *
 * Zuordnungs-Regeln:
 * - Dokument mit Kunde (Portal-Upload / Upload in der Kundenakte):
 *   nur Vertrag verknuepfen (Vertragsnummer/Kennzeichen), nie den
 *   Kunden wechseln.
 * - Eingangs-Dokument ohne Kunde: Matching; nur bei eindeutigem
 *   Treffer (Score > 90) automatische Zuordnung, sonst Vorschlag fuer
 *   die Mitarbeiter-Review (Freigabe-Gateway wie bei ai_decisions).
 */
class AnalyzeDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 2;
    public int $backoff = 45;

    public function __construct(public string $documentId, public bool $forceAi = false, public bool $fresh = false) {}

    public function handle(DocumentAnalyzer $analyzer, DocumentIntakeService $intake): void
    {
        // Atomarer Uebernahme-Claim (pending -> processing): verhindert eine
        // doppelte, kostenpflichtige Analyse, wenn ein freigegebener Retry-
        // Job und ein vom Scheduler (AnalyzePendingDocuments) erneut
        // angestossener Job gleichzeitig in der Queue liegen - z.B. nach
        // laengerem Worker-Ausfall. Nur der zuerst laufende Job gewinnt
        // diesen Uebergang; jeder weitere findet den Status bereits auf
        // 'processing' vor und beendet sich folgenlos.
        $claimed = Document::whereKey($this->documentId)
            ->where('ai_status', 'pending')
            ->update(['ai_status' => 'processing']);
        if (! $claimed) {
            return;
        }

        $document = Document::find($this->documentId);
        if (! $document) {
            return;
        }
        if (! $analyzer->isEnabled()) {
            $document->update(['ai_status' => 'none']);
            return;
        }

        try {
            $result = $analyzer->analyze($document, $this->forceAi, $this->fresh);
        } catch (\Throwable $e) {
            // Auf echten Queues (database) einmal erneut versuchen; im
            // Sync-Betrieb (Tests, QUEUE_CONNECTION=sync) sofort als
            // Fehler markieren statt die HTTP-Antwort zu zerstoeren.
            $isSync = $this->job === null || $this->job->getConnectionName() === 'sync';
            if (! $isSync && $this->attempts() < $this->tries) {
                $document->update(['ai_status' => 'pending']);
                $this->release($this->backoff);
                return;
            }
            $this->markFailed($document, $e->getMessage());
            return;
        }

        if ($result === null) {
            $this->markFailed($document, 'Keine verwertbare Analyse-Antwort.');
            return;
        }

        // Schutzgurt fuer den Typ: die KI-Antwort ist bereits gegen
        // Document::AI_TYPES validiert, die Vorlagen-Parser liefern ihren Typ
        // aber verbatim. Ein (kuenftiger) Tippfehler im Parser-Typ wuerde
        // sonst ein ungueltiges ai_type schreiben und beim Kategorie-Zugriff
        // (AI_TYPES[$type]['category']) sogar den Job werfen. Unbekannt ->
        // 'sonstiges', der Mitarbeiter korrigiert den Typ, die Felder bleiben.
        if (! isset(Document::AI_TYPES[$result['type']])) {
            $result['type'] = 'sonstiges';
        }

        // Die (u.U. kostenpflichtige) Analyse war erfolgreich. Ihr Ergebnis
        // MUSS zuerst persistiert werden - schlaegt danach das Matching oder
        // das Speichern fehl, darf das Dokument nicht in 'processing' haengen
        // bleiben (der atomare pending->processing-Claim laesst einen Retry
        // sonst folgenlos aussteigen) und das bezahlte Ergebnis nicht verloren
        // gehen. Deshalb: Kern-Ergebnis in einem geschuetzten Block speichern,
        // die Zuordnung/Protokollierung danach nur "best effort".
        $match = null;
        // Fahrzeugschein (KI-149): fuer JEDE Quelle (Parser, KI, Heuristik)
        // bleiben nur die Fahrzeugfelder - nie Kennzeichen, Zulassung auf
        // den Halter oder Halterdaten.
        $fahrzeugschein = $result['type'] === 'fahrzeugschein';
        if ($fahrzeugschein) {
            $result = FahrzeugscheinParser::nurFahrzeugdaten($result);
        } elseif (is_string($result['data']['kfz']['vin_hinweis'] ?? null)) {
            // FIN aus dem Dokument korrigiert (O/I -> 0/1) oder mit Q
            // verworfen: nie still, der Hinweis steht in der Zusammenfassung.
            $result['summary'] = trim(($result['summary'] ?? '').' - '.$result['data']['kfz']['vin_hinweis'], ' -');
        }
        if (is_array($result['data']['kfz'] ?? null)) {
            unset($result['data']['kfz']['vin_hinweis']);
        }
        try {
            $extracted = $result['data'];
            if (! $document->customer_id && $fahrzeugschein) {
                // Gesucht wird NUR ueber die FIN - und es wird NIE
                // automatisch zugeordnet: der Mitarbeiter bestaetigt im
                // Eingang ("Soll das Fahrzeug diesem Kunden zugeordnet
                // werden?", FahrzeugscheinController).
                $match = $intake->findVehicleMatch($extracted);
                if ($match !== null) {
                    $match['tier'] = 'confirm';
                    $match['fin'] = $extracted['kfz']['vin'] ?? null;
                }
                $extracted['match'] = $match;
            } elseif (! $document->customer_id) {
                // Zaehlerfoto: die Zaehlernummer ist das einzige und zugleich
                // haerteste Identitaetsmerkmal auf einem Zaehler - sie fuehrt
                // direkt zum Energievertrag und damit zum Kunden. Erst wenn
                // sie nicht trifft, greift das uebliche Personen-Matching.
                $match = $result['type'] === 'zaehlerfoto' ? $intake->findMeterMatch($extracted) : null;
                // Fahrzeug (FIN/Kennzeichen) neben dem Namen (KI-130): eine FIN
                // ist haerter als jeder Name, und auf einem Fahrzeugschein-Foto
                // ist der Name oft verlesen. Ist der Fahrzeug-Treffer nur ein
                // Vorschlag (Kennzeichen allein), gewinnt der staerkere Treffer.
                if ($match === null) {
                    $fahrzeug = $intake->findVehicleMatch($extracted);
                    $person = ($fahrzeug['tier'] ?? null) === 'auto' ? null : $intake->findMatch($extracted);
                    $match = $person !== null && ($fahrzeug === null || $person['score'] > $fahrzeug['score'])
                        ? $person : $fahrzeug;
                }

                // Vorhandene Kunden im gelesenen Text (voller Name / IBAN) -
                // auch wenn die kostenlose Stufe keinen Namen auslesen durfte
                // (KI-122). Nur Vorschlag, nie automatische Zuordnung.
                $imText = $this->kundenImText($analyzer, $extracted);
                if ($imText !== []) {
                    $extracted['kunden_im_text'] = $imText;
                }
                $match ??= $intake->matchAusTextHinweisen($imText);
                $extracted['match'] = $match;
            }

            $updates = [
                'ai_status' => 'done',
                'ai_type' => $result['type'],
                'ai_confidence' => $result['confidence'],
                'ai_source' => $result['source'],
                // Nur nach Freigabe: die KI haette mehr lesen koennen, wurde
                // aber bewusst NICHT aufgerufen. Eine erzwungene KI-Analyse
                // (Freigabe) erledigt den Vermerk.
                'ki_freigabe_offen' => ! empty($result['ki_empfohlen']),
                'ai_summary' => $result['summary'],
                'ai_extracted' => $extracted,
                'ai_error' => null,
                'ai_processed_at' => now(),
            ];

            // Kategorie nur setzen, wenn keine bewusst gewaehlte vorliegt
            // (Smart-Uploads starten mit 'other').
            if ($document->category === 'other') {
                $updates['category'] = Document::AI_TYPES[$result['type']]['category'];
            }

            // Scans bekommen den erkannten Titel als sprechenden Dateinamen.
            if ($result['title'] && str_starts_with($document->file_name, 'Scan ')) {
                $updates['file_name'] = $this->safeFileName($result['title']).'.pdf';
            }

            $document->update($updates);
        } catch (\Throwable $e) {
            // Nachverarbeitung des erfolgreichen Analyse-Ergebnisses
            // fehlgeschlagen -> sauber als 'failed' markieren statt in
            // 'processing' zu verharren.
            $this->markFailed($document, 'Nachverarbeitung fehlgeschlagen: '.$e->getMessage());
            return;
        }

        // Freigabe-Protokoll + Zuordnung: das Analyse-Ergebnis ist bereits
        // gespeichert (Dokument steht auf 'done'); ein Fehler hier degradiert
        // nur die Automatik (Mitarbeiter kann weiterhin manuell zuordnen),
        // strandet das Dokument aber nicht.
        try {
            $disk = $document->disk ?: 'local';
            AiDecision::create([
                'document_id' => $document->id,
                'skill' => DocumentAnalyzer::SKILL,
                'model' => $analyzer->model(),
                // Inhalts-Hash liegt bereits am Dokument (beim Anlegen streamend
                // berechnet) - die bis zu 20 MB grosse Datei nicht erneut lesen.
                'input_hash' => $document->content_hash
                    ?? (Storage::disk($disk)->exists($document->file_path)
                        ? hash('sha256', Storage::disk($disk)->get($document->file_path))
                        : hash('sha256', $document->id)),
                'output' => [
                    'type' => $result['type'],
                    'confidence' => $result['confidence'],
                    'summary' => $result['summary'],
                    'match' => $match,
                ],
                'confidence' => $result['confidence'],
                'status' => 'suggested',
            ]);

            if ($document->customer_id) {
                $customer = Customer::find($document->customer_id);
                if ($customer) {
                    $intake->linkMatchingContract($document, $customer);
                }
            } elseif ($match && $match['tier'] === 'auto'
                && ! in_array($result['type'], Document::NEW_BUSINESS_TYPES, true)) {
                // Reine Ablage-Dokumente (Ausweis, SEPA, Gesundheitskarte ...)
                // duerfen bei eindeutigem Treffer automatisch zugeordnet werden.
                // NEUES Geschaeft (Beratungsprotokoll, Vertrag, Auftrag) NICHT:
                // es bleibt im Eingang mit dem Kunden-Vorschlag, damit der
                // Mitarbeiter den (ggf. zweiten) Vertrag anlegt - sonst
                // verschwindet das Dokument still in die Kundenakte.
                $customer = Customer::find($match['customer_id']);
                if ($customer && $intake->assignToCustomer($document, $customer, $document->uploaded_by, auto: true)) {
                    $intake->linkMatchingContract($document, $customer);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Dokument-Nachverarbeitung (Protokoll/Zuordnung) fehlgeschlagen ('.$document->id.'): '.$e->getMessage());
        }
    }

    /**
     * Fehler hier duerfen die Analyse nie kippen - der Abgleich ist eine
     * Zugabe, das Ergebnis selbst ist bereits bezahlt/gelesen.
     *
     * @param  array<string,mixed>  $extracted
     * @return list<array{customer_id: string, art: string, score: int, grund: string}>
     */
    private function kundenImText(DocumentAnalyzer $analyzer, array $extracted): array
    {
        try {
            return app(KundenImTextFinder::class)->finde(
                $analyzer->letzterGelesenerText(),
                ($extracted['bank'] ?? [])['iban'] ?? null,
            );
        } catch (\Throwable $e) {
            Log::warning('Kundenabgleich im Dokumenttext fehlgeschlagen ('.$this->documentId.'): '.$e->getMessage());
            return [];
        }
    }

    public function failed(?\Throwable $e): void
    {
        $document = Document::find($this->documentId);
        if ($document && in_array($document->ai_status, ['pending', 'processing'], true)) {
            $this->markFailed($document, $e?->getMessage() ?? 'Unbekannter Fehler.');
        }
    }

    private function markFailed(Document $document, string $message): void
    {
        Log::warning('Dokument-Analyse fehlgeschlagen ('.$document->id.'): '.$message);
        // Direktes Query-Update statt $document->update(): schlug zuvor das
        // Speichern des Analyse-Ergebnisses fehl, traegt das Modell noch
        // "dirty" verschluesselte Felder (ai_extracted/ai_summary), die ueber
        // save() erneut geschrieben wuerden und denselben Fehler ausloesen
        // wuerden. Der direkte Update schreibt nur die beiden Status-Spalten.
        Document::whereKey($document->id)->update([
            'ai_status' => 'failed',
            'ai_error' => mb_substr($message, 0, 300),
        ]);

        // Aktiver Hinweis an den zustaendigen Mitarbeiter - ein Fehler soll
        // nicht unbemerkt im Eingang liegen bleiben. Best effort.
        try {
            app(DocumentIntakeService::class)->notifyAnalysisFailed($document);
        } catch (\Throwable $e) {
            Log::warning('Fehler-Benachrichtigung fehlgeschlagen ('.$document->id.'): '.$e->getMessage());
        }
    }

    /** Erkannten Titel in einen gefahrlosen Dateinamen umwandeln. */
    private function safeFileName(string $title): string
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', $title));
        return $clean !== '' ? mb_substr($clean, 0, 80) : 'Dokument';
    }
}
