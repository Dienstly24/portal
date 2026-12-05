<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\KundenZugriff;
use App\Models\Partner;
use App\Services\Gkv\GkvAntragPruefung;
use App\Services\Gkv\GkvDokumentService;
use App\Services\Gkv\GkvErfassung;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKundenerfassungService;
use App\Services\Gkv\GkvMoeglichesDuplikat;
use App\Services\Gkv\GkvUnterlagen;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use Illuminate\Http\Request;

/**
 * Partnerportal "GKV-Antraege". Ein Partner sieht nur die Kunden seiner
 * Partnerfirma und die eigenen Antraege - und arbeitet bei einer neuen
 * Person nur mit den Daten, die er selbst erfasst (Abschnitt 29): ob sie
 * schon Kunde von Dienstly24 ist, erfaehrt er nicht.
 */
class GkvPartnerController extends Controller
{
    public function index(Request $request)
    {
        $partner = $this->partner($request);
        $antraege = GkvAntrag::sichtbarFuer($request->user())->with(['krankenkasse:id,name'])
            ->orderByDesc('id')->paginate(30);
        $kunden = $partner->customers()->with('user:id,name')->orderBy('customer_number')->limit(500)->get();
        $kassen = GkvKrankenkasse::where('aktiv', true)->orderBy('name')->get(['id', 'uuid', 'name']);

        return view('partner.gkv', compact('partner', 'antraege', 'kunden', 'kassen'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'kunde_uuid' => 'required|uuid', 'krankenkasse_uuid' => 'required|uuid',
            'beginn_datum' => 'nullable|date|after_or_equal:today', 'bemerkung' => 'nullable|string|max:500',
        ]);
        $partner = $this->partner($request);
        $kunde = $partner->customers()->whereKey($data['kunde_uuid'])->first();
        $kasse = GkvKrankenkasse::where('uuid', $data['krankenkasse_uuid'])->where('aktiv', true)->first();
        if (! $kunde || ! $kasse) {
            return back()->with('error', 'Kunde oder Kasse nicht gefunden.');
        }
        try {
            $antrag = app(GkvKundenerfassungService::class)->mitBestandskunde($request->user(), (string) $kunde->id, $kasse,
                array_filter(['bemerkung' => $data['bemerkung'] ?? null]));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! empty($data['beginn_datum'])) {
            $antrag->beginn_datum = $data['beginn_datum'];
            $antrag->save();
        }

        return back()->with('success', 'Antrag '.$antrag->vorgangsnummer.' eingereicht.');
    }

    /** Neue Person erfassen - gleiche Antwort, ob bekannt oder nicht. */
    public function erfassen(Request $request, GkvKundenerfassungService $service)
    {
        $data = $request->validate([
            'krankenkasse_uuid' => 'required|uuid',
            'beginn_datum' => 'nullable|date|after_or_equal:today',
            'daten' => 'array', 'daten.*' => 'nullable|string|max:500',
            'andere_person' => 'nullable|boolean', 'andere_person_grund' => 'nullable|string|max:2000',
        ] + GkvErfassung::regeln());
        $this->partner($request);
        $kasse = GkvKrankenkasse::where('uuid', $data['krankenkasse_uuid'])->where('aktiv', true)->first();
        if (! $kasse) {
            return back()->withInput()->with('error', 'Kasse nicht gefunden.');
        }
        $daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));
        try {
            $antrag = $service->erfassen($request->user(), GkvErfassung::normalisiere((array) $data['person'], (array) ($data['familie'] ?? [])),
                $kasse, $daten, null, (bool) ($data['andere_person'] ?? false), $data['andere_person_grund'] ?? null);
        } catch (GkvMoeglichesDuplikat $e) {
            // nur EIGENE Kunden des Partners - fremde erfaehrt er nie
            return back()->withInput()->with('warning', $e->getMessage())->with('duplikate', array_map(fn ($t) => [
                'id' => (string) $t['kunde']->id, 'name' => $t['kunde']->user?->name, 'nummer' => $t['kunde']->customer_number,
            ], $e->treffer));
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! empty($data['beginn_datum'])) {
            $antrag->beginn_datum = $data['beginn_datum'];
            $antrag->save();
        }

        return redirect()->route('partner.gkv.show', $antrag->uuid)->with('success', 'Antrag '.$antrag->vorgangsnummer.' angelegt.');
    }

    public function show(Request $request, string $uuid)
    {
        $partner = $this->partner($request);
        $antrag = $this->antrag($request, $uuid);
        $antrag->load(['krankenkasse:id,name,versandweg,config', 'dokumente.dokument']);
        $user = $request->user();
        KundenZugriff::protokolliere($user, $antrag->customer_id, 'view', $antrag->id);
        // Vorgangsberechtigung: nur die EIGENEN Uploads zaehlen (auch fuer
        // "was fehlt") - intern ergaenzte Unterlagen bleiben unsichtbar.
        $pruefung = GkvAntragPruefung::fuer($antrag, (int) $user->id);
        $anhaenge = collect($pruefung['anhaenge']);
        // Nur ausdruecklich an den Erfasser gerichtete Rueckmeldungen
        $rueckmeldungen = $antrag->verlauf()->where('fuer_erfasser', true)->orderByDesc('id')->get(['created_at', 'notiz']);

        return view('partner.gkv_antrag', compact('partner', 'antrag', 'pruefung', 'anhaenge', 'rueckmeldungen'));
    }

    public function hochladen(Request $request, string $uuid, GkvDokumentService $service)
    {
        $this->partner($request);
        $antrag = $this->antrag($request, $uuid);
        $request->validate([
            'dateien' => 'required|array|min:1|max:10',
            'dateien.*' => 'required|file|max:15360|mimes:pdf,jpg,jpeg,png',
            'dokumenttyp' => 'nullable|in:'.implode(',', array_keys(GkvUnterlagen::TYPEN)),
        ]);
        try {
            $service->hochladen($antrag, $request->user(), array_values((array) $request->file('dateien')), $request->input('dokumenttyp'));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Datei(en) hochgeladen. Dienstly24 prüft die Unterlagen vor dem Versand.');
    }

    private function partner(Request $request): Partner
    {
        $p = Partner::where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_if(! $p, 403, 'Kein aktives Partnerprofil.');

        return $p;
    }

    private function antrag(Request $request, string $uuid): GkvAntrag
    {
        $a = GkvAntrag::sichtbarFuer($request->user())->where('uuid', $uuid)->first();
        if (! $a) {
            KundenZugriff::protokolliere($request->user(), null, 'fremdzugriff');
            abort(404);
        }

        return $a;
    }
}
