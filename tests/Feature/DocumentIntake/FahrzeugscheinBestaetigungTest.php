<?php

namespace Tests\Feature\DocumentIntake;

use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\ContractRevision;
use App\Models\ContractVehicleDetail;
use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentIntake\DocumentIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Betreiber-Vorgabe 08.12.2026 (KI-149): Fahrzeugschein -> Kunde ueber die
 * FIN, Zuordnung erst nach Bestaetigung; Kennzeichen und Halterdaten werden
 * nie automatisch ueberschrieben. Alle Daten erfunden.
 */
class FahrzeugscheinBestaetigungTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'WVWZZZ1KZAW123456';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(string $rolle = 'admin'): User
    {
        return User::factory()->create(['role' => $rolle]);
    }

    private function als(User $user): static
    {
        return $this->actingAs($user)->withSession(['2fa_ok:'.$user->id => true]);
    }

    private function kunde(string $name = 'Erika Muster'): Customer
    {
        $user = User::factory()->create(['role' => 'customer', 'name' => $name, 'email' => Str::random(8).'@example.com']);

        return Customer::create(['user_id' => $user->id, 'customer_number' => (string) random_int(2600000, 2699999)]);
    }

    private function vertrag(Customer $kunde, array $fahrzeug): Contract
    {
        $c = Contract::create(['customer_id' => $kunde->id, 'type' => 'kfz', 'insurer' => 'Beispiel Versicherung AG', 'status' => 'active']);
        ContractVehicleDetail::create(['contract_id' => $c->id] + $fahrzeug);

        return $c;
    }

    private function schein(array $kfz = [], ?array $match = null, ?User $uploader = null): Document
    {
        return Document::create([
            'category' => 'vehicle', 'file_name' => 'Fahrzeugschein.jpg', 'file_path' => 'documents/eingang/x.jpg',
            'disk' => 'local', 'visibility' => 'internal', 'ai_status' => 'done', 'ai_type' => 'fahrzeugschein',
            'uploaded_by' => $uploader?->id,
            'ai_summary' => 'Fahrzeugschein (Zulassungsbescheinigung Teil I) - FIN '.self::VIN,
            'ai_extracted' => [
                'person' => [], 'personen' => [], 'versicherung' => [],
                'kfz' => $kfz + [
                    'vin' => self::VIN, 'first_registration' => '2015-03-12', 'hsn' => '0603', 'tsn' => 'BJM',
                    'fuel_type' => 'benzin', 'transmission' => 'automatik', 'color' => 'Grau',
                    'manufacturer' => 'VOLKSWAGEN', 'model' => 'GOLF',
                ],
                'match' => $match,
            ],
        ]);
    }

    /** [ohne Fix rot] "Ja, zuordnen" uebernimmt alle Felder - Kennzeichen bleibt. */
    public function test_bestaetigung_uebernimmt_fahrzeugdaten(): void
    {
        $admin = $this->admin();
        $kunde = $this->kunde();
        $vertrag = $this->vertrag($kunde, ['vin' => 'wvwzzz1kzaw 123456', 'hsn' => '9999', 'license_plate' => 'B-XY 999']);
        $doc = $this->schein();

        $this->als($admin)->postJson(route('admin.documents.fahrzeugschein_zuordnen', $doc->id), ['customer_id' => $kunde->id])
            ->assertOk()->assertJsonPath('ok', true);

        $doc->refresh();
        $this->assertSame((string) $kunde->id, (string) $doc->customer_id);
        $this->assertSame((string) $vertrag->id, (string) $doc->contract_id);
        $v = $vertrag->fresh()->vehicleDetail;
        $this->assertSame('0603', $v->hsn, 'Nach Bestaetigung darf ersetzt werden.');
        $this->assertSame('BJM', $v->tsn);
        $this->assertSame('Grau', $v->color);
        $this->assertSame('automatik', $v->transmission);
        $this->assertSame('VOLKSWAGEN', $v->manufacturer);
        $this->assertSame('GOLF', $v->model);
        $this->assertSame('2015-03-12', $v->first_registration->format('Y-m-d'));
        $this->assertSame('B-XY 999', $v->license_plate, 'Kennzeichen nie angefasst.');

        $rev = ContractRevision::where('contract_id', $vertrag->id)->where('field', 'hsn')->first();
        $this->assertSame('9999', $rev->old_value);
        $this->assertSame($admin->id, $rev->changed_by);
        $this->assertTrue(ActivityLog::where('action', 'fahrzeugschein_zugeordnet')->exists());
    }

    /** Ohne Fahrzeug mit DERSELBEN FIN wird nichts zugeordnet. */
    public function test_ohne_gleiche_fin_keine_zuordnung(): void
    {
        $kunde = $this->kunde();
        $this->vertrag($kunde, ['vin' => 'WVWZZZ1KZAW999999']);
        $doc = $this->schein();

        $this->als($this->admin())->postJson(route('admin.documents.fahrzeugschein_zuordnen', $doc->id), ['customer_id' => $kunde->id])
            ->assertStatus(422);

        $this->assertNull($doc->fresh()->customer_id);
    }

    public function test_nur_fuer_fahrzeugscheine_und_im_portfolio(): void
    {
        $kunde = $this->kunde();
        $this->vertrag($kunde, ['vin' => self::VIN]);
        $andere = $this->schein();
        $andere->update(['ai_type' => 'kfz_vertrag']);

        $this->als($this->admin())->postJson(route('admin.documents.fahrzeugschein_zuordnen', $andere->id), ['customer_id' => $kunde->id])
            ->assertStatus(422);

        // Mitarbeiter ohne den Kunden im Portfolio.
        $mitarbeiter = $this->admin('employee');
        $doc = $this->schein([], null, $mitarbeiter);
        $this->als($mitarbeiter)->postJson(route('admin.documents.fahrzeugschein_zuordnen', $doc->id), ['customer_id' => $kunde->id])
            ->assertForbidden();
        $this->assertNull($doc->fresh()->customer_id);
    }

    /** "Neues Fahrzeug anlegen": Formular vorausgefuellt, Dokument haengt am neuen Vertrag. */
    public function test_neues_fahrzeug_anlegen(): void
    {
        $admin = $this->admin();
        $kunde = $this->kunde();
        $doc = $this->schein();

        $url = $this->als($admin)->postJson(route('admin.documents.fahrzeug_anlegen', $doc->id), ['customer_id' => $kunde->id])
            ->assertOk()->json('redirect');
        $this->assertSame((string) $kunde->id, (string) $doc->fresh()->customer_id);
        $this->assertStringContainsString('aus_dokument='.$doc->id, $url);

        $this->als($admin)->get($url)->assertOk()
            ->assertSee('value="'.self::VIN.'"', false)
            ->assertSee('name="aus_dokument" value="'.$doc->id.'"', false)
            ->assertSee('value="GOLF"', false)
            ->assertSee('Kennzeichen und Halterdaten werden aus dem Fahrzeugschein nicht übernommen');

        $this->als($admin)->post(route('admin.contract.store', $kunde->id), [
            'type' => 'kfz', 'origin' => 'brokered', 'insurer' => 'Beispiel Versicherung AG', 'status' => 'active',
            'aus_dokument' => $doc->id,
            'vehicle' => ['vin' => self::VIN, 'manufacturer' => 'VOLKSWAGEN', 'model' => 'GOLF'],
        ])->assertRedirect(route('admin.customer', $kunde->id));

        $neu = Contract::where('customer_id', $kunde->id)->firstOrFail();
        $this->assertSame((string) $neu->id, (string) $doc->fresh()->contract_id);
    }

    /** Ein fremdes Dokument fuellt das Formular nie vor. */
    public function test_formular_nur_mit_eigenem_dokument(): void
    {
        $admin = $this->admin();
        $kunde = $this->kunde();
        $doc = $this->schein();

        $this->als($admin)->get(route('admin.contract.create', ['customerId' => $kunde->id, 'type' => 'kfz', 'aus_dokument' => $doc->id]))
            ->assertOk()->assertDontSee('value="'.self::VIN.'"', false)->assertDontSee('name="aus_dokument"', false);
    }

    /** [ohne Fix rot] Spaeteres Dokument mit derselben FIN fuellt nur LEERE Kennzeichen-/Zulassungsfelder. */
    public function test_spaeteres_dokument_ergaenzt_kennzeichen_ueber_fin(): void
    {
        $kunde = $this->kunde();
        $leer = $this->vertrag($kunde, ['vin' => self::VIN]);
        $andererKunde = $this->kunde('Max Muster');
        $belegt = $this->vertrag($andererKunde, ['vin' => self::VIN, 'license_plate' => 'B-AA 1']);

        foreach ([[$kunde, $leer], [$andererKunde, $belegt]] as [$k, $vertrag]) {
            $police = Document::create([
                'customer_id' => $k->id, 'category' => 'contract', 'file_name' => 'Police.pdf', 'file_path' => 'x.pdf',
                'disk' => 'local', 'visibility' => 'internal', 'ai_status' => 'done', 'ai_type' => 'sonstiges',
                'ai_extracted' => ['kfz' => ['vin' => self::VIN, 'license_plate' => 'B-ZZ 42', 'acquisition_date' => '2024-05-02']],
            ]);
            app(DocumentIntakeService::class)->linkMatchingContract($police, $k);
            $this->assertSame((string) $vertrag->id, (string) $police->fresh()->contract_id);
        }

        $v = $leer->fresh()->vehicleDetail;
        $this->assertSame('B-ZZ 42', $v->license_plate);
        $this->assertSame('2024-05-02', $v->acquisition_date->format('Y-m-d'));
        $this->assertSame('B-AA 1', $belegt->fresh()->vehicleDetail->license_plate, 'Vorhandenes Kennzeichen wird nie ueberschrieben.');
    }

    /** Eingang: Frage bei FIN-Treffer, Rueckfrage ohne Treffer - nie Halterdaten. */
    public function test_eingang_zeigt_frage_und_felder(): void
    {
        $admin = $this->admin();
        $kunde = $this->kunde('Erika Muster');
        $this->schein([], ['customer_id' => (string) $kunde->id, 'name' => 'Erika Muster', 'customer_number' => $kunde->customer_number,
            'score' => 96, 'tier' => 'confirm', 'via' => 'fin', 'fin' => self::VIN]);
        $ohne = $this->schein();

        $html = $this->als($admin)->get(route('admin.documents.inbox'))->assertOk()->getContent();

        $this->assertStringContainsString('✅ Fahrzeugschein stimmt überein mit Kunde: <strong>Erika Muster</strong> — FIN: <strong>'.self::VIN.'</strong>', $html);
        $this->assertStringContainsString('Soll das Fahrzeug diesem Kunden zugeordnet werden?', $html);
        $this->assertStringContainsString('Kein passender Kunde gefunden. Neues Fahrzeug anlegen oder manuell zuordnen?', $html);
        $this->assertStringContainsString(route('admin.documents.fahrzeug_anlegen', $ohne->id), $html);
        foreach (['Erstzulassung', 'HSN', 'TSN', 'Kraftstoff', 'Getriebe', 'Farbe', 'Hersteller', 'Modell', '12.03.2015', 'Automatik'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
    }
}
