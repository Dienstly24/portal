<?php

namespace Tests\Feature\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait GkvTestDaten
{
    private function kasse(array $attr = []): GkvKrankenkasse
    {
        return GkvKrankenkasse::create(array_merge(['name' => 'Test-Kasse '.Str::random(4), 'aktiv' => true], $attr));
    }

    private function staff(string $role = 'employee'): User
    {
        return User::factory()->create(['role' => $role, 'can_see_all_customers' => false]);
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
