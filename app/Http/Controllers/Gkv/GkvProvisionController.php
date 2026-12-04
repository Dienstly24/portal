<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvProvisionAbgleich;
use App\Models\Gkv\GkvProvisionImport;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvProvisionService;
use Illuminate\Http\Request;

/** Provisions-Eingang GKV - nur mit provisionen-verwalten (Route-Middleware). */
class GkvProvisionController extends Controller
{
    public function index()
    {
        $kassen = GkvKrankenkasse::orderBy('name')->get(['id', 'name']);
        $importe = GkvProvisionImport::with('krankenkasse:id,name')->withCount([
            'zeilen as offen_count' => fn ($q) => $q->whereNotIn('status', ['bestaetigt', 'abgelehnt']),
        ])->orderByDesc('id')->limit(50)->get();

        return view('admin.gkv.provisionen', compact('kassen', 'importe'));
    }

    public function import(Request $request, GkvProvisionService $service)
    {
        $data = $request->validate([
            'krankenkasse_id' => 'required|integer|exists:gkv_krankenkassen,id',
            'monat' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'datei' => 'required|file|mimes:csv,txt,pdf|max:10240',
        ]);
        try {
            $import = $service->importieren(GkvKrankenkasse::findOrFail($data['krankenkasse_id']), $data['monat'],
                (string) file_get_contents($request->file('datei')->getRealPath()), $request->file('datei')->getClientOriginalName(), $request->user());
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.gkv.provisionen.show', $import->id)->with('success', $import->anzahl_zeilen.' Zeilen eingelesen - jede Zuordnung bitte bestaetigen.');
    }

    public function show(int $id, GkvProvisionService $service)
    {
        $import = GkvProvisionImport::with(['krankenkasse', 'zeilen.antrag.customer.user'])->findOrFail($id);
        $duplikate = [];
        foreach ($import->zeilen as $z) {
            if ($z->matched_antrag_id && $z->status !== 'bestaetigt' && $service->duplikat((int) $z->matched_antrag_id, $import->monat)) {
                $duplikate[$z->id] = true;
            }
        }

        return view('admin.gkv.provision_import', compact('import', 'duplikate'));
    }

    public function bestaetigen(Request $request, int $zeile, GkvProvisionService $service)
    {
        $data = $request->validate([
            'vorgangsnummer' => ['nullable', 'regex:/^GKV-\d{4}-\d{5}$/i'],
            'trotz_duplikat' => 'nullable|boolean',
        ]);
        $z = GkvProvisionAbgleich::with('import')->findOrFail($zeile);
        $antragId = $z->matched_antrag_id;
        if (! empty($data['vorgangsnummer'])) {
            $antragId = GkvAntrag::where('vorgangsnummer', strtoupper($data['vorgangsnummer']))->value('id');
        }
        if (! $antragId) {
            return back()->with('error', 'Bitte eine Vorgangsnummer angeben - ohne Antrag keine Bestaetigung.');
        }
        try {
            $service->bestaetigen($z, (int) $antragId, $request->user(), $request->boolean('trotz_duplikat'));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Zeile '.$z->zeile.' bestaetigt.');
    }

    public function ablehnen(Request $request, int $zeile, GkvProvisionService $service)
    {
        $data = $request->validate(['notiz' => 'required|string|max:200']);
        try {
            $service->ablehnen(GkvProvisionAbgleich::with('import')->findOrFail($zeile), $request->user(), $data['notiz']);
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Zeile abgelehnt.');
    }
}
