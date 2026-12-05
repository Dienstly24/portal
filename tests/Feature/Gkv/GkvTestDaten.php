<?php

namespace Tests\Feature\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\Gkv\GkvKasseRecht;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait GkvTestDaten
{
    /**
     * Neue Kassen und neue Mitarbeiter bekommen in den Tests ALLE Kassenrechte
     * gegenseitig - die Rechte selbst prueft GkvRechteTest mit staffOhneRechte().
     */
    /**
     * Seit der GKV-Zentrale (05.12.2026) traegt JEDE Kasse genau eine
     * Firmen-Vermittler-ID; frueher kam sie aus der Konfiguration
     * (GKV_VERMITTLER_ID_DEFAULT, entfernt). `vermittler_id` => null legt
     * eine Kasse OHNE ID an. `aktiv` ist nicht mehr fillable (Aktivierung
     * nur ueber den Dienst mit Bereitschaftspruefung) - hier direkt gesetzt.
     */
    private function kasse(array $attr = []): GkvKrankenkasse
    {
        $vid = array_key_exists('vermittler_id', $attr) ? $attr['vermittler_id'] : 'D24-TEST';
        $aktiv = $attr['aktiv'] ?? true;
        unset($attr['vermittler_id'], $attr['aktiv']);
        $k = GkvKrankenkasse::create(array_merge(['name' => 'Test-Kasse '.Str::random(4)], $attr));
        $k->forceFill(['aktiv' => $aktiv])->save();
        if ($vid !== null) {
            GkvVermittlernummer::create(['krankenkasse_id' => $k->id, 'inhaber_type' => 'firma', 'vermittler_id' => $vid, 'aktiv' => true]);
        }
        foreach (User::whereIn('role', ['manager', 'support', 'employee'])->where('email', 'not like', 'ohne-rechte-%')->pluck('id') as $uid) {
            $this->recht($uid, $k->id);
        }

        return $k;
    }

    /** Mitarbeiter mit allen Kassenrechten UND den globalen Antragsrechten (pruefen/senden). */
    private function staff(string $role = 'employee'): User
    {
        $u = User::factory()->create(['role' => $role, 'can_see_all_customers' => false]);
        foreach (['gkv.create_application', 'gkv.edit_application', 'gkv.review_application', 'gkv.send_application'] as $r) {
            GkvBenutzerRecht::firstOrCreate(['user_id' => $u->id, 'recht' => $r]);
        }
        foreach (GkvKrankenkasse::pluck('id') as $kid) {
            $this->recht($u->id, $kid);
        }

        return $u;
    }

    private function staffOhneRechte(string $role = 'employee'): User
    {
        return User::factory()->create(['role' => $role, 'can_see_all_customers' => false, 'email' => 'ohne-rechte-'.Str::random(8).'@example.org']);
    }

    private function recht(int $userId, int $kasseId, bool $erstellen = true, bool $senden = true, bool $genehmigen = true): void
    {
        GkvKasseRecht::updateOrCreate(['user_id' => $userId, 'krankenkasse_id' => $kasseId], [
            'darf_erstellen' => $erstellen, 'darf_senden' => $senden, 'darf_genehmigen' => $genehmigen,
        ]);
    }

    private function partner(): Partner
    {
        $u = User::factory()->create(['role' => 'partner']);

        return Partner::create(['name' => 'Partner '.Str::random(4), 'user_id' => $u->id, 'is_active' => true]);
    }

    private function kunde(?User $betreuer = null, ?Partner $partner = null): Customer
    {
        $k = Customer::create([
            'user_id' => User::factory()->create(['role' => 'customer'])->id,
            'customer_number' => 'T-'.strtoupper(Str::random(8)),
            'first_name' => 'Ali', 'last_name' => 'Muster',
            'partner_id' => $partner?->id,
        ]);
        if ($betreuer) {
            DB::table('employee_customers')->insert(['user_id' => $betreuer->id, 'customer_id' => $k->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $k;
    }
}
