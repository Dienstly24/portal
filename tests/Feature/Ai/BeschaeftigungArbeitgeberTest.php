<?php

namespace Tests\Feature\Ai;

use App\Models\Arbeitgeber;
use App\Models\Beschaeftigung;
use App\Models\Customer;
use App\Models\Document;
use App\Models\KundenFeldherkunft;
use App\Models\User;
use App\Services\Ai\TemplateParsers\GehaltsabrechnungParser;
use App\Services\DocumentIntake\DocumentIntakeService;
use App\Support\Firmenname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3d (Spec Abschnitte 7, 8, 11): Arbeitgeber als eigene Einheit und
 * Beschaeftigungsverlauf. Die Entgeltabrechnung liefert SV-Nr., Steuer-ID,
 * Personalnummer, Steuerklasse, Eintritt und Stunden - die drei Nummern
 * streng getrennt. Der Regressionsfall aus Abschnitt 7 ist die synthetische
 * DATEV-Fixture (gleiche Spaltenlage wie das Original, erfundene Werte).
 */
class BeschaeftigungArbeitgeberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function fixture(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Dokumente/brutto_netto_datev_layer.txt'));
    }

    /** @return array<string, mixed> */
    private function parse(string $text): array
    {
        $r = (new GehaltsabrechnungParser)->parse($text);
        $this->assertNotNull($r);

        return $r;
    }

    /** Zweite Bauform: beschriftet, zweispaltig (wie GehaltsabrechnungParserTest). */
    private function beschriftet(string $arbeitgeber = 'MHL-Nord GmbH', string $monat = 'Mai 2026', string $eintritt = '01.04.2024'): string
    {
        return implode("\n", [
            'Entgeltabrechnung                       05405/55331                 '.$monat,
            '                                                                    Geburtsdatum                 15.11.1993',
            '                                                                    Steuerklasse                          1',
            '                                                                    Personalnummer: 4711',
            $arbeitgeber,
            'Preetzer Str. 207 · 24147 Kiel',
            'Herrn                                                               Eintrittsdatum: '.$eintritt,
            'Tariq Al Mansoer                                                    Wochenstunden: 20,00',
            'Schleswiger Chaussee 72                                             Krankenkasse               NOVITAS BKK',
            '24768 Rendsburg                                                     Steuer-ID 86402735191',
            '',
            'Gesamtbrutto                                                        2.512,00               12.605,53',
            'Gesamtnetto                                                         1.978,18                9.918,83',
        ]);
    }

    private function kunde(): Customer
    {
        $user = User::factory()->create(['role' => 'customer', 'name' => 'Omar Beispiel', 'email' => 'omar'.Str::random(6).'@example.com']);

        return Customer::create(['user_id' => $user->id, 'customer_number' => '26'.random_int(10000, 99999)]);
    }

    /** @param array<string, mixed> $data */
    private function dokument(array $data): Document
    {
        $path = 'documents/eingang/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4');

        return Document::create([
            'customer_id' => null, 'category' => 'other', 'file_name' => 'abrechnung.pdf',
            'file_path' => $path, 'disk' => 'local', 'ai_status' => 'done',
            'ai_type' => 'gehaltsabrechnung', 'ai_extracted' => $data,
        ]);
    }

    /** @param list<string> $keys */
    private function uebernehmen(Document $doc, Customer $kunde, array $keys): array
    {
        return app(DocumentIntakeService::class)->applyExtractedToCustomer($doc, $kunde, $keys, null);
    }

    public function test_regressionsfall_abschnitt_7_datev_abrechnung_liefert_alle_felder(): void
    {
        $r = $this->parse($this->fixture());
        $d = $r['data'];

        // Drei Nummern, drei Felder - nie vermischt.
        $this->assertSame('13140397M014', $d['gesundheit']['pension_number']);
        $this->assertSame('86402735191', $d['person']['tax_id']);
        $this->assertArrayNotHasKey('health_insurance_number', $d['gesundheit']);
        $this->assertSame('DAK Gesundheit', $d['gesundheit']['health_insurance_company']);

        $b = $d['beschaeftigung'];
        $this->assertSame('00101', $b['personalnummer']);
        $this->assertSame('3', $b['steuerklasse']);
        $this->assertSame('2026-08-05', $b['eintritt']);
        $this->assertSame('2026-10', $b['monat']);
        $this->assertEquals(177.0, $b['monatsstunden']);
        $this->assertEquals(2832.0, $b['brutto']);
        $this->assertArrayNotHasKey('austritt', $b);

        // Arbeitgeber als eigener Block, Anschrift zerlegt.
        $this->assertSame([
            'name' => 'Muster Schutz GmbH & Co. KG',
            'rechtsform' => 'GmbH & Co. KG',
            'strasse' => 'Beispielstraße',
            'hausnummer' => '10-12',
            'plz' => '40210',
            'ort' => 'Düsseldorf',
        ], $b['arbeitgeber']);

        // Arbeitnehmer- und Arbeitgeber-Anschrift nicht vermischt.
        $this->assertSame('Musterweg', $d['person']['street']);
        $this->assertSame('12345', $d['person']['zip']);
        $this->assertSame('1997-03-14', $d['person']['birth_date']);
        $this->assertStringContainsString('Eintritt 05.08.2026', $r['summary']);
        $this->assertStringContainsString('177,00 Std.', $r['summary']);
    }

    public function test_zweite_bauform_beschriftet(): void
    {
        $d = $this->parse($this->beschriftet())['data'];
        $b = $d['beschaeftigung'];

        $this->assertSame('4711', $b['personalnummer']);
        $this->assertSame('1', $b['steuerklasse']);
        $this->assertSame('2024-04-01', $b['eintritt']);
        $this->assertEquals(20.0, $b['wochenstunden']);
        $this->assertSame('2026-05', $b['monat']);
        $this->assertEquals(2512.0, $b['brutto']);
        $this->assertSame('MHL-Nord GmbH', $b['arbeitgeber']['name']);
        $this->assertSame('GmbH', $b['arbeitgeber']['rechtsform']);
        $this->assertSame('24147', $b['arbeitgeber']['plz']);
        $this->assertSame('86402735191', $d['person']['tax_id']);
        // Keine RVNR im Text -> keine SV-Nummer erfunden.
        $this->assertArrayNotHasKey('pension_number', $d['gesundheit']);
    }

    public function test_ungueltige_nummern_werden_nie_uebernommen(): void
    {
        // Steuer-ID mit falscher Pruefziffer.
        $d = $this->parse(str_replace('86402735191', '86402735192', $this->fixture()))['data'];
        $this->assertArrayNotHasKey('tax_id', $d['person']);

        // SV-Nummer, deren Geburtsdatum nicht zur Abrechnung passt.
        $d = $this->parse(str_replace('13140397M014', '65150288B120', $this->fixture()))['data'];
        $this->assertArrayNotHasKey('pension_number', $d['gesundheit']);
    }

    public function test_uebernahme_legt_arbeitgeber_und_beschaeftigung_an_und_haelt_nummern_getrennt(): void
    {
        $kunde = $this->kunde();
        $doc = $this->dokument($this->parse($this->fixture())['data']);

        $felder = $this->uebernehmen($doc, $kunde, ['tax_id', 'health_insurance', 'beschaeftigung']);

        $kunde->refresh();
        $this->assertContains('beschaeftigung', $felder);
        $this->assertSame('86402735191', $kunde->tax_id);
        $this->assertSame('13140397M014', $kunde->pension_insurance_number);
        $this->assertNull($kunde->health_insurance_number);

        $b = Beschaeftigung::where('customer_id', $kunde->id)->sole();
        $this->assertSame('aktiv', $b->status);
        $this->assertSame('2026-08-05', $b->eintritt?->format('Y-m-d'));
        $this->assertSame('00101', $b->personalnummer);
        $this->assertSame('3', $b->steuerklasse);
        $this->assertEquals(177.0, (float) $b->monatsstunden);
        $this->assertSame('2026-10', $b->letzter_abrechnungsmonat);
        $this->assertSame((string) $doc->id, $b->document_id);
        $this->assertSame('Muster Schutz GmbH & Co. KG', $b->arbeitgeber->name);
        $this->assertSame('Deutschland', $b->arbeitgeber->land);

        // Alt-Felder spiegeln die aktuelle Beschaeftigung.
        $this->assertSame('Muster Schutz GmbH & Co. KG', $kunde->employer_name);
        $this->assertSame('Beispielstraße 10-12, 40210 Düsseldorf', $kunde->employer_address);

        // Herkunft der Steuer-ID ist festgehalten.
        $this->assertTrue(KundenFeldherkunft::where('customer_id', $kunde->id)->where('feld', 'tax_id')->exists());

        // Personalnummer und Brutto liegen verschluesselt in der Datenbank.
        $roh = DB::table('beschaeftigungen')->where('id', $b->id)->first();
        $this->assertNotSame('00101', $roh->personalnummer);
        $this->assertStringNotContainsString('2832', (string) $roh->brutto);
    }

    public function test_gleicher_betrieb_fuer_zwei_kunden_ist_ein_arbeitgeber(): void
    {
        $daten = $this->parse($this->fixture())['data'];
        $this->uebernehmen($this->dokument($daten), $this->kunde(), ['beschaeftigung']);

        // Andere Schreibweise desselben Betriebs.
        $daten['beschaeftigung']['arbeitgeber']['name'] = 'MUSTER SCHUTZ GMBH & CO KG';
        $this->uebernehmen($this->dokument($daten), $this->kunde(), ['beschaeftigung']);

        $this->assertSame(1, Arbeitgeber::count());
        $this->assertSame(2, Beschaeftigung::count());
        $this->assertSame(Firmenname::schluessel('Muster Schutz GmbH & Co. KG'), Arbeitgeber::sole()->schluessel);

        // Gleicher Name, anderer Ort -> eigener Betrieb (Filiale), nie verschmolzen.
        $daten['beschaeftigung']['arbeitgeber']['plz'] = '80331';
        $daten['beschaeftigung']['arbeitgeber']['ort'] = 'München';
        $this->uebernehmen($this->dokument($daten), $this->kunde(), ['beschaeftigung']);
        $this->assertSame(2, Arbeitgeber::count());
    }

    public function test_dieselbe_abrechnung_zweimal_verdoppelt_nichts_und_neuerer_monat_aktualisiert(): void
    {
        $kunde = $this->kunde();
        $daten = $this->parse($this->fixture())['data'];
        $this->uebernehmen($this->dokument($daten), $kunde, ['beschaeftigung']);
        $this->uebernehmen($this->dokument($daten), $kunde, ['beschaeftigung']);
        $this->assertSame(1, Beschaeftigung::where('customer_id', $kunde->id)->count());

        $november = $daten;
        $november['beschaeftigung']['monat'] = '2026-11';
        $november['beschaeftigung']['monatsstunden'] = 160.5;
        $this->uebernehmen($this->dokument($november), $kunde, ['beschaeftigung']);
        // Eine AELTERE Abrechnung danach ueberschreibt den juengeren Stand nicht.
        $this->uebernehmen($this->dokument($daten), $kunde, ['beschaeftigung']);

        $b = Beschaeftigung::where('customer_id', $kunde->id)->sole();
        $this->assertSame('2026-11', $b->letzter_abrechnungsmonat);
        $this->assertEquals(160.5, (float) $b->monatsstunden);
    }

    public function test_arbeitgeberwechsel_behaelt_die_historie(): void
    {
        $kunde = $this->kunde();
        $alt = $this->parse($this->beschriftet('MHL-Nord GmbH', 'Mai 2026', '01.04.2024'))['data'];
        $this->uebernehmen($this->dokument($alt), $kunde, ['beschaeftigung', 'employer']);
        $this->assertSame('MHL-Nord GmbH', $kunde->refresh()->employer_name);

        $neu = $this->parse($this->fixture())['data'];
        $this->uebernehmen($this->dokument($neu), $kunde, ['beschaeftigung']);

        $verlauf = $kunde->beschaeftigungen()->with('arbeitgeber')->get();
        $this->assertCount(2, $verlauf);
        $this->assertSame('Muster Schutz GmbH & Co. KG', $verlauf[0]->arbeitgeber->name);
        $this->assertSame('aktiv', $verlauf[0]->status);
        $this->assertSame('MHL-Nord GmbH', $verlauf[1]->arbeitgeber->name);
        $this->assertSame('beendet', $verlauf[1]->status);
        // Ein Austrittsdatum wird NIE erfunden.
        $this->assertNull($verlauf[1]->austritt);
        // Die Akte zeigt den aktuellen Arbeitgeber.
        $this->assertSame('Muster Schutz GmbH & Co. KG', $kunde->refresh()->employer_name);
    }

    public function test_fremder_arbeitgeber_in_der_akte_wird_nicht_still_ersetzt(): void
    {
        $kunde = $this->kunde();
        $kunde->forceFill(['employer_name' => 'Andere Firma AG'])->save();
        $this->uebernehmen($this->dokument($this->parse($this->fixture())['data']), $kunde, ['beschaeftigung']);

        $this->assertSame('Andere Firma AG', $kunde->refresh()->employer_name);
        $this->assertSame(1, Beschaeftigung::where('customer_id', $kunde->id)->count());
    }

    public function test_vorgang_nimmt_die_juengste_abrechnung_als_block(): void
    {
        $alt = $this->parse($this->beschriftet())['data'];
        $neu = $this->parse($this->fixture())['data'];
        $merged = app(DocumentIntakeService::class)->mergeExtractions([$this->dokument($neu), $this->dokument($alt)]);

        $this->assertSame('2026-10', $merged['beschaeftigung']['monat']);
        $this->assertSame('Muster Schutz GmbH & Co. KG', $merged['beschaeftigung']['arbeitgeber']['name']);
        // Kein Mischblock: der Eintritt gehoert zum selben Arbeitgeber.
        $this->assertSame('2026-08-05', $merged['beschaeftigung']['eintritt']);
    }

    public function test_kundenakte_zeigt_und_pflegt_beschaeftigung(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kunde = $this->kunde();
        $this->uebernehmen($this->dokument($this->parse($this->fixture())['data']), $kunde, ['beschaeftigung']);
        $b = Beschaeftigung::sole();

        $this->actingAs($admin)->withSession(['2fa_ok:'.$admin->id => true])
            ->get(route('admin.customer', $kunde->id))
            ->assertOk()
            ->assertSee('Beschäftigung / Arbeitgeber')
            ->assertSee('Muster Schutz GmbH &amp; Co. KG', false)
            ->assertSee('05.08.2026');

        $this->actingAs($admin)->withSession(['2fa_ok:'.$admin->id => true])
            ->post(route('admin.customer.beschaeftigung.update', [$kunde->id, $b->id]), [
                'arbeitgeber_name' => 'Muster Schutz GmbH & Co. KG',
                'arbeitgeber_plz' => '40210',
                'eintritt' => '2026-08-05',
                'austritt' => '2026-11-30',
                'status' => 'beendet',
                'vertragsart' => 'teilzeit',
                'wochenstunden' => '25',
            ])->assertRedirect();
        $b->refresh();
        $this->assertSame('beendet', $b->status);
        $this->assertSame('2026-11-30', $b->austritt?->format('Y-m-d'));
        $this->assertSame('teilzeit', $b->vertragsart);
        $this->assertSame(1, Arbeitgeber::count());

        // Neuer Arbeitgeber von Hand.
        $this->actingAs($admin)->withSession(['2fa_ok:'.$admin->id => true])
            ->post(route('admin.customer.beschaeftigung.store', $kunde->id), [
                'arbeitgeber_name' => 'Beispiel Logistik GmbH',
                'arbeitgeber_plz' => '12345',
                'arbeitgeber_ort' => 'Musterstadt',
                'eintritt' => '2026-12-01',
                'status' => 'aktiv',
            ])->assertRedirect();
        $this->assertSame(2, Beschaeftigung::where('customer_id', $kunde->id)->count());

        // Austritt vor Eintritt wird abgelehnt.
        $this->actingAs($admin)->withSession(['2fa_ok:'.$admin->id => true])
            ->post(route('admin.customer.beschaeftigung.store', $kunde->id), [
                'arbeitgeber_name' => 'X GmbH', 'eintritt' => '2026-12-01', 'austritt' => '2026-01-01', 'status' => 'aktiv',
            ])->assertSessionHasErrors('austritt');
    }

    public function test_beschaeftigung_eines_fremden_kunden_ist_nicht_erreichbar(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $fremd = $this->kunde();
        $this->uebernehmen($this->dokument($this->parse($this->fixture())['data']), $fremd, ['beschaeftigung']);
        $b = Beschaeftigung::sole();
        $kunde = $this->kunde();

        $this->actingAs($admin)->withSession(['2fa_ok:'.$admin->id => true])
            ->post(route('admin.customer.beschaeftigung.update', [$kunde->id, $b->id]), [
                'arbeitgeber_name' => 'Gekapert GmbH', 'status' => 'beendet',
            ])->assertNotFound();
        $this->assertSame('aktiv', $b->refresh()->status);
    }

    public function test_eingang_akzeptiert_die_neuen_uebernahme_gruppen(): void
    {
        $controller = (string) file_get_contents(app_path('Http/Controllers/SmartDocumentUploadController.php'));
        $this->assertSame(4, substr_count($controller, 'employer,tax_id,beschaeftigung'));

        $inbox = (string) file_get_contents(resource_path('views/admin/documents_inbox.blade.php'));
        $this->assertStringContainsString("key: 'tax_id'", $inbox);
        $this->assertStringContainsString("key: 'beschaeftigung'", $inbox);
    }
}
