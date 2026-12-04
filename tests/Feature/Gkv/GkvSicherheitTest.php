<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\InternalNotification;
use App\Models\KundenZugriff;
use App\Models\SicherheitsAlarm;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\SicherheitsMonitor;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GkvSicherheitTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dienstly24.vermittler_id_default' => 'D24-TEST']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_mehr_als_20_kundenakten_in_10_minuten_alarmiert_den_admin(): void
    {
        $ma = $this->staff();
        for ($i = 0; $i < 20; $i++) {
            KundenZugriff::protokolliere($ma, (string) $this->kunde($ma)->id, 'view');
        }
        $this->assertSame(0, SicherheitsAlarm::count(), '20 sind noch erlaubt');

        KundenZugriff::protokolliere($ma, (string) $this->kunde($ma)->id, 'view');
        KundenZugriff::protokolliere($ma, (string) $this->kunde($ma)->id, 'view');

        $this->assertSame(1, SicherheitsAlarm::where('typ', 'massenzugriff')->where('user_id', $ma->id)->count(), 'dedupliziert');
        $this->assertTrue(InternalNotification::where('user_id', $this->admin->id)->exists(), 'Glocke beim Admin');
    }

    public function test_kundenakte_oeffnen_wird_protokolliert_fremde_akte_zaehlt_als_fremdzugriff(): void
    {
        $ma = $this->staff();
        $eigener = $this->kunde($ma);
        $fremder = $this->kunde($this->staff());

        $this->actingAs($ma)->get(route('admin.customer', $eigener->id));
        $this->assertTrue(KundenZugriff::where('user_id', $ma->id)->where('aktion', 'view')->where('customer_id', $eigener->id)->exists());

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($ma)->get(route('admin.customer', $fremder->id))->assertForbidden();
        }
        $this->assertSame(6, KundenZugriff::where('user_id', $ma->id)->where('aktion', 'fremdzugriff')->count());
        $this->assertTrue(SicherheitsAlarm::where('typ', 'fremdzugriffe')->where('user_id', $ma->id)->exists());
    }

    public function test_anmeldung_von_neuer_ip_alarmiert_erste_anmeldung_nicht(): void
    {
        $ma = $this->staff();
        $mon = app(SicherheitsMonitor::class);
        $mon->nachLogin($ma, '10.0.0.1');
        $this->assertSame(0, SicherheitsAlarm::count(), 'ohne bekannte IP kein Vergleich');

        DB::table('work_sessions')->insert(['user_id' => $ma->id, 'login_at' => now(), 'ip' => '10.0.0.1', 'created_at' => now(), 'updated_at' => now()]);
        $mon->nachLogin($ma, '10.0.0.1');
        $this->assertSame(0, SicherheitsAlarm::count());
        $mon->nachLogin($ma, '203.0.113.9');
        $this->assertSame(1, SicherheitsAlarm::where('typ', 'neue_ip')->count());

        // Ueber das echte Login-Ereignis verdrahtet
        $this->app['request']->server->set('REMOTE_ADDR', '198.51.100.7');
        event(new Login('web', $ma, false));
        $this->assertSame(2, SicherheitsAlarm::where('typ', 'neue_ip')->count());
    }

    public function test_export_loest_alarm_aus(): void
    {
        $this->actingAs($this->admin)->get(route('admin.export'));
        $this->assertTrue(SicherheitsAlarm::where('typ', 'export_versuch')->exists());
    }

    public function test_massenabruf_der_partner_api_wird_gebremst_und_gemeldet(): void
    {
        config(['dienstly24.sicherheit.api_pro_minute' => 3]);
        $p = $this->partner();
        $u = User::find($p->user_id);
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($u)->getJson(route('api.partner.gkv.kassen'))->assertOk();
        }
        $this->actingAs($u)->getJson(route('api.partner.gkv.kassen'))->assertStatus(429);
        $this->assertTrue(SicherheitsAlarm::where('typ', 'bulk_api')->where('user_id', $u->id)->exists());
    }

    public function test_offboarding_beendet_zugang_und_uebergibt_offene_antraege(): void
    {
        $ma = $this->staff();
        $kunde = $this->kunde($ma);
        $svc = app(GkvAntragService::class);
        $offen = $svc->anlegen($ma, $kunde, $this->kasse());
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $ma->id, 'payload' => 'x', 'last_activity' => time()]);
        $version = (int) $ma->zugangslink_version;

        $ma->forceFill(['is_active' => false])->save();

        $this->assertSame($this->admin->id, (int) $offen->fresh()->assigned_to);
        $this->assertSame((int) $ma->id, (int) $offen->fresh()->created_by, 'created_by bleibt');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $ma->id)->count());
        $this->assertGreaterThan($version, (int) $ma->fresh()->zugangslink_version);
        $this->assertNotNull($kunde->fresh(), 'Kunden bleiben bei Dienstly24');
        $this->assertTrue($offen->verlauf()->where('notiz', 'like', 'Offboarding%')->exists());
        $this->assertSame(0, GkvAntrag::sichtbarFuer($ma->fresh())->count(), 'deaktiviert sieht nichts');
    }
}
