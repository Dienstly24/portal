<?php

namespace App\Http\Middleware;

use App\Services\Gkv\SicherheitsMonitor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zaehlt Partner-API-Anfragen je Nutzer und Minute. Ueber der Grenze:
 * Alarm an die Admins und 429 - Massenabruf (Abzug des Kundenbestands)
 * ist genau das, was P5 verhindern soll.
 */
class GkvApiUeberwachung
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            $schluessel = 'gkv-api:'.$user->id.':'.now()->format('YmdHi');
            Cache::add($schluessel, 0, now()->addMinutes(2));
            $n = (int) Cache::increment($schluessel);
            $grenze = (int) config('dienstly24.sicherheit.api_pro_minute', 60);
            if ($n > $grenze) {
                if ($n === $grenze + 1) {
                    app(SicherheitsMonitor::class)->bulkApi($user, $n);
                }

                return response()->json(['fehler' => 'Zu viele Anfragen.'], 429);
            }
        }

        return $next($request);
    }
}
