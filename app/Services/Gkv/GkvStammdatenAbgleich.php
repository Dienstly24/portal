<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvKrankenkasse;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Allgemeine Unternehmensdaten einer Krankenkasse automatisch beschaffen
 * (Betreiber-Spezifikation 05.12.2026, Abschnitt 3). Ohne KI, ohne
 * kostenpflichtige Dienste: Website + Impressum abrufen, beschriftete Werte
 * lesen.
 *
 * Die Werte stehen in den VORHANDENEN Spalten der Kasse; je Feld haelt
 * `stammdaten_quelle` den Pruefstand fest:
 *   status   verifiziert | unbestaetigt | fehlt
 *   wert     der offiziell gefundene Wert bzw. der nicht bestaetigte Vorschlag
 *   quelle   URL bzw. Beschreibung, stand = Abrufdatum (ISO)
 *   auto     der Wert, den das SYSTEM zuletzt in die Spalte geschrieben hat
 *
 * UEBERSCHREIBREGEL: ein gepruefter Wert landet nur in einem LEEREN Feld
 * oder in einem Feld, das noch genau den zuletzt automatisch geschriebenen
 * Wert traegt. Hat ein Mensch das Feld geaendert, bleibt es - die
 * Oberflaeche zeigt dann "abweichend" mit dem offiziellen Wert zum
 * Uebernehmen. Ein NICHT bestaetigter Wert (z.B. IK von einer
 * Versichertenkarte) wird nie automatisch eingetragen, nur per Klick.
 *
 * Unsere Ansprechpartner (gkv_kassen_kontakte), die Vermittler-ID, Versand
 * und Formulare stehen NICHT in FELDER - dieser Dienst kann sie strukturell
 * nicht beruehren.
 */
class GkvStammdatenAbgleich
{
    /** Offizielle Felder, die automatisch beschafft werden. */
    public const FELDER = [
        'name' => 'Offizieller Name',
        'ik_nummer' => 'Institutionskennzeichen (IK)',
        'anschrift' => 'Anschrift Hauptverwaltung',
        'telefon' => 'Telefon (allgemein)',
        'fax' => 'Fax (allgemein)',
        'email_allgemein' => 'E-Mail (allgemein)',
        'website' => 'Offizielle Website',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $liste = null;

    public function __construct(private readonly GkvKassenService $kassen)
    {
    }

    /** @return array<string, array<string, mixed>> gepflegte Kassenliste (database/data) */
    public static function liste(): array
    {
        return self::$liste ??= require database_path('data/gkv_kassen_katalog.php');
    }

    /** @return array<string, mixed>|null Eintrag der gepflegten Liste zu dieser Kasse */
    public static function eintrag(GkvKrankenkasse $kasse): ?array
    {
        return $kasse->katalog_schluessel ? (self::liste()[$kasse->katalog_schluessel] ?? null) : null;
    }

    /** Website, die abgefragt wird: die der Kasse, sonst die aus der gepflegten Liste. */
    public static function website(GkvKrankenkasse $kasse): ?string
    {
        $url = trim((string) $kasse->website) ?: (string) (self::eintrag($kasse)['website']['wert'] ?? '');

        return str_starts_with($url, 'https://') ? $url : null;
    }

    public static function domain(GkvKrankenkasse $kasse): ?string
    {
        $host = parse_url((string) self::website($kasse), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? (string) preg_replace('/^www\./i', '', mb_strtolower($host)) : null;
    }

    /** Vergleichsform eines Kassennamens (Umlaute, Bindestriche, Gross/klein egal). */
    public static function normalisiere(string $name): string
    {
        $n = strtr(mb_strtolower(trim($name)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z0-9]/', '', $n);
    }

    /**
     * Gepflegte Liste einlesen: vorhandene Kassen ueber den EXAKTEN Namen
     * (normalisiert) zuordnen, fehlende INAKTIV und OHNE automatische
     * Beschaffung anlegen, nicht bestaetigte Vorschlaege (IK von
     * Versichertenkarten) als Vorschlag vermerken. Kein Netzabruf.
     *
     * @return array{angelegt: list<string>, zugeordnet: list<string>}
     */
    public function importieren(): array
    {
        $out = ['angelegt' => [], 'zugeordnet' => []];
        foreach (self::liste() as $schluessel => $e) {
            $kasse = GkvKrankenkasse::where('katalog_schluessel', $schluessel)->first();
            if (! $kasse) {
                $namen = array_map(fn ($n) => self::normalisiere((string) $n), array_merge([$e['name']], $e['aliasse'] ?? []));
                $treffer = GkvKrankenkasse::whereNull('katalog_schluessel')->get()
                    ->filter(fn (GkvKrankenkasse $k) => in_array(self::normalisiere((string) $k->name), $namen, true));
                if ($treffer->count() > 1) {
                    continue; // nicht eindeutig - nie raten
                }
                $kasse = $treffer->first();
                if ($kasse) {
                    $kasse->forceFill(['katalog_schluessel' => $schluessel])->save();
                    $this->kassen->log($kasse, null, 'stammdaten', 'liste_zugeordnet', null, ['katalog_schluessel' => $schluessel], 'Über den exakten Kassennamen.');
                    $out['zugeordnet'][] = $schluessel;
                } else {
                    $kasse = new GkvKrankenkasse(['name' => $e['name'], 'kurzname' => $e['kurzname'] ?? null]);
                    $kasse->forceFill(['katalog_schluessel' => $schluessel, 'aktiv' => false, 'auto_abgleich' => false, 'versandweg' => 'email'])->save();
                    $this->kassen->log($kasse, null, 'stammdaten', 'angelegt', null, ['name' => $kasse->name], 'Aus der gepflegten Kassenliste (inaktiv, ohne automatische Beschaffung).');
                    $out['angelegt'][] = $schluessel;
                }
            }
            $quelle = $kasse->stammdaten_quelle ?? [];
            $vorher = $quelle;
            foreach (['ik_nummer', 'website'] as $feld) {
                $v = $e[$feld] ?? null;
                if (($quelle[$feld]['status'] ?? null) === 'verifiziert' || ! is_array($v) || empty($v['wert'])) {
                    continue;
                }
                if ($feld === 'ik_nummer' && ! preg_match('/^\d{9}$/', (string) $v['wert'])) {
                    continue;
                }
                $quelle[$feld] = ['status' => 'unbestaetigt', 'wert' => (string) $v['wert'], 'quelle' => $v['quelle'] ?? null,
                    'stand' => null, 'hinweis' => $v['hinweis'] ?? null, 'auto' => $quelle[$feld]['auto'] ?? null];
            }
            if ($quelle !== $vorher) {
                $kasse->forceFill(['stammdaten_quelle' => $quelle])->save();
            }
        }

        return $out;
    }

    /**
     * Online-Abgleich EINER Kasse. Nur fuer Kassen mit eingeschalteter
     * automatischer Beschaffung (der Aufrufer prueft das ebenfalls).
     *
     * @return array{ok: bool, meldung: string, uebernommen: list<string>}
     */
    public function abgleichen(GkvKrankenkasse $kasse): array
    {
        $domain = self::domain($kasse);
        if (! $kasse->auto_abgleich || $domain === null) {
            return ['ok' => false, 'meldung' => $domain === null ? 'Keine https-Website bekannt.' : 'Automatische Beschaffung ist aus.', 'uebernommen' => []];
        }
        $web = new GkvWebAbruf($domain);
        $start = rtrim((string) self::website($kasse), '/').'/';
        $seite = $web->hole($start);
        if ($seite === null) {
            return ['ok' => false, 'meldung' => 'Die offizielle Website war nicht abrufbar.', 'uebernommen' => []];
        }
        $html = $seite->body();
        $eintrag = self::eintrag($kasse);
        $namen = array_filter(array_merge([$kasse->name, $eintrag['name'] ?? null], $eintrag['aliasse'] ?? []));
        if (! $this->kommtVor($namen, GkvWebAbruf::text($html).' '.$this->titel($html))) {
            return ['ok' => false, 'meldung' => 'Auf der Startseite steht der Kassenname nicht - die Seite wird nicht als Quelle verwendet.', 'uebernommen' => []];
        }
        $jetzt = now()->toIso8601String();
        $gefunden = ['website' => ['wert' => rtrim($start, '/'), 'quelle' => $start]];

        $impressumUrl = null;
        foreach ($web->links($html, $start) as $l) {
            if ($web->erlaubt($l['url']) && (stripos($l['text'], 'impressum') !== false || stripos($l['url'], 'impressum') !== false)) {
                $impressumUrl = $l['url'];
                break;
            }
        }
        $impressum = $impressumUrl ? $web->hole($impressumUrl) : null;
        if ($impressum !== null) {
            $text = GkvWebAbruf::text($impressum->body());
            $offiziell = $eintrag['name'] ?? null;
            if ($offiziell && $this->kommtVor([$offiziell], $text)) {
                $gefunden['name'] = ['wert' => $offiziell, 'quelle' => $impressumUrl];
            }
            foreach (self::impressumLesen($text) as $feld => $wert) {
                $gefunden[$feld] = ['wert' => $wert, 'quelle' => $impressumUrl];
            }
        }

        $quelle = $kasse->stammdaten_quelle ?? [];
        $alt = $neu = [];
        foreach (self::FELDER as $feld => $_) {
            if (! isset($gefunden[$feld])) {
                if (($quelle[$feld]['status'] ?? null) !== 'unbestaetigt' && trim((string) $kasse->{$feld}) === '') {
                    $quelle[$feld] = ['status' => 'fehlt', 'wert' => null, 'quelle' => $impressumUrl, 'stand' => $jetzt,
                        'hinweis' => $impressum ? 'Im Impressum nicht eindeutig gefunden.' : 'Impressum nicht gefunden.', 'auto' => $quelle[$feld]['auto'] ?? null];
                }

                continue;
            }
            $wert = (string) $gefunden[$feld]['wert'];
            if ($feld === 'ik_nummer' && GkvKrankenkasse::where('ik_nummer', $wert)->whereKeyNot($kasse->id)->exists()) {
                $quelle[$feld] = ['status' => 'verifiziert', 'wert' => $wert, 'quelle' => $gefunden[$feld]['quelle'], 'stand' => $jetzt,
                    'hinweis' => 'Diese IK ist bereits bei einer anderen Kasse eingetragen - nicht übernommen.', 'auto' => $quelle[$feld]['auto'] ?? null];

                continue;
            }
            $aktuell = (string) $kasse->{$feld};
            $auto = $quelle[$feld]['auto'] ?? null;
            $schreiben = trim($aktuell) === '' || ($auto !== null && $aktuell === (string) $auto);
            if ($schreiben && $aktuell !== $wert) {
                $alt[$feld] = $kasse->{$feld};
                $neu[$feld] = $wert;
                $kasse->{$feld} = $wert;
            }
            $quelle[$feld] = ['status' => 'verifiziert', 'wert' => $wert, 'quelle' => $gefunden[$feld]['quelle'], 'stand' => $jetzt, 'hinweis' => null,
                'auto' => $schreiben ? $wert : $auto];
        }
        $logo = $this->logoAbgleichen($kasse, $web, $html, $start, $quelle);
        $kasse->stammdaten_quelle = $quelle;
        if ($kasse->isDirty()) {
            $kasse->save();
        }
        if ($neu !== []) {
            $this->kassen->log($kasse, null, 'stammdaten', 'automatisch_aktualisiert', $alt, $neu,
                'Offizielle Website/Impressum; nur leere oder seit der letzten automatischen Übernahme unveränderte Felder.');
        }

        return ['ok' => true, 'meldung' => $impressum ? 'Website und Impressum geprüft.' : 'Website geprüft, Impressum nicht gefunden.',
            'uebernommen' => array_merge(array_keys($neu), $logo ? ['logo'] : [])];
    }

    /**
     * Pruefstand eines Feldes fuer die Anzeige.
     *
     * zustand: geprueft | abweichend | vorschlag | manuell | fehlt
     *
     * @return array{zustand: string, text: string, vorschlag: ?string, quelle: ?string, stand: ?string}
     */
    public static function pruefstand(GkvKrankenkasse $kasse, string $feld): array
    {
        $q = (array) (($kasse->stammdaten_quelle ?? [])[$feld] ?? []);
        $wert = $feld === 'logo' ? null : trim((string) $kasse->{$feld});
        $offiziell = isset($q['wert']) ? (string) $q['wert'] : null;
        $status = $q['status'] ?? null;
        $basis = ['vorschlag' => null, 'quelle' => $q['quelle'] ?? null, 'stand' => $q['stand'] ?? null];
        if ($feld === 'logo') {
            if ($status === 'verifiziert' && $kasse->logo_pfad && $kasse->logo_pfad === ($q['auto'] ?? null)) {
                return ['zustand' => 'geprueft', 'text' => 'Von der offiziellen Website'] + $basis;
            }

            return $kasse->logo_pfad ? ['zustand' => 'manuell', 'text' => 'Von Hand hochgeladen'] + $basis
                : ['zustand' => 'fehlt', 'text' => (string) ($q['hinweis'] ?? 'Noch kein Logo')] + $basis;
        }
        if ($status === 'verifiziert' && $offiziell !== null && $wert === $offiziell) {
            return ['zustand' => 'geprueft', 'text' => 'Geprüft'] + $basis;
        }
        if ($status === 'verifiziert' && $offiziell !== null) {
            return ['zustand' => $wert === '' ? 'vorschlag' : 'abweichend', 'text' => $q['hinweis'] ?? ($wert === '' ? 'Offiziell gefunden, noch nicht eingetragen' : 'Offizielle Angabe weicht ab'), 'vorschlag' => $offiziell] + $basis;
        }
        if ($status === 'unbestaetigt' && $offiziell !== null && $wert !== $offiziell) {
            return ['zustand' => 'vorschlag', 'text' => (string) ($q['hinweis'] ?? 'Nicht bestätigter Vorschlag'), 'vorschlag' => $offiziell] + $basis;
        }
        if ($wert !== '') {
            return ['zustand' => 'manuell', 'text' => $status === 'unbestaetigt' ? 'Eingetragen, nicht amtlich bestätigt' : 'Von Hand gepflegt (nicht automatisch geprüft)'] + $basis;
        }

        return ['zustand' => 'fehlt', 'text' => (string) ($q['hinweis'] ?? 'Fehlt')] + $basis;
    }

    /** Stammdaten vollstaendig? (Name, IK, Anschrift, Telefon, Website) */
    public static function vollstaendig(GkvKrankenkasse $kasse): bool
    {
        foreach (['name', 'ik_nummer', 'anschrift', 'telefon', 'website'] as $f) {
            if (trim((string) $kasse->{$f}) === '') {
                return false;
            }
        }

        return true;
    }

    /** Ein Mensch uebernimmt den offiziellen Wert bzw. Vorschlag EINES Feldes. */
    public function feldUebernehmen(GkvKrankenkasse $kasse, User $user, string $feld): void
    {
        GkvBerechtigung::pruefe($user, 'gkv.manage_companies');
        $q = ($kasse->stammdaten_quelle ?? [])[$feld] ?? null;
        if (! isset(self::FELDER[$feld]) || ! is_array($q) || trim((string) ($q['wert'] ?? '')) === '') {
            throw new GkvFehler('Für diese Angabe liegt kein Wert zum Übernehmen vor.');
        }
        $wert = (string) $q['wert'];
        if ($feld === 'ik_nummer' && GkvKrankenkasse::where('ik_nummer', $wert)->whereKeyNot($kasse->id)->exists()) {
            throw new GkvFehler('Diese IK-Nummer ist bereits bei einer anderen Kasse eingetragen.');
        }
        $alt = [$feld => $kasse->{$feld}];
        $kasse->{$feld} = $wert;
        $quelle = $kasse->stammdaten_quelle ?? [];
        $quelle[$feld]['auto'] = $wert;
        $kasse->stammdaten_quelle = $quelle;
        $kasse->save();
        $this->kassen->log($kasse, $user, 'stammdaten', 'vorschlag_uebernommen', $alt, [$feld => $wert],
            'Von Hand übernommen ('.($q['status'] === 'verifiziert' ? 'offiziell geprüft' : 'nicht amtlich bestätigt').($q['quelle'] ?? null ? ', Quelle: '.$q['quelle'] : '').').');
    }

    /**
     * Beschriftete Werte aus einem Impressum. NUR mit Beschriftung - eine
     * freistehende 9-stellige Zahl ist keine IK; zwei verschiedene IKs sind
     * nicht eindeutig und werden nicht uebernommen.
     *
     * @return array<string, string>
     */
    public static function impressumLesen(string $text): array
    {
        $out = [];
        if (preg_match_all('/(?:Institutionskennzeichen|\bIK(?:-?Nummer|-?Nr\.?)?)\s*(?:\(IK\))?\s*[:.]?\s*(\d{9})(?!\d)/iu', $text, $m)) {
            $iks = array_values(array_unique($m[1]));
            if (count($iks) === 1) {
                $out['ik_nummer'] = $iks[0];
            }
        }
        if (preg_match('/(?<![\p{L}])(?:Telefon|Tel\.?)\s*[:.]?\s*(\+?\d[\d \/()\-]{5,24}\d)/iu', $text, $m)) {
            $out['telefon'] = trim((string) preg_replace('/\s+/', ' ', $m[1]));
        }
        if (preg_match('/(?<![\p{L}])(?:Telefax|Fax)\s*[:.]?\s*(\+?\d[\d \/()\-]{5,24}\d)/iu', $text, $m)) {
            $out['fax'] = trim((string) preg_replace('/\s+/', ' ', $m[1]));
        }
        if (preg_match('/(?<![\p{L}])E-?Mail\s*[:.]?\s*([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/iu', $text, $m)) {
            $out['email_allgemein'] = mb_strtolower($m[1]);
        }
        // Anschrift: die ERSTE Zeile "PLZ Ort" mit einer Strassen-/Postfachzeile direkt darueber.
        $zeilen = explode("\n", $text);
        foreach ($zeilen as $i => $z) {
            if ($i > 0 && preg_match('/^(?:D-)?(\d{5})\s+(\p{Lu}[\p{L} .\-()]{1,60})$/u', $z, $m)) {
                $strasse = trim($zeilen[$i - 1]);
                if (preg_match('/^\p{Lu}[\p{L}.\- ]{2,60}\s\d{1,4}\s?[a-zA-Z]?(?:\s?[-\/]\s?\d{1,4}[a-zA-Z]?)?$/u', $strasse)
                    || preg_match('/^Postfach\s+\d[\d ]{1,10}$/iu', $strasse)) {
                    $out['anschrift'] = $strasse.', '.$m[1].' '.trim($m[2]);
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Logo der offiziellen Startseite (apple-touch-icon, og:image, PNG-Icon),
     * nur von der eigenen Domain, als PNG neu kodiert und LOKAL gespeichert.
     * Ein von Hand hochgeladenes Logo wird nie ersetzt. SVG wird nicht
     * gerastert - dann Hinweis "bitte von Hand".
     *
     * @param  array<string, array<string, mixed>>  $quelle
     */
    private function logoAbgleichen(GkvKrankenkasse $kasse, GkvWebAbruf $web, string $html, string $basis, array &$quelle): bool
    {
        $auto = $quelle['logo']['auto'] ?? null;
        if ($kasse->logo_pfad && $kasse->logo_pfad !== $auto) {
            return false; // eigenes Logo bleibt; kein Abruf noetig
        }
        $kandidaten = [];
        if (preg_match_all('#<link\b[^>]*>#i', $html, $m)) {
            foreach ($m[0] as $tag) {
                if (preg_match('#rel\s*=\s*["\'][^"\']*apple-touch-icon#i', $tag) && preg_match('#href\s*=\s*["\']([^"\']+)#i', $tag, $h)) {
                    $kandidaten[] = $h[1];
                }
            }
        }
        if (preg_match('#<meta\b[^>]*property\s*=\s*["\']og:image["\'][^>]*content\s*=\s*["\']([^"\']+)#i', $html, $og)
            || preg_match('#<meta\b[^>]*content\s*=\s*["\']([^"\']+)["\'][^>]*property\s*=\s*["\']og:image#i', $html, $og)) {
            $kandidaten[] = $og[1];
        }
        if (preg_match_all('#<link\b[^>]*rel\s*=\s*["\'](?:shortcut )?icon["\'][^>]*>#i', $html, $m)) {
            foreach ($m[0] as $tag) {
                if (preg_match('#href\s*=\s*["\']([^"\']+\.png[^"\']*)#i', $tag, $h)) {
                    $kandidaten[] = $h[1];
                }
            }
        }
        $nurSvg = false;
        foreach ($kandidaten as $href) {
            $url = $web->absolut($href, $basis);
            if ($url === null || ! $web->erlaubt($url)) {
                continue;
            }
            if (preg_match('/\.svg(\?|$)/i', $url)) {
                $nurSvg = true;

                continue;
            }
            $r = $web->hole($url, 3_000_000);
            $png = $r ? self::bildAlsPng($r->body()) : null;
            if ($png === null) {
                continue;
            }
            $quelle['logo'] = ['status' => 'verifiziert', 'quelle' => $url, 'stand' => now()->toIso8601String(), 'hinweis' => null, 'auto' => $auto];
            if ($kasse->logo_pfad && Storage::disk('local')->exists($kasse->logo_pfad)
                && hash('sha256', (string) Storage::disk('local')->get($kasse->logo_pfad)) === hash('sha256', $png)) {
                return false; // unveraendert - nichts schreiben
            }
            $pfad = 'gkv/logos/'.$kasse->uuid.'-'.Str::random(8).'.png';
            Storage::disk('local')->put($pfad, $png);
            if ($kasse->logo_pfad) {
                Storage::disk('local')->delete($kasse->logo_pfad); // nur ein frueheres AUTOMATISCHES Logo
            }
            $kasse->logo_pfad = $pfad;
            $quelle['logo']['auto'] = $pfad;
            $this->kassen->log($kasse, null, 'logo', 'automatisch_aktualisiert', null, ['quelle' => $url]);

            return true;
        }
        if (! $kasse->logo_pfad) {
            $quelle['logo'] = ['status' => 'fehlt', 'quelle' => null, 'stand' => now()->toIso8601String(), 'auto' => null,
                'hinweis' => $nurSvg ? 'Die Website bietet nur ein SVG-Logo - bitte als PNG von Hand hochladen.' : 'Kein verwendbares Logo auf der Startseite gefunden.'];
        }

        return false;
    }

    /** Bild pruefen und als PNG neu kodieren (entfernt Metadaten); null = unbrauchbar. */
    public static function bildAlsPng(string $daten): ?string
    {
        $info = @getimagesizefromstring($daten);
        if ($info === false || $info[0] < 32 || $info[1] < 32 || $info[0] > 2000 || $info[1] > 2000) {
            return null;
        }
        $bild = @imagecreatefromstring($daten);
        if ($bild === false) {
            return null;
        }
        imagesavealpha($bild, true);
        ob_start();
        imagepng($bild);
        $png = (string) ob_get_clean();
        imagedestroy($bild);

        return $png;
    }

    /** @param  array<int|string, mixed>  $namen */
    private function kommtVor(array $namen, string $text): bool
    {
        $t = self::normalisiere($text);
        foreach ($namen as $n) {
            $n = self::normalisiere((string) $n);
            if (mb_strlen($n) >= 3 && str_contains($t, $n)) {
                return true;
            }
        }

        return false;
    }

    private function titel(string $html): string
    {
        return preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m) ? html_entity_decode(strip_tags($m[1])) : '';
    }
}
