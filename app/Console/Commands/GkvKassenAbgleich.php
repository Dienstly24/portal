<?php

namespace App\Console\Commands;

use App\Models\Gkv\GkvKrankenkasse;
use App\Services\Gkv\GkvKassenAutomatik;
use Illuminate\Console\Command;

/**
 * Taeglicher Planerlauf: bearbeitet NUR ausgewaehlte Kassen, deren Pruefung
 * faellig ist (Standard alle 3 Monate). Ohne faellige Kasse: eine Abfrage,
 * kein Netzabruf. Kassen werden nacheinander bearbeitet, nie parallel.
 */
class GkvKassenAbgleich extends Command
{
    protected $signature = 'gkv:kassen-abgleich {--kasse= : nur diese Kasse (ID), auch wenn nicht faellig}';

    protected $description = 'GKV: Stammdaten und die drei benoetigten Dokumente ausgewaehlter Krankenkassen pruefen';

    public function handle(GkvKassenAutomatik $automatik): int
    {
        $abfrage = GkvKrankenkasse::where('auto_abgleich', true);
        if ($this->option('kasse')) {
            $abfrage->whereKey((int) $this->option('kasse'));
        }
        $fehler = 0;
        foreach ($abfrage->get() as $kasse) {
            if (! $this->option('kasse') && ! GkvKassenAutomatik::faellig($kasse)) {
                continue;
            }
            $erg = $automatik->lauf($kasse);
            if ($erg === null) {
                $this->line($kasse->name.': übersprungen (läuft bereits).');

                continue;
            }
            $d = $erg['dokumente'];
            $this->line($kasse->name.': '.$erg['stammdaten']['meldung'].' '.$d['meldung'].' Neu: '.$d['neu'].', geändert: '.$d['geaendert'].', unverändert: '.$d['unveraendert'].'.');
            if (! $erg['stammdaten']['ok'] || ! $d['ok']) {
                $fehler++;
            }
        }

        return $fehler > 0 ? self::FAILURE : self::SUCCESS;
    }
}
