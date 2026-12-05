<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKundenerfassungService;
use App\Services\Gkv\GkvKundenzuordnungService;
use Illuminate\Http\Request;

/**
 * Interne Kundenzuordnung (Abschnitt 29 E): offene Pruefungen und die
 * vollstaendige Historie, wer welche Erfassung welchem Kunden zugeordnet
 * hat. Nur fuer Personal mit "alle Kunden sehen" + gkv.manage_kundenzuordnung.
 */
class GkvZuordnungenController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(GkvKundenerfassungService::darfZuordnungSehen($request->user()), 403);
        $filter = (string) $request->query('filter', 'offen');
        $zuordnungen = GkvKundenzuordnung::with(['antrag:id,uuid,vorgangsnummer,customer_id,krankenkasse_id,status', 'antrag.krankenkasse:id,name', 'erfasser:id,name,beschaeftigungsart', 'entscheider:id,name', 'kunde.user:id,name'])
            ->when($filter === 'offen', fn ($q) => $q->where('status', 'offen'))
            ->when($filter === 'verdeckt', fn ($q) => $q->whereIn('art', ['bestand_automatisch', 'pruefung']))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $kandidatenKunden = Customer::with('user:id,name')
            ->whereIn('id', $zuordnungen->getCollection()->flatMap(fn ($z) => array_column((array) ($z->kandidaten ?? []), 'kunde_id'))->unique()->values())
            ->get()->keyBy('id');
        $offen = GkvKundenzuordnung::where('status', 'offen')->count();

        return view('admin.gkv.zuordnungen', compact('zuordnungen', 'kandidatenKunden', 'filter', 'offen'));
    }

    public function entscheiden(Request $request, int $id, GkvKundenzuordnungService $service)
    {
        abort_unless(GkvKundenerfassungService::darfZuordnungSehen($request->user()), 403);
        $z = GkvKundenzuordnung::findOrFail($id);
        $data = $request->validate([
            'entscheidung' => 'required|in:gleiche_person,andere_person',
            'kunde_id' => 'nullable|string|max:36',
            'notiz' => 'required|string|max:2000',
            'zustaendig' => 'nullable|boolean',
            'sperr_begruendung' => 'nullable|string|max:1000',
        ]);
        try {
            $service->entscheiden($z, $request->user(), $data['entscheidung'], $data['kunde_id'] ?? null, $data['notiz'],
                $request->boolean('zustaendig'), $data['sperr_begruendung'] ?? null);
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Zuordnung entschieden.');
    }
}
