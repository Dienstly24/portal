<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * KI-001: ein Konto ohne ausdrueckliche Angabe sieht NICHT den ganzen
 * Bestand. Scheitert ohne die Migration 2026_12_07_100000.
 */
class Ki001SichtbarkeitStandardTest extends TestCase
{
    use RefreshDatabase;

    public function test_neues_konto_ohne_angabe_sieht_nicht_alles(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Neu', 'email' => 'neu@example.test', 'password' => 'x',
            'role' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertFalse((bool) DB::table('users')->where('id', $id)->value('can_see_all_customers'));
        $this->assertFalse(User::find($id)->canSeeAllCustomers());
    }

    public function test_admin_und_manager_sehen_weiter_alles_ueber_die_rolle(): void
    {
        $this->assertTrue(User::factory()->create(['role' => 'admin'])->canSeeAllCustomers());
        $this->assertTrue(User::factory()->create(['role' => 'manager'])->canSeeAllCustomers());
    }
}
