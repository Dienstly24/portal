<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\User;
use App\Services\Gkv\GkvBerechtigung;
use App\Services\Gkv\GkvKassenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GKV -> Einstellungen: globale GKV-Rechte je Mitarbeiter und die
 * Beschaeftigungsart (angestellt/frei). Nur admin. Kein eigenes
 * Benutzersystem - es sind die vorhandenen Konten (users).
 */
class GkvEinstellungenController extends Controller
{
    public function index()
    {
        $mitarbeiter = User::whereIn('role', ['manager', 'support', 'employee'])->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'email', 'role', 'beschaeftigungsart']);
        $erteilt = GkvBenutzerRecht::whereIn('user_id', $mitarbeiter->pluck('id'))->get()->groupBy('user_id')
            ->map(fn ($c) => $c->pluck('recht')->all());

        return view('admin.gkv.einstellungen', [
            'mitarbeiter' => $mitarbeiter, 'erteilt' => $erteilt,
            'rechte' => GkvBerechtigung::RECHTE, 'standard' => GkvBerechtigung::ROLLEN_STANDARD,
            'arten' => GkvBerechtigung::BESCHAEFTIGUNGSARTEN,
        ]);
    }

    public function speichern(Request $request, int $user, GkvKassenService $log)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $ma = User::whereIn('role', ['manager', 'support', 'employee'])->findOrFail($user);
        $data = $request->validate([
            'rechte' => 'nullable|array',
            'rechte.*' => 'string|in:'.implode(',', array_keys(GkvBerechtigung::RECHTE)),
            'beschaeftigungsart' => 'nullable|in:'.implode(',', array_keys(GkvBerechtigung::BESCHAEFTIGUNGSARTEN)),
        ]);
        // Rollen-Grundrechte werden nicht zusaetzlich gespeichert (sie gelten ohnehin).
        $standard = GkvBerechtigung::ROLLEN_STANDARD[$ma->role] ?? [];
        $neu = array_values(array_diff(array_unique((array) ($data['rechte'] ?? [])), $standard));
        sort($neu);
        $alt = GkvBerechtigung::erteilt($ma);
        sort($alt);
        $artAlt = $ma->beschaeftigungsart;
        $artNeu = $data['beschaeftigungsart'] ?? null;

        if ($alt === $neu && $artAlt === $artNeu) {
            return back()->with('success', 'Keine Änderung.');
        }
        DB::transaction(function () use ($ma, $alt, $neu, $artNeu, $request) {
            GkvBenutzerRecht::where('user_id', $ma->id)->whereNotIn('recht', $neu)->delete();
            foreach (array_diff($neu, $alt) as $r) {
                GkvBenutzerRecht::create(['user_id' => $ma->id, 'recht' => $r, 'erteilt_von' => $request->user()->id]);
            }
            $ma->forceFill(['beschaeftigungsart' => $artNeu])->save();
        });
        $log->log(null, $request->user(), 'rechte', 'benutzer_rechte',
            ['user_id' => $ma->id, 'rechte' => $alt, 'beschaeftigungsart' => $artAlt],
            ['user_id' => $ma->id, 'rechte' => $neu, 'beschaeftigungsart' => $artNeu], null, $ma->id);

        return back()->with('success', 'Rechte für '.$ma->name.' gespeichert.');
    }
}
