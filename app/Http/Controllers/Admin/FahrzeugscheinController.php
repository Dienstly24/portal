<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Services\Ai\TemplateParsers\FahrzeugscheinParser;
use App\Services\DocumentIntake\DocumentIntakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fahrzeugschein im Dokumenten-Eingang (Betreiber-Vorgabe 08.12.2026,
 * KI-149): gelesen werden nur Fahrzeugdaten, gesucht wird ueber die FIN,
 * zugeordnet wird erst nach BESTAETIGUNG.
 *
 * - `zuordnen`: "Soll das Fahrzeug diesem Kunden zugeordnet werden?" -> Ja.
 *   Der Kunde muss ein Fahrzeug mit DERSELBEN FIN haben; dann gehen alle
 *   Felder des Scheins in dieses Fahrzeug (Version History).
 * - `fahrzeugAnlegen`: "Neues Fahrzeug anlegen" - ordnet das Dokument dem
 *   gewaehlten Kunden zu und oeffnet das Vertragsformular (Kfz) mit den
 *   Feldern des Scheins vorausgefuellt. Angelegt wird erst beim Speichern.
 *
 * Kennzeichen und Halterdaten fasst keiner der beiden Wege an.
 */
class FahrzeugscheinController extends Controller
{
    public function __construct(private DocumentIntakeService $intake) {}

    public function zuordnen(Request $request, string $id): JsonResponse
    {
        [$document, $customer] = $this->authorizeDokumentUndKunde($request, $id);

        $vin = $this->intake->kfzAusDokument($document)['vin'] ?? null;
        if ($this->intake->fahrzeugeMitFin($customer, $vin)->isEmpty()) {
            return response()->json(['message' => 'Dieser Kunde hat kein Fahrzeug mit dieser FIN. Bitte "Neues Fahrzeug anlegen" waehlen.'], 422);
        }
        if (! $this->zuweisen($document, $customer)) {
            return response()->json(['message' => 'Dokument wurde soeben einem anderen Kunden zugeordnet.'], 422);
        }

        $ergebnis = $this->intake->fahrzeugscheinUebernehmen($document, $customer, auth()->id());
        $this->entscheidung($document);
        ActivityLog::record('fahrzeugschein_zugeordnet', 'customer', $customer->id, [
            'document_id' => (string) $document->id,
            'fahrzeuge' => $ergebnis['fahrzeuge'],
            'felder' => $ergebnis['felder'],
        ]);

        $labels = array_map(fn ($f) => FahrzeugscheinParser::BESCHRIFTUNGEN[$f] ?? $f, $ergebnis['felder']);

        return response()->json([
            'ok' => true,
            'customer_url' => route('admin.customer', $customer->id).'#tab-dokumente',
            'customer_name' => $customer->user->name ?? $customer->customer_number,
            'contract_id' => $ergebnis['contract_id'],
            'felder' => $labels,
            'message' => $labels === []
                ? 'Zugeordnet - die Fahrzeugdaten waren bereits aktuell.'
                : 'Zugeordnet - aktualisiert: '.implode(', ', $labels).'.',
        ]);
    }

    public function fahrzeugAnlegen(Request $request, string $id): JsonResponse
    {
        [$document, $customer] = $this->authorizeDokumentUndKunde($request, $id);

        if (! $this->zuweisen($document, $customer)) {
            return response()->json(['message' => 'Dokument wurde soeben einem anderen Kunden zugeordnet.'], 422);
        }
        $this->entscheidung($document);
        ActivityLog::record('fahrzeugschein_fahrzeug_anlegen', 'customer', $customer->id, [
            'document_id' => (string) $document->id,
        ]);

        return response()->json([
            'ok' => true,
            'redirect' => route('admin.contract.create', [
                'customerId' => $customer->id, 'type' => 'kfz', 'aus_dokument' => $document->id,
            ]),
        ]);
    }

    /** @return array{0: Document, 1: Customer} */
    private function authorizeDokumentUndKunde(Request $request, string $id): array
    {
        $document = Document::findOrFail($id);
        $user = auth()->user();
        if ($document->customer_id) {
            abort_unless($user->canAccessCustomer($document->customer_id), 403);
        } else {
            abort_unless($user->canSeeAllCustomers() || (int) $document->uploaded_by === (int) $user->id, 403);
        }
        abort_unless($document->ai_type === 'fahrzeugschein', 422, 'Kein Fahrzeugschein.');

        $data = $request->validate(['customer_id' => 'required|uuid']);
        $customer = Customer::findOrFail($data['customer_id']);
        abort_unless($user->canAccessCustomer($customer->id), 403);
        abort_if($document->customer_id && (string) $document->customer_id !== (string) $customer->id, 422,
            'Dokument ist bereits einem anderen Kunden zugeordnet.');

        return [$document, $customer];
    }

    private function zuweisen(Document $document, Customer $customer): bool
    {
        return $document->customer_id
            || $this->intake->assignToCustomer($document, $customer, auth()->id());
    }

    private function entscheidung(Document $document): void
    {
        $document->aiDecisions()->where('status', 'suggested')->latest()->first()?->update([
            'status' => 'accepted', 'decided_by' => auth()->id(), 'decided_at' => now(),
        ]);
    }
}
