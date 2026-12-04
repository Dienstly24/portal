<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\KundenZugriff;
use App\Models\Partner;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GKV-Endpunkte des Partnerportals (Betreiber-Entscheidung 04.12.2026):
 * - NIE interne IDs, immer UUID
 * - Dokumente nur als signierter Link (5 Minuten)
 * - jeder Zugriff steht im kunden_zugriffslog
 * - ein Partner sieht nur die Kunden SEINER Partnerfirma
 * Nie enthalten: Vermittler-ID, Kassen-Kontakte, interne Notizen, Bearbeiter.
 */
class GkvPartnerApiController extends Controller
{
    public function kassen(): JsonResponse
    {
        return response()->json(['daten' => GkvKrankenkasse::where('aktiv', true)->orderBy('name')->get()
            ->map(fn ($k) => ['uuid' => $k->uuid, 'name' => $k->name])->values()]);
    }

    public function kunden(Request $request): JsonResponse
    {
        $partner = $this->partner($request);
        $seite = $partner->customers()->with('user:id,name')->orderBy('customer_number')->paginate(50);

        return response()->json([
            'daten' => collect($seite->items())->map(fn (Customer $c) => [
                'uuid' => (string) $c->id, 'kundennummer' => $c->customer_number, 'name' => $c->user?->name,
            ])->values(),
            'seite' => $seite->currentPage(), 'seiten' => $seite->lastPage(), 'gesamt' => $seite->total(),
        ]);
    }

    public function kunde(Request $request, string $uuid): JsonResponse
    {
        $kunde = $this->kundeDesPartners($request, $uuid);
        KundenZugriff::protokolliere($request->user(), $kunde->id, 'view');

        return response()->json(['daten' => [
            'uuid' => (string) $kunde->id,
            'kundennummer' => $kunde->customer_number,
            'name' => $kunde->user?->name,
            'geburtsdatum' => $kunde->birth_date ? substr((string) $kunde->birth_date, 0, 10) : null,
            'ort' => $kunde->address_city,
            'antraege' => GkvAntrag::sichtbarFuer($request->user())->where('customer_id', $kunde->id)
                ->with('krankenkasse:id,name')->orderByDesc('id')->get()->map(fn ($a) => $this->antragKurz($a))->values(),
        ]]);
    }

    public function antragAnlegen(Request $request, GkvAntragService $service): JsonResponse
    {
        $data = $request->validate([
            'kunde_uuid' => 'required|uuid', 'krankenkasse_uuid' => 'required|uuid',
            'beginn_datum' => 'nullable|date|after_or_equal:today', 'daten' => 'nullable|array', 'daten.*' => 'nullable|string|max:500',
        ]);
        $kunde = $this->kundeDesPartners($request, $data['kunde_uuid']);
        $kasse = GkvKrankenkasse::where('uuid', $data['krankenkasse_uuid'])->where('aktiv', true)->first();
        if (! $kasse) {
            return response()->json(['fehler' => 'Kasse nicht gefunden.'], 404);
        }
        $daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));
        try {
            $antrag = $service->anlegen($request->user(), $kunde, $kasse, $daten);
        } catch (GkvFehler $e) {
            return response()->json(['fehler' => $e->getMessage()], 422);
        }
        if (! empty($data['beginn_datum'])) {
            $antrag->beginn_datum = $data['beginn_datum'];
            $antrag->save();
        }

        return response()->json(['daten' => $this->antragKurz($antrag->fresh('krankenkasse'))], 201);
    }

    public function antrag(Request $request, string $uuid): JsonResponse
    {
        $antrag = $this->antragDesPartners($request, $uuid);
        KundenZugriff::protokolliere($request->user(), $antrag->customer_id, 'view', $antrag->id);
        $d = $this->antragKurz($antrag);
        $d['dokumente'] = $antrag->pdfDokument ? [['uuid' => (string) $antrag->pdfDokument->id, 'name' => $antrag->pdfDokument->file_name]] : [];

        return response()->json(['daten' => $d]);
    }

    public function download(Request $request, string $uuid): JsonResponse
    {
        $doc = Document::find($uuid);
        $antrag = $doc ? GkvAntrag::sichtbarFuer($request->user())->where('pdf_dokument_id', $doc->id)->first() : null;
        if (! $antrag) {
            KundenZugriff::protokolliere($request->user(), null, 'fremdzugriff');

            return response()->json(['fehler' => 'Nicht gefunden.'], 404);
        }
        $minuten = (int) config('dienstly24.download_minuten', 5);

        return response()->json(['daten' => [
            'url' => GkvAntragController::downloadUrl($doc, $request->user()),
            'gueltig_bis' => now()->addMinutes($minuten)->toIso8601String(),
        ]]);
    }

    /** @return array<string, mixed> */
    private function antragKurz(GkvAntrag $a): array
    {
        return [
            'uuid' => $a->uuid, 'vorgangsnummer' => $a->vorgangsnummer,
            'kasse' => $a->krankenkasse?->name,
            'status' => GkvAntrag::PARTNER_STATUS[$a->status] ?? 'In Bearbeitung',
            'beginn_datum' => $a->beginn_datum?->format('Y-m-d'),
            'angelegt_am' => $a->created_at?->toIso8601String(),
        ];
    }

    private function partner(Request $request): Partner
    {
        $p = Partner::where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_if(! $p, 403, 'Kein aktives Partnerprofil.');

        return $p;
    }

    private function kundeDesPartners(Request $request, string $uuid): Customer
    {
        $kunde = $this->partner($request)->customers()->with('user:id,name')->whereKey($uuid)->first();
        if (! $kunde) {
            KundenZugriff::protokolliere($request->user(), Customer::whereKey($uuid)->exists() ? $uuid : null, 'fremdzugriff');
            abort(404);
        }

        return $kunde;
    }

    private function antragDesPartners(Request $request, string $uuid): GkvAntrag
    {
        $a = GkvAntrag::sichtbarFuer($request->user())->with(['krankenkasse:id,name', 'pdfDokument'])->where('uuid', $uuid)->first();
        if (! $a) {
            KundenZugriff::protokolliere($request->user(), null, 'fremdzugriff');
            abort(404);
        }

        return $a;
    }
}
