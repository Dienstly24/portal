<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Globale GKV-Rechte (gkv.*) - die EINE Stelle fuer die Frage "darf dieser
 * Nutzer im GKV-Modul X?". Als Gates registriert (Routen: `can:gkv.view`,
 * Views: `@can('gkv.manage_forms')`), damit Route, Controller und Oberflaeche
 * dieselbe Regel benutzen.
 *
 * Zusaetzlich gelten die Rechte JE KASSE (gkv_kasse_rechte, GkvRechte):
 * Anlegen/Pruefen/Senden verlangt BEIDES - das globale Recht und das Recht
 * fuer genau diese Kasse.
 *
 * - admin: alles.
 * - Personal: Grundrechte der Rolle (ROLLEN_STANDARD) + ausdruecklich
 *   erteilte Rechte (gkv_benutzer_rechte, Pflege unter GKV -> Einstellungen).
 * - Partner, Kunden, deaktivierte Konten: keines dieser Rechte - Partner
 *   arbeiten ausschliesslich im Partnerportal.
 */
class GkvBerechtigung
{
    public const RECHTE = [
        'gkv.view' => 'GKV-Bereich öffnen',
        'gkv.manage_companies' => 'Krankenkassen anlegen, bearbeiten, (de)aktivieren',
        'gkv.manage_contacts' => 'Ansprechpartner und Versand pflegen',
        'gkv.manage_vermittler_id' => 'Vermittler-ID ändern',
        'gkv.manage_forms' => 'Formulare hochladen, testen, freigeben',
        'gkv.create_application' => 'Anträge anlegen',
        'gkv.edit_application' => 'Anträge bearbeiten',
        'gkv.review_application' => 'Anträge prüfen und freigeben',
        'gkv.send_application' => 'Anträge versenden',
        'gkv.manage_postfach' => 'Kassen-Postfach bearbeiten',
        'gkv.manage_provisions' => 'Provisionsabrechnungen einlesen',
        'gkv.confirm_provisions' => 'Provisionen bestätigen',
        'gkv.view_reports' => 'Auswertungen sehen',
        'gkv.export_reports' => 'Auswertungen exportieren',
        // Abschnitt 29: wer die INTERNE Kundenerkennung sieht und entscheidet
        // (wirkt nur zusammen mit "alle Kunden sehen")
        'gkv.manage_kundenzuordnung' => 'Interne Kundenzuordnung prüfen und entscheiden',
    ];

    /** Was eine Rolle ohne ausdrueckliche Freigabe darf - der taegliche Arbeitsweg. */
    public const ROLLEN_STANDARD = [
        'manager' => ['gkv.view', 'gkv.create_application', 'gkv.edit_application', 'gkv.review_application', 'gkv.manage_postfach'],
        'support' => ['gkv.view', 'gkv.create_application', 'gkv.edit_application'],
        'employee' => ['gkv.view', 'gkv.create_application', 'gkv.edit_application'],
    ];

    /** users.beschaeftigungsart - freie Mitarbeiter arbeiten mit denselben Rechten, sind aber getrennt auswertbar. */
    public const BESCHAEFTIGUNGSARTEN = ['angestellt' => 'Angestellt', 'frei' => 'Freier Mitarbeiter'];

    public static function registriereGates(): void
    {
        foreach (array_keys(self::RECHTE) as $recht) {
            Gate::define($recht, fn (User $user) => self::darf($user, $recht));
        }
    }

    public static function darf(?User $user, string $recht): bool
    {
        if (! $user || ! ($user->is_active ?? true) || ! isset(self::RECHTE[$recht])) {
            return false;
        }
        if ($user->role === 'admin') {
            return true;
        }
        if (! $user->isStaff()) {
            return false;
        }
        if (in_array($recht, self::ROLLEN_STANDARD[$user->role] ?? [], true)) {
            return true;
        }
        // Bestehende Betreiber-Regel 23.09.2026: wer Provisionen verwalten
        // darf, darf auch die GKV-Abrechnungen einlesen (Bestaetigen bleibt
        // ein eigenes Recht).
        if ($recht === 'gkv.manage_provisions' && (bool) ($user->can_manage_commissions ?? false)) {
            return true;
        }

        return in_array($recht, self::erteilt($user), true);
    }

    public static function pruefe(?User $user, string $recht): void
    {
        if (! self::darf($user, $recht)) {
            throw new GkvFehler('Fehlendes Recht: '.(self::RECHTE[$recht] ?? $recht).'.');
        }
    }

    /** @return list<string> ausdruecklich erteilte Rechte */
    public static function erteilt(User $user): array
    {
        // Bewusst ohne statischen Zwischenspeicher: in einem langlebigen
        // Queue-Worker bliebe ein entzogenes Recht sonst wirksam.
        return GkvBenutzerRecht::where('user_id', $user->id)->pluck('recht')->all();
    }

    /** Alle wirksamen Rechte (fuer die Anzeige). @return list<string> */
    public static function wirksam(User $user): array
    {
        return array_values(array_filter(array_keys(self::RECHTE), fn ($r) => self::darf($user, $r)));
    }
}
