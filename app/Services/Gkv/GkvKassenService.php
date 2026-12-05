<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKasseRecht;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Der EINE Schreibweg fuer die Einstellungen einer Krankenkasse.
 * Jede Methode prueft das zugehoerige GKV-Recht SELBST (zusaetzlich zur
 * Route) und schreibt jede Aenderung mit alt/neu in den append-only
 * Aenderungsverlauf (gkv_aenderungen).
 */
class GkvKassenService
{
    /** Felder der Stammdaten, die verglichen und protokolliert werden. */
    public const STAMMDATEN = ['name', 'kurzname', 'ik_nummer', 'anschrift', 'website', 'telefon', 'fax', 'email_allgemein', 'notiz_intern', 'config'];

    public const VERSAND = ['versandweg', 'antrag_email', 'portal_url', 'zustaendig_user_id'];

    /**
     * Neue Kasse - immer INAKTIV. Aktiv wird sie erst ueber aktivieren(),
     * wenn die Einrichtung vollstaendig ist.
     *
     * @param  array<string, mixed>  $daten
     */
    public function anlegen(User $user, array $daten, ?UploadedFile $logo = null): GkvKrankenkasse
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');

        return DB::transaction(function () use ($user, $daten, $logo) {
            $kasse = new GkvKrankenkasse(array_intersect_key($daten, array_flip(self::STAMMDATEN)));
            $kasse->forceFill(['aktiv' => false, 'versandweg' => 'email'])->save();
            $this->log($kasse, $user, 'stammdaten', 'angelegt', null, $this->auszug($kasse, self::STAMMDATEN));
            if ($logo) {
                $this->logoSetzen($kasse, $user, $logo);
            }

            return $kasse;
        });
    }

    /** @param  array<string, mixed>  $daten */
    public function stammdatenSpeichern(GkvKrankenkasse $kasse, User $user, array $daten): GkvKrankenkasse
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        $alt = $this->auszug($kasse, self::STAMMDATEN);
        $kasse->fill(array_intersect_key($daten, array_flip(self::STAMMDATEN)));
        $neu = $this->auszug($kasse, self::STAMMDATEN);
        [$a, $n] = $this->differenz($alt, $neu);
        if ($n !== []) {
            $kasse->save();
            $this->log($kasse, $user, 'stammdaten', 'geaendert', $a, $n);
        }

        return $kasse;
    }

    public function logoSetzen(GkvKrankenkasse $kasse, User $user, UploadedFile $datei): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        // Neu kodieren statt die Datei zu uebernehmen: entfernt Metadaten
        // und alles, was in einer "Bilddatei" sonst noch stecken koennte.
        // Groesse VOR dem Dekodieren pruefen: eine kleine Datei kann ein
        // riesiges Bild enthalten (Speicher beim Entpacken).
        $info = @getimagesize($datei->getRealPath());
        if ($info === false || $info[0] > 2000 || $info[1] > 2000) {
            throw new GkvFehler('Das Logo ist kein lesbares Bild oder groesser als 2000 x 2000 Pixel.');
        }
        $bild = @imagecreatefromstring((string) file_get_contents($datei->getRealPath()));
        if ($bild === false) {
            throw new GkvFehler('Das Logo ist kein lesbares Bild (PNG, JPG oder WebP).');
        }
        imagesavealpha($bild, true);
        ob_start();
        imagepng($bild);
        $png = (string) ob_get_clean();
        imagedestroy($bild);

        $pfad = 'gkv/logos/'.$kasse->uuid.'-'.Str::random(8).'.png';
        Storage::disk('local')->put($pfad, $png);
        $vorher = $kasse->logo_pfad;
        $kasse->forceFill(['logo_pfad' => $pfad])->save();
        if ($vorher) {
            Storage::disk('local')->delete($vorher);
        }
        $this->log($kasse, $user, 'logo', $vorher ? 'ersetzt' : 'hochgeladen', null, null);
    }

    public function logoEntfernen(GkvKrankenkasse $kasse, User $user): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        if ($kasse->logo_pfad) {
            Storage::disk('local')->delete($kasse->logo_pfad);
            $kasse->forceFill(['logo_pfad' => null])->save();
            $this->log($kasse, $user, 'logo', 'entfernt', null, null);
        }
    }

    public function aktivieren(GkvKrankenkasse $kasse, User $user): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        $maengel = GkvKassenBereitschaft::maengel($kasse);
        if ($maengel !== []) {
            throw new GkvFehler('Die Kasse kann noch nicht aktiviert werden: '.implode(' ', $maengel));
        }
        if (! $kasse->aktiv) {
            $kasse->forceFill(['aktiv' => true])->save();
            $this->log($kasse, $user, 'status', 'aktiviert', ['aktiv' => false], ['aktiv' => true]);
        }
    }

    public function deaktivieren(GkvKrankenkasse $kasse, User $user, ?string $grund): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        if ($kasse->aktiv) {
            $kasse->forceFill(['aktiv' => false])->save();
            $this->log($kasse, $user, 'status', 'deaktiviert', ['aktiv' => true], ['aktiv' => false], $grund);
        }
    }

    /**
     * Die EINE Unternehmens-Vermittler-ID der Kasse setzen oder aendern.
     * Eine Aenderung braucht einen Grund; bestehende Antraege behalten
     * ihre eingefrorene ID.
     */
    public function vermittlerIdSetzen(GkvKrankenkasse $kasse, User $user, string $wert, ?string $grund): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_vermittler_id');
        $wert = trim($wert);
        if ($wert === '' || mb_strlen($wert) > 100 || ! preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\/_-]*$/u', $wert)) {
            throw new GkvFehler('Die Vermittler-ID ist leer oder enthält unzulässige Zeichen.');
        }
        $bisher = $kasse->vermittlerId();
        if ($bisher === $wert) {
            return;
        }
        if ($bisher !== null && trim((string) $grund) === '') {
            throw new GkvFehler('Für die Änderung einer bestehenden Vermittler-ID ist ein Grund Pflicht.');
        }

        DB::transaction(function () use ($kasse, $user, $wert, $grund, $bisher) {
            $zeile = GkvVermittlernummer::where('krankenkasse_id', $kasse->id)->where('inhaber_type', 'firma')->first()
                ?? new GkvVermittlernummer(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma']);
            $zeile->fill(['vermittler_id' => $wert, 'aktiv' => true])->save();
            $this->log($kasse, $user, 'vermittler_id', $bisher === null ? 'hinterlegt' : 'geaendert',
                ['vermittler_id' => $bisher], ['vermittler_id' => $wert], $grund);
        });
    }

    /** @param  array<string, mixed>  $daten */
    public function kontaktSpeichern(GkvKrankenkasse $kasse, User $user, array $daten, ?GkvKassenKontakt $kontakt = null): GkvKassenKontakt
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_contacts');
        $felder = ['name', 'vorname', 'nachname', 'abteilung', 'funktion', 'email', 'telefon', 'mobil', 'fax', 'rolle', 'region', 'notiz'];
        $daten = array_intersect_key($daten, array_flip($felder));
        // Anzeigename aus Vor- und Nachname (die Spalte `name` lesen Versand
        // und Listen weiterhin); ohne beide bleibt ein frei eingetragener Name.
        $voll = trim(trim((string) ($daten['vorname'] ?? '')).' '.trim((string) ($daten['nachname'] ?? '')));
        if ($voll !== '') {
            $daten['name'] = $voll;
        }
        if ($kontakt === null) {
            $kontakt = GkvKassenKontakt::create($daten + ['krankenkasse_id' => $kasse->id, 'aktiv' => true]);
            $this->log($kasse, $user, 'kontakt', 'angelegt', null, $this->auszug($kontakt, $felder), null, $kontakt->id);

            return $kontakt;
        }
        if ((int) $kontakt->krankenkasse_id !== (int) $kasse->id) {
            throw new GkvFehler('Der Kontakt gehört nicht zu dieser Kasse.');
        }
        $alt = $this->auszug($kontakt, $felder);
        $kontakt->fill($daten);
        [$a, $n] = $this->differenz($alt, $this->auszug($kontakt, $felder));
        if ($n !== []) {
            $kontakt->save();
            $this->log($kasse, $user, 'kontakt', 'geaendert', $a, $n, null, $kontakt->id);
        }

        return $kontakt;
    }

    /**
     * Ansprechpartner LOESCHEN (nur manage_contacts, nur von Hand - das System
     * legt nie Kontakte an, aendert oder loescht sie). Ein Verweis im
     * Versand-Routing wird mit entfernt; der Aenderungsverlauf behaelt die
     * Angaben (wer, wann, was).
     */
    public function kontaktLoeschen(GkvKrankenkasse $kasse, User $user, GkvKassenKontakt $kontakt): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_contacts');
        if ((int) $kontakt->krankenkasse_id !== (int) $kasse->id) {
            throw new GkvFehler('Der Kontakt gehört nicht zu dieser Kasse.');
        }
        $felder = ['name', 'vorname', 'nachname', 'abteilung', 'funktion', 'email', 'telefon', 'mobil', 'fax', 'rolle'];
        DB::transaction(function () use ($kasse, $user, $kontakt, $felder) {
            $config = $kasse->config ?? [];
            $routing = array_filter((array) ($config['routing'] ?? []), fn ($id) => (int) $id !== (int) $kontakt->id);
            if ($routing !== ($config['routing'] ?? [])) {
                if ($routing === []) {
                    unset($config['routing']);
                } else {
                    $config['routing'] = $routing;
                }
                $kasse->config = $config === [] ? null : $config;
                $kasse->save();
            }
            $this->log($kasse, $user, 'kontakt', 'geloescht', $this->auszug($kontakt, $felder), null, null, $kontakt->id);
            $kontakt->delete();
        });
    }

    public function kontaktUmschalten(GkvKrankenkasse $kasse, User $user, GkvKassenKontakt $kontakt): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_contacts');
        if ((int) $kontakt->krankenkasse_id !== (int) $kasse->id) {
            throw new GkvFehler('Der Kontakt gehört nicht zu dieser Kasse.');
        }
        $kontakt->aktiv = ! $kontakt->aktiv;
        $kontakt->save();
        $this->log($kasse, $user, 'kontakt', $kontakt->aktiv ? 'aktiviert' : 'deaktiviert', null, ['name' => $kontakt->name, 'rolle' => $kontakt->rolle], null, $kontakt->id);
    }

    /**
     * Versandweg, Rueckfall-Adresse, Queue und Empfaenger je Nachrichtenart.
     *
     * @param  array<string, mixed>  $daten
     * @param  array<string, mixed>  $routing  Nachrichtenart => kontakt_id
     */
    public function versandSpeichern(GkvKrankenkasse $kasse, User $user, array $daten, array $routing): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_contacts');
        $gueltigeKontakte = GkvKassenKontakt::where('krankenkasse_id', $kasse->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $neuRouting = [];
        foreach (array_keys(GkvKrankenkasse::NACHRICHTENARTEN) as $art) {
            $id = (int) ($routing[$art] ?? 0);
            if ($id > 0) {
                if (! in_array($id, $gueltigeKontakte, true)) {
                    throw new GkvFehler('Ein gewählter Kontakt gehört nicht zu dieser Kasse.');
                }
                $neuRouting[$art] = $id;
            }
        }

        $alt = $this->auszug($kasse, self::VERSAND) + ['routing' => ($kasse->config ?? [])['routing'] ?? []];
        $kasse->fill(array_intersect_key($daten, array_flip(self::VERSAND)));
        $config = $kasse->config ?? [];
        if ($neuRouting === []) {
            unset($config['routing']);
        } else {
            $config['routing'] = $neuRouting;
        }
        $kasse->config = $config === [] ? null : $config;
        $neu = $this->auszug($kasse, self::VERSAND) + ['routing' => $neuRouting];
        [$a, $n] = $this->differenz($alt, $neu);
        if ($n !== []) {
            $kasse->save();
            $this->log($kasse, $user, 'versand', 'geaendert', $a, $n);
        }
    }

    /**
     * Rechte je Mitarbeiter fuer DIESE Kasse. Nur admin.
     *
     * @param  array<int|string, mixed>  $eingabe  user_id => [erstellen, senden, genehmigen]
     */
    public function kassenRechteSpeichern(GkvKrankenkasse $kasse, User $user, array $eingabe): void
    {
        if ($user->role !== 'admin') {
            throw new GkvFehler('Rechte vergibt nur der Admin.');
        }
        $aenderungen = [];
        foreach (User::whereIn('role', ['manager', 'support', 'employee'])->pluck('id') as $uid) {
            $r = (array) ($eingabe[$uid] ?? []);
            $werte = ['darf_erstellen' => ! empty($r['erstellen']), 'darf_senden' => ! empty($r['senden']), 'darf_genehmigen' => ! empty($r['genehmigen'])];
            $bisher = GkvKasseRecht::where('user_id', $uid)->where('krankenkasse_id', $kasse->id)->first();
            $vorher = $bisher ? ['darf_erstellen' => (bool) $bisher->darf_erstellen, 'darf_senden' => (bool) $bisher->darf_senden, 'darf_genehmigen' => (bool) $bisher->darf_genehmigen]
                : ['darf_erstellen' => false, 'darf_senden' => false, 'darf_genehmigen' => false];
            if ($vorher === $werte) {
                continue;
            }
            if (in_array(true, $werte, true)) {
                GkvKasseRecht::updateOrCreate(['user_id' => $uid, 'krankenkasse_id' => $kasse->id], $werte);
            } else {
                $bisher?->delete();
            }
            $aenderungen[$uid] = ['vorher' => $vorher, 'nachher' => $werte];
        }
        if ($aenderungen !== []) {
            $this->log($kasse, $user, 'rechte', 'geaendert', array_map(fn ($x) => $x['vorher'], $aenderungen), array_map(fn ($x) => $x['nachher'], $aenderungen));
        }
    }

    /**
     * @param  array<string, mixed>|null  $alt
     * @param  array<string, mixed>|null  $neu
     */
    /**
     * Verlangte Unterlagen und technische Grenzen der Anhaenge (config.unterlagen,
     * config.anhang). Nur was hier steht, verlangt das System bei Antraegen.
     *
     * @param  list<array{typ?: mixed, regel?: mixed}>  $regeln
     * @param  array{max_mb?: mixed, formate?: mixed}  $anhang
     */
    public function unterlagenSpeichern(GkvKrankenkasse $kasse, User $user, array $regeln, array $anhang): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        $neuRegeln = [];
        foreach ($regeln as $r) {
            $typ = (string) ($r['typ'] ?? '');
            $regel = (string) ($r['regel'] ?? '');
            if ($typ === '' && $regel === '') {
                continue;
            }
            if (! isset(GkvUnterlagen::TYPEN[$typ]) || ! isset(GkvUnterlagen::REGELN[$regel])) {
                throw new GkvFehler('Unbekannter Unterlagentyp oder unbekannte Bedingung.');
            }
            $neuRegeln[$typ.'|'.$regel] = ['typ' => $typ, 'regel' => $regel];
        }
        $neuRegeln = array_values($neuRegeln);
        $formate = array_values(array_intersect(array_map('strval', (array) ($anhang['formate'] ?? [])), array_keys(GkvUnterlagen::FORMATE)));
        if ($formate === [] || ! in_array('pdf', $formate, true)) {
            throw new GkvFehler('PDF muss als Format erlaubt sein - das Antragsformular ist ein PDF.');
        }
        $neuAnhang = ['max_mb' => max(1, min(50, (int) ($anhang['max_mb'] ?? 10))), 'formate' => $formate];

        $config = $kasse->config ?? [];
        $alt = ['unterlagen' => $config['unterlagen'] ?? [], 'anhang' => $config['anhang'] ?? null];
        $config['unterlagen'] = $neuRegeln;
        $config['anhang'] = $neuAnhang;
        if ($neuRegeln === []) {
            unset($config['unterlagen']);
        }
        [$a, $n] = $this->differenz($alt, ['unterlagen' => $neuRegeln, 'anhang' => $neuAnhang]);
        if ($n !== []) {
            $kasse->config = $config;
            $kasse->save();
            $this->log($kasse, $user, 'unterlagen', 'geaendert', $a, $n);
        }
    }

    public function log(?GkvKrankenkasse $kasse, ?User $user, string $bereich, string $aktion, ?array $alt, ?array $neu, ?string $grund = null, ?int $objektId = null): GkvAenderung
    {
        return GkvAenderung::create([
            'krankenkasse_id' => $kasse?->id, 'bereich' => $bereich, 'aktion' => $aktion, 'objekt_id' => $objektId,
            'alt' => $alt, 'neu' => $neu, 'grund' => $grund !== null && trim($grund) !== '' ? mb_substr(trim($grund), 0, 2000) : null,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * @param  list<string>  $felder
     * @return array<string, mixed>
     */
    private function auszug(object $modell, array $felder): array
    {
        $out = [];
        foreach ($felder as $f) {
            $out[$f] = $modell->{$f} ?? null;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $alt
     * @param  array<string, mixed>  $neu
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function differenz(array $alt, array $neu): array
    {
        $a = [];
        $n = [];
        foreach ($neu as $k => $v) {
            $vorher = $alt[$k] ?? null;
            $gleich = is_array($v) || is_array($vorher) ? json_encode($v) === json_encode($vorher) : (string) $v === (string) $vorher;
            if (! $gleich) {
                $a[$k] = $vorher;
                $n[$k] = $v;
            }
        }

        return [$a, $n];
    }
}
