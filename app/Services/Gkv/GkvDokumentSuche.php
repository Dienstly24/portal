<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvDokumentFund;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Sucht auf der OFFIZIELLEN Website einer Kasse nach den DREI benoetigten
 * Dokumentarten (Mitgliedsantrag, Familienantrag, Bonusantrag) - ohne KI,
 * ohne kostenpflichtige Dienste (Betreiber-Spezifikation 05.12.2026).
 *
 * Sparsam (Abschnitt 9):
 * - bekannte Adressen zuerst per HEAD pruefen (ETag/Last-Modified); erst bei
 *   einer Aenderung bedingt per GET (If-None-Match/If-Modified-Since) laden;
 * - ein Download, dessen Pruefsumme schon bekannt ist (Fund ODER bereits
 *   hinterlegte Formularfassung), legt NICHTS neu an;
 * - Seiten werden nacheinander und begrenzt abgerufen (max_seiten,
 *   max_pdfs), nur Links mit passenden Stichworten werden verfolgt.
 *
 * Streng (Abschnitt 6): ein PDF wird nur geladen, wenn Linktext oder
 * Dateiname auf eine der drei Arten hindeutet UND nichts auf eine
 * ausgeschlossene Art (Befreiung, Kuendigung, Aenderung, SEPA,
 * Einwilligung, Bescheinigung ...). Die Zuordnung ist nur ein VORSCHLAG -
 * die Art setzt ein Mensch bei der Pruefung.
 */
class GkvDokumentSuche
{
    public const DISK = 'local';

    /** Stichworte je Art (normalisiert: klein, Umlaute ausgeschrieben). */
    public const STICHWORTE = [
        'mitgliedsantrag' => ['mitgliedsantrag', 'mitgliedschaftsantrag', 'aufnahmeantrag', 'beitrittserklaerung', 'mitgliedschaftserklaerung', 'antragaufmitgliedschaft', 'mitgliedwerden'],
        'familienantrag' => ['familienversicherung', 'familienantrag', 'familienfragebogen', 'familienmitversicherung'],
        'bonusantrag' => ['bonusprogramm', 'bonusantrag', 'bonusheft', 'bonuspass', 'bonus'],
    ];

    /** Ausgeschlossene Arten - ein Treffer hier sperrt das Dokument. */
    public const AUSSCHLUSS = ['befreiung', 'kuendigung', 'aenderung', 'adressaenderung', 'bankverbindung', 'sepa', 'lastschrift', 'leistungsantrag',
        'einwilligung', 'datenschutz', 'bescheinigung', 'krankengeld', 'kinderkrankengeld', 'erstattung', 'vollmacht', 'widerruf', 'satzung', 'geschaeftsbericht'];

    /** Links, denen die Suche auf Unterseiten folgt. */
    private const NAVIGATION = ['formular', 'antrag', 'download', 'service', 'mitglied', 'familie', 'bonus', 'wechsel', 'versicherung'];

    /**
     * @return array{ok: bool, meldung: string, neu: int, geaendert: int, unveraendert: int, nicht_verfuegbar: int, gefunden_arten: list<string>}
     */
    public function suchen(GkvKrankenkasse $kasse): array
    {
        $erg = ['ok' => false, 'meldung' => '', 'neu' => 0, 'geaendert' => 0, 'unveraendert' => 0, 'nicht_verfuegbar' => 0, 'gefunden_arten' => []];
        $domain = GkvStammdatenAbgleich::domain($kasse);
        if (! $kasse->auto_abgleich || $domain === null) {
            $erg['meldung'] = $domain === null ? 'Keine https-Website bekannt.' : 'Automatische Beschaffung ist aus.';

            return $erg;
        }
        $web = new GkvWebAbruf($domain);
        $bekannteHashes = $this->bekannteHashes($kasse);
        // Zeitbudget: der Job darf nie laenger laufen als das retry_after
        // seiner Warteschlange (QueueTimeoutTest). Ist es erschoepft, endet
        // die Suche sauber und gilt als NICHT vollstaendig - dann wird auch
        // kein "nicht verfuegbar" daraus abgeleitet.
        $frist = microtime(true) + max(0, (int) config('services.gkv_web.lauf_budget_sekunden', 180));
        $abgebrochen = false;

        // 1) Bereits bekannte Adressen: erst HEAD, nur bei Aenderung laden.
        $gesehen = [];
        foreach ($this->letzteFundeJeAdresse($kasse) as $fund) {
            $gesehen[$fund->quelle_hash] = true;
            if (microtime(true) >= $frist) {
                $abgebrochen = true;
                break;
            }
            if (in_array($fund->status, ['verworfen'], true)) {
                continue; // verworfene Adresse wird nicht erneut geladen
            }
            $erg['gefunden_arten'][] = (string) ($fund->art ?? $fund->vorschlag_art);
            $r = $this->bekannteAdressePruefen($kasse, $web, $fund, $bekannteHashes);
            $erg[$r]++;
        }

        // 2) Offizielle Website nach neuen Dokumenten der drei Arten durchsuchen.
        $start = rtrim((string) GkvStammdatenAbgleich::website($kasse), '/').'/';
        $seiten = array_values(array_unique(array_merge([$start], (array) (GkvStammdatenAbgleich::eintrag($kasse)['formular_seiten'] ?? []))));
        $besucht = [];
        $warteschlange = array_map(fn ($u) => [$u, 0, $start], $seiten);
        $pdfs = 0;
        $maxSeiten = (int) config('services.gkv_web.max_seiten', 25);
        $maxPdfs = (int) config('services.gkv_web.max_pdfs', 30);
        $startErreicht = false;
        while (! $abgebrochen && $warteschlange !== [] && count($besucht) < $maxSeiten && $pdfs < $maxPdfs) {
            if (microtime(true) >= $frist) {
                $abgebrochen = true;
                break;
            }
            [$url, $tiefe] = array_shift($warteschlange);
            if (isset($besucht[$url])) {
                continue;
            }
            $besucht[$url] = true;
            $seite = $web->hole($url);
            if ($seite === null || ! str_contains(strtolower((string) $seite->header('Content-Type')), 'html')) {
                continue;
            }
            $startErreicht = true;
            foreach ($web->links($seite->body(), $url) as $l) {
                if (! $web->erlaubt($l['url'])) {
                    continue;
                }
                $istPdf = str_ends_with(strtolower((string) parse_url($l['url'], PHP_URL_PATH)), '.pdf');
                if ($istPdf) {
                    $art = self::artVorschlag($l['text'].' '.basename((string) parse_url($l['url'], PHP_URL_PATH)));
                    $h = hash('sha256', $l['url']);
                    if ($art === null || isset($gesehen[$h])) {
                        continue;
                    }
                    $gesehen[$h] = true;
                    $pdfs++;
                    $r = $this->neueAdresse($kasse, $web, $l['url'], $url, $l['text'], $art, $bekannteHashes);
                    if ($r !== null) {
                        $erg[$r]++;
                        $erg['gefunden_arten'][] = $art;
                    }
                    if ($pdfs >= $maxPdfs) {
                        break;
                    }
                } elseif ($tiefe < 2 && ! isset($besucht[$l['url']]) && self::enthaelt($l['text'].' '.$l['url'], self::NAVIGATION)) {
                    $warteschlange[] = [$l['url'], $tiefe + 1, $url];
                }
            }
        }
        $erg['ok'] = $startErreicht && ! $abgebrochen;
        $erg['gefunden_arten'] = array_values(array_unique(array_filter($erg['gefunden_arten'])));
        $erg['meldung'] = match (true) {
            $abgebrochen => 'Zeitbudget erschöpft - die Suche wird beim nächsten Lauf fortgesetzt.',
            $startErreicht => count($besucht).' Seiten durchsucht.',
            default => 'Die offizielle Website war nicht abrufbar.',
        };

        return $erg;
    }

    /**
     * Art-VORSCHLAG aus Linktext/Dateiname; null = keine der drei Arten
     * oder ausgeschlossen. Nie eine Einstufung - nur, ob geladen wird.
     */
    public static function artVorschlag(string $text): ?string
    {
        $n = self::norm($text);
        foreach (self::AUSSCHLUSS as $wort) {
            if (str_contains($n, $wort)) {
                return null;
            }
        }
        foreach (self::STICHWORTE as $art => $woerter) {
            foreach ($woerter as $wort) {
                if (str_contains($n, $wort)) {
                    return $art;
                }
            }
        }

        return null;
    }

    /** Eine bekannte Adresse pruefen. @return string unveraendert | geaendert | nicht_verfuegbar */
    private function bekannteAdressePruefen(GkvKrankenkasse $kasse, GkvWebAbruf $web, GkvDokumentFund $fund, array &$bekannteHashes): string
    {
        $kopf = $web->kopf($fund->quelle_url);
        if ($kopf !== null && in_array($kopf->status(), [404, 410], true)) {
            if ($fund->offen()) {
                $fund->update(['status' => 'nicht_mehr_verfuegbar', 'abgerufen_at' => now()]);
            }

            return 'nicht_verfuegbar';
        }
        if ($kopf !== null && $kopf->status() === 200) {
            $etag = (string) $kopf->header('ETag');
            $lm = (string) $kopf->header('Last-Modified');
            if (($etag !== '' && $etag === (string) $fund->etag) || ($etag === '' && $lm !== '' && $lm === (string) $fund->last_modified)) {
                return 'unveraendert'; // nichts geladen, nichts geschrieben
            }
        }
        $bedingt = array_filter(['If-None-Match' => (string) $fund->etag, 'If-Modified-Since' => (string) $fund->last_modified]);
        $r = $web->hole($fund->quelle_url, (int) config('services.gkv_web.max_pdf_bytes'), $bedingt);
        if ($r === null || $r->status() === 304) {
            return 'unveraendert';
        }
        $pdf = $r->body();
        $hash = hash('sha256', $pdf);
        if ($hash === $fund->sha256 || isset($bekannteHashes[$hash]) || ! str_starts_with(ltrim($pdf), '%PDF-')) {
            // Inhalt gleich (z.B. nur neuer ETag): Merkmale nachziehen, keine neue Datei.
            if ($hash === $fund->sha256 && ((string) $r->header('ETag') !== (string) $fund->etag || (string) $r->header('Last-Modified') !== (string) $fund->last_modified)) {
                $fund->update(['etag' => $this->kurz($r->header('ETag'), 190), 'last_modified' => $this->kurz($r->header('Last-Modified'), 64)]);
            }

            return 'unveraendert';
        }
        $this->speichern($kasse, $fund->quelle_url, $fund->gefunden_auf, $fund->linktext, $fund->art ?? $fund->vorschlag_art, $pdf, $r, 'geaendert', $fund->id);
        $bekannteHashes[$hash] = true;

        return 'geaendert';
    }

    /** @return string|null neu | unveraendert | null (nicht ladbar) */
    private function neueAdresse(GkvKrankenkasse $kasse, GkvWebAbruf $web, string $url, string $seite, string $text, string $art, array &$bekannteHashes): ?string
    {
        $r = $web->hole($url, (int) config('services.gkv_web.max_pdf_bytes'));
        if ($r === null || $r->status() !== 200) {
            return null;
        }
        $pdf = $r->body();
        if (! str_starts_with(ltrim($pdf), '%PDF-')) {
            return null;
        }
        $hash = hash('sha256', $pdf);
        if (isset($bekannteHashes[$hash])) {
            return 'unveraendert'; // bereits hinterlegt (Fassung oder Fund) - wiederverwenden
        }
        $this->speichern($kasse, $url, $seite, $text, $art, $pdf, $r, 'neu', null);
        $bekannteHashes[$hash] = true;

        return 'neu';
    }

    private function speichern(GkvKrankenkasse $kasse, string $url, ?string $seite, ?string $text, ?string $art, string $pdf, Response $r, string $status, ?int $vorgaenger): GkvDokumentFund
    {
        $hash = hash('sha256', $pdf);
        $pfad = 'gkv/funde/'.$kasse->uuid.'/'.$hash.'.pdf';
        Storage::disk(self::DISK)->put($pfad, $pdf);

        return GkvDokumentFund::create([
            'krankenkasse_id' => $kasse->id, 'quelle_url' => $url, 'quelle_hash' => hash('sha256', $url), 'gefunden_auf' => $seite,
            'linktext' => $text !== null ? mb_substr($text, 0, 255) : null,
            'dateiname' => mb_substr(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), 0, 255),
            'sha256' => $hash, 'bytes' => strlen($pdf), 'etag' => $this->kurz($r->header('ETag'), 190),
            'last_modified' => $this->kurz($r->header('Last-Modified'), 64), 'datei_pfad' => $pfad,
            'status' => $status, 'vorschlag_art' => $art, 'vorgaenger_id' => $vorgaenger, 'abgerufen_at' => now(),
        ]);
    }

    /** @return Collection<int, GkvDokumentFund> juengster Fund je Adresse */
    private function letzteFundeJeAdresse(GkvKrankenkasse $kasse)
    {
        return GkvDokumentFund::where('krankenkasse_id', $kasse->id)->orderByDesc('id')->get()->unique('quelle_hash')->values();
    }

    /** @return array<string, true> Pruefsummen, die schon hinterlegt sind (Funde + Fassungen dieser Kasse) */
    private function bekannteHashes(GkvKrankenkasse $kasse): array
    {
        $funde = GkvDokumentFund::where('krankenkasse_id', $kasse->id)->pluck('sha256')->all();
        $fassungen = GkvFormularVersion::whereIn('formular_id', GkvFormular::where('krankenkasse_id', $kasse->id)->select('id'))->pluck('pdf_hash')->all();

        return array_fill_keys(array_filter(array_merge($funde, $fassungen)), true);
    }

    /** @param  list<string>  $woerter */
    private static function enthaelt(string $text, array $woerter): bool
    {
        $n = self::norm($text);
        foreach ($woerter as $w) {
            if (str_contains($n, $w)) {
                return true;
            }
        }

        return false;
    }

    private static function norm(string $text): string
    {
        $n = strtr(mb_strtolower(rawurldecode($text)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z0-9]/', '', $n);
    }

    private function kurz(?string $wert, int $max): ?string
    {
        $wert = trim((string) $wert);

        return $wert === '' ? null : mb_substr($wert, 0, $max);
    }
}
