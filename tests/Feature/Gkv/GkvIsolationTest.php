<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/** Section 14 "Isolation": niemand sieht oder bearbeitet fremde Antraege. */
class GkvIsolationTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dienstly24.vermittler_id_default' => 'D24-TEST']);
    }

    public function test_mitarbeiter_sieht_nur_angelegte_oder_zugewiesene(): void
    {
        $kasse = $this->kasse();
        $a = $this->staff();
        $b = $this->staff();
        $antragA = app(GkvAntragService::class)->anlegen($a, $this->kunde($a), $kasse);
        $antragB = app(GkvAntragService::class)->anlegen($b, $this->kunde($b), $kasse);

        $this->assertSame([$antragA->id], GkvAntrag::sichtbarFuer($a)->pluck('id')->all());
        $this->assertSame([$antragB->id], GkvAntrag::sichtbarFuer($b)->pluck('id')->all());
        $this->assertSame(2, GkvAntrag::sichtbarFuer($this->staff('admin'))->count());

        // Fremden Antrag bearbeiten: abgelehnt
        $this->expectException(GkvFehler::class);
        app(GkvAntragService::class)->statusWechseln($antragB, 'bereit', $a);
    }

    public function test_alles_sehen_flag_oeffnet_gkv_antraege_nicht(): void
    {
        $kasse = $this->kasse();
        $a = $this->staff();
        app(GkvAntragService::class)->anlegen($a, $this->kunde($a), $kasse);
        $neugierig = User::factory()->create(['role' => 'support', 'can_see_all_customers' => true]);
        $manager = $this->staff('manager');

        $this->assertSame(0, GkvAntrag::sichtbarFuer($neugierig)->count());
        $this->assertSame(0, GkvAntrag::sichtbarFuer($manager)->count());
    }

    public function test_partner_sieht_nur_antraege_seiner_firma(): void
    {
        $kasse = $this->kasse();
        $pa = $this->partner();
        $pb = $this->partner();
        $antragA = app(GkvAntragService::class)->anlegen($pa->user, $this->kunde(null, $pa), $kasse);
        app(GkvAntragService::class)->anlegen($pb->user, $this->kunde(null, $pb), $kasse);

        $this->assertSame([$antragA->id], GkvAntrag::sichtbarFuer($pa->user)->pluck('id')->all());
        $this->assertSame((string) $pa->id, (string) $antragA->partner_id);
        // Partner-Antrag ohne Zustaendigen wartet auf den Admin
        $this->assertNull($antragA->assigned_to);
    }

    public function test_partner_kann_keinen_antrag_fuer_fremden_kunden_anlegen_und_es_wird_protokolliert(): void
    {
        $pa = $this->partner();
        $pb = $this->partner();
        $fremd = $this->kunde(null, $pb);

        try {
            app(GkvAntragService::class)->anlegen($pa->user, $fremd, $this->kasse());
            $this->fail('Partner legte Antrag fuer fremden Kunden an.');
        } catch (GkvFehler) {
        }
        $this->assertDatabaseCount('gkv_antraege', 0);
        $this->assertDatabaseHas('kunden_zugriffslog', ['user_id' => $pa->user_id, 'customer_id' => $fremd->id, 'aktion' => 'fremdzugriff']);
    }

    public function test_mitarbeiter_ohne_portfolio_zugriff_kann_keinen_antrag_anlegen(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $this->expectException(GkvFehler::class);
        app(GkvAntragService::class)->anlegen($a, $this->kunde($b), $this->kasse());
    }

    public function test_partner_darf_keinen_status_aendern(): void
    {
        $pa = $this->partner();
        $antrag = app(GkvAntragService::class)->anlegen($pa->user, $this->kunde(null, $pa), $this->kasse());
        $this->expectException(GkvFehler::class);
        app(GkvAntragService::class)->statusWechseln($antrag, 'bereit', $pa->user);
    }

    public function test_kunde_und_deaktiviertes_konto_sehen_nichts(): void
    {
        $a = $this->staff();
        app(GkvAntragService::class)->anlegen($a, $this->kunde($a), $this->kasse());
        $kunde = User::factory()->create(['role' => 'customer']);
        $this->assertSame(0, GkvAntrag::sichtbarFuer($kunde)->count());
        $this->assertSame(0, GkvAntrag::sichtbarFuer(null)->count());
        $a->forceFill(['is_active' => false])->save();
        $this->assertSame(0, GkvAntrag::sichtbarFuer($a->fresh())->count());
    }

    public function test_anlegen_wird_protokolliert_und_protokoll_ist_unveraenderlich(): void
    {
        $a = $this->staff();
        $kunde = $this->kunde($a);
        $antrag = app(GkvAntragService::class)->anlegen($a, $kunde, $this->kasse());
        $eintrag = KundenZugriff::where('gkv_antrag_id', $antrag->id)->firstOrFail();
        $this->assertSame('anlegen', $eintrag->aktion);

        $this->expectException(LogicException::class);
        $eintrag->delete();
    }
}
