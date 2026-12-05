<?php

namespace App\Console\Commands;

use App\Services\Gkv\GkvStammdatenAbgleich;
use Illuminate\Console\Command;

/**
 * Gepflegte Kassenliste (database/data/gkv_kassen_katalog.php) einlesen:
 * vorhandene Kassen zuordnen, fehlende INAKTIV und OHNE automatische
 * Beschaffung anlegen. Kein Netzabruf. Idempotent (laeuft beim Deploy).
 */
class GkvKassenlisteEinlesen extends Command
{
    protected $signature = 'gkv:kassenliste-einlesen';

    protected $description = 'GKV: gepflegte Kassenliste einlesen (ohne Netzabruf, nichts wird aktiviert)';

    public function handle(GkvStammdatenAbgleich $dienst): int
    {
        $erg = $dienst->importieren();
        $this->info('Angelegt: '.(implode(', ', $erg['angelegt']) ?: '-').' | zugeordnet: '.(implode(', ', $erg['zugeordnet']) ?: '-'));

        return self::SUCCESS;
    }
}
