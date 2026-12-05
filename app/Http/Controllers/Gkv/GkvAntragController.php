<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvTarif;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragPruefung;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvDokumentService;
use App\Services\Gkv\GkvErfassung;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKundenerfassungService;
use App\Services\Gkv\GkvMoeglichesDuplikat;
use App\Services\Gkv\GkvPostfachService;
use App\Services\Gkv\GkvRechte;
use App\Services\Gkv\GkvUnterlagen;
use App\Services\Gkv\GkvVersandService;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        $gruppe = (string) $request->query('gruppe', '');
        $antraege = GkvAntrag::sichtbarFuer($user)
            ->with(['customer.user', 'krankenkasse', 'bearbeiter'])
            ->when($status !== '' && in_array($status, GkvAntrag::STATUS, true), fn ($q) => $q->where('status', $status))
            ->when($status === '' && isset(GkvAntrag::GRUPPEN[$gruppe]), fn ($q) => $q->whereIn('status', GkvAntrag::GRUPPEN[$gruppe]))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $zaehler = GkvAntrag::sichtbarFuer($user)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.gkv.index', compact('antraege', 'status', 'gruppe', 'zaehler'));
    }

    /**
     * Erfassung: neuen Kunden erfassen ODER einen sichtbaren Bestandskunden
     * waehlen (Suche nur im eigenen Portfolio - nie im ganzen Kundenstamm).
     */
    public function create(Request $request)
    {
        $user = $request->user();
        $kunde = null;
        if ($request->filled('kunde')) {
            $id = (string) $request->query('kunde');
            $kunde = Customer::with('user')->find($id);
            if (! $kunde || ! $user->canAccessCustomer($kunde->id)) {
                if ($kunde) {
                    KundenZugriff::protokolliere($user, (string) $kunde->id, 'fremdzugriff');
                }
                $kunde = null;
                session()->now('error', 'Kunde nicht gefunden.');
            }
        }
        $treffer = collect();
        $suche = trim((string) $request->query('suche', ''));
        if (mb_strlen($suche) >= 2) {
            $treffer = Customer::visibleTo($user)->search($suche)->with('user:id,name')->orderBy('customer_number')->limit(10)->get();
        }
        $kassen = GkvKrankenkasse::where('aktiv', true)->orderBy('name')->get()
            ->filter(fn ($k) => GkvRechte::darf($user, (int) $k->id, 'erstellen'));
        $tarife = GkvTarif::whereIn('krankenkasse_id', $kassen->pluck('id'))->where('aktiv', true)->orderBy('name')->get();
        $vorbelegung = $kunde ? GkvErfassung::ausKunde($kunde) : [];

        return view('admin.gkv.create', compact('kunde', 'kassen', 'tarife', 'treffer', 'suche', 'vorbelegung'));
    }

    public function store(Request $request, GkvKundenerfassungService $service)
    {
        $data = $request->validate([
            'customer_id' => 'nullable|string|max:36',
            'krankenkasse_id' => 'required|integer',
            'tarif_id' => 'nullable|integer',
            'beginn_datum' => 'nullable|date',
            'daten' => 'array',
            'daten.*' => 'nullable|string|max:500',
            'andere_person' => 'nullable|boolean',
            'andere_person_grund' => 'nullable|string|max:2000',
        ] + GkvErfassung::regeln('person.', 'familie', 'required_without:customer_id|nullable'));
        $kasse = GkvKrankenkasse::find($data['krankenkasse_id']);
        if (! $kasse) {
            return back()->withInput()->with('error', 'Kasse nicht gefunden.');
        }
        $tarif = ! empty($data['tarif_id']) ? GkvTarif::find($data['tarif_id']) : null;
        $daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));
        $erfassung = GkvErfassung::normalisiere((array) ($data['person'] ?? []), (array) ($data['familie'] ?? []));

        try {
            $antrag = ! empty($data['customer_id'])
                ? $service->mitBestandskunde($request->user(), (string) $data['customer_id'], $kasse, $daten, $tarif,
                    trim((string) ($erfassung['vorname'] ?? '')) !== '' ? $erfassung : null)
                : $service->erfassen($request->user(), $erfassung, $kasse, $daten, $tarif, (bool) ($data['andere_person'] ?? false), $data['andere_person_grund'] ?? null);
        } catch (GkvMoeglichesDuplikat $e) {
            return back()->withInput()->with('warning', $e->getMessage())->with('duplikate', array_map(fn ($t) => [
                'id' => (string) $t['kunde']->id, 'name' => $t['kunde']->user?->name, 'nummer' => $t['kunde']->customer_number,
                'geburtsdatum' => $t['kunde']->birth_date ? Carbon::parse($t['kunde']->birth_date)->format('d.m.Y') : null,
                'ort' => trim(($t['kunde']->address_zip ?? '').' '.($t['kunde']->address_city ?? '')), 'score' => $t['score'], 'gruende' => $t['gruende'],
            ], $e->treffer));
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! empty($data['beginn_datum'])) {
            $antrag->beginn_datum = $data['beginn_datum'];
            $antrag->save();
        }

        // EINE Rueckmeldung fuer jeden Weg (neu, verdeckt zugeordnet, Pruefung)
        return redirect()->route('admin.gkv.show', $antrag->uuid)->with('success', 'Antrag '.$antrag->vorgangsnummer.' angelegt.');
    }

    public function show(Request $request, string $uuid)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $antrag->load(['customer.user', 'krankenkasse', 'tarif', 'verlauf', 'zuweisungen', 'nachrichten.email', 'pdfDokument', 'vorlage', 'bearbeiter', 'ersteller', 'dokumente.dokument', 'dokumente.hinzugefuegtVon', 'dokumente.geprueftVon']);
        $user = $request->user();
        $akteSichtbar = $antrag->kundenakteSichtbarFuer($user);
        KundenZugriff::protokolliere($user, $antrag->customer_id, 'view', $antrag->id);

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

        // Vorgangsberechtigung OHNE Akteneinsicht: Pruefliste, Anhaenge und
        // Versandliste nur aus den EIGENEN Uploads - auch keine Anzahl der
        // intern ergaenzten Unterlagen (sie verriete einen Bestandskunden).
        $pruefung = GkvAntragPruefung::fuer($antrag, $akteSichtbar ? null : (int) $user->id);
        $anhaenge = collect($pruefung['anhaenge']);
        // Verlauf: Status und Fortschritt fuer alle; Text nur bei Rueckmeldungen
        // an den Erfasser und eigenen Eintraegen - interne Notizen bleiben intern.
        // Ohne Akteneinsicht nur Statuswechsel, Rueckmeldungen und eigene
        // Eintraege - interne Arbeitsschritte (Unterlagen ergaenzt, Zuweisung,
        // Postfach) verrieten sonst, wie intern mit dem Kunden gearbeitet wird.
        $verlauf = $antrag->verlauf->reverse()
            ->filter(fn ($v) => $akteSichtbar || $v->zu_status !== null || $v->fuer_erfasser || (int) $v->user_id === (int) $user->id)
            ->map(fn ($v) => [
                'at' => $v->created_at, 'aktion' => $v->aktion, 'von' => $v->von_status, 'zu' => $v->zu_status,
                'notiz' => $akteSichtbar ? $v->notiz : $v->notizFuerErfasser((int) $user->id),
                'rueckmeldung' => (bool) $v->fuer_erfasser,
            ])->values();
        // Kassen-Postfach (Schriftverkehr mit der Kasse) nur mit Akteneinsicht
        $nachrichten = $akteSichtbar ? $antrag->nachrichten : collect();
        $vorhandene = in_array($antrag->status, GkvDokumentService::AENDERBAR_IN, true)
            ? app(GkvDokumentService::class)->wiederverwendbar($antrag, $user) : collect();
        $zuordnungSichtbar = GkvKundenerfassungService::darfZuordnungSehen($user);
        $zuordnungen = $zuordnungSichtbar ? $antrag->zuordnungen()->with(['erfasser:id,name', 'entscheider:id,name'])->get() : collect();
        $abweichungen = $akteSichtbar && $antrag->erfassung ? $this->abweichungen($antrag) : [];

        return view('admin.gkv.show', compact('antrag', 'moeglich', 'mitarbeiter', 'downloadUrl', 'empfaenger', 'darfSenden',
            'akteSichtbar', 'pruefung', 'anhaenge', 'verlauf', 'nachrichten', 'vorhandene', 'zuordnungSichtbar', 'zuordnungen', 'abweichungen'));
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
        abort_unless($request->user()->can('gkv.edit_application'), 403);
        abort_unless(in_array($antrag->status, ['entwurf', 'in_pruefung', 'bereit', 'genehmigt', 'versendet', 'bestaetigt'], true), 422);
        $regeln = [
            'beginn_datum' => 'nullable|date',
            'mitgliedsnummer' => 'nullable|string|max:30',
            'daten' => 'array',
            'daten.*' => 'nullable|string|max:500',
        ];
        if ($antrag->status === 'entwurf' && $request->has('person')) {
            $regeln += GkvErfassung::regeln();
        }
        $data = $request->validate($regeln);
        if ($antrag->status === 'entwurf') {
            $antrag->beginn_datum = $data['beginn_datum'] ?? null;
            $antrag->antrag_daten = array_intersect_key(array_filter((array) ($data['daten'] ?? []), fn ($v) => $v !== null && $v !== ''), array_flip(GkvFeldWerte::ANTRAG_DATEN));
            if (isset($data['person'])) {
                // Nur die Angaben DIESES Antrags - die Kundenakte bleibt unberuehrt
                $antrag->erfassung = GkvErfassung::normalisiere((array) $data['person'], (array) ($data['familie'] ?? []));
            }
        }
        $antrag->mitgliedsnummer = $data['mitgliedsnummer'] ?? $antrag->mitgliedsnummer;
        $antrag->save();
        app(GkvAntragService::class)->verlauf($antrag, $request->user(), 'daten', null, null, 'Antragsdaten bearbeitet');

        return back()->with('success', 'Gespeichert.');
    }

    public function unterlagenHochladen(Request $request, string $uuid, GkvDokumentService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $request->validate([
            'dateien' => 'required|array|min:1|max:10',
            'dateien.*' => 'required|file|max:15360|mimes:pdf,jpg,jpeg,png',
            'dokumenttyp' => 'nullable|in:'.implode(',', array_keys(GkvUnterlagen::TYPEN)),
        ]);

        return $this->ausfuehren(fn () => $service->hochladen($antrag, $request->user(), array_values((array) $request->file('dateien')), $request->input('dokumenttyp')),
            'Datei(en) hochgeladen und in der Kundenakte abgelegt. Bitte prüfen.');
    }

    public function unterlageZuordnen(Request $request, string $uuid, GkvDokumentService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['document_id' => 'required|uuid', 'dokumenttyp' => 'nullable|in:'.implode(',', array_keys(GkvUnterlagen::TYPEN))]);

        return $this->ausfuehren(fn () => $service->zuordnen($antrag, $request->user(), $data['document_id'], $data['dokumenttyp'] ?? null), 'Dokument zugeordnet. Bitte prüfen.');
    }

    public function unterlagePruefen(Request $request, string $uuid, int $anhang, GkvDokumentService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate([
            'status' => 'required|in:'.implode(',', array_keys(GkvAntragDokument::STATUS)),
            'dokumenttyp' => 'nullable|in:'.implode(',', array_keys(GkvUnterlagen::TYPEN)),
            'gueltig_bis' => 'nullable|date',
            'mitsenden' => 'nullable|boolean',
            'notiz' => 'nullable|string|max:1000',
        ]);
        $data['mitsenden'] = $request->boolean('mitsenden');

        return $this->ausfuehren(fn () => $service->pruefen($antrag, $request->user(), $anhang, $data), 'Prüfung gespeichert.');
    }

    public function unterlageEntfernen(Request $request, string $uuid, int $anhang, GkvDokumentService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);

        return $this->ausfuehren(fn () => $service->entfernen($antrag, $request->user(), $anhang), 'Anhang entfernt - das Dokument bleibt in der Kundenakte.');
    }

    public function unterlageUebernehmen(Request $request, string $uuid, int $anhang, GkvDokumentService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['felder' => 'required|array|min:1', 'felder.*' => 'in:'.implode(',', array_keys(GkvErfassung::PERSON))]);

        return $this->ausfuehren(fn () => $service->uebernehmen($antrag, $request->user(), $anhang, $data['felder']), 'Ausgewählte Angaben übernommen.');
    }

    /**
     * Abweichungen der Antragsangaben von der Kundenakte - nur fuer Nutzer
     * mit Akteneinsicht. Die Akte wird NICHT automatisch angepasst.
     *
     * @return list<array{label: string, akte: string, antrag: string}>
     */
    private function abweichungen(GkvAntrag $antrag): array
    {
        $akte = GkvErfassung::ausKunde($antrag->customer);
        $out = [];
        foreach (GkvErfassung::PERSON as $f => $label) {
            $a = trim((string) ($akte[$f] ?? ''));
            $n = trim((string) (((array) $antrag->erfassung)[$f] ?? ''));
            if ($n !== '' && mb_strtolower($a) !== mb_strtolower($n)) {
                $out[] = ['label' => $label, 'akte' => in_array($f, ['iban', 'versichertennummer', 'rentenversicherungsnummer'], true) && $a !== '' ? '••• '.mb_substr($a, -4) : ($a !== '' ? $a : '–'),
                    'antrag' => in_array($f, ['iban', 'versichertennummer', 'rentenversicherungsnummer'], true) ? '••• '.mb_substr($n, -4) : $n];
            }
        }

        return $out;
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
        // Der Schriftverkehr mit der Kasse gehoert zur Kundenakte, nicht zum
        // Vorgang des Erfassers - gleiche Antwort wie "nicht vorhanden".
        if (! $antrag->kundenakteSichtbarFuer($request->user())) {
            KundenZugriff::protokolliere($request->user(), null, 'fremdzugriff', $antrag->id);
            abort(404);
        }
        $data = $request->validate(['an' => 'required|email|max:255', 'betreff' => 'required|string|max:200', 'text' => 'required|string|max:20000']);

        return $this->ausfuehren(fn () => $service->antworten($antrag, $request->user(), $data['an'], $data['betreff'], $data['text']), 'Nachricht gesendet.');
    }

    /** Rueckmeldung an den Erfasser (nur mit Akteneinsicht, siehe Service). */
    public function rueckmeldung(Request $request, string $uuid, GkvAntragService $service)
    {
        $antrag = $this->authorizeAntrag($request, $uuid);
        $data = $request->validate(['text' => 'required|string|max:2000']);

        return $this->ausfuehren(fn () => $service->rueckmeldung($antrag, $request->user(), $data['text']), 'Rückmeldung an den Erfasser gespeichert.');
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
