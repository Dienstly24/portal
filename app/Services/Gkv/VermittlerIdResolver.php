<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\User;

/**
 * Vermittler-ID-Prioritaet (Spec Abschnitt 3 + Betreiber 04.12.2026):
 *
 *   1. eigene aktive Nummer des Nutzers fuer diese Kasse
 *      (inhaber_type mitarbeiter bzw. vermittler, je nach Rolle)
 *   2. aktive Firmennummer fuer diese Kasse
 *   3. config('dienstly24.vermittler_id_default')
 *   4. sonst Fehler - der Antrag kann nicht angelegt werden
 *
 * Das Ergebnis wird beim Anlegen in gkv_antraege.vermittler_id_used
 * eingefroren und danach nie wieder gelesen.
 */
class VermittlerIdResolver
{
    public function fuer(GkvKrankenkasse $kasse, User $user): string
    {
        $typ = $user->role === 'partner' ? 'vermittler' : 'mitarbeiter';

        $eigene = GkvVermittlernummer::where('krankenkasse_id', $kasse->id)
            ->where('inhaber_type', $typ)
            ->where('inhaber_id', $user->id)
            ->where('aktiv', true)
            ->value('vermittler_id');
        if ($this->gueltig($eigene)) {
            return trim((string) $eigene);
        }

        $firma = GkvVermittlernummer::where('krankenkasse_id', $kasse->id)
            ->where('inhaber_type', 'firma')
            ->where('aktiv', true)
            ->value('vermittler_id');
        if ($this->gueltig($firma)) {
            return trim((string) $firma);
        }

        $standard = config('dienstly24.vermittler_id_default');
        if ($this->gueltig($standard)) {
            return trim((string) $standard);
        }

        throw new GkvFehler("Fuer {$kasse->name} ist keine Vermittler-ID hinterlegt - der Antrag kann nicht angelegt werden.");
    }

    private function gueltig(mixed $wert): bool
    {
        return is_string($wert) && trim($wert) !== '';
    }
}
