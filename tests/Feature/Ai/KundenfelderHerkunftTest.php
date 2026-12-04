<?php

namespace Tests\Feature\Ai;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\KundenFeldherkunft;
use App\Models\User;
use App\Services\Ai\Universal\UniversalDocumentRecognizer;
use App\Services\DocumentIntake\DocumentIntakeService;
use App\Services\Health\FamilyBundleService;
use App\Services\Kundendaten\FeldHerkunft;
use App\Support\Kundendatenblatt;
use App\Support\Laendercode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3c (Spec Abschnitte 6, 9, 11, 13): neue CRM-Felder und Herkunft je
 * Feld - automatisch / unklar / bestaetigt / korrigiert / widerspruch. Ein
 * abweichender Dokumentwert wird NIE still ueberschrieben oder verworfen.
 * Alle Daten synthetisch.
 */
class KundenfelderHerkunftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** @param array<string, mixed> $felder */
    private function kunde(array $felder = []): Customer
    {
        $user = User::factory()->create(['role' => 'customer', 'name' => 'Omar Beispiel', 'email' => 'omar'.Str::random(6).'@example.com']);

        return Customer::create($felder + ['user_id' => $user->id, 'customer_number' => '26'.random_int(10000, 99999)]);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $feldstatus gruppe.feld => sicher|pruefen
     */
    private function dokument(string $typ, array $data, array $feldstatus = []): Document
    {
        $path = 'documents/eingang/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4');
        $data[UniversalDocumentRecognizer::SCHLUESSEL] = [
            'typ' => $typ, 'sicherheit' => 'erkannt', 'quelle' => 'vorlage',
            'felder' => array_map(fn ($s) => ['status' => $s, 'hinweis' => null], $feldstatus),
        ];

        return Document::create([
            'customer_id' => null, 'category' => 'other', 'file_name' => $typ.'.pdf',
            'file_path' => $path, 'disk' => 'local', 'ai_status' => 'done',
            'ai_type' => $typ, 'ai_extracted' => $data,
        ]);
    }

    /** @param list<string> $keys */
    private function uebernehmen(Document $doc, Customer $kunde, array $keys): array
    {
        return app(DocumentIntakeService::class)->applyExtractedToCustomer($doc, $kunde, $keys, null);
    }

    private function herkunft(Customer $kunde, string $feld, string $person = ''): ?KundenFeldherkunft
    {
        return KundenFeldherkunft::where('customer_id', $kunde->id)->where('person', $person)->where('feld', $feld)->first();
    }

    public function test_laendercode_aus_land_oder_staatsangehoerigkeit_ohne_raten(): void
    {
        $this->assertSame('SYR', Laendercode::code('Syrien'));
        $this->assertSame('SYR', Laendercode::code('syrisch'));
        $this->assertSame('TUR', Laendercode::code('Türkei'));
        $this->assertSame('IRQ', Laendercode::code('IRQ'));
        $this->assertNull(Laendercode::code('Atlantis'));
        $this->assertNull(Laendercode::code(''));
    }

    public function test_leere_felder_werden_gefuellt_mit_herkunft_automatisch_bzw_unklar(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument('reisepass', [
            'person' => ['birth_date' => '1990-02-01', 'nationality' => 'Syrien', 'birth_place' => 'Aleppo', 'birth_country' => 'Syrien'],
        ], ['person.birth_date' => 'sicher', 'person.nationality' => 'sicher', 'person.birth_place' => 'pruefen']);

        $this->uebernehmen($doc, $kunde, ['birth_date', 'nationality', 'birth_place']);
        $kunde->refresh();

        $this->assertSame('Syrien', $kunde->nationality);
        $this->assertSame('SYR', $kunde->nationality_code);
        $this->assertSame('Syrien', $kunde->birth_country);
        $this->assertSame(FeldHerkunft::AUTOMATISCH, $this->herkunft($kunde, 'birth_date')->status);
        $this->assertSame((string) $doc->id, (string) $this->herkunft($kunde, 'birth_date')->document_id);
        $this->assertSame('reisepass', $this->herkunft($kunde, 'birth_date')->dokument_typ);
        // Vom Foto/unsicher gelesen -> "unklar", bis ein Mitarbeiter bestaetigt.
        $this->assertSame(FeldHerkunft::UNKLAR, $this->herkunft($kunde, 'birth_place')->status);
    }

    public function test_abweichender_dokumentwert_wird_widerspruch_statt_still_verworfen(): void
    {
        $kunde = $this->kunde(['birth_date' => '1990-02-01', 'nationality' => 'Syrisch', 'tax_id' => '12345678903']);
        $doc = $this->dokument('gehaltsabrechnung', [
            // Gleiches Datum anders geschrieben, gleiche Staatsangehoerigkeit
            // als Land: KEIN Widerspruch.
            'person' => ['birth_date' => '01.02.1990', 'nationality' => 'Syrien', 'marital_status' => 'verheiratet'],
            'gesundheit' => ['health_insurance_company' => 'AOK Bayern', 'pension_number' => '13140390M014'],
        ]);
        $doc2 = $this->dokument('geburtsurkunde', ['person' => ['birth_date' => '1991-03-04']]);

        $this->uebernehmen($doc, $kunde, ['birth_date', 'nationality', 'marital_status', 'health_insurance']);
        $this->assertNull($this->herkunft($kunde, 'birth_date'));
        $this->assertNull($this->herkunft($kunde, 'nationality'));

        $this->uebernehmen($doc2, $kunde->fresh(), ['birth_date']);
        $kunde->refresh();

        // Akte unveraendert, Abweichung sichtbar festgehalten.
        $this->assertSame('1990-02-01', substr((string) $kunde->birth_date, 0, 10));
        $e = $this->herkunft($kunde, 'birth_date');
        $this->assertSame(FeldHerkunft::WIDERSPRUCH, $e->status);
        $this->assertSame('1991-03-04', $e->abweichender_wert);
        $this->assertSame((string) $doc2->id, (string) $e->document_id);
        // Verschluesselt gespeichert - der Klartext steht nicht in der Tabelle.
        $roh = DB::table('kunden_feldherkunft')->where('id', $e->id)->value('abweichender_wert');
        $this->assertStringNotContainsString('1991-03-04', (string) $roh);
    }

    public function test_andere_anschrift_ist_widerspruch_ohne_ueberschreiben(): void
    {
        $kunde = $this->kunde(['address_street' => 'Musterweg', 'address_house_number' => '3', 'address_zip' => '12345', 'address_city' => 'Musterstadt']);
        $doc = $this->dokument('meldebescheinigung', ['person' => ['street' => 'Beispielstrasse', 'house_number' => '9', 'zip' => '54321', 'city' => 'Beispielort']]);

        $this->uebernehmen($doc, $kunde, ['address']);

        $this->assertSame('Musterweg', $kunde->fresh()->address_street);
        $e = $this->herkunft($kunde, 'address');
        $this->assertSame(FeldHerkunft::WIDERSPRUCH, $e->status);
        $this->assertStringContainsString('Beispielstrasse 9', (string) $e->abweichender_wert);
        $this->assertStringContainsString('54321 Beispielort', (string) $e->abweichender_wert);
    }

    public function test_versicherungsbeginn_nur_aus_krankenversicherung(): void
    {
        $kunde = $this->kunde();
        $kfz = $this->dokument('kfz_police', ['versicherung' => ['sparte' => 'kfz', 'start_date' => '2026-01-01'],
            'gesundheit' => ['health_insurance_company' => 'TK']]);
        $this->uebernehmen($kfz, $kunde, ['health_insurance']);
        $this->assertNull($kunde->fresh()->health_insurance_start);

        $mb = $this->dokument('mitgliedsbescheinigung', ['versicherung' => ['sparte' => 'krankenversicherung', 'start_date' => '2025-07-01'],
            'gesundheit' => ['health_insurance_status' => 'mitglied']]);
        $this->uebernehmen($mb, $kunde->fresh(), ['health_insurance']);
        $kunde->refresh();
        $this->assertSame('2025-07-01', substr((string) $kunde->health_insurance_start, 0, 10));
        $this->assertSame('mitglied', $kunde->health_insurance_status);
    }

    public function test_mitarbeiter_entscheidet_widerspruch_bestaetigen_oder_uebernehmen(): void
    {
        $admin = $this->admin();
        $kunde = $this->kunde(['birth_place' => 'Damaskus', 'occupation' => 'Koch', 'address_street' => 'Musterweg']);
        $doc = $this->dokument('reisepass', ['person' => ['birth_place' => 'Aleppo', 'occupation' => 'Baecker', 'street' => 'Andere Strasse']]);
        $this->uebernehmen($doc, $kunde, ['birth_place', 'occupation', 'address']);

        // 1) Akte stimmt: Widerspruch verworfen, Wert bleibt.
        $this->actingAs($admin)->postJson(route('admin.customer.feldherkunft', $kunde->id), ['feld' => 'birth_place', 'aktion' => 'bestaetigen'])
            ->assertOk()->assertJson(['status' => FeldHerkunft::BESTAETIGT]);
        $this->assertSame('Damaskus', $kunde->fresh()->birth_place);
        $this->assertNull($this->herkunft($kunde, 'birth_place')->abweichender_wert);

        // 2) Dokumentwert uebernehmen: ersetzt den Wert, Status korrigiert.
        $this->actingAs($admin)->postJson(route('admin.customer.feldherkunft', $kunde->id), ['feld' => 'occupation', 'aktion' => 'uebernehmen'])
            ->assertOk()->assertJson(['status' => FeldHerkunft::KORRIGIERT]);
        $this->assertSame('Baecker', $kunde->fresh()->occupation);

        // 3) Anschrift ist ein Block - nur ueber das Formular, nicht per Knopf.
        $this->actingAs($admin)->postJson(route('admin.customer.feldherkunft', $kunde->id), ['feld' => 'address', 'aktion' => 'uebernehmen'])
            ->assertStatus(422);
        $this->assertSame('Musterweg', $kunde->fresh()->address_street);

        // Protokoll nur mit Feldname, nie mit Wert.
        $log = ActivityLog::where('action', 'kundenfeld_dokumentwert_uebernommen')->sole();
        $this->assertStringContainsString('occupation', json_encode($log->meta));
        $this->assertStringNotContainsString('Baecker', json_encode($log->meta));
        $this->assertSame(1, ActivityLog::where('action', 'kundenfeld_widerspruch_verworfen')->count());
    }

    public function test_familienmitglied_eines_fremden_kunden_ist_tabu(): void
    {
        $kunde = $this->kunde();
        $fremd = $this->kunde();
        $mitglied = CustomerFamily::create(['customer_id' => $fremd->id, 'name' => 'Lina Muster', 'relation' => 'Ehepartner']);

        $this->actingAs($this->admin())->postJson(route('admin.customer.feldherkunft', $kunde->id),
            ['feld' => 'birth_date', 'aktion' => 'bestaetigen', 'person' => (string) $mitglied->id])->assertNotFound();
    }

    public function test_manuelle_aenderung_im_formular_ist_korrigiert_und_schliesst_widerspruch(): void
    {
        $kunde = $this->kunde(['birth_place' => 'Damaskus', 'nationality' => 'Syrien']);
        $doc = $this->dokument('reisepass', ['person' => ['birth_place' => 'Aleppo']]);
        $this->uebernehmen($doc, $kunde, ['birth_place']);
        $this->assertSame(FeldHerkunft::WIDERSPRUCH, $this->herkunft($kunde, 'birth_place')->status);

        $this->actingAs($this->admin())->put(route('admin.customer.update', $kunde->id), [
            'first_name' => 'Omar', 'last_name' => 'Beispiel', 'nationality' => 'Irakisch', 'preferred_lang' => 'de', 'customer_type' => 'privat', 'birth_place' => 'Homs',
            'birth_country' => 'Syrien', 'health_insurance_status' => 'familienversichert', 'health_insurance_start' => '2024-01-01',
        ])->assertRedirect();
        $kunde->refresh();

        $this->assertSame('Homs', $kunde->birth_place);
        $this->assertSame('IRQ', $kunde->nationality_code);
        $this->assertSame('Syrien', $kunde->birth_country);
        $this->assertSame('familienversichert', $kunde->health_insurance_status);
        $e = $this->herkunft($kunde, 'birth_place');
        $this->assertSame(FeldHerkunft::KORRIGIERT, $e->status);
        $this->assertSame('manuell', $e->quelle);
        $this->assertNull($e->abweichender_wert);
        // Frei erfasster Wert ohne Vorgeschichte: vom Mitarbeiter bestaetigt.
        $this->assertSame(FeldHerkunft::BESTAETIGT, $this->herkunft($kunde, 'birth_country')->status);
    }

    public function test_kundenakte_zeigt_neue_felder_herkunft_und_widerspruch_verdeckt(): void
    {
        $kunde = $this->kunde(['birth_country' => 'Syrien', 'nationality' => 'Syrien', 'nationality_code' => 'SYR',
            'health_insurance_status' => 'mitglied', 'health_insurance_start' => '2025-07-01', 'tax_id' => '12345678903']);
        $doc = $this->dokument('steuerbescheinigung', ['person' => []]);
        app(FeldHerkunft::class)->widerspruch($kunde, null, 'tax_id', $doc, '98765432109', null);

        $felder = [];
        foreach (Kundendatenblatt::bereiche($kunde) as $bereich) {
            foreach ($bereich['felder'] as $f) {
                $felder[$f['key']] = $f;
            }
        }
        $this->assertSame('SYR', $felder['nationality_code']['kopie']);
        $this->assertSame('Syrien', $felder['birth_country']['kopie']);
        $this->assertSame('Mitglied', $felder['health_insurance_status']['kopie']);
        $this->assertSame('01.07.2025', $felder['health_insurance_start']['kopie']);
        $this->assertSame(FeldHerkunft::WIDERSPRUCH, $felder['tax_id']['herkunft']['status']);

        $html = $this->actingAs($this->admin())->get(route('admin.customer', $kunde->id))->assertOk()->getContent();
        $this->assertStringContainsString('Angabe weicht', $html);
        $this->assertStringContainsString('widersprüchlich', $html);
        $this->assertStringContainsString('Akte stimmt', $html);
        // Sensibler Dokumentwert nur verdeckt.
        $this->assertStringNotContainsString('98765432109', $html);
        $this->assertStringContainsString('98••••••••2109', $html);
    }

    public function test_familienmitglied_aus_dokumenten_mit_staatsangehoerigkeit_und_widerspruch(): void
    {
        $ausweis = $this->dokument('aufenthaltstitel', ['person' => ['first_name' => 'Lina', 'last_name' => 'Muster', 'birth_date' => '1995-04-03', 'gender' => 'female', 'nationality' => 'SYR']]);
        $urkunde = $this->dokument('heiratsurkunde', [
            'person' => ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'birth_date' => '1990-02-01', 'gender' => 'male'],
            'personen' => [['first_name' => 'Lina', 'last_name' => 'Muster', 'birth_date' => '1995-04-03', 'gender' => 'female', 'nationality' => 'IRQ', 'relation' => 'ehepartner']],
        ]);
        $docs = [$urkunde, $ausweis];
        $persons = app(FamilyBundleService::class)->detectPersons($docs);
        $namen = array_column($persons, 'first_name');

        $res = $this->actingAs($this->admin())->postJson(route('admin.documents.create_customer_batch'), [
            'document_ids' => array_map(fn ($d) => $d->id, $docs),
            'family' => ['haupt_index' => array_search('Omar', $namen, true), 'switch_reason' => 'wechsel', 'new_insurer' => 'TK', 'members' => [
                ['index' => array_search('Lina', $namen, true), 'status' => 'familienversichert', 'relation' => 'Ehepartner'],
            ]],
        ])->assertOk();

        $customer = Customer::findOrFail($res->json('customer_id'));
        $lina = CustomerFamily::where('customer_id', $customer->id)->where('name', 'Lina Muster')->sole();
        // Wer zuerst gelesen wird, liefert den Wert; das andere Dokument
        // nennt die andere Staatsangehoerigkeit -> sichtbarer Widerspruch.
        $codes = ['SYR' => $ausweis, 'IRQ' => $urkunde];
        $gespeichert = (string) $lina->nationality_code;
        $this->assertArrayHasKey($gespeichert, $codes);
        $this->assertSame(Laendercode::land($gespeichert), $lina->nationality);
        $anderer = $gespeichert === 'SYR' ? 'IRQ' : 'SYR';
        $this->assertSame(FeldHerkunft::AUTOMATISCH, $this->herkunft($customer, 'birth_date', (string) $lina->id)->status);

        $nat = $this->herkunft($customer, 'nationality', (string) $lina->id);
        $this->assertSame(FeldHerkunft::WIDERSPRUCH, $nat->status);
        $this->assertSame($anderer, $nat->abweichender_wert);
        $this->assertSame((string) $codes[$anderer]->id, (string) $nat->document_id);

        // In der Kundenakte entscheidbar: Dokumentwert uebernehmen, Code zieht mit.
        $this->actingAs($this->admin())->postJson(route('admin.customer.feldherkunft', $customer->id),
            ['feld' => 'nationality', 'aktion' => 'uebernehmen', 'person' => (string) $lina->id])->assertOk();
        $this->assertSame($anderer, $lina->fresh()->nationality_code);
        $this->assertSame(Laendercode::land($anderer), $lina->fresh()->nationality);
    }
}
