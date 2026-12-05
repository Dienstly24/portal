<?php

namespace App\Jobs;

use App\Models\Gkv\GkvKrankenkasse;
use App\Services\Gkv\GkvKassenAutomatik;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Abgleich EINER ausgewaehlten Kasse im Hintergrund (nach dem Einschalten
 * und bei "Jetzt pruefen"). tries = 1: der naechste regulaere Lauf holt
 * einen Fehlschlag nach - keine Wiederholungsschleife gegen fremde Server.
 */
class GkvKassenAbgleichJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * Unter dem retry_after der Standard-Warteschlange (360 s), sonst holt
     * ein zweiter Worker denselben Job erneut (QueueTimeoutTest). Die Suche
     * haelt dafuer ein eigenes Zeitbudget ein (services.gkv_web.lauf_budget_sekunden).
     */
    public int $timeout = 300;

    public function __construct(public readonly int $kasseId)
    {
    }

    public function handle(GkvKassenAutomatik $automatik): void
    {
        $kasse = GkvKrankenkasse::find($this->kasseId);
        if ($kasse && $kasse->auto_abgleich) {
            $automatik->lauf($kasse);
        }
    }
}
