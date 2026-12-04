<?php

namespace Tests\Feature\Ai;

use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\ErkennungKorrektur;
use App\Models\User;
use App\Services\Ai\Universal\UniversalDocumentRecognizer;
use App\Services\Health\FamilyBundleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 3b (04.12.2026): Pruefmaske eines Vorgangs mit der universellen
 * Erkennung - je Dokument Typ/Sicherheit/Person, Typ-Korrektur mit
 * Protokoll, Urkunden belegen Beziehungen, Dokumente haengen nach der
 * Anlage am Familienmitglied. Synthetische Daten.
 */
class ErkennungVorgangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @param array<string,mixed> $data */
    private function doc(string $typ, array $data, ?array $erkennung = null): Document
    {
        $path = 'documents/eingang/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4');
        if ($erkennung !== null) {
            $data[UniversalDocumentRecognizer::SCHLUESSEL] = $erkennung;
        }

        return Document::create([
            'customer_id' => null, 'category' => 'other', 'file_name' => $typ.'.pdf',
            'file_path' => $path, 'disk' => 'local', 'ai_status' => 'done',
            'ai_type' => $typ, 'ai_extracted' => $data,
        ]);
    }

    /** @return list<Document> Vater (Arbeitsvertrag), Heiratsurkunde, Geburtsurkunde des Kindes. */
    private function vorgang(): array
    {
        $kind = (date('Y') - 3).'-05-06';

        return [
            $this->doc('arbeitsvertrag', ['person' => ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'birth_date' => '1990-02-01', 'gender' => 'male']],
                ['typ' => 'arbeitsvertrag', 'sicherheit' => 'erkannt', 'quelle' => 'vorlage']),
            $this->doc('heiratsurkunde', [
                'person' => ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'birth_date' => '1990-02-01', 'gender' => 'male'],
                'personen' => [['first_name' => 'Lina', 'last_name' => 'Muster', 'birth_date' => '1995-04-03', 'gender' => 'female', 'relation' => 'ehepartner']],
            ], ['typ' => 'heiratsurkunde', 'sicherheit' => 'vermutet', 'quelle' => 'universell',
                'seiten' => [['nr' => 1, 'typ' => 'heiratsurkunde', 'sicherheit' => 'vermutet', 'rolle' => 'seite'], ['nr' => 2, 'typ' => 'steuerbescheinigung', 'sicherheit' => 'erkannt', 'rolle' => 'seite']],
                'alternativen' => [['typ' => 'geburtsurkunde', 'punkte' => 5, 'grund' => 'x']]]),
            $this->doc('geburtsurkunde', [
                'person' => ['first_name' => 'Sara', 'last_name' => 'Beispiel', 'birth_date' => $kind, 'gender' => 'female'],
                'personen' => [['first_name' => 'Lina', 'last_name' => 'Muster', 'relation' => 'mutter'], ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'relation' => 'vater']],
            ]),
        ];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_vorschau_zeigt_je_dokument_typ_sicherheit_seiten_und_person(): void
    {
        $docs = $this->vorgang();
        $res = $this->actingAs($this->admin())->postJson(route('admin.documents.batch_preview'), [
            'document_ids' => array_map(fn ($d) => $d->id, $docs),
        ])->assertOk();

        $dokumente = collect($res->json('dokumente'))->keyBy('typ');
        $this->assertSame('erkannt', $dokumente['arbeitsvertrag']['sicherheit']);
        $this->assertSame('vermutet', $dokumente['heiratsurkunde']['sicherheit']);
        $this->assertCount(2, $dokumente['heiratsurkunde']['seiten']);
        $this->assertSame('geburtsurkunde', $dokumente['heiratsurkunde']['alternativen'][0]['typ']);
        // Aeltere Analyse ohne Umschlag: nur Typ, Sicherheit "vermutet".
        $this->assertSame('vermutet', $dokumente['geburtsurkunde']['sicherheit']);

        $personen = $res->json('persons');
        $sara = array_search('Sara', array_column($personen, 'first_name'), true);
        $this->assertSame($sara, $dokumente['geburtsurkunde']['person_index']);

        // Die Ehe ist durch die Urkunde BELEGT - trotz anderem Familiennamen.
        $lina = array_search('Lina', array_column($personen, 'first_name'), true);
        $this->assertSame('Ehepartner', $res->json('family_vorschlag.beziehung.'.$lina));
        $this->assertNotEmpty($res->json('family_vorschlag.beziehung_beleg.'.$lina));
        $this->assertContains('ehe', array_column($res->json('beziehungen'), 'art'));
        $this->assertArrayHasKey('heiratsurkunde', $res->json('typen'));
    }

    public function test_typ_korrektur_wird_gespeichert_und_protokolliert(): void
    {
        $doc = $this->doc('sonstiges', ['person' => []], ['typ' => 'sonstiges', 'sicherheit' => 'unbekannt', 'layout' => str_repeat('b', 40), 'quelle' => 'universell']);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson(route('admin.documents.dokumenttyp', $doc->id), ['typ' => 'heiratsurkunde'])
            ->assertOk()->assertJson(['typ' => 'heiratsurkunde', 'sicherheit' => 'bestaetigt']);

        $doc->refresh();
        $this->assertSame('heiratsurkunde', $doc->ai_type);
        $this->assertSame('bestaetigt', $doc->ai_extracted['erkennung']['sicherheit']);
        $this->assertSame('sonstiges', $doc->ai_extracted['erkennung']['korrigiert_von_typ']);

        $k = ErkennungKorrektur::sole();
        $this->assertSame(ErkennungKorrektur::ART_TYP, $k->art);
        $this->assertSame('heiratsurkunde', $k->neuer_wert);
        $this->assertSame(str_repeat('b', 40), $k->layout);
        $this->assertSame($admin->id, $k->user_id);

        // Unbekannter Typ wird abgelehnt.
        $this->actingAs($admin)->postJson(route('admin.documents.dokumenttyp', $doc->id), ['typ' => 'erfunden'])->assertStatus(422);
    }

    public function test_bestaetigen_ohne_aenderung_legt_keine_korrektur_an(): void
    {
        $doc = $this->doc('heiratsurkunde', ['person' => []], ['typ' => 'heiratsurkunde', 'sicherheit' => 'vermutet']);
        $this->actingAs($this->admin())->postJson(route('admin.documents.dokumenttyp', $doc->id), ['typ' => 'heiratsurkunde'])->assertOk();

        $this->assertSame('bestaetigt', $doc->fresh()->ai_extracted['erkennung']['sicherheit']);
        $this->assertSame(0, ErkennungKorrektur::count());
    }

    public function test_dokumente_haengen_nach_der_anlage_am_familienmitglied(): void
    {
        $docs = $this->vorgang();
        $persons = app(FamilyBundleService::class)->detectPersons($docs);
        $namen = array_column($persons, 'first_name');
        $haupt = array_search('Omar', $namen, true);
        $lina = array_search('Lina', $namen, true);
        $sara = array_search('Sara', $namen, true);

        $res = $this->actingAs($this->admin())->postJson(route('admin.documents.create_customer_batch'), [
            'document_ids' => array_map(fn ($d) => $d->id, $docs),
            'family' => ['haupt_index' => $haupt, 'switch_reason' => 'wechsel', 'new_insurer' => 'TK', 'members' => [
                ['index' => $lina, 'status' => 'familienversichert', 'relation' => 'Lebenspartner'],
                ['index' => $sara, 'status' => 'familienversichert', 'relation' => 'Kind'],
            ]],
        ])->assertOk();

        $customer = Customer::findOrFail($res->json('customer_id'));
        $saraMitglied = CustomerFamily::where('customer_id', $customer->id)->where('name', 'Sara Beispiel')->sole();
        // Geburtsurkunde des Kindes -> am Kind; Dokumente des Hauptversicherten -> an der Akte.
        $this->assertSame((string) $saraMitglied->id, (string) $docs[2]->fresh()->customer_family_id);
        $this->assertNull($docs[0]->fresh()->customer_family_id);
        $this->assertNull($docs[1]->fresh()->customer_family_id);

        // "Lebenspartner" statt vorgeschlagenem "Ehepartner" = Korrektur, protokolliert.
        $korrektur = ErkennungKorrektur::where('art', ErkennungKorrektur::ART_ZUORDNUNG)->sole();
        $this->assertSame('beziehung', $korrektur->feld);
        $this->assertSame('Ehepartner', $korrektur->alter_wert);
        $this->assertSame('Lebenspartner', $korrektur->neuer_wert);
    }

    public function test_auswertung_nur_fuer_admin_und_manager_ohne_werte(): void
    {
        $doc = $this->doc('sonstiges', ['person' => []], ['typ' => 'sonstiges', 'sicherheit' => 'unbekannt']);
        ErkennungKorrektur::create(['document_id' => $doc->id, 'art' => ErkennungKorrektur::ART_TYP, 'erkannter_typ' => 'sonstiges', 'alter_wert' => 'sonstiges', 'neuer_wert' => 'heiratsurkunde']);
        ErkennungKorrektur::create(['document_id' => $doc->id, 'art' => ErkennungKorrektur::ART_FELD, 'feld' => 'person.last_name', 'alter_wert' => 'Beispeil', 'neuer_wert' => 'Geheimname']);

        $this->actingAs($this->admin())->get(route('admin.erkennung_korrekturen'))
            ->assertOk()->assertSee('Heirats-/Eheurkunde')->assertDontSee('Geheimname')->assertDontSee('Beispeil');
        $this->actingAs(User::factory()->create(['role' => 'employee']))->get(route('admin.erkennung_korrekturen'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_aufraeumen_loescht_nur_alte_korrekturen(): void
    {
        $alt = ErkennungKorrektur::create(['art' => ErkennungKorrektur::ART_TYP, 'neuer_wert' => 'x']);
        $alt->forceFill(['created_at' => now()->subDays(400)])->save();
        ErkennungKorrektur::create(['art' => ErkennungKorrektur::ART_TYP, 'neuer_wert' => 'y']);

        $this->artisan('erkennung:korrekturen-aufraeumen')->assertSuccessful();
        $this->assertSame(1, ErkennungKorrektur::count());
    }
}
