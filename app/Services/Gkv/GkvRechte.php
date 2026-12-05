<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvKasseRecht;
use App\Models\User;

/**
 * Rechte je Kasse (gkv_kasse_rechte). admin darf alles; jeder andere
 * Mitarbeiter braucht das Recht ausdruecklich fuer DIESE Kasse - UND das
 * passende globale Recht (GLOBAL, siehe GkvBerechtigung).
 * Partner legen ueber das Partnerportal an - fuer sie gilt die
 * Kundenbindung (customers.partner_id), nicht diese Tabelle.
 */
class GkvRechte
{
    public const RECHTE = ['erstellen' => 'darf_erstellen', 'senden' => 'darf_senden', 'genehmigen' => 'darf_genehmigen'];

    /** Das globale Recht, das zu jedem Kassen-Recht ZUSAETZLICH noetig ist (GkvBerechtigung). */
    public const GLOBAL = ['erstellen' => 'gkv.create_application', 'senden' => 'gkv.send_application', 'genehmigen' => 'gkv.review_application'];

    public static function darf(User $user, int $kasseId, string $recht): bool
    {
        if (! ($user->is_active ?? true) || ! isset(self::RECHTE[$recht])) {
            return false;
        }
        if ($user->role === 'admin') {
            return true;
        }
        if (! $user->isStaff() || ! GkvBerechtigung::darf($user, self::GLOBAL[$recht])) {
            return false;
        }

        return GkvKasseRecht::where('user_id', $user->id)->where('krankenkasse_id', $kasseId)
            ->where(self::RECHTE[$recht], true)->exists();
    }

    public static function pruefe(User $user, int $kasseId, string $recht): void
    {
        if (! self::darf($user, $kasseId, $recht)) {
            throw new GkvFehler('Fehlendes Recht "'.$recht.'" fuer diese Kasse.');
        }
    }
}
