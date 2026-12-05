<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gkv\KasseStammdatenRequest;
use App\Http\Requests\Gkv\KontaktRequest;
use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvDokumentFund;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKasseRecht;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvTarif;
use App\Models\User;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKassenAutomatik;
use App\Services\Gkv\GkvKassenBereitschaft;
use App\Services\Gkv\GkvKassenService;
use App\Services\Gkv\GkvStammdatenAbgleich;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Krankenkassen-Verwaltung: Uebersicht (Karten), Anlegen und die Kassen-Akte
 * mit sieben Reitern. Jede schreibende Aktion laeuft ueber GkvKassenService
 * (Recht + Aenderungsverlauf); die Routen tragen zusaetzlich das Recht.
 */
class GkvKassenController extends Controller
{
    public const REITER = [
        'stammdaten' => 'Stammdaten',
        'vermittler' => 'Vermittler-ID',
        'kontakte' => 'Ansprechpartner & Versand',
        'formulare' => 'Formulare & Unterlagen',
        'versand' => 'E-Mail & Versand',
        'berechtigungen' => 'Berechtigungen',
        'verlauf' => 'Änderungsverlauf',
    ];

    /**
     * UX-Vereinfachung 05.12.2026: vier Haupt-Reiter in der Reihenfolge der
     * Einrichtung, Berechtigungen und Verlauf unter "Erweitert". "versand"
     * bleibt als Adresse gueltig (Lesezeichen, Links), zeigt aber dieselbe
     * zusammengefasste Seite wie "kontakte" - Ansprechpartner und Versandweg
     * gehoeren fachlich zusammen. Die Unterlagen-Regeln stehen beim
     * Mitgliedsantrag ("Formulare & Unterlagen").
     */
    public const HAUPT_REITER = ['stammdaten', 'vermittler', 'kontakte', 'formulare'];

    public const ERWEITERT_REITER = ['berechtigungen', 'verlauf'];

    /** Adressen, die auf einen zusammengefassten Reiter zeigen. */
    private const ZUSAMMENGEFASST = ['versand' => 'kontakte'];

    public function __construct(private GkvKassenService $service)
    {
    }

    public function index(Request $request)
    {
        $suche = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('status', '');
        $kassen = GkvKrankenkasse::query()
            ->when($suche !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($suche, '%_\\').'%')
                ->orWhere('kurzname', 'like', '%'.addcslashes($suche, '%_\\').'%')))
            ->when($filter === 'aktiv', fn ($q) => $q->where('aktiv', true))
            ->when($filter === 'inaktiv', fn ($q) => $q->where('aktiv', false))
            ->when($filter === 'automatik', fn ($q) => $q->where('auto_abgleich', true))
            ->withCount(['kontakte as kontakte_aktiv' => fn ($q) => $q->where('aktiv', true)])
            ->orderByDesc('aktiv')->orderByDesc('auto_abgleich')->orderBy('name')->get();
        $maengel = $kassen->mapWithKeys(fn ($k) => [$k->id => GkvKassenBereitschaft::maengel($k)]);
        $schritte = $kassen->mapWithKeys(fn ($k) => [$k->id => GkvKassenBereitschaft::schritte($k)]);
        // Statusanzeige nur fuer Kassen mit automatischer Beschaffung (Spezifikation Abschnitt 11)
        $dokumente = $kassen->where('auto_abgleich', true)->mapWithKeys(fn ($k) => [$k->id => GkvKassenAutomatik::dokumentStatus($k)]);

        return view('admin.gkv.kassen', compact('kassen', 'maengel', 'schritte', 'dokumente', 'suche', 'filter'));
    }

    public function create()
    {
        return view('admin.gkv.kasse_neu');
    }

    public function store(KasseStammdatenRequest $request)
    {
        $daten = $request->stammdaten();
        if ($daten === null) {
            return back()->withInput()->with('error', 'Die erweiterte Konfiguration ist kein gültiges JSON.');
        }

        return $this->mitFehler(function () use ($request, $daten) {
            $kasse = $this->service->anlegen($request->user(), $daten, $request->file('logo'));

            // Weiter mit dem ersten offenen Einrichtungsschritt (meist die Vermittler-ID)
            $naechster = GkvKassenBereitschaft::naechsterSchritt($kasse);

            return redirect()->route('admin.gkv.kasse.show', [$kasse->id, $naechster['tab'] ?? 'stammdaten'])
                ->with('success', 'Krankenkasse angelegt - sie bleibt inaktiv, bis die Einrichtung vollständig ist. Weiter mit Schritt '
                    .($naechster['nr'] ?? 1).': '.($naechster['titel'] ?? 'Stammdaten').'.');
        });
    }

    public function show(Request $request, int $id, string $tab = 'stammdaten')
    {
        $kasse = GkvKrankenkasse::with('zustaendig')->findOrFail($id);
        $user = $request->user();
        $erlaubt = $this->sichtbareReiter($user);
        abort_unless(in_array($tab, $erlaubt, true), 403);

        $anzeige = self::ZUSAMMENGEFASST[$tab] ?? $tab;
        $daten = ['kasse' => $kasse, 'tab' => $anzeige,
            'reiter' => array_intersect_key(self::REITER, array_flip(array_intersect(self::HAUPT_REITER, $erlaubt))),
            'erweitert' => array_intersect_key(self::REITER, array_flip(array_intersect(self::ERWEITERT_REITER, $erlaubt))),
            'maengel' => GkvKassenBereitschaft::maengel($kasse),
            'schritte' => GkvKassenBereitschaft::schritte($kasse),
            'darfEinrichten' => $user->can('gkv.manage_companies') || $user->can('gkv.manage_vermittler_id')
                || $user->can('gkv.manage_contacts') || $user->can('gkv.manage_forms')];

        $daten += match ($anzeige) {
            'kontakte' => ['kontakte' => GkvKassenKontakt::where('krankenkasse_id', $id)->orderByDesc('aktiv')->orderBy('rolle')->orderBy('name')->get(),
                'bearbeiten' => $request->integer('kontakt') ?: null,
                'kontakteAktiv' => GkvKassenKontakt::where('krankenkasse_id', $id)->where('aktiv', true)->orderBy('rolle')->get(),
                'mitarbeiter' => User::whereIn('role', ['admin', 'manager', 'support', 'employee'])->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'empfaengerAntrag' => $kasse->kontaktFuer('antrag')->email ?? ($kasse->antrag_email ?: null)],
            'vermittler' => ['vermittlerId' => $kasse->vermittlerId(),
                'idVerlauf' => GkvAenderung::with('user')->where('krankenkasse_id', $id)->where('bereich', 'vermittler_id')->orderByDesc('id')->limit(20)->get(),
                'antraegeMitId' => GkvAntrag::where('krankenkasse_id', $id)->selectRaw('vermittler_id_used, count(*) as anzahl')->groupBy('vermittler_id_used')->pluck('anzahl', 'vermittler_id_used')],
            'stammdaten' => ['tarife' => GkvTarif::where('krankenkasse_id', $id)->orderByDesc('aktiv')->orderBy('name')->get(),
                'pruefstaende' => collect(GkvStammdatenAbgleich::FELDER + ['logo' => 'Logo'])->map(fn ($l, $f) => GkvStammdatenAbgleich::pruefstand($kasse, $f))->all()],
            'formulare' => $this->formulareDaten($kasse),
            'berechtigungen' => ['mitarbeiter' => User::whereIn('role', ['manager', 'support', 'employee'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role', 'beschaeftigungsart']),
                'rechte' => GkvKasseRecht::where('krankenkasse_id', $id)->get()->keyBy('user_id')],
            'verlauf' => ['eintraege' => GkvAenderung::with('user')->where('krankenkasse_id', $id)
                ->when($request->query('bereich'), fn ($q, $b) => $q->where('bereich', $b))
                ->orderByDesc('id')->paginate(50)->withQueryString()],
            default => [],
        };

        return view('admin.gkv.kasse', $daten);
    }

    public function stammdaten(KasseStammdatenRequest $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $daten = $request->stammdaten();
        if ($daten === null) {
            return back()->withInput()->with('error', 'Die erweiterte Konfiguration ist kein gültiges JSON.');
        }
        // config.routing gehoert zum Reiter "E-Mail & Versand" und bleibt hier erhalten
        if (isset(($kasse->config ?? [])['routing'])) {
            $daten['config'] = ($daten['config'] ?? []) + ['routing' => $kasse->config['routing']];
        }

        return $this->mitFehler(function () use ($request, $kasse, $daten) {
            $this->service->stammdatenSpeichern($kasse, $request->user(), $daten);
            if ($request->hasFile('logo')) {
                $this->service->logoSetzen($kasse, $request->user(), $request->file('logo'));
            }

            return back()->with('success', 'Stammdaten gespeichert.');
        });
    }

    public function logoEntfernen(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($request, $kasse) {
            $this->service->logoEntfernen($kasse, $request->user());

            return back()->with('success', 'Logo entfernt.');
        });
    }

    /** Logo ausliefern - liegt bewusst NICHT im oeffentlichen Speicher. */
    public function logo(int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        abort_if(! $kasse->logo_pfad || ! Storage::disk('local')->exists($kasse->logo_pfad), 404);

        return response(Storage::disk('local')->get($kasse->logo_pfad), 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function aktivieren(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($request, $kasse) {
            $this->service->aktivieren($kasse, $request->user());

            return back()->with('success', "{$kasse->name} ist aktiv und für neue Anträge wählbar.");
        });
    }

    public function deaktivieren(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate(['grund' => 'required|string|max:1000']);

        return $this->mitFehler(function () use ($request, $kasse, $data) {
            $this->service->deaktivieren($kasse, $request->user(), $data['grund']);

            return back()->with('success', "{$kasse->name} ist deaktiviert. Laufende Anträge bleiben unverändert.");
        });
    }

    public function kontaktAnlegen(KontaktRequest $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($request, $kasse) {
            $this->service->kontaktSpeichern($kasse, $request->user(), $request->validated());

            return back()->with('success', 'Ansprechpartner angelegt.');
        });
    }

    public function kontaktAendern(KontaktRequest $request, int $id, int $kontakt)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $k = GkvKassenKontakt::where('krankenkasse_id', $id)->findOrFail($kontakt);

        return $this->mitFehler(function () use ($request, $kasse, $k) {
            $this->service->kontaktSpeichern($kasse, $request->user(), $request->validated(), $k);

            return redirect()->route('admin.gkv.kasse.show', [$kasse->id, 'kontakte'])->with('success', 'Ansprechpartner gespeichert.');
        });
    }

    public function kontaktUmschalten(Request $request, int $id, int $kontakt)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $k = GkvKassenKontakt::where('krankenkasse_id', $id)->findOrFail($kontakt);

        return $this->mitFehler(function () use ($request, $kasse, $k) {
            $this->service->kontaktUmschalten($kasse, $request->user(), $k);

            return back()->with('success', $k->aktiv ? 'Ansprechpartner aktiviert.' : 'Ansprechpartner deaktiviert.');
        });
    }

    public function vermittlerId(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate(['vermittler_id' => 'required|string|max:100', 'grund' => 'nullable|string|max:1000']);

        return $this->mitFehler(function () use ($request, $kasse, $data) {
            $this->service->vermittlerIdSetzen($kasse, $request->user(), $data['vermittler_id'], $data['grund'] ?? null);

            return back()->with('success', 'Vermittler-ID gespeichert. Neue Anträge verwenden sie, bestehende behalten ihre.');
        });
    }

    public function versand(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'versandweg' => 'required|in:'.implode(',', GkvKrankenkasse::VERSANDWEGE),
            'antrag_email' => 'nullable|email|max:190',
            'portal_url' => 'nullable|url:https|max:255',
            'zustaendig_user_id' => 'nullable|integer|exists:users,id',
            'routing' => 'nullable|array',
            'routing.*' => 'nullable|integer',
        ]);

        return $this->mitFehler(function () use ($request, $kasse, $data) {
            $routing = (array) ($data['routing'] ?? []);
            unset($data['routing']);
            $this->service->versandSpeichern($kasse, $request->user(), $data, $routing);

            return back()->with('success', 'Versand-Einstellungen gespeichert.');
        });
    }

    public function unterlagen(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'regeln' => 'nullable|array|max:30',
            'regeln.*.typ' => 'nullable|string|max:40',
            'regeln.*.regel' => 'nullable|string|max:40',
            'max_mb' => 'required|integer|min:1|max:50',
            'formate' => 'required|array|min:1',
            'formate.*' => 'string|max:5',
        ]);

        return $this->mitFehler(function () use ($request, $kasse, $data) {
            $this->service->unterlagenSpeichern($kasse, $request->user(), array_values((array) ($data['regeln'] ?? [])),
                ['max_mb' => $data['max_mb'], 'formate' => $data['formate']]);

            return back()->with('success', 'Unterlagen-Regeln gespeichert.');
        });
    }

    public function rechte(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($request, $kasse) {
            $this->service->kassenRechteSpeichern($kasse, $request->user(), (array) $request->input('rechte', []));

            return back()->with('success', 'Berechtigungen gespeichert.');
        });
    }

    public function tarif(Request $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'zusatzbeitrag_prozent' => 'nullable|numeric|min:0|max:10',
            'gueltig_ab' => 'nullable|date', 'gueltig_bis' => 'nullable|date|after_or_equal:gueltig_ab',
        ]);
        $t = GkvTarif::create($data + ['krankenkasse_id' => $id, 'aktiv' => true]);
        $this->service->log($kasse, $request->user(), 'stammdaten', 'tarif_angelegt', null, $data, null, $t->id);

        return back()->with('success', 'Tarif angelegt.');
    }

    public function tarifUmschalten(Request $request, int $id, int $tarif)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $t = GkvTarif::where('krankenkasse_id', $id)->findOrFail($tarif);
        $t->aktiv = ! $t->aktiv;
        $t->save();
        $this->service->log($kasse, $request->user(), 'stammdaten', $t->aktiv ? 'tarif_aktiviert' : 'tarif_deaktiviert', null, ['tarif' => $t->name], null, $t->id);

        return back()->with('success', 'Tarif '.($t->aktiv ? 'aktiviert' : 'deaktiviert').'.');
    }

    /** @return list<string> */
    private function sichtbareReiter(User $user): array
    {
        $r = ['stammdaten', 'kontakte', 'vermittler', 'formulare', 'versand'];
        if ($user->role === 'admin') {
            $r[] = 'berechtigungen';
        }
        if ($user->can('gkv.manage_companies') || $user->can('gkv.manage_vermittler_id')) {
            $r[] = 'verlauf';
        }

        return $r;
    }

    /** Reiter "Formulare & Unterlagen": Fassungen, Dokumentstatus der drei Arten, Funde. */
    private function formulareDaten(GkvKrankenkasse $kasse): array
    {
        $formulare = GkvFormular::with(['versionen.tests.user', 'versionen.ersteller', 'aktiveVersion'])->where('krankenkasse_id', $kasse->id)->get()->keyBy('form_type');

        return ['formulare' => $formulare,
            'dokumentStatus' => GkvKassenAutomatik::dokumentStatus($kasse),
            'funde' => GkvDokumentFund::with(['pruefer:id,name', 'formularVersion:id,version_nr'])->where('krankenkasse_id', $kasse->id)
                ->orderByRaw("case when status in ('neu','geaendert') then 0 else 1 end")->orderByDesc('id')->limit(50)->get(),
            // Mapping der freigegebenen Fassung als Vorlage fuer eine neue Fassung derselben Art
            'mappingVorlagen' => $formulare->map(fn ($f) => $f->aktiveVersion?->field_mapping)->filter()->all()];
    }

    /** Automatische Beschaffung fuer diese Kasse ein-/ausschalten (Recht: manage_companies). */
    public function automatik(Request $request, int $id, GkvKassenAutomatik $automatik)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $an = $request->boolean('an');

        return $this->mitFehler(function () use ($automatik, $kasse, $request, $an) {
            $automatik->auswaehlen($kasse, $request->user(), $an);

            return back()->with('success', $an
                ? 'Automatische Beschaffung eingeschaltet - die erste Prüfung läuft im Hintergrund.'
                : 'Automatische Beschaffung ausgeschaltet. Gespeicherte Daten und Dokumente bleiben erhalten.');
        });
    }

    /** Manuelle Aktualisierung (nur ausgewaehlte Kassen). */
    public function jetztPruefen(Request $request, int $id, GkvKassenAutomatik $automatik)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($automatik, $kasse, $request) {
            $automatik->jetztPruefen($kasse, $request->user());

            return back()->with('success', 'Prüfung angestoßen - das Ergebnis erscheint nach kurzer Zeit hier.');
        });
    }

    /** Offiziellen Wert bzw. Vorschlag EINES Feldes bewusst uebernehmen. */
    public function vorschlagUebernehmen(Request $request, int $id, string $feld, GkvStammdatenAbgleich $abgleich)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);

        return $this->mitFehler(function () use ($abgleich, $kasse, $request, $feld) {
            $abgleich->feldUebernehmen($kasse, $request->user(), $feld);

            return back()->with('success', (GkvStammdatenAbgleich::FELDER[$feld] ?? $feld).' übernommen.');
        });
    }

    public function kontaktLoeschen(Request $request, int $id, int $kontakt)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $k = GkvKassenKontakt::where('krankenkasse_id', $id)->findOrFail($kontakt);

        return $this->mitFehler(function () use ($request, $kasse, $k) {
            $this->service->kontaktLoeschen($kasse, $request->user(), $k);

            return redirect()->route('admin.gkv.kasse.show', [$kasse->id, 'kontakte'])->with('success', 'Ansprechpartner gelöscht.');
        });
    }

    private function mitFehler(Closure $aktion): mixed
    {
        try {
            return $aktion();
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
