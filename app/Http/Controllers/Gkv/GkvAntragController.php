<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvTarif;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvPostfachService;
use App\Services\Gkv\GkvRechte;
use App\Services\Gkv\GkvVersandService;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Interface A - Antraege fuer Mitarbeiter (Queue, Akte, Aktionen).
 * Sichtbarkeit IMMER ueber GkvAntrag::sichtbarFuer (P2).
 */
class GkvAntragController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $status = (string) $request->query('status', '');
        $antraege = GkvAntrag::sichtbarFuer($user)
            ->with(['customer.user', 'krankenkasse', 'bearbeiter'])
            ->when($status !== '' && in_array($status, GkvAntrag::STATUS, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $zaehler = GkvAntrag::sichtbarFuer($user)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.gkv.index', compact('antraege', 'status', 'zaehler'));
    }

    public function create(Request $request)
    {
        $kunde = null;
        if ($request->filled('kunde')) {
            $kunde = Customer::with('user')->find((string) $request->query('kunde'));
            abort_if(! $kunde || ! $request->user()->canAccessCustomer($kunde->id), 403);
        }
        $kassen = GkvKrankenkasse::where('aktiv', true)->orderBy('name')->get()
            ->filter(fn ($k) => GkvRechte::darf($request->user(), (int) $k->id, 'erstellen'));
        $tarife = GkvTarif::whereIn('krankenkasse_id', $kassen->pluck('id'))->where('aktiv', true)->orderBy('name')->get();

        return view('admin.gkv.create', compact('kunde', 'kassen', 'tarife'));
    }

    public function store(Request $request, GkvAntragService $service)
    {
        $data = $request->validate([
            'customer_id' => 'required|string|max:36',
            'krankenkasse_id' => 'required|integer',
            'tarif_id' => 'nullable|integer',
            'beginn_datum' => 'nullable|date',
            'daten' => 'array',
            'daten.*' => 'nullable|string|max:500',
        ]);
        $kunde = Customer::find($data['customer_id']);
        $kasse = GkvKrankenkasse::find($data['krankenkasse_id']);
        if (! $kunde || ! $kasse) {
            return back()->withInput()->with('error', 'Kunde oder Kasse nicht gefunden.');
        }
        $tarif = ! empty($data['tarif_id']) ? GkvTarif::find($data['tarif_id']) : null;
        $daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));

        try {
            $antrag = $service->anlegen($request->user(), $kunde, $kasse, $daten, $tarif);
            if (! empty($data['beginn_datum'])) {
                $antrag->beginn_datum = $data['beginn_datum'];
                $antrag->save();
            }
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.gkv.show', $antrag->uuid)->with('success', 'Antrag '.$antrag->vorgangsnummer.' angelegt.');
    }

    public function show(Request $request, string $uuid)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $antrag->load(['customer.user', 'krankenkasse', 'tarif', 'verlauf', 'zuweisungen', 'nachrichten.email', 'pdfDokument', 'vorlage', 'bearbeiter', 'ersteller']);
        KundenZugriff::protokolliere($request->user(), $antrag->customer_id, 'view', $antrag->id);

        $user = $request->user();
        $moeglich = array_values(array_filter(GkvAntrag::UEBERGAENGE[$antrag->status] ?? [], fn ($s) => $s !== 'versendet' || ($antrag->krankenkasse->versandweg ?? 'email') !== 'email'));
        if ($user->role === 'admin' && ! in_array($antrag->status, GkvAntrag::ENDZUSTAENDE, true)) {
            $moeglich[] = 'zurueckgezogen';
        }
        $mitarbeiter = in_array($user->role, ['admin', 'manager'], true)
            ? User::whereIn('role', ['admin', 'manager', 'support', 'employee'])->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();
        $downloadUrl = $antrag->pdfDokument ? self::downloadUrl($antrag->pdfDokument, $user) : null;
        $empfaenger = app(GkvVersandService::class)->empfaenger($antrag);
        $darfSenden = GkvRechte::darf($user, (int) $antrag->krankenkasse_id, 'senden');

        return view('admin.gkv.show', compact('antrag', 'moeglich', 'mitarbeiter', 'downloadUrl', 'empfaenger', 'darfSenden'));
    }

    public function status(Request $request, string $uuid, GkvAntragService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['status' => 'required|string', 'notiz' => 'nullable|string|max:2000']);

        return $this->ausfuehren(fn () => $service->statusWechseln($antrag, $data['status'], $request->user(), $data['notiz'] ?? null), 'Status geaendert.');
    }

    public function zuweisen(Request $request, string $uuid, GkvAntragService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['user_id' => 'required|integer', 'notiz' => 'nullable|string|max:500']);
        $an = User::find($data['user_id']);
        abort_if(! $an, 404);

        return $this->ausfuehren(fn () => $service->zuweisen($antrag, $an, $request->user(), $data['notiz'] ?? null), 'Neu zugewiesen.');
    }

    public function daten(Request $request, string $uuid)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        abort_unless(in_array($antrag->status, ['entwurf', 'in_pruefung', 'bereit', 'genehmigt', 'versendet', 'bestaetigt'], true), 422);
        $data = $request->validate([
            'beginn_datum' => 'nullable|date',
            'mitgliedsnummer' => 'nullable|string|max:30',
            'daten' => 'array',
            'daten.*' => 'nullable|string|max:500',
        ]);
        if ($antrag->status === 'entwurf') {
            $antrag->beginn_datum = $data['beginn_datum'] ?? null;
            $antrag->antrag_daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));
        }
        $antrag->mitgliedsnummer = $data['mitgliedsnummer'] ?? $antrag->mitgliedsnummer;
        $antrag->save();
        app(GkvAntragService::class)->verlauf($antrag, $request->user(), 'daten', null, null, 'Antragsdaten bearbeitet');

        return back()->with('success', 'Gespeichert.');
    }

    public function pdf(Request $request, string $uuid, GkvAntragPdfService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        try {
            $r = $service->erzeugen($antrag, $request->user());
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($r['leere_felder'] === [] ? 'success' : 'warning',
            'PDF erzeugt.'.($r['leere_felder'] !== [] ? ' Leer geblieben: '.implode(', ', $r['leere_felder']).'.' : ''));
    }

    public function senden(Request $request, string $uuid, GkvVersandService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);

        return $this->ausfuehren(function () use ($service, $antrag, $request) {
            $a = $service->senden($antrag, $request->user());
            if ($a->status === 'versand_fehlgeschlagen') {
                throw new GkvFehler('Versand fehlgeschlagen - Status steht auf "versand_fehlgeschlagen".');
            }
        }, 'An die Kasse versendet.');
    }

    public function antworten(Request $request, string $uuid, GkvPostfachService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['an' => 'required|email|max:255', 'betreff' => 'required|string|max:200', 'text' => 'required|string|max:20000']);

        return $this->ausfuehren(fn () => $service->antworten($antrag, $request->user(), $data['an'], $data['betreff'], $data['text']), 'Nachricht gesendet.');
    }

    /** Signierter Link (5 Minuten, an den Nutzer gebunden). */
    public static function downloadUrl(Document $doc, User $user): string
    {
        return URL::temporarySignedRoute('gkv.dokument.datei', now()->addMinutes((int) config('dienstly24.download_minuten', 5)),
            ['dokument' => $doc->id, 'u' => $user->id]);
    }

    private function authorizeAntrag(Request $request, string $uuid): GkvAntrag
    {
        $antrag = GkvAntrag::sichtbarFuer($request->user())->where('uuid', $uuid)->first();
        if (! $antrag) {
            if (GkvAntrag::where('uuid', $uuid)->exists()) {
                KundenZugriff::protokolliere($request->user(), null, 'fremdzugriff');
            }
            abort(404);
        }

        return $antrag;
    }

    private function ausfuehren(callable $fn, string $ok)
    {
        try {
            $fn();
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }
}
