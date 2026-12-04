<?php

namespace App\Services\Gkv;

use App\Models\KundenZugriff;
use App\Models\SicherheitsAlarm;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Erkennt auffaelliges Verhalten und ALARMIERT die Admins - sperrt aber
 * nichts selbst (P4: die Entscheidung trifft ein Mensch). Jeder Alarm hat
 * einen dedupe_key, damit ein laufender Vorgang nicht hundert Glocken
 * erzeugt. Fehler hier duerfen nie die eigentliche Aktion stoppen.
 */
class SicherheitsMonitor
{
    public function __construct(private NotificationService $glocke)
    {
    }

    public function nachZugriff(KundenZugriff $z): void
    {
        try {
            if (! $z->user_id) {
                return;
            }
            $cfg = (array) config('dienstly24.sicherheit');
            if ($z->aktion === 'export_attempt') {
                $this->alarm('export_versuch', (int) $z->user_id, 'export:'.$z->id, ['zugriff_id' => $z->id]);

                return;
            }
            if ($z->aktion === 'fremdzugriff') {
                $min = (int) ($cfg['fremdzugriff_minuten'] ?? 60);
                $n = KundenZugriff::where('user_id', $z->user_id)->where('aktion', 'fremdzugriff')
                    ->where('created_at', '>=', now()->subMinutes($min))->count();
                if ($n > (int) ($cfg['fremdzugriff_anzahl'] ?? 5)) {
                    $this->alarm('fremdzugriffe', (int) $z->user_id, 'fremd:'.$z->user_id.':'.$this->fenster($min),
                        ['versuche' => $n, 'minuten' => $min]);
                }

                return;
            }
            if (str_starts_with((string) $z->aktion, 'view') || $z->aktion === 'download') {
                $min = (int) ($cfg['massenzugriff_minuten'] ?? 10);
                $n = KundenZugriff::where('user_id', $z->user_id)->whereNotNull('customer_id')
                    ->where('created_at', '>=', now()->subMinutes($min))
                    ->distinct()->count('customer_id');
                if ($n > (int) ($cfg['massenzugriff_anzahl'] ?? 20)) {
                    $this->alarm('massenzugriff', (int) $z->user_id, 'masse:'.$z->user_id.':'.$this->fenster($min),
                        ['kundenakten' => $n, 'minuten' => $min]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Vor dem Anlegen der neuen Arbeitssitzung aufrufen. */
    public function nachLogin(User $user, ?string $ip): void
    {
        try {
            if (! $ip || ! ($user->isStaff() || $user->role === 'partner')) {
                return;
            }
            $bekannt = DB::table('work_sessions')->where('user_id', $user->id)->whereNotNull('ip');
            if (! $bekannt->exists()) {
                return; // erste Anmeldung ueberhaupt: kein Vergleich moeglich
            }
            if (! (clone $bekannt)->where('ip', $ip)->exists()) {
                $this->alarm('neue_ip', (int) $user->id, 'ip:'.$user->id.':'.sha1($ip), ['ip' => $ip]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function bulkApi(User $user, int $anzahl): void
    {
        $this->alarm('bulk_api', (int) $user->id, 'api:'.$user->id.':'.$this->fenster(10), ['anfragen_pro_minute' => $anzahl]);
    }

    /** @param  array<string, mixed>  $details */
    public function alarm(string $typ, ?int $userId, string $dedupe, array $details): ?SicherheitsAlarm
    {
        try {
            $alarm = SicherheitsAlarm::create(['typ' => $typ, 'user_id' => $userId, 'dedupe_key' => mb_substr($dedupe, 0, 190), 'details' => $details]);
        } catch (QueryException) {
            return null; // bereits gemeldet (dedupe_key unique)
        }
        $wer = $userId ? (User::find($userId)?->name ?? '#'.$userId) : 'unbekannt';
        $admins = User::where('role', 'admin')->where('is_active', true)->pluck('id');
        foreach ($admins as $adminId) {
            $this->glocke->push((int) $adminId, [
                'title' => 'Sicherheitsalarm: '.(SicherheitsAlarm::TYPEN[$typ] ?? $typ),
                'body' => 'Konto: '.$wer,
                'link' => route('admin.gkv.sicherheit', [], false),
                'type' => NotificationService::TYPE_SYSTEM,
                'dedup_key' => 'alarm-'.$alarm->id,
            ]);
        }

        return $alarm;
    }

    private function fenster(int $minuten): string
    {
        return (string) intdiv(now()->timestamp, max(60, $minuten * 60));
    }
}
