<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Partner;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use Illuminate\Http\Request;

/** Partnerportal-Seite "GKV-Antraege" (Web-Oberflaeche zu den JSON-Endpunkten). */
class GkvPartnerController extends Controller
{
    public function index(Request $request)
    {
        $partner = Partner::where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_if(! $partner, 403, 'Kein aktives Partnerprofil.');
        $antraege = GkvAntrag::sichtbarFuer($request->user())->with(['krankenkasse:id,name', 'customer.user:id,name'])
            ->orderByDesc('id')->paginate(30);
        $kunden = $partner->customers()->with('user:id,name')->orderBy('customer_number')->limit(500)->get();
        $kassen = GkvKrankenkasse::where('aktiv', true)->orderBy('name')->get(['id', 'uuid', 'name']);

        return view('partner.gkv', compact('partner', 'antraege', 'kunden', 'kassen'));
    }

    public function store(Request $request, GkvAntragService $service)
    {
        $data = $request->validate([
            'kunde_uuid' => 'required|uuid', 'krankenkasse_uuid' => 'required|uuid',
            'beginn_datum' => 'nullable|date|after_or_equal:today', 'bemerkung' => 'nullable|string|max:500',
        ]);
        $partner = Partner::where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_if(! $partner, 403);
        $kunde = $partner->customers()->whereKey($data['kunde_uuid'])->first();
        $kasse = GkvKrankenkasse::where('uuid', $data['krankenkasse_uuid'])->where('aktiv', true)->first();
        if (! $kunde || ! $kasse) {
            return back()->with('error', 'Kunde oder Kasse nicht gefunden.');
        }
        try {
            $antrag = $service->anlegen($request->user(), $kunde, $kasse, array_filter(['bemerkung' => $data['bemerkung'] ?? null]));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! empty($data['beginn_datum'])) {
            $antrag->beginn_datum = $data['beginn_datum'];
            $antrag->save();
        }

        return back()->with('success', 'Antrag '.$antrag->vorgangsnummer.' eingereicht.');
    }
}
