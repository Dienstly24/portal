<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvProvision;
use App\Models\Gkv\GkvProvisionAbgleich;
use App\Models\Gkv\GkvProvisionImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Provisions-EINGANG aus GKV-Antraegen. Bewusst ein eigener kleiner Strang
 * (gkv_provision_*): die vorhandenen Provisionsstraenge gleichen gegen
 * VERTRAEGE ab, hier ist der Bezug der ANTRAG mit Vorgangsnummer.
 *
 * Nur mit dem Recht provisionen-verwalten. Nichts wird automatisch
 * gebucht: der Import schlaegt vor, ein Mensch bestaetigt jede Zeile.
 */
class GkvProvisionService
{
    public const SPALTEN = [
        'vorgangsnummer' => ['vorgangsnummer', 'vorgang', 'referenz', 'referenznummer', 'ihrzeichen'],
        'mitgliedsnummer' => ['mitgliedsnummer', 'mitgliedsnr', 'versichertennummer', 'kvnr', 'krankenversichertennummer'],
        'nachname' => ['nachname', 'name', 'familienname', 'versicherter'],
        'vorname' => ['vorname'],
        'geburtsdatum' => ['geburtsdatum', 'gebdatum', 'geboren', 'geburtstag'],
        'betrag' => ['betrag', 'provision', 'verguetung', 'courtage', 'summe'],
    ];

    public function __construct(private GkvProvisionMatcher $matcher)
    {
    }

    public function importieren(GkvKrankenkasse $kasse, string $monat, string $inhalt, string $dateiname, User $user): GkvProvisionImport
    {
        $this->darf($user);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monat)) {
            throw new GkvFehler('Monat im Format JJJJ-MM angeben.');
        }
        $hash = hash('sha256', $inhalt);
        if (GkvProvisionImport::where('krankenkasse_id', $kasse->id)->where('datei_hash', $hash)->exists()) {
            throw new GkvFehler('Diese Datei wurde fuer diese Kasse bereits eingelesen.');
        }
        $zeilen = str_starts_with($inhalt, '%PDF') ? $this->ausPdf($kasse, $inhalt) : $this->ausCsv($kasse, $inhalt);
        if ($zeilen === []) {
            throw new GkvFehler('In der Datei wurden keine Abrechnungszeilen erkannt.');
        }

        return DB::transaction(function () use ($kasse, $monat, $inhalt, $hash, $dateiname, $user, $zeilen) {
            $pfad = 'gkv/provisionen/'.$kasse->id.'/'.$monat.'-'.substr($hash, 0, 12).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $dateiname);
            Storage::disk('local')->put($pfad, $inhalt);
            $import = GkvProvisionImport::create([
                'krankenkasse_id' => $kasse->id, 'monat' => $monat, 'datei_pfad' => $pfad, 'datei_hash' => $hash,
                'importiert_von' => $user->id, 'anzahl_zeilen' => count($zeilen), 'status' => 'offen',
            ]);
            foreach ($zeilen as $i => $z) {
                $m = $this->matcher->finde((int) $kasse->id, $z);
                GkvProvisionAbgleich::create([
                    'import_id' => $import->id, 'zeile' => $i + 1, 'zeile_inhalt' => $z,
                    'betrag' => self::betrag($z['betrag'] ?? null), 'matched_antrag_id' => $m['antrag_id'],
                    'match_konfidenz' => $m['konfidenz'], 'match_grund' => $m['grund'], 'status' => $m['status'],
                ]);
            }

            return $import;
        });
    }

    /** Wurde fuer diesen Antrag in diesem Monat schon eine Provision bestaetigt? */
    public function duplikat(int $antragId, string $monat): ?GkvProvision
    {
        return GkvProvision::where('antrag_id', $antragId)->where('monat', $monat)->first();
    }

    public function bestaetigen(GkvProvisionAbgleich $zeile, int $antragId, User $user, bool $trotzDuplikat = false): GkvProvision
    {
        $this->darf($user, 'gkv.confirm_provisions');

        return DB::transaction(function () use ($zeile, $antragId, $user, $trotzDuplikat) {
            /** @var GkvProvisionAbgleich $zeile */
            $zeile = GkvProvisionAbgleich::whereKey($zeile->id)->lockForUpdate()->firstOrFail();
            if (in_array($zeile->status, ['bestaetigt', 'abgelehnt'], true)) {
                throw new GkvFehler('Diese Zeile ist bereits bearbeitet.');
            }
            $import = $zeile->import;
            $antrag = GkvAntrag::whereKey($antragId)->where('krankenkasse_id', $import->krankenkasse_id)->first();
            if (! $antrag) {
                throw new GkvFehler('Der Antrag gehoert nicht zu dieser Kasse.');
            }
            if (! $trotzDuplikat && ($d = $this->duplikat($antrag->id, $import->monat))) {
                throw new GkvFehler('DUPLIKAT: Fuer '.$antrag->vorgangsnummer.' ist im Monat '.$import->monat
                    .' bereits eine Provision bestaetigt ('.number_format((float) $d->betrag, 2, ',', '.').' EUR). Nur mit ausdruecklicher Bestaetigung.');
            }
            $p = GkvProvision::create([
                'antrag_id' => $antrag->id, 'krankenkasse_id' => $import->krankenkasse_id, 'abgleich_id' => $zeile->id,
                'monat' => $import->monat, 'betrag' => $zeile->betrag ?? 0,
                'mitgliedsnummer' => mb_substr((string) (($zeile->zeile_inhalt ?? [])['mitgliedsnummer'] ?? ''), 0, 30) ?: null,
                'match_typ' => (int) $zeile->matched_antrag_id === (int) $antrag->id ? 'vorschlag' : 'manuell',
                'match_bestaetigt_von' => $user->id, 'bestaetigt_am' => now(),
            ]);
            $zeile->forceFill(['status' => 'bestaetigt', 'bearbeitet_von' => $user->id, 'bearbeitet_at' => now(), 'matched_antrag_id' => $antrag->id])->save();
            $this->importStatus($import);

            return $p;
        });
    }

    public function ablehnen(GkvProvisionAbgleich $zeile, User $user, string $notiz): void
    {
        $this->darf($user, 'gkv.confirm_provisions');
        if (in_array($zeile->status, ['bestaetigt', 'abgelehnt'], true)) {
            throw new GkvFehler('Diese Zeile ist bereits bearbeitet.');
        }
        $zeile->forceFill([
            'status' => 'abgelehnt', 'bearbeitet_von' => $user->id, 'bearbeitet_at' => now(),
            'match_grund' => mb_substr(trim('Abgelehnt: '.$notiz), 0, 255),
        ])->save();
        $this->importStatus($zeile->import);
    }

    private function importStatus(GkvProvisionImport $import): void
    {
        $offen = $import->zeilen()->whereNotIn('status', ['bestaetigt', 'abgelehnt'])->exists();
        $import->forceFill(['status' => $offen ? 'offen' : 'erledigt'])->save();
    }

    /**
     * Einlesen: gkv.manage_provisions (schliesst provisionen-verwalten ein).
     * Bestaetigen/Ablehnen: gkv.confirm_provisions - ein eigenes Recht, weil
     * erst die Bestaetigung eine Provision entstehen laesst.
     */
    private function darf(User $user, string $recht = 'gkv.manage_provisions'): void
    {
        if (! GkvBerechtigung::darf($user, $recht)) {
            throw new GkvFehler('Provisionen sieht und bearbeitet nur, wer das Recht dafuer hat.');
        }
    }

    /** @return list<array<string, string|null>> */
    private function ausCsv(GkvKrankenkasse $kasse, string $inhalt): array
    {
        $inhalt = (string) preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
        if (! mb_check_encoding($inhalt, 'UTF-8')) {
            $inhalt = (string) mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
        }
        $zeilen = preg_split('/\r\n|\r|\n/', trim($inhalt)) ?: [];
        if (count($zeilen) < 2) {
            return [];
        }
        $trenner = substr_count($zeilen[0], ';') >= substr_count($zeilen[0], ',') ? ';' : ',';
        $kopf = array_map(fn ($h) => GkvProvisionMatcher::norm((string) $h), str_getcsv($zeilen[0], $trenner, '"', ''));
        $vorgabe = (array) (($kasse->config ?? [])['provision_spalten'] ?? []);
        $index = [];
        foreach (self::SPALTEN as $feld => $namen) {
            $namen = isset($vorgabe[$feld]) ? [GkvProvisionMatcher::norm((string) $vorgabe[$feld])] : $namen;
            foreach ($kopf as $i => $h) {
                if (in_array($h, $namen, true) && ! in_array($i, $index, true)) {
                    $index[$feld] = $i;

                    break;
                }
            }
        }
        if (! isset($index['betrag']) || ! isset($index['nachname'])) {
            throw new GkvFehler('CSV braucht mindestens die Spalten Name/Nachname und Betrag (Spaltennamen je Kasse unter config.provision_spalten einstellbar).');
        }
        $out = [];
        foreach (array_slice($zeilen, 1) as $z) {
            if (trim($z) === '') {
                continue;
            }
            $werte = str_getcsv($z, $trenner, '"', '');
            $r = [];
            foreach (array_keys(self::SPALTEN) as $feld) {
                $r[$feld] = isset($index[$feld]) ? trim((string) ($werte[$index[$feld]] ?? '')) : null;
            }
            $out[] = $r;
        }

        return $out;
    }

    /** @return list<array<string, string|null>> */
    private function ausPdf(GkvKrankenkasse $kasse, string $inhalt): array
    {
        $muster = (string) (($kasse->config ?? [])['provision_regex'] ?? '');
        if ($muster === '' || @preg_match($muster, '') === false) {
            throw new GkvFehler('Fuer PDF-Abrechnungen dieser Kasse ist kein Zeilenmuster (config.provision_regex) hinterlegt - bitte als CSV einlesen.');
        }
        try {
            $text = (new Parser)->parseContent($inhalt)->getText();
        } catch (Throwable) {
            throw new GkvFehler('Die PDF-Abrechnung hat keine lesbare Textebene.');
        }
        preg_match_all($muster, $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $t) {
            $r = [];
            foreach (array_keys(self::SPALTEN) as $feld) {
                $r[$feld] = isset($t[$feld]) ? trim($t[$feld]) : null;
            }
            $out[] = $r;
        }

        return $out;
    }

    public static function betrag(?string $s): ?float
    {
        $s = trim((string) $s);
        if ($s === '') {
            return null;
        }
        $s = (string) preg_replace('/[^0-9,.\-]/', '', $s);
        if (str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return is_numeric($s) ? round((float) $s, 2) : null;
    }
}
