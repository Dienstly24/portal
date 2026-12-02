<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Loeschen im Reiter Dokumente der Kundenakte (Betreiber-Meldung 02.12.2026):
 * nach dem Loeschen landete der Nutzer auf der Uebersicht der Akte statt in
 * seiner Dokumentenliste. Dazu Mehrfach-Loeschen ueber Kontrollkaestchen.
 */
class DokumenteLoeschenImReiterTest extends TestCase
{
    use RefreshDatabase;

    private function kunde(): Customer
    {
        $user = User::factory()->create(['role' => 'customer']);

        return Customer::create([
            'user_id' => $user->id,
            'customer_number' => 'C-'.strtoupper(substr(md5((string) $user->id), 0, 8)),
        ]);
    }

    private function dokument(?Customer $kunde, string $name = 'test.pdf'): Document
    {
        Storage::disk('local')->put('docs/'.$name, '%PDF-1.4 test');

        return Document::create([
            'customer_id' => $kunde?->id,
            'category' => 'other',
            'file_name' => $name,
            'file_path' => 'docs/'.$name,
            'disk' => 'local',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_einzel_loeschen_aus_der_akte_fuehrt_zurueck_auf_den_reiter_dokumente(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument($kunde);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.customer', $kunde->id))
            ->delete(route('admin.documents.destroy', $doc->id), ['zurueck' => 'dokumente'])
            ->assertRedirect(route('admin.customer', $kunde->id).'#tab-dokumente');

        $this->assertDatabaseMissing('documents', ['id' => $doc->id]);
        Storage::disk('local')->assertMissing('docs/test.pdf');
    }

    public function test_einzel_loeschen_per_fetch_antwortet_ohne_weiterleitung(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument($kunde);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->deleteJson(route('admin.documents.destroy', $doc->id))
            ->assertOk()
            ->assertJson(['ok' => true, 'deleted' => 1, 'ids' => [$doc->id]]);

        $this->assertDatabaseMissing('documents', ['id' => $doc->id]);
    }

    public function test_loeschen_aus_dem_eingang_bleibt_bei_back(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $doc = $this->dokument(null);

        $this->actingAs($admin)
            ->from(route('admin.documents.inbox'))
            ->delete(route('admin.documents.destroy', $doc->id))
            ->assertRedirect(route('admin.documents.inbox'));
    }

    public function test_mehrfach_loeschen_loescht_nur_dokumente_dieser_akte(): void
    {
        $kunde = $this->kunde();
        $fremd = $this->kunde();
        $a = $this->dokument($kunde, 'a.pdf');
        $b = $this->dokument($kunde, 'b.pdf');
        $bleibt = $this->dokument($kunde, 'c.pdf');
        $fremdDoc = $this->dokument($fremd, 'fremd.pdf');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->postJson(route('admin.customer.documents.bulk_destroy', $kunde->id), [
                'document_ids' => [$a->id, $b->id, $fremdDoc->id],
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'deleted' => 2, 'skipped' => 1]);

        $this->assertDatabaseMissing('documents', ['id' => $a->id]);
        $this->assertDatabaseMissing('documents', ['id' => $b->id]);
        $this->assertDatabaseHas('documents', ['id' => $bleibt->id]);
        $this->assertDatabaseHas('documents', ['id' => $fremdDoc->id]);
        Storage::disk('local')->assertMissing('docs/a.pdf');
        Storage::disk('local')->assertExists('docs/fremd.pdf');
        $this->assertSame(2, ActivityLog::where('action', 'document_deleted')->count());
    }

    public function test_mehrfach_loeschen_ohne_js_fuehrt_auf_den_reiter_dokumente(): void
    {
        $kunde = $this->kunde();
        $a = $this->dokument($kunde, 'a.pdf');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.customer.documents.bulk_destroy', $kunde->id), ['document_ids' => [$a->id]])
            ->assertRedirect(route('admin.customer', $kunde->id).'#tab-dokumente');
    }

    public function test_mehrfach_loeschen_in_fremder_akte_ist_verboten(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument($kunde);
        $mitarbeiter = User::factory()->create(['role' => 'employee']);

        // Portfolio-begrenzter Mitarbeiter ohne Zugriff auf diese Akte.
        if ($mitarbeiter->canSeeAllCustomers()) {
            $this->markTestSkipped('Rolle employee sieht in dieser Konfiguration alle Kunden.');
        }

        $this->actingAs($mitarbeiter)
            ->postJson(route('admin.customer.documents.bulk_destroy', $kunde->id), ['document_ids' => [$doc->id]])
            ->assertForbidden();

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }

    public function test_reiter_zeigt_auswahl_filter_und_sammel_loeschen(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument($kunde);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.customer', $kunde->id))
            ->assertOk()
            ->assertSee('data-doc-select-all', false)
            ->assertSee('data-doc-select value="'.$doc->id.'"', false)
            ->assertSee('data-doc-bulk-delete', false)
            ->assertSee('data-doc-filter="kategorie"', false)
            ->assertSee('data-doc-filter="vertrag"', false)
            ->assertSee('data-doc-filter="status"', false)
            ->assertSee('name="zurueck" value="dokumente"', false);
    }
}
