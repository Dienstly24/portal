<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Ordnet eine Zeile der Kassen-Abrechnung einem Antrag zu - als VORSCHLAG.
 * Bestaetigt wird immer von einem Menschen (GkvProvisionService).
 *
 * Stufen (Betreiber-Vorgabe):
 *   100  Vorgangsnummer + Nachname + Geburtsdatum
 *    95  Mitgliedsnummer + Nachname + Geburtsdatum
 *    80  voller Name (unscharf) + Geburtsdatum
 *    50  Nachname + Geburtsdatum
 *     0  sonst. Ein NAME ALLEIN zaehlt nie - ohne Geburtsdatum kein Treffer.
 * Passen auf der besten Stufe mehrere Antraege, wird KEINER gewaehlt.
 */
class GkvProvisionMatcher
{
    public const KANDIDATEN_STATUS = ['versendet', 'bestaetigt', 'abgeschlossen'];

    /** @var Collection<int, array{antrag: GkvAntrag, vor: string, nach: string, geb: ?string}>|null */
    private ?Collection $kandidaten = null;

    private ?int $kasseId = null;

    /**
     * @param  array<string, string|null>  $zeile  vorgangsnummer, mitgliedsnummer, nachname, vorname, geburtsdatum
     * @return array{antrag_id: ?int, konfidenz: int, grund: string, status: string}
     */
    public function finde(int $kasseId, array $zeile): array
    {
        $kandidaten = $this->kandidaten($kasseId);
        [$vor, $nach] = self::namensteile($zeile['vorname'] ?? null, $zeile['nachname'] ?? null);
        $geb = self::datum($zeile['geburtsdatum'] ?? null);
        $vg = strtoupper(trim((string) ($zeile['vorgangsnummer'] ?? '')));
        $mg = self::kompakt((string) ($zeile['mitgliedsnummer'] ?? ''));

        if ($geb === null || $nach === '') {
            return ['antrag_id' => null, 'konfidenz' => 0, 'status' => 'kein_match',
                'grund' => 'Nachname und Geburtsdatum werden gebraucht - ein Name allein ist kein Treffer.'];
        }

        $beste = 0;
        $treffer = [];
        $hinweis = null;
        foreach ($kandidaten as $k) {
            $gebOk = $k['geb'] === $geb;
            $nachOk = $k['nach'] !== '' && $k['nach'] === $nach;
            $vollOk = $vor !== '' && $k['vor'] !== '' && levenshtein($k['vor'].$k['nach'], $vor.$nach) <= 2;
            $stufe = 0;
            $grund = '';
            if ($vg !== '' && $vg === $k['antrag']->vorgangsnummer) {
                if ($nachOk && $gebOk) {
                    [$stufe, $grund] = [100, 'Vorgangsnummer, Name und Geburtsdatum stimmen'];
                } else {
                    $hinweis = 'Vorgangsnummer '.$vg.' gefunden, aber Name/Geburtsdatum weichen ab - bitte pruefen.';
                }
            }
            if ($stufe === 0 && $mg !== '' && $mg === self::kompakt((string) $k['antrag']->mitgliedsnummer) && $nachOk && $gebOk) {
                [$stufe, $grund] = [95, 'Mitgliedsnummer, Name und Geburtsdatum stimmen'];
            }
            if ($stufe === 0 && $vollOk && $gebOk) {
                [$stufe, $grund] = [80, 'Voller Name (unscharf) und Geburtsdatum stimmen'];
            }
            if ($stufe === 0 && $nachOk && $gebOk) {
                [$stufe, $grund] = [50, 'Nur Nachname und Geburtsdatum stimmen'];
            }
            if ($stufe === 0) {
                continue;
            }
            if ($stufe > $beste) {
                $beste = $stufe;
                $treffer = [[$k['antrag'], $grund]];
            } elseif ($stufe === $beste) {
                $treffer[] = [$k['antrag'], $grund];
            }
        }

        if ($beste === 0) {
            return ['antrag_id' => null, 'konfidenz' => 0, 'status' => 'kein_match', 'grund' => $hinweis ?? 'Kein passender Antrag.'];
        }
        if (count($treffer) > 1) {
            return ['antrag_id' => null, 'konfidenz' => $beste, 'status' => 'mehrdeutig',
                'grund' => count($treffer).' Antraege passen gleich gut ('.implode(', ', array_map(fn ($t) => $t[0]->vorgangsnummer, $treffer)).') - bitte von Hand waehlen.'];
        }

        return ['antrag_id' => (int) $treffer[0][0]->id, 'konfidenz' => $beste, 'grund' => $treffer[0][1],
            'status' => $beste >= 95 ? 'hoch' : ($beste >= 80 ? 'mittel' : 'niedrig')];
    }

    /** @return Collection<int, array{antrag: GkvAntrag, vor: string, nach: string, geb: ?string}> */
    private function kandidaten(int $kasseId): Collection
    {
        if ($this->kandidaten !== null && $this->kasseId === $kasseId) {
            return $this->kandidaten;
        }
        $this->kasseId = $kasseId;

        return $this->kandidaten = GkvAntrag::with('customer.user')
            ->where('krankenkasse_id', $kasseId)->whereIn('status', self::KANDIDATEN_STATUS)->get()
            ->map(function (GkvAntrag $a) {
                [$v, $n] = GkvFeldWerte::teileName((string) ($a->customer?->user?->name ?? ''));

                return ['antrag' => $a, 'vor' => self::norm($v), 'nach' => self::norm($n),
                    'geb' => self::datum($a->customer?->birth_date ? substr((string) $a->customer->birth_date, 0, 10) : null)];
            });
    }

    /** @return array{0: string, 1: string} normalisiert */
    public static function namensteile(?string $vor, ?string $nach): array
    {
        $vor = trim((string) $vor);
        $nach = trim((string) $nach);
        if ($vor === '' && str_contains($nach, ',')) {
            [$nach, $vor] = array_map('trim', explode(',', $nach, 2));
        } elseif ($vor === '' && preg_match('/\s/u', $nach)) {
            [$vor, $nach] = GkvFeldWerte::teileName($nach);
        }

        return [self::norm($vor), self::norm($nach)];
    }

    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e']);

        return (string) preg_replace('/[^a-z]/', '', $s);
    }

    public static function datum(?string $s): ?string
    {
        $s = trim((string) $s);
        if ($s === '') {
            return null;
        }
        foreach (['d.m.Y', 'Y-m-d', 'd.m.y', 'd/m/Y'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $s);
                if ($d && $d->format($f) === $s) {
                    return $d->format('Y-m-d');
                }
            } catch (Throwable) {
            }
        }

        return null;
    }

    private static function kompakt(string $s): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $s));
    }
}
