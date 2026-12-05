<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFormularService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GkvPartnerApiTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_kundenliste_nur_eigene_und_nur_uuids(): void
    {
        $p = $this->partner();
        $eigen = $this->kunde(null, $p);
        $this->kunde(null, $this->partner());

        $r = $this->actingAs(User::find($p->user_id))->getJson(route('api.partner.gkv.kunden'))->assertOk();
        $this->assertSame([(string) $eigen->id], array_column($r->json('daten'), 'uuid'));
        $this->assertArrayNotHasKey('id', $r->json('daten.0'));
    }

    public function test_fremder_kunde_ergibt_404_und_wird_protokolliert(): void
    {
        $p = $this->partner();
        $fremd = $this->kunde(null, $this->partner());
        $u = User::find($p->user_id);

        $this->actingAs($u)->getJson(route('api.partner.gkv.kunde', $fremd->id))->assertNotFound();
        $this->assertTrue(KundenZugriff::where('user_id', $u->id)->where('aktion', 'fremdzugriff')->exists());
    }

    public function test_antrag_anlegen_und_abfragen_ohne_interne_angaben(): void
    {
        $p = $this->partner();
        $u = User::find($p->user_id);
        $kunde = $this->kunde(null, $p);
        $kasse = $this->kasse(['vermittler_id' => 'GEHEIM-ID-123']);

        $r = $this->actingAs($u)->postJson(route('api.partner.gkv.antraege.store'), [
            'kunde_uuid' => (string) $kunde->id, 'krankenkasse_uuid' => $kasse->uuid,
        ])->assertCreated();
        $uuid = $r->json('daten.uuid');
        $this->assertSame('Entwurf', $r->json('daten.status'));

        $antrag = GkvAntrag::where('uuid', $uuid)->firstOrFail();
        $this->assertSame((string) $p->id, (string) $antrag->partner_id);
        $this->assertSame('GEHEIM-ID-123', $antrag->vermittler_id_used);

        $json = $this->actingAs($u)->getJson(route('api.partner.gkv.antrag', $uuid))->assertOk()->getContent();
        $this->assertStringNotContainsString('GEHEIM-ID-123', $json, 'Partner sieht nie die Vermittler-ID');
        $this->assertStringNotContainsString('"id"', $json, 'nie interne IDs');
        $this->assertTrue(KundenZugriff::where('user_id', $u->id)->where('aktion', 'view')->where('gkv_antrag_id', $antrag->id)->exists());

        // fremder Kunde: kein Antrag
        $fremd = $this->kunde(null, $this->partner());
        $this->actingAs($u)->postJson(route('api.partner.gkv.antraege.store'), [
            'kunde_uuid' => (string) $fremd->id, 'krankenkasse_uuid' => $kasse->uuid,
        ])->assertNotFound();
    }

    public function test_download_nur_per_signiertem_link_fuer_den_nutzer_mit_wasserzeichen(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Eins']);
        $kasse = $this->kasse(['vermittler_id' => 'GEHEIM-ID-123']);
        $svc = app(GkvFormularService::class);
        $v = $svc->neueVersion($svc->formular($kasse, 'mitgliedsantrag', 'MA', $admin), GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $admin);
        $svc->testErfassen($v, $admin, 'ok', null);
        $svc->aktivieren($v, $admin);

        $p = $this->partner();
        $u = User::find($p->user_id);
        $u->forceFill(['name' => 'Partner Zwei'])->save();
        $kunde = $this->kunde(null, $p);
        $antrag = app(GkvAntragService::class)->anlegen($u, $kunde, $kasse);
        $doc = app(GkvAntragPdfService::class)->erzeugen($antrag, $admin)['dokument'];

        $url = $this->actingAs($u)->getJson(route('api.partner.gkv.download', $doc->id))->assertOk()->json('daten.url');
        $this->assertStringContainsString('signature=', $url);

        $pdf = $this->actingAs($u)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('Heruntergeladen von: Partner Zwei am', $pdf);
        $this->assertTrue(KundenZugriff::where('user_id', $u->id)->where('aktion', 'download')->exists());

        // Link eines anderen Nutzers
        $this->actingAs(User::find($this->partner()->user_id))->get($url)->assertForbidden();
        // Manipulierter Link
        $this->actingAs($u)->get($url.'x')->assertForbidden();
        // Abgelaufen
        $this->travel(6)->minutes();
        $this->actingAs($u)->get($url)->assertForbidden();
    }

    public function test_partnerseite_zeigt_eigene_antraege_mit_partnerstatus(): void
    {
        $p = $this->partner();
        $u = User::find($p->user_id);
        $kasse = $this->kasse(['vermittler_id' => 'GEHEIM-ID-123']);
        $this->actingAs($u)->post(route('partner.gkv.store'), ['kunde_uuid' => (string) $this->kunde(null, $p)->id, 'krankenkasse_uuid' => $kasse->uuid])
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($u)->get(route('partner.gkv'))->assertOk()->assertSee('Entwurf')->assertDontSee('GEHEIM-ID-123');
    }
}
