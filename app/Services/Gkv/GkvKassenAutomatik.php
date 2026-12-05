<?php

namespace App\Services\Gkv;

use App\Jobs\GkvKassenAbgleichJob;
use App\Models\Gkv\GkvDokumentFund;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Steuerung der automatischen Beschaffung je Krankenkasse
 * (Betreiber-Spezifikation 05.12.2026, Abschnitte 2, 8, 9, 11).
 *
 * - Der Admin WAEHLT die Kassen aus (`auto_abgleich`). Nur ausgewaehlte
 *   Kassen werden je abgerufen; eine nicht ausgewaehlte Kasse erzeugt
 *   keinen Abruf, keinen Download und keinen Job.
 * - Diese Auswahl ist bewusst GETRENNT von "aktiv" (fuer Antraege
 *   freigeschaltet): freigeschaltet wird eine Kasse erst, wenn ein
 *   Mitgliedsantrag freigegeben ist - und den soll die Beschaffung ja erst
 *   holen.
 * - Pruefung je Kasse hoechstens alle N Monate (Standard 3,
 *   services.gkv_web.pruef_intervall_monate); der taegliche Planerlauf
 *   kostet ohne faellige Kasse genau eine Abfrage.
 * - Abwaehlen loescht nichts (Daten, Funde und Fassungen bleiben).
 */
class GkvKassenAutomatik
{
    public const DOKUMENT_STATUS = [
        'hinterlegt' => 'Hinterlegt',
        'fehlt' => 'Fehlt',
        'wird_geprueft' => 'Wird geprüft',
        'aktualisierung' => 'Aktualisierung verfügbar',
        'zur_freigabe' => 'Zur Freigabe',
        'nicht_verfuegbar' => 'Nicht verfügbar',
    ];

    public const DOKUMENT_BADGE = [
        'hinterlegt' => 'badge-active', 'fehlt' => 'badge-danger', 'wird_geprueft' => 'badge-pending',
        'aktualisierung' => 'badge-waiting', 'zur_freigabe' => 'badge-pending', 'nicht_verfuegbar' => 'badge-closed',
    ];

    public function __construct(
        private readonly GkvKassenService $kassen,
        private readonly GkvStammdatenAbgleich $stammdaten,
        private readonly GkvDokumentSuche $suche,
        private readonly NotificationService $glocke,
    ) {
    }

    /** Kasse fuer die automatische Beschaffung aus- oder abwaehlen (nur manage_companies). */
    public function auswaehlen(GkvKrankenkasse $kasse, User $user, bool $an): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        if ((bool) $kasse->auto_abgleich === $an) {
            return;
        }
        if ($an && GkvStammdatenAbgleich::domain($kasse) === null) {
            throw new GkvFehler('Für diese Kasse ist keine https-Website bekannt. Bitte zuerst in den Stammdaten die offizielle Website eintragen.');
        }
        $kasse->forceFill(['auto_abgleich' => $an])->save();
        $this->kassen->log($kasse, $user, 'automatik', $an ? 'eingeschaltet' : 'ausgeschaltet', ['auto_abgleich' => ! $an], ['auto_abgleich' => $an],
            $an ? null : 'Gespeicherte Daten und Dokumente bleiben erhalten.');
        if ($an) {
            GkvKassenAbgleichJob::dispatch($kasse->id);
        }
    }

    /** Manuelle Aktualisierung (nur manage_forms oder manage_companies, nur ausgewaehlte Kassen). */
    public function jetztPruefen(GkvKrankenkasse $kasse, User $user): void
    {
        if (! $user->can('gkv.manage_forms') && ! $user->can('gkv.manage_companies')) {
            throw new GkvFehler('Keine Berechtigung.');
        }
        if (! $kasse->auto_abgleich) {
            throw new GkvFehler('Die automatische Beschaffung ist für diese Kasse nicht eingeschaltet.');
        }
        $this->kassen->log($kasse, $user, 'automatik', 'manuell_angestossen', null, null);
        GkvKassenAbgleichJob::dispatch($kasse->id);
    }

    public static function intervallMonate(): int
    {
        return max(1, (int) config('services.gkv_web.pruef_intervall_monate', 3));
    }

    public static function letztePruefung(GkvKrankenkasse $kasse): ?Carbon
    {
        $wert = ($kasse->abgleich ?? [])['letzte_pruefung'] ?? null;

        return is_string($wert) ? Carbon::parse($wert) : null;
    }

    public static function naechstePruefung(GkvKrankenkasse $kasse): ?Carbon
    {
        if (! $kasse->auto_abgleich) {
            return null;
        }
        $letzte = self::letztePruefung($kasse);

        return $letzte ? $letzte->copy()->addMonthsNoOverflow(self::intervallMonate()) : now();
    }

    public static function faellig(GkvKrankenkasse $kasse): bool
    {
        $naechste = self::naechstePruefung($kasse);

        return $naechste !== null && $naechste->lte(now());
    }

    /**
     * Ein Lauf fuer EINE Kasse: Stammdaten, dann Dokumente. Nie zwei Laeufe
     * fuer dieselbe Kasse gleichzeitig (Sperre).
     *
     * @return array<string, mixed>|null null = nicht ausgewaehlt oder bereits in Arbeit
     */
    public function lauf(GkvKrankenkasse $kasse): ?array
    {
        if (! $kasse->auto_abgleich) {
            return null;
        }
        $sperre = Cache::lock('gkv-abgleich-'.$kasse->id, 1800);
        if (! $sperre->get()) {
            return null;
        }
        try {
            try {
                $s = $this->stammdaten->abgleichen($kasse);
            } catch (Throwable $e) {
                report($e);
                $s = ['ok' => false, 'meldung' => 'Technischer Fehler beim Stammdaten-Abgleich.', 'uebernommen' => []];
            }
            $kasse->refresh();
            try {
                $d = $this->suche->suchen($kasse);
            } catch (Throwable $e) {
                report($e);
                $d = ['ok' => false, 'meldung' => 'Technischer Fehler bei der Dokumentensuche.', 'neu' => 0, 'geaendert' => 0, 'unveraendert' => 0, 'nicht_verfuegbar' => 0, 'gefunden_arten' => []];
            }
            $abgleich = $kasse->abgleich ?? [];
            $abgleich['letzte_pruefung'] = now()->toIso8601String();
            $abgleich['stammdaten'] = ['ok' => $s['ok'], 'meldung' => $s['meldung']];
            $abgleich['dokumente'] = ['ok' => $d['ok'], 'meldung' => $d['meldung'], 'neu' => $d['neu'], 'geaendert' => $d['geaendert']];
            // "Nicht verfuegbar" nur nach einer GELUNGENEN Suche - ein Netzfehler beweist nichts.
            if ($d['ok']) {
                $abgleich['arten_gefunden'] = $d['gefunden_arten'];
                $abgleich['arten_gesucht_at'] = now()->toIso8601String();
            }
            $kasse->forceFill(['abgleich' => $abgleich])->save();

            if ($d['neu'] + $d['geaendert'] > 0 || $s['uebernommen'] !== []) {
                $this->benachrichtigen($kasse, $d['neu'], $d['geaendert'], $s['uebernommen']);
            }

            return ['stammdaten' => $s, 'dokumente' => $d];
        } finally {
            $sperre->release();
        }
    }

    /**
     * Status der drei benoetigten Dokumente einer Kasse. Andere Formulararten
     * erscheinen hier bewusst NICHT (keine offene Aufgabe).
     *
     * @return array<string, array{art: string, titel: string, status: string, text: string, badge: string, fassung: ?GkvFormularVersion, offen: int}>
     */
    public static function dokumentStatus(GkvKrankenkasse $kasse): array
    {
        $formulare = GkvFormular::with(['aktiveVersion', 'versionen'])->where('krankenkasse_id', $kasse->id)
            ->whereIn('form_type', GkvDokumentFund::ARTEN)->get()->keyBy('form_type');
        $funde = GkvDokumentFund::where('krankenkasse_id', $kasse->id)->get(['id', 'art', 'vorschlag_art', 'status']);
        $abgleich = $kasse->abgleich ?? [];
        $gesucht = isset($abgleich['arten_gesucht_at']);
        $gefunden = (array) ($abgleich['arten_gefunden'] ?? []);
        $out = [];
        foreach (GkvDokumentFund::arten() as $art => $titel) {
            $f = $formulare->get($art);
            $aktiv = $f?->aktiveVersion;
            $wartend = $f ? $f->versionen->filter(fn ($v) => $v->freigegeben_at === null && (! $aktiv || $v->id > $aktiv->id))->count() : 0;
            $dieser = $funde->filter(fn ($x) => ($x->art ?? $x->vorschlag_art) === $art);
            $offen = $dieser->filter(fn ($x) => in_array($x->status, GkvDokumentFund::OFFEN, true))->count();
            $hatFunde = $dieser->isNotEmpty();
            $status = match (true) {
                $wartend > 0 => 'zur_freigabe',
                $aktiv !== null && $offen > 0 => 'aktualisierung',
                $aktiv !== null => 'hinterlegt',
                $offen > 0 => 'wird_geprueft',
                $gesucht && ! in_array($art, $gefunden, true) && ! $hatFunde => 'nicht_verfuegbar',
                default => 'fehlt',
            };
            $text = match ($status) {
                'zur_freigabe' => 'Neue Fassung wartet auf Test und Freigabe.',
                'aktualisierung' => 'Auf der Website liegt eine neue Fassung - bitte prüfen. Die freigegebene Fassung bleibt bis dahin in Gebrauch.',
                'hinterlegt' => 'Freigegebene Fassung v'.($aktiv->version_nr ?? '').' wird verwendet.',
                'wird_geprueft' => 'Auf der Website gefunden - bitte prüfen und übernehmen.',
                'nicht_verfuegbar' => 'Bei der Prüfung am '.LocalTime::for((string) $abgleich['arten_gesucht_at'])?->format('d.m.Y').' auf der offiziellen Website nicht gefunden.',
                default => $kasse->auto_abgleich ? 'Noch nicht gesucht - die Suche läuft beim nächsten Abgleich.' : 'Automatische Beschaffung ist aus - von Hand hochladen oder Beschaffung einschalten.',
            };
            $out[$art] = ['art' => $art, 'titel' => $titel, 'status' => $status, 'text' => $text, 'badge' => self::DOKUMENT_BADGE[$status],
                'fassung' => $aktiv, 'offen' => $offen];
        }

        return $out;
    }

    /** @param  list<string>  $stammdaten */
    private function benachrichtigen(GkvKrankenkasse $kasse, int $neu, int $geaendert, array $stammdaten): void
    {
        $teile = [];
        if ($neu > 0) {
            $teile[] = $neu.' neue'.($neu === 1 ? 's Dokument' : ' Dokumente');
        }
        if ($geaendert > 0) {
            $teile[] = $geaendert.' geänderte'.($geaendert === 1 ? 's Dokument' : ' Dokumente');
        }
        if ($stammdaten !== []) {
            $teile[] = 'Stammdaten aktualisiert';
        }
        $empfaenger = User::whereIn('role', ['admin', 'manager', 'support', 'employee'])->get()
            ->filter(fn (User $u) => $u->can('gkv.manage_forms') || $u->can('gkv.manage_companies'))->pluck('id');
        $this->glocke->pushMany($empfaenger, [
            'title' => 'Krankenkasse '.$kasse->name.': '.implode(', ', $teile),
            'body' => 'Neue Dokumente werden erst nach Prüfung und Freigabe verwendet.',
            'link' => route('admin.gkv.kasse.show', [$kasse->id, 'formulare'], false),
            'type' => NotificationService::TYPE_SYSTEM,
            'dedup_key' => 'gkv-abgleich-'.$kasse->id.'-'.now()->format('YmdHi'),
        ]);
    }
}
