<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvProvisionImport;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvProvisionService;
use App\Services\Gkv\GkvRechte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GkvOberflaecheTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_mitarbeiter_legt_an_sieht_akte_und_wechselt_status(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $kunde = $this->kunde($ma);

        $this->actingAs($ma)->get(route('admin.gkv.create', ['kunde' => $kunde->id]))->assertOk()->assertSee($kasse->name);
        $this->actingAs($ma)->post(route('admin.gkv.store'), [
            'customer_id' => (string) $kunde->id, 'krankenkasse_id' => $kasse->id, 'beginn_datum' => '2027-01-01',
            'daten' => ['familienversicherung' => 'ja', 'passwort' => 'nicht erlaubt'],
        ])->assertRedirect();

        $antrag = GkvAntrag::firstOrFail();
        $this->assertSame(['familienversicherung' => 'ja'], $antrag->antrag_daten, 'nur freigegebene Antragsfelder');
        $this->actingAs($ma)->get(route('admin.gkv.index'))->assertOk()->assertSee($antrag->vorgangsnummer);
        $this->actingAs($ma)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->assertSee('D24-TEST');
        $this->actingAs($ma)->post(route('admin.gkv.status', $antrag->uuid), ['status' => 'bereit'])->assertSessionHas('success');
        $this->assertSame('bereit', $antrag->fresh()->status);
    }

    public function test_fremder_mitarbeiter_und_manager_sehen_den_antrag_nicht(): void
    {
        $ma = $this->staff();
        $antrag = app(GkvAntragService::class)->anlegen($ma, $this->kunde($ma), $this->kasse());

        $this->actingAs($this->staff())->get(route('admin.gkv.show', $antrag->uuid))->assertNotFound();
        $this->actingAs($this->staff('manager'))->get(route('admin.gkv.show', $antrag->uuid))->assertNotFound();
        $this->actingAs($this->staff('manager'))->get(route('admin.gkv.index'))->assertOk()->assertDontSee($antrag->vorgangsnummer);
    }

    public function test_verwaltungsseiten_sind_nach_rolle_geschuetzt(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ma = $this->staff();
        $manager = $this->staff('manager');
        $kasse = GkvKrankenkasse::first() ?? $this->kasse();

        foreach (['admin.gkv.sicherheit', 'admin.gkv.einstellungen', 'admin.gkv.postfach', 'admin.gkv.provisionen.index'] as $r) {
            $this->actingAs($admin)->get(route($r))->assertOk();
            $this->assertGesperrt($this->actingAs($ma)->get(route($r)));
        }
        $this->actingAs($admin)->get(route('admin.gkv.kasse.show', $kasse->id))->assertOk();
        $this->actingAs($manager)->get(route('admin.gkv.postfach'))->assertOk();
        // Seit der GKV-Zentrale (05.12.2026) SEHEN Mitarbeiter die Kassen
        // (sie waehlen sie im Antrag) - aendern koennen sie nichts.
        $this->actingAs($ma)->get(route('admin.gkv.kassen'))->assertOk()->assertDontSee('Krankenkasse anlegen');
        $this->actingAs($ma)->get(route('admin.gkv.kasse.show', [$kasse->id, 'vermittler']))->assertOk()->assertDontSee('name="vermittler_id"', false);
        $this->assertGesperrt($this->actingAs($ma)->get(route('admin.gkv.kassen.create')));
        $this->assertGesperrt($this->actingAs($ma)->get(route('admin.gkv.kasse.show', [$kasse->id, 'berechtigungen'])));
        $this->assertGesperrt($this->actingAs($manager)->get(route('admin.gkv.einstellungen')));
        $this->assertGesperrt($this->actingAs($manager)->get(route('admin.gkv.provisionen.index')));
        $this->assertGesperrt($this->actingAs(User::factory()->create(['role' => 'partner']))->get(route('admin.gkv.index')));
    }

    /** Falsche Rolle leitet um (EnsureUserRole), fehlendes Recht ist 403 - beides ohne Inhalt. */
    private function assertGesperrt(TestResponse $r): void
    {
        $this->assertContains($r->status(), [302, 403]);
        $r->assertDontSee('Vermittler-ID');
    }

    public function test_kasse_pflegen_rechte_und_vermittler_id(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ma = $this->staffOhneRechte();
        $kasse = $this->kasse(['vermittler_id' => null]);

        $this->actingAs($admin)->post(route('admin.gkv.kasse.rechte', $kasse->id), ['rechte' => [$ma->id => ['erstellen' => 1]]])->assertSessionHas('success');
        $this->assertTrue(GkvRechte::darf($ma, $kasse->id, 'erstellen'));
        $this->assertFalse(GkvRechte::darf($ma, $kasse->id, 'senden'));

        $this->actingAs($admin)->post(route('admin.gkv.kasse.vermittler', $kasse->id), ['vermittler_id' => 'FIRMA-1'])->assertSessionHas('success');
        $antrag = app(GkvAntragService::class)->anlegen($ma, $this->kunde($ma), $kasse);
        $this->assertSame('FIRMA-1', $antrag->vermittler_id_used);

        $this->actingAs($admin)->post(route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'antragseingang', 'email' => 'a@kasse.example'])->assertSessionHas('success');
        $this->actingAs($admin)->put(route('admin.gkv.kasse.stammdaten', $kasse->id), ['name' => $kasse->name, 'config' => '{"provision_spalten":{"betrag":"Summe"}}'])->assertSessionHas('success');
        $this->assertSame(['provision_spalten' => ['betrag' => 'Summe']], $kasse->fresh()->config);
    }

    public function test_formular_hochladen_probelauf_test_aktivieren_ueber_die_oberflaeche(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasse = $this->kasse();
        $datei = UploadedFile::fake()->createWithContent('antrag.pdf', GkvPdfFixture::acroform());

        $this->actingAs($admin)->post(route('admin.gkv.kasse.formular', $kasse->id), [
            'form_type' => 'mitgliedsantrag', 'bezeichnung' => 'Mitgliedsantrag', 'pdf' => $datei, 'pdf_typ' => 'acroform',
            'field_mapping' => json_encode(GkvPdfFixture::mapping()),
        ])->assertSessionHas('success');
        $v = GkvFormularVersion::firstOrFail();

        $this->actingAs($admin)->post(route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v->id]))->assertSessionHas('error');
        $this->actingAs($admin)->get(route('admin.gkv.kasse.probelauf', [$kasse->id, $v->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($admin)->post(route('admin.gkv.kasse.test', [$kasse->id, $v->id]), ['ergebnis' => 'ok'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v->id]))->assertSessionHas('success');
        $this->assertSame($v->id, (int) $v->formular->fresh()->aktive_version_id);
    }

    public function test_provisionsseite_bestaetigt_zeile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasse = $this->kasse();
        $kunde = $this->kunde();
        $kunde->user->update(['name' => 'Erika Mustermann']);
        $kunde->forceFill(['birth_date' => '1985-04-12'])->save();
        $svc = app(GkvAntragService::class);
        $a = $svc->anlegen($admin, $kunde, $kasse);
        foreach (['bereit', 'in_pruefung', 'genehmigt', 'versendet'] as $s) {
            $a = $svc->statusWechseln($a, $s, $admin, 'Test');
        }
        $csv = "Vorgangsnummer;Nachname;Vorname;Geburtsdatum;Betrag\n{$a->vorgangsnummer};Mustermann;Erika;12.04.1985;50,00\n";

        $this->actingAs($admin)->post(route('admin.gkv.provisionen.import'), [
            'krankenkasse_id' => $kasse->id, 'monat' => '2027-01', 'datei' => UploadedFile::fake()->createWithContent('jan.csv', $csv),
        ])->assertRedirect();
        $import = GkvProvisionImport::firstOrFail();
        $this->actingAs($admin)->get(route('admin.gkv.provisionen.show', $import->id))->assertOk()->assertSee($a->vorgangsnummer);
        $zeile = $import->zeilen()->first();
        $this->actingAs($admin)->post(route('admin.gkv.provisionen.bestaetigen', $zeile->id))->assertSessionHas('success');
        $this->assertNotNull(app(GkvProvisionService::class)->duplikat($a->id, '2027-01'));
    }
}
