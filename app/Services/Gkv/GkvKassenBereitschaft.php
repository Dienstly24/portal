<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvKrankenkasse;

/**
 * Ist eine Kasse fertig eingerichtet? Eine Kasse wird erst AKTIV
 * geschaltet, wenn hier nichts mehr fehlt - und die Oberflaeche zeigt
 * jederzeit, was noch fehlt (auch bei einer aktiven Kasse, deren
 * Einrichtung spaeter wieder unvollstaendig wurde).
 */
class GkvKassenBereitschaft
{
    /** @return list<string> fehlende Punkte in Klartext (leer = bereit) */
    public static function maengel(GkvKrankenkasse $kasse): array
    {
        $m = [];
        if ($kasse->vermittlerId() === null) {
            $m[] = 'Vermittler-ID fehlt (Reiter „Vermittler-ID").';
        }
        if ($kasse->versandweg === 'email' && ! $kasse->kontaktFuer('antrag') && trim((string) $kasse->antrag_email) === '') {
            $m[] = 'Kein Empfänger für neue Anträge (Kontakt „Antragseingang" oder Antrags-Adresse unter „E-Mail & Versand").';
        }
        if ($kasse->versandweg === 'portal' && trim((string) $kasse->portal_url) === '') {
            $m[] = 'Versandweg Portal ohne Portal-Adresse.';
        }
        $formular = GkvFormular::with('aktiveVersion')->where('krankenkasse_id', $kasse->id)->where('form_type', 'mitgliedsantrag')->first();
        if (! $formular || ! $formular->aktiveVersion) {
            $m[] = 'Kein freigegebener Mitgliedsantrag (Reiter „PDF & Formulare": hochladen, testen, freigeben).';
        } elseif ($formular->aktiveVersion->abgelaufen()) {
            $m[] = 'Der freigegebene Mitgliedsantrag ist abgelaufen (gültig bis '.$formular->aktiveVersion->gueltig_bis?->format('d.m.Y').').';
        }

        return $m;
    }

    public static function bereit(GkvKrankenkasse $kasse): bool
    {
        return self::maengel($kasse) === [];
    }
}
