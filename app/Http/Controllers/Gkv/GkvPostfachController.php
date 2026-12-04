<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvPostfachService;
use Illuminate\Http\Request;

/**
 * Interface B - Kassen-Postfach: Mails ohne eindeutige Vorgangsnummer
 * ordnet ein Mensch zu. Kein Statuswechsel, keine Antwort von selbst.
 * Nur admin/manager: die Liste zeigt Mails ALLER Antraege.
 */
class GkvPostfachController extends Controller
{
    public function index()
    {
        $offen = GkvPostfachService::nurKassenPostfach(EmailMessage::query())
            ->whereNotIn('id', GkvAntragNachricht::whereNotNull('email_message_id')->select('email_message_id'))
            ->orderByDesc('received_at')->limit(100)->get(['id', 'from_address', 'from_name', 'subject', 'received_at']);
        $gesamt = GkvPostfachService::nurKassenPostfach(EmailMessage::query())
            ->whereNotIn('id', GkvAntragNachricht::whereNotNull('email_message_id')->select('email_message_id'))->count();
        $zugeordnet = GkvAntragNachricht::with(['antrag:id,uuid,vorgangsnummer'])->where('richtung', 'eingehend')
            ->orderByDesc('id')->limit(30)->get();

        return view('admin.gkv.postfach', ['offen' => $offen, 'gesamt' => $gesamt, 'zugeordnet' => $zugeordnet, 'adresse' => GkvPostfachService::adresse()]);
    }

    public function zuordnen(Request $request, int $mail, GkvPostfachService $service)
    {
        $data = $request->validate(['vorgangsnummer' => ['required', 'string', 'regex:/^GKV-\d{4}-\d{5}$/i']]);
        $m = EmailMessage::findOrFail($mail);
        $antrag = GkvAntrag::sichtbarFuer($request->user())->where('vorgangsnummer', strtoupper($data['vorgangsnummer']))->first();
        if (! $antrag) {
            return back()->with('error', 'Kein sichtbarer Antrag mit dieser Vorgangsnummer.');
        }
        try {
            $service->manuellZuordnen($m, $antrag, $request->user());
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Mail '.$antrag->vorgangsnummer.' zugeordnet, Aufgabe fuer den Bearbeiter angelegt.');
    }
}
