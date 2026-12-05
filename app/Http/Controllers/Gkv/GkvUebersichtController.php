<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\SicherheitsAlarm;
use App\Services\Gkv\GkvKassenBereitschaft;
use App\Services\Gkv\GkvPostfachService;
use Illuminate\Http\Request;

/**
 * GKV-Zentrale: Startseite des Bereichs. Rollenabhaengig - Mitarbeiter
 * sehen nur die Zahlen IHRER Antraege (GkvAntrag::sichtbarFuer), die
 * Verwaltungskacheln (Kassen-Einrichtung, Formulare, Postfach, Alarme)
 * erscheinen nur mit dem jeweiligen Recht.
 */
class GkvUebersichtController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $antraege = GkvAntrag::sichtbarFuer($user);

        $jeStatus = (clone $antraege)->selectRaw('status, count(*) as anzahl')->groupBy('status')->pluck('anzahl', 'status')->all();
        $offenStatus = ['entwurf', 'bereit', 'in_pruefung', 'genehmigt', 'versand_fehlgeschlagen'];
        $kennzahlen = [
            'offen' => array_sum(array_intersect_key($jeStatus, array_flip($offenStatus))),
            'pruefung' => (int) ($jeStatus['in_pruefung'] ?? 0),
            'versendet' => (int) ($jeStatus['versendet'] ?? 0),
            'fehler' => (int) ($jeStatus['versand_fehlgeschlagen'] ?? 0),
            'bestaetigt' => (int) ($jeStatus['bestaetigt'] ?? 0) + (int) ($jeStatus['abgeschlossen'] ?? 0),
        ];
        $neueste = (clone $antraege)->with(['krankenkasse:id,name', 'customer.user:id,name'])
            ->orderByDesc('id')->limit(10)->get();

        $verwaltung = [];
        if ($user->can('gkv.manage_companies') || $user->can('gkv.manage_vermittler_id') || $user->can('gkv.manage_contacts')) {
            $kassen = GkvKrankenkasse::orderBy('name')->get();
            $verwaltung['kassenAktiv'] = $kassen->where('aktiv', true)->count();
            $verwaltung['kassenGesamt'] = $kassen->count();
            $verwaltung['nichtBereit'] = $kassen->map(fn ($k) => ['kasse' => $k, 'maengel' => GkvKassenBereitschaft::maengel($k)])
                ->filter(fn ($x) => $x['maengel'] !== [])->values();
        }
        if ($user->can('gkv.manage_forms')) {
            $verwaltung['ungetestet'] = GkvFormularVersion::whereDoesntHave('tests', fn ($q) => $q->where('ergebnis', 'ok'))
                ->whereNull('freigegeben_at')->count();
        }
        if ($user->can('gkv.manage_postfach')) {
            $verwaltung['postfachOffen'] = GkvPostfachService::nurKassenPostfach(EmailMessage::query())
                ->whereNotIn('id', GkvAntragNachricht::whereNotNull('email_message_id')->select('email_message_id'))->count();
        }
        if ($user->role === 'admin') {
            $verwaltung['alarme'] = SicherheitsAlarm::whereNull('erledigt_at')->count();
            $verwaltung['jeKasse'] = GkvAntrag::query()->selectRaw('krankenkasse_id, status, count(*) as anzahl')
                ->groupBy('krankenkasse_id', 'status')->get()->groupBy('krankenkasse_id');
            $verwaltung['kassenNamen'] = GkvKrankenkasse::pluck('name', 'id');
        }

        return view('admin.gkv.uebersicht', compact('kennzahlen', 'jeStatus', 'neueste', 'verwaltung'));
    }
}
