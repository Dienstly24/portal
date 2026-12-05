<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvKrankenkasse;
use App\Services\Gkv\GkvKassenBereitschaft;
use Illuminate\Http\Request;

/**
 * "Erweiterte Einstellungen" der GKV-Zentrale (UX-Vereinfachung 05.12.2026):
 * zwei REIN LESENDE Sammelansichten ueber alle Kassen. Gepflegt wird
 * weiterhin in der jeweiligen Kassen-Akte - hier gibt es keinen Knopf, der
 * etwas veraendert, und damit auch keinen zweiten Schreibweg.
 *
 * Rechte wie in der Kassen-Akte: den Versand sieht, wer Kontakte/Versand
 * pflegen darf (Route can:gkv.manage_contacts); den Verlauf, wer den Reiter
 * "Änderungsverlauf" sehen darf (manage_companies ODER manage_vermittler_id).
 */
class GkvVerwaltungController extends Controller
{
    public function versand()
    {
        $kassen = GkvKrankenkasse::with('zustaendig:id,name')->orderByDesc('aktiv')->orderBy('name')->get()
            ->map(fn (GkvKrankenkasse $k) => [
                'kasse' => $k,
                'empfaenger' => $k->kontaktFuer('antrag')->email ?? ($k->antrag_email ?: null),
                'kontakte' => $k->kontakte()->where('aktiv', true)->count(),
                'versandFehlt' => GkvKassenBereitschaft::schritte($k)[3]['fehlt'],
            ]);

        return view('admin.gkv.versand', compact('kassen'));
    }

    public function verlauf(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('gkv.manage_companies') || $user->can('gkv.manage_vermittler_id'), 403);

        $bereich = (string) $request->query('bereich', '');
        $eintraege = GkvAenderung::with(['user:id,name', 'krankenkasse:id,name'])
            ->when(isset(GkvAenderung::BEREICHE[$bereich]), fn ($q) => $q->where('bereich', $bereich))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('admin.gkv.verlauf', compact('eintraege', 'bereich'));
    }
}
