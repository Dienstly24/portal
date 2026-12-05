<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvKrankenkasse;
use App\Models\User;

/**
 * Vermittler-ID (Betreiber-Vorgabe 05.12.2026, ersetzt die Staffelung vom
 * 04.12.2026): JE KASSE GENAU EINE Unternehmens-ID von Dienstly24, gepflegt
 * in den Einstellungen der Kasse (Reiter "Vermittler-ID", Recht
 * gkv.manage_vermittler_id, jede Aenderung im Aenderungsverlauf).
 *
 * - KEINE persoenlichen IDs von Mitarbeitern, freien Mitarbeitern oder
 *   Partnern - auch vorhandene Altzeilen (inhaber_type mitarbeiter/
 *   vermittler) werden ignoriert.
 * - KEIN Rueckfall aus der Konfiguration (frueher
 *   GKV_VERMITTLER_ID_DEFAULT): Quelle ist ausschliesslich die Kasse.
 * - Fehlt sie, entsteht KEIN Antrag.
 *
 * Das Ergebnis wird beim Anlegen in gkv_antraege.vermittler_id_used
 * eingefroren; eine spaetere Aenderung an der Kasse aendert alte Antraege nie.
 */
class VermittlerIdResolver
{
    public function fuer(GkvKrankenkasse $kasse, ?User $user = null): string
    {
        return $kasse->vermittlerId()
            ?? throw new GkvFehler("Fuer {$kasse->name} ist keine Vermittler-ID hinterlegt - der Antrag kann nicht angelegt werden.");
    }
}
