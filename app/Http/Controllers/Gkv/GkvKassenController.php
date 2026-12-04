<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKasseRecht;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvTarif;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\User;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Interface C - Kassen-Verwaltung (nur admin): Stammdaten, Kontakte,
 * Vermittler-IDs, Rechte, Tarife, Formulare mit Fassungen und Pflichttest.
 */
class GkvKassenController extends Controller
{
    public function index()
    {
        $kassen = GkvKrankenkasse::withCount('tarife')->orderBy('name')->get();

        return view('admin.gkv.kassen', compact('kassen'));
    }

    public function show(int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $kontakte = GkvKassenKontakt::where('krankenkasse_id', $id)->orderByDesc('aktiv')->orderBy('rolle')->get();
        $nummern = GkvVermittlernummer::where('krankenkasse_id', $id)->orderByDesc('aktiv')->get();
        $rechte = GkvKasseRecht::where('krankenkasse_id', $id)->get()->keyBy('user_id');
        $mitarbeiter = User::whereIn('role', ['manager', 'support', 'employee'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']);
        $alleMitarbeiter = User::whereIn('role', ['admin', 'manager', 'support', 'employee'])->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $partnerKonten = User::where('role', 'partner')->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $tarife = GkvTarif::where('krankenkasse_id', $id)->orderByDesc('aktiv')->orderBy('name')->get();
        $formulare = GkvFormular::with(['versionen.tests'])->where('krankenkasse_id', $id)->get();

        return view('admin.gkv.kasse', compact('kasse', 'kontakte', 'nummern', 'rechte', 'mitarbeiter', 'alleMitarbeiter', 'partnerKonten', 'tarife', 'formulare'));
    }

    public function update(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'kurzname' => 'nullable|string|max:50',
            'ik_nummer' => 'nullable|digits:9', 'versandweg' => 'required|in:'.implode(',', GkvKrankenkasse::VERSANDWEGE),
            'antrag_email' => 'nullable|email|max:255', 'portal_url' => 'nullable|url:https|max:255',
            'zustaendig_user_id' => 'nullable|integer|exists:users,id', 'aktiv' => 'nullable|boolean',
            'config' => 'nullable|string|max:5000',
        ]);
        $config = null;
        if (trim((string) ($data['config'] ?? '')) !== '') {
            $config = json_decode((string) $data['config'], true);
            if (! is_array($config)) {
                return back()->withInput()->with('error', 'Konfiguration ist kein gueltiges JSON.');
            }
        }
        $data['aktiv'] = $request->boolean('aktiv');
        $data['config'] = $config;
        $kasse->fill($data)->save();

        return back()->with('success', 'Kasse gespeichert.');
    }

    public function kontakt(Request $request, int $id)
    {
        GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'name' => 'nullable|string|max:150', 'email' => 'nullable|email|max:255', 'telefon' => 'nullable|string|max:50',
            'rolle' => 'required|in:'.implode(',', array_keys(GkvKassenKontakt::ROLLEN)), 'region' => 'nullable|string|max:100',
            'notiz' => 'nullable|string|max:500',
        ]);
        GkvKassenKontakt::create($data + ['krankenkasse_id' => $id, 'aktiv' => true]);

        return back()->with('success', 'Kontakt angelegt.');
    }

    public function kontaktUmschalten(int $id, int $kontakt)
    {
        $k = GkvKassenKontakt::where('krankenkasse_id', $id)->findOrFail($kontakt);
        $k->aktiv = ! $k->aktiv;
        $k->save();

        return back()->with('success', $k->aktiv ? 'Kontakt aktiviert.' : 'Kontakt deaktiviert.');
    }

    public function vermittlernummer(Request $request, int $id)
    {
        GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'inhaber_type' => 'required|in:'.implode(',', GkvVermittlernummer::TYPEN),
            'inhaber_id' => 'nullable|integer|exists:users,id', 'vermittler_id' => 'required|string|max:100',
        ]);
        // Eine aktive Nummer je Inhaber: die alte wird deaktiviert, nie ueberschrieben
        try {
            $alt = GkvVermittlernummer::where('krankenkasse_id', $id)->where('inhaber_type', $data['inhaber_type'])
                ->where('inhaber_id', $data['inhaber_type'] === 'firma' ? null : $data['inhaber_id'])->first();
            if ($alt) {
                $alt->fill(['vermittler_id' => $data['vermittler_id'], 'aktiv' => true])->save();
            } else {
                GkvVermittlernummer::create($data + ['krankenkasse_id' => $id, 'aktiv' => true]);
            }
        } catch (\LogicException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Vermittler-ID gespeichert. Neue Antraege nutzen sie, bestehende behalten ihre.');
    }

    public function vermittlernummerUmschalten(int $id, int $nummer)
    {
        $n = GkvVermittlernummer::where('krankenkasse_id', $id)->findOrFail($nummer);
        $n->aktiv = ! $n->aktiv;
        $n->save();

        return back()->with('success', 'Vermittler-ID '.($n->aktiv ? 'aktiviert' : 'deaktiviert').'.');
    }

    public function rechte(Request $request, int $id)
    {
        GkvKrankenkasse::findOrFail($id);
        $eingabe = (array) $request->input('rechte', []);
        $ids = User::whereIn('role', ['manager', 'support', 'employee'])->pluck('id')->all();
        foreach ($ids as $uid) {
            $r = (array) ($eingabe[$uid] ?? []);
            $werte = ['darf_erstellen' => ! empty($r['erstellen']), 'darf_senden' => ! empty($r['senden']), 'darf_genehmigen' => ! empty($r['genehmigen'])];
            if (in_array(true, $werte, true)) {
                GkvKasseRecht::updateOrCreate(['user_id' => $uid, 'krankenkasse_id' => $id], $werte);
            } else {
                GkvKasseRecht::where('user_id', $uid)->where('krankenkasse_id', $id)->delete();
            }
        }

        return back()->with('success', 'Rechte gespeichert.');
    }

    public function tarif(Request $request, int $id)
    {
        GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'zusatzbeitrag_prozent' => 'nullable|numeric|min:0|max:10',
            'gueltig_ab' => 'nullable|date', 'gueltig_bis' => 'nullable|date|after_or_equal:gueltig_ab',
        ]);
        GkvTarif::create($data + ['krankenkasse_id' => $id, 'aktiv' => true]);

        return back()->with('success', 'Tarif angelegt.');
    }

    public function tarifUmschalten(int $id, int $tarif)
    {
        $t = GkvTarif::where('krankenkasse_id', $id)->findOrFail($tarif);
        $t->aktiv = ! $t->aktiv;
        $t->save();

        return back()->with('success', 'Tarif '.($t->aktiv ? 'aktiviert' : 'deaktiviert').'.');
    }

    public function formularVersion(Request $request, int $id, GkvFormularService $service)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'bezeichnung' => 'required|string|max:150', 'form_type' => 'nullable|string|max:40|alpha_dash',
            'pdf' => 'required|file|mimes:pdf|max:20480', 'pdf_typ' => 'required|in:acroform,flach,scan',
            'field_mapping' => 'required|string|max:100000', 'version_date' => 'nullable|date', 'notiz' => 'nullable|string|max:500',
        ]);
        $mapping = json_decode($data['field_mapping'], true);
        if (! is_array($mapping)) {
            return back()->withInput()->with('error', 'Das Feld-Mapping ist kein gueltiges JSON.');
        }
        try {
            $formular = $service->formular($kasse, ($data['form_type'] ?? null) ?: 'mitgliedsantrag', $data['bezeichnung'], $request->user());
            $v = $service->neueVersion($formular, (string) file_get_contents($request->file('pdf')->getRealPath()), $mapping,
                $data['pdf_typ'], $request->user(), $data['notiz'] ?? null, $data['version_date'] ?? null);
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Fassung v'.$v->version_nr.' gespeichert. Vor dem Aktivieren: Probelauf herunterladen und Test erfassen.');
    }

    public function probelauf(Request $request, int $id, int $version, GkvFormularService $service)
    {
        $v = $this->version($id, $version);
        try {
            $r = $service->probelauf($v);
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }
        Cache::put('gkv-probelauf-leer:'.$v->id.':'.$request->user()->id, $r['leere_felder'], now()->addHour());

        return response($r['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Probelauf-v'.$v->version_nr.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function test(Request $request, int $id, int $version, GkvFormularService $service)
    {
        $v = $this->version($id, $version);
        $data = $request->validate(['ergebnis' => 'required|in:ok,fehler', 'notiz' => 'nullable|string|max:2000']);
        try {
            $service->testErfassen($v, $request->user(), $data['ergebnis'], $data['notiz'] ?? null,
                (array) Cache::get('gkv-probelauf-leer:'.$v->id.':'.$request->user()->id, []));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Testergebnis erfasst.');
    }

    public function aktivieren(Request $request, int $id, int $version, GkvFormularService $service)
    {
        $v = $this->version($id, $version);
        try {
            $service->aktivieren($v, $request->user());
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Fassung v'.$v->version_nr.' ist aktiv - gilt fuer NEUE Antraege.');
    }

    private function version(int $kasseId, int $versionId): GkvFormularVersion
    {
        $v = GkvFormularVersion::with('formular')->findOrFail($versionId);
        abort_unless((int) $v->formular->krankenkasse_id === $kasseId, 404);

        return $v;
    }
}
