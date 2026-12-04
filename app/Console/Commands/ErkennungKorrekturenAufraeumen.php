<?php

namespace App\Console\Commands;

use App\Models\ErkennungKorrektur;
use Illuminate\Console\Command;

/**
 * Alte Erkennungs-Korrekturen loeschen (Datenminimierung): die Werte sind
 * zwar verschluesselt, aber es sind Kundendaten. Fuer Vorschlaege zaehlen
 * nur juengere Korrekturen - ein altes Layout ist laengst ersetzt.
 */
class ErkennungKorrekturenAufraeumen extends Command
{
    protected $signature = 'erkennung:korrekturen-aufraeumen {--tage=365 : Aufbewahrung in Tagen}';

    protected $description = 'Erkennungs-Korrekturen nach Ablauf der Aufbewahrung loeschen';

    public function handle(): int
    {
        $tage = max(30, (int) $this->option('tage'));
        $geloescht = ErkennungKorrektur::where('created_at', '<', now()->subDays($tage))->delete();
        $this->info($geloescht.' Erkennungs-Korrekturen aelter als '.$tage.' Tage geloescht.');

        return self::SUCCESS;
    }
}
