<?php

namespace App\Services\Gkv;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Der EINE Weg, auf dem das System die Website einer Krankenkasse abruft
 * (Stammdaten-Abgleich und Formularsuche, GKV Punkt 6/7).
 *
 * Schutzregeln, alle hier und nicht beim Aufrufer:
 * - nur https, Port 443, keine Zugangsdaten in der Adresse, kein IP-Literal;
 * - nur die EIGENE Domain der Kasse (oder eine Subdomain davon) - auch bei
 *   Weiterleitungen, die deshalb von Hand verfolgt werden (hoechstens 3);
 * - der Hostname darf nicht auf eine interne/reservierte Adresse zeigen
 *   (Schutz vor Abrufen ins eigene Netz);
 * - robots.txt wird beachtet (User-agent "*" bzw. unser Name, Disallow);
 * - Groessengrenze und Zeitlimit, hoechstens zwei Wiederholungen nur bei
 *   Verbindungsfehlern; Abrufe laufen nacheinander, nie parallel;
 * - jede Antwort ausser 200/304 ist "nichts".
 */
class GkvWebAbruf
{
    /** @var array<string, list<string>> Domain => gesperrte Pfad-Praefixe */
    private array $robots = [];

    public function __construct(private readonly string $domain)
    {
    }

    public function domain(): string
    {
        return $this->domain;
    }

    /** Gehoert die Adresse zur offiziellen Domain und ist sie formal zulaessig? */
    public function erlaubt(string $url): bool
    {
        $t = parse_url($url);
        if (! is_array($t) || ($t['scheme'] ?? '') !== 'https' || isset($t['user']) || isset($t['pass'])) {
            return false;
        }
        if (isset($t['port']) && (int) $t['port'] !== 443) {
            return false;
        }
        $host = mb_strtolower((string) ($t['host'] ?? ''));
        if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        return $host === $this->domain || str_ends_with($host, '.'.$this->domain);
    }

    /**
     * Ruft eine Seite/Datei ab. null = nicht abrufbar (gesperrt, fremd,
     * Fehler, zu gross). Bei 304 kommt die Antwort mit Status 304 zurueck.
     *
     * @param  array<string, string>  $kopf  zusaetzliche Header (If-None-Match ...)
     */
    public function hole(string $url, int $maxBytes = 3_000_000, array $kopf = []): ?Response
    {
        for ($i = 0; $i <= 3; $i++) {
            if (! $this->erlaubt($url) || ! $this->hostSicher($url) || ! $this->robotsErlaubt($url)) {
                return null;
            }
            try {
                $antwort = $this->anfrage($kopf)
                    ->withOptions(['allow_redirects' => false, 'on_headers' => function ($r) use ($maxBytes) {
                        if ((int) $r->getHeaderLine('Content-Length') > $maxBytes) {
                            throw new \RuntimeException('Antwort zu gross');
                        }
                    }])->get($url);
            } catch (\Throwable) {
                return null;
            }
            if (in_array($antwort->status(), [301, 302, 303, 307, 308], true)) {
                $ziel = $this->absolut((string) $antwort->header('Location'), $url);
                if ($ziel === null) {
                    return null;
                }
                $url = $ziel;

                continue;
            }
            if ($antwort->status() === 304) {
                return $antwort;
            }
            if ($antwort->status() !== 200 || strlen($antwort->body()) > $maxBytes) {
                return null;
            }

            return $antwort;
        }

        return null;
    }

    /**
     * HEAD-Anfrage (ohne Weiterleitungen): Status, ETag, Last-Modified einer
     * bekannten Datei pruefen, ohne sie herunterzuladen. null = unklar.
     */
    public function kopf(string $url): ?Response
    {
        if (! $this->erlaubt($url) || ! $this->hostSicher($url) || ! $this->robotsErlaubt($url)) {
            return null;
        }
        try {
            return $this->anfrage([])->withOptions(['allow_redirects' => false])->head($url);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param  array<string, string>  $kopf */
    private function anfrage(array $kopf): PendingRequest
    {
        return Http::withHeaders($kopf + ['User-Agent' => (string) config('services.gkv_web.user_agent')])
            ->timeout((int) config('services.gkv_web.timeout', 15))->connectTimeout(5)
            ->retry(2, 1000, fn ($e) => $e instanceof ConnectionException, false);
    }

    /** Relative Adresse gegen die Basis aufloesen; nur https-Ergebnisse. */
    public function absolut(string $href, string $basis): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript|data):/i', $href)) {
            return null;
        }
        $href = (string) preg_replace('/#.*$/', '', $href);
        if (str_starts_with($href, '//')) {
            $href = 'https:'.$href;
        }
        if (preg_match('#^https?://#i', $href)) {
            return str_starts_with(strtolower($href), 'https://') ? $href : null;
        }
        $b = parse_url($basis);
        if (! is_array($b) || ! isset($b['host'])) {
            return null;
        }
        $wurzel = 'https://'.$b['host'];
        if (str_starts_with($href, '/')) {
            return $wurzel.$href;
        }
        $pfad = (string) ($b['path'] ?? '/');
        $verz = str_ends_with($pfad, '/') ? $pfad : (dirname($pfad) === '\\' || dirname($pfad) === '.' ? '/' : rtrim(dirname($pfad), '/').'/');
        $teile = [];
        foreach (explode('/', $verz.$href) as $seg) {
            if ($seg === '..') {
                array_pop($teile);
            } elseif ($seg !== '.') {
                $teile[] = $seg;
            }
        }

        return $wurzel.'/'.ltrim(implode('/', $teile), '/');
    }

    /** Alle Links einer HTML-Seite: [url, text]. */
    public function links(string $html, string $basis): array
    {
        $out = [];
        if (preg_match_all('#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $treffer) {
                $url = $this->absolut($treffer[2], $basis);
                if ($url !== null) {
                    $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($treffer[3]), ENT_QUOTES | ENT_HTML5)));
                    $out[] = ['url' => $url, 'text' => mb_substr($text, 0, 255)];
                }
            }
        }

        return $out;
    }

    /** Sichtbarer Text einer HTML-Seite (Zeilen bleiben erhalten). */
    public static function text(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|noscript)\b.*?</\1>#is', ' ', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h\d|/tr|/address|/dd|/dt)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $zeilen = array_filter(array_map(fn ($z) => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $z)), explode("\n", $text)), fn ($z) => $z !== '');

        return implode("\n", $zeilen);
    }

    private function hostSicher(string $url): bool
    {
        if (! config('services.gkv_web.dns_pruefung', true)) {
            return true;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $ips = @gethostbynamel($host);
        if (! is_array($ips) || $ips === []) {
            return false;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    private function robotsErlaubt(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $pfad = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        if ($pfad === '/robots.txt') {
            return true;
        }
        if (! array_key_exists($host, $this->robots)) {
            $this->robots[$host] = [];
            $r = $this->hole('https://'.$host.'/robots.txt', 500_000);
            if ($r !== null && $r->status() === 200) {
                $this->robots[$host] = self::robotsSperren($r->body(), (string) config('services.gkv_web.user_agent'));
            }
        }
        foreach ($this->robots[$host] as $sperre) {
            if ($sperre !== '' && str_starts_with($pfad, $sperre)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Disallow-Praefixe fuer "*" bzw. unseren Namen (einfache, vorsichtige
     * Auslegung: ein Platzhalter "*" im Pfad sperrt ab dieser Stelle).
     *
     * @return list<string>
     */
    public static function robotsSperren(string $robots, string $agent): array
    {
        $name = mb_strtolower((string) strtok($agent, '/'));
        $gruppen = [];
        $agenten = [];
        $regeln = false;
        foreach (preg_split('/\R/', $robots) ?: [] as $zeile) {
            $zeile = trim((string) preg_replace('/#.*$/', '', $zeile));
            if (! str_contains($zeile, ':')) {
                continue;
            }
            [$feld, $wert] = array_map('trim', explode(':', $zeile, 2));
            $feld = mb_strtolower($feld);
            if ($feld === 'user-agent') {
                if ($regeln) {
                    $agenten = [];
                    $regeln = false;
                }
                $agenten[] = mb_strtolower($wert);
            } elseif ($feld === 'disallow' || $feld === 'allow') {
                $regeln = true;
                if ($feld === 'disallow') {
                    foreach ($agenten as $a) {
                        $gruppen[$a][] = (string) strtok($wert, '*$');
                    }
                } else {
                    foreach ($agenten as $a) {
                        $gruppen[$a] ??= [];
                    }
                }
            }
        }
        $liste = $gruppen[$name] ?? ($gruppen['*'] ?? []);

        return array_values(array_filter($liste, fn ($p) => $p !== ''));
    }
}
