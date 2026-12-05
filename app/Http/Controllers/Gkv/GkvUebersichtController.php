<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\SicherheitsAlarm;
use App\Models\User;
use App\Services\Gkv\GkvAntragPruefung;
use App\Services\Gkv\GkvKassenBereitschaft;
use App\Services\Gkv\GkvKundenerfassungService;
use App\Services\Gkv\GkvPostfachService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * GKV-Zentrale: Startseite des Bereichs. Rollenabhaengig - Mitarbeiter
 * sehen nur die Zahlen IHRER Antraege (GkvAntrag::sichtbarFuer), die
 * Verwaltungspunkte (Kassen-Einrichtung, Formulare, Postfach,
 * Kundenzuordnung, Alarme) erscheinen nur mit dem jeweiligen Recht.
 *
 * UX 05.12.2026: Kern der Seite ist "Handlungsbedarf" - eine Aufgabenliste,
 * in der jeder Punkt direkt auf die Seite fuehrt, auf der er erledigt wird.
 * Ein Punkt ohne Recht oder ohne offene Arbeit erscheint nicht.
 */
class GkvUebersichtController extends Controller
{
    /** Hoechstens so viele offene Antraege werden fuer "fehlende Unterlagen" geprueft. */
    private const UNTERLAGEN_PRUEFLIMIT = 150;

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $antraege = GkvAntrag::sichtbarFuer($user);

        $jeStatus = (clone $antraege)->selectRaw('status, count(*) as anzahl')->groupBy('status')->pluck('anzahl', 'status')->all();
        $summe = fn (array $liste) => (int) array_sum(array_intersect_key($jeStatus, array_flip($liste)));
        $kennzahlen = [
            'offen' => $summe(GkvAntrag::GRUPPEN['offen']),
            'pruefung' => (int) ($jeStatus['in_pruefung'] ?? 0),
            'versendet' => (int) ($jeStatus['versendet'] ?? 0),
            'fehler' => (int) ($jeStatus['versand_fehlgeschlagen'] ?? 0),
            'bestaetigt' => $summe(['bestaetigt', 'abgeschlossen']),
        ];
        // customer.user wird fuer kundenNameFuer gebraucht - ohne Akteneinsicht
        // zeigt die Liste trotzdem nur den ERFASSTEN Namen (Abschnitt 29).
        $neueste = (clone $antraege)->with(['krankenkasse:id,name', 'customer.user:id,name'])
            ->orderByDesc('id')->limit(10)->get();

        $aufgaben = [];
        $kassenEinrichtung = null;
        $verwaltung = [];

        if ($user->can('gkv.manage_companies') || $user->can('gkv.manage_vermittler_id') || $user->can('gkv.manage_contacts') || $user->can('gkv.manage_forms')) {
            $kassen = GkvKrankenkasse::orderBy('name')->get();
            $offen = $kassen->map(function (GkvKrankenkasse $k) {
                $schritte = GkvKassenBereitschaft::schritte($k);
                $pflicht = array_filter($schritte, fn ($s) => $s['pflicht']);
                $naechster = collect($schritte)->firstWhere('zustand', 'offen');

                return ['kasse' => $k, 'naechster' => $naechster, 'unvollstaendig' => GkvKassenBereitschaft::maengel($k) !== [],
                    'erledigt' => count(array_filter($pflicht, fn ($s) => $s['zustand'] === 'erledigt')), 'gesamt' => count($pflicht)];
            })->filter(fn ($x) => $x['naechster'] !== null)->values();
            $kassenEinrichtung = ['aktiv' => $kassen->where('aktiv', true)->count(), 'gesamt' => $kassen->count(), 'offen' => $offen];
            $unvollstaendig = $offen->where('unvollstaendig', true);
            if ($unvollstaendig->isNotEmpty()) {
                $aufgaben[] = ['titel' => 'Krankenkassen nicht vollständig eingerichtet', 'anzahl' => $unvollstaendig->count(), 'ton' => 'warn',
                    'unter' => $unvollstaendig->take(3)->map(fn ($x) => $x['kasse']->name)->implode(', ').($unvollstaendig->count() > 3 ? ' …' : ''),
                    'href' => $unvollstaendig->count() === 1
                        ? route('admin.gkv.kasse.show', $unvollstaendig->first()['kasse']->id) : route('admin.gkv.kassen')];
            }
        }

        $neu = $summe(GkvAntrag::GRUPPEN['neu']);
        if ($neu > 0) {
            $aufgaben[] = ['titel' => 'Neue Anträge (Entwurf)', 'anzahl' => $neu, 'ton' => 'info',
                'unter' => 'Angaben vervollständigen und zur Prüfung geben.', 'href' => route('admin.gkv.index', ['gruppe' => 'neu'])];
        }
        $bearbeitung = $summe(GkvAntrag::GRUPPEN['bearbeitung']);
        if ($bearbeitung > 0) {
            $aufgaben[] = ['titel' => 'Anträge in Bearbeitung', 'anzahl' => $bearbeitung, 'ton' => 'info',
                'unter' => 'Bereit zur Prüfung, in Prüfung oder freigegeben mit offenem Versand.', 'href' => route('admin.gkv.index', ['gruppe' => 'bearbeitung'])];
        }

        $fehlendeUnterlagen = $this->fehlendeUnterlagen($user, (clone $antraege));
        if ($fehlendeUnterlagen !== []) {
            $aufgaben[] = ['titel' => 'Anträge mit fehlenden Unterlagen', 'anzahl' => count($fehlendeUnterlagen), 'ton' => 'warn',
                'unter' => 'Von der Kasse verlangte Unterlagen fehlen noch.',
                'href' => count($fehlendeUnterlagen) === 1 ? route('admin.gkv.show', $fehlendeUnterlagen[0]['uuid']) : route('admin.gkv.index', ['gruppe' => 'offen']),
                'liste' => array_slice($fehlendeUnterlagen, 0, 5)];
        }

        if ($user->can('gkv.manage_postfach')) {
            $mails = GkvPostfachService::nurKassenPostfach(EmailMessage::query())
                ->whereNotIn('id', GkvAntragNachricht::whereNotNull('email_message_id')->select('email_message_id'))->count();
            if ($mails > 0) {
                $aufgaben[] = ['titel' => 'Postfach: nicht zugeordnete E-Mails', 'anzahl' => $mails, 'ton' => 'warn',
                    'unter' => 'Mails der Kassen ohne eindeutige Vorgangsnummer einem Antrag zuordnen.', 'href' => route('admin.gkv.postfach')];
            }
        }
        // Nur fuer berechtigte Innendienst-Mitarbeiter - fuer alle anderen
        // existiert dieser Punkt nicht, nicht einmal als "0".
        if (GkvKundenerfassungService::darfZuordnungSehen($user)) {
            $zuordnungen = GkvKundenerfassungService::offenePruefungen();
            if ($zuordnungen > 0) {
                $aufgaben[] = ['titel' => 'Offene Kundenzuordnungen', 'anzahl' => $zuordnungen, 'ton' => 'warn',
                    'unter' => 'Unsichere Übereinstimmungen prüfen und entscheiden.', 'href' => route('admin.gkv.zuordnungen')];
            }
        }
        if ($kennzahlen['fehler'] > 0) {
            $aufgaben[] = ['titel' => 'Versand fehlgeschlagen', 'anzahl' => $kennzahlen['fehler'], 'ton' => 'gefahr',
                'unter' => 'Ursache prüfen (Empfänger, Anhänge) und erneut freigeben.', 'href' => route('admin.gkv.index', ['status' => 'versand_fehlgeschlagen'])];
        }
        if ($user->can('gkv.manage_forms')) {
            $verwaltung['ungetestet'] = GkvFormularVersion::whereDoesntHave('tests', fn ($q) => $q->where('ergebnis', 'ok'))
                ->whereNull('freigegeben_at')->count();
            if ($verwaltung['ungetestet'] > 0) {
                $aufgaben[] = ['titel' => 'Formularfassungen ohne bestandenen Test', 'anzahl' => $verwaltung['ungetestet'], 'ton' => 'info',
                    'unter' => 'Probelauf prüfen, Test erfassen, dann freigeben.', 'href' => route('admin.gkv.formulare')];
            }
        }
        if ($user->role === 'admin') {
            $verwaltung['alarme'] = SicherheitsAlarm::whereNull('erledigt_at')->count();
            if ($verwaltung['alarme'] > 0) {
                $aufgaben[] = ['titel' => 'Offene Sicherheitsalarme', 'anzahl' => $verwaltung['alarme'], 'ton' => 'gefahr',
                    'unter' => 'Auffällige Zugriffe ansehen und als erledigt markieren.', 'href' => route('admin.gkv.sicherheit')];
            }
            $verwaltung['jeKasse'] = GkvAntrag::query()->selectRaw('krankenkasse_id, status, count(*) as anzahl')
                ->groupBy('krankenkasse_id', 'status')->get()->groupBy('krankenkasse_id');
            $verwaltung['kassenNamen'] = GkvKrankenkasse::pluck('name', 'id');
        }

        return view('admin.gkv.uebersicht', compact('kennzahlen', 'jeStatus', 'neueste', 'aufgaben', 'kassenEinrichtung', 'verwaltung'));
    }

    /**
     * Offene, sichtbare Antraege, denen eine von der Kasse verlangte
     * Unterlage fehlt. Ohne Akteneinsicht zaehlen - wie auf der Antragsseite -
     * nur die EIGENEN Anhaenge (nurVon): die Uebersicht darf nicht verraten,
     * was der Innendienst aus der Kundenakte ergaenzt hat.
     *
     * @param  Builder<GkvAntrag>  $antraege
     * @return list<array{uuid: string, vorgangsnummer: string, kasse: string, fehlt: list<string>}>
     */
    private function fehlendeUnterlagen(User $user, Builder $antraege): array
    {
        $out = [];
        $kandidaten = $antraege->whereIn('status', GkvAntrag::GRUPPEN['offen'])
            ->with(['krankenkasse', 'dokumente.dokument', 'pdfDokument'])
            ->orderByDesc('id')->limit(self::UNTERLAGEN_PRUEFLIMIT)->get();
        foreach ($kandidaten as $a) {
            $nurVon = $a->kundenakteSichtbarFuer($user) ? null : (int) $user->id;
            $fehlt = collect(GkvAntragPruefung::fuer($a, $nurVon)['unterlagen'])
                ->reject(fn ($u) => $u['erfuellt'])->pluck('label')->values()->all();
            if ($fehlt !== []) {
                $out[] = ['uuid' => (string) $a->uuid, 'vorgangsnummer' => (string) $a->vorgangsnummer,
                    'kasse' => (string) ($a->krankenkasse->name ?? ''), 'fehlt' => $fehlt];
            }
        }

        return $out;
    }
}
