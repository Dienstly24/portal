<?php

namespace Tests\Feature\Ai;

use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\User;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Health\FamilyBundleService;
use App\Services\Health\HealthFamilySetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Betreiber-Meldung 04.12.2026: eine Familie (Vater, Mutter, zwei Kinder)
 * schickte ihre Karten als Adobe-Scan-PDF - je Seite Aufenthaltstitel bzw.
 * Ausweis UND Gesundheitskarte. Ergebnis vorher: die Mutter stand als
 * "Em Loben Cang" (der verlesene DAK-Spruch "Ein Leben lang") im
 * Familienvorschlag, keine Kasse, die Rueckseite des Vaters ungelesen, und
 * als hauptversichert war der VIERJAEHRIGE Sohn vorgeschlagen.
 *
 * Die Texte unten bilden die gemessene Textebene der echten Scans nach
 * (Zeilenlage, Rauschen, Verleser) - mit ERFUNDENEN Namen und Nummern.
 * Gelesen wird ueber die ECHTE Parser-Kette aus dem Container.
 */
class FamilienKartenErkennungTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Seite: Aufenthaltstitel-Vorderseite + DAK-Karte mit verlesenem Spruch ueber dem Namen. */
    private const MUTTER_SEITE_1 = <<<'TXT'
Y252 JNN94
                  NAMEN Vornamen/ SURNAMES Forenames
                   AL BEISPIEL
                   Samira
                  GESCHLECHT/
                  SEX
                                  STAATSANGEHORIGKEITI             GEBURTSDATUM/
                                  NATIONALITY                       DATE OF BIRTH
                                   SYR                     31 01 1999
                   ART DES TITELS/TY PE OF PERMIT   KARTE GÜLTIG BIS/CARD EX PIRY
                   AUFENTHALTSERLAUBNIS                     24 03 2027
                    RESIDENCE PERMIT

                          Gesundheitskarte
                                     806837                            G 2.1

                  DAK
                 Gesundheit
                         Em Loben Cang


Samira Al Beispiel
DAK-Gesundheit
105830016      K204813573                                          BSLZERTFKAT
 Versicherung   Versichertennummer                            in der infomaio
TXT;

    /** Seite: Aufenthaltstitel-Rueckseite + Europaeische Karte, MRZ mit "00" statt "OO", KVNR verlesen. */
    private const VATER_SEITE_2 = <<<'TXT'
 1, ANMERKUNGEN REMARKS                            3. GEBURTSORT/PLACE OF BIRTH        BUNDESDRUCKEREI
  ERWERBSTĂIIGKE IT ERLAUBT                         DAMASKUS

 AUGENFARBE/EYE cOLOUR
 BRAUN                                             4. ANSCHRIFT/ADDRESS
 GRÒSE/ HEIGHT                                      44577 CASTROP-RAUXEL
 167 cm
 2. AUSSTELLUNGSDATUM                               MUSTERSTRAßE 31
 BEHÒRDE/
 DATE OF ISSUE - AUTHORITY
 27 08 2026 - Stadt
  Castrop-Rauxe

      ARD<<YZ 52TN8C71<<<<<<<<<<<<<<<
    9301010M2908269S YR<<<<<<<<<<<2
    BEISPIEL<<KAR00<<<<<<<<<<<<<<<<<

                      EUROPÄISCHE KRANKENVERSICHERUNGSKARTE
          Das Servicetelefon der DAK-Gesundheit: 040 325 325 555 rund um die Uhrzum Ortstarif
                       DAK             Alle Leistungen und Vorteile im Überblick:
                      Gesundheit                       www.dak.de
                                            Unterschrift/Signature
                                   DieVersichertenkarte ist nicht übertragbar
  3. Name
   BEISPIEL
    Vornamen                                                                          5.Geburtsdatum
   Kar0o                                                                              01/01/1993
                     nummer                                                     Kennnummer des Tragers
   M3J41S9267                                                                   105830016 - DAK
     Kennnummer der Karte                                                                9. Ablaufdatum
9 80276001032507941578                                                                31/03/2028
TXT;

    /** CamScanner-Karte nach der Ersatzlesung: Rauschen hinter dem Namen, "r" statt "F". */
    private const CAMSCANNER_KARTE = <<<'TXT'
~ Gesundheitskarte
N 574116 G2.1
4 £
Nour Beispiel er
DAK-Gesundheit a
105830016 1123456787 SR BSIZERTIFIKAT
Versicherung Versichertennummer Bund informationstechnk
Mit CamScanner gescannt
TXT;

    private function parse(string $text): ?array
    {
        return app(DocumentTemplateParser::class)->parse($text);
    }

    public function test_werbespruch_ueber_dem_namen_ist_nie_der_name(): void
    {
        $r = $this->parse(self::MUTTER_SEITE_1);

        $this->assertSame('gesundheitskarte', $r['type']);
        $this->assertSame('Samira', $r['data']['person']['first_name']);
        $this->assertSame('Al Beispiel', $r['data']['person']['last_name']);
        $this->assertSame('K204813573', $r['data']['gesundheit']['health_insurance_number']);
        // Kasse aus dem Institutionskennzeichen, nicht aus Logo/Spruch.
        $this->assertSame('DAK-Gesundheit', $r['data']['gesundheit']['health_insurance_company']);
    }

    public function test_zweite_karte_auf_derselben_seite_geht_nicht_verloren(): void
    {
        $r = $this->parse(self::MUTTER_SEITE_1);

        // Geburtsdatum vom Aufenthaltstitel derselben Person ergaenzt.
        $this->assertSame('1999-01-31', $r['data']['person']['birth_date']);
        $this->assertSame('aufenthaltstitel', $r['data']['weitere_karten'][0]['type']);
    }

    public function test_rueckseite_und_europaeische_karte_mit_verlesungen(): void
    {
        $r = $this->parse(self::VATER_SEITE_2);

        $this->assertSame('gesundheitskarte', $r['type']);
        // "FJ..."-artige Verlesung per Pruefziffer zurueckgesetzt.
        $this->assertSame('M314159267', $r['data']['gesundheit']['health_insurance_number']);
        // "Kar0o" ist ein verlesenes "Karoo" - ein Name traegt keine Ziffer.
        $this->assertSame('Karoo', $r['data']['person']['first_name']);
        // Rueckseite des Aufenthaltstitels: "KAR00" in der MRZ = "KAROO".
        $eat = $r['data']['weitere_karten'][0];
        $this->assertSame('aufenthaltstitel', $eat['type']);
        $this->assertSame('44577', $eat['person']['zip']);
        $this->assertSame('31', $eat['person']['house_number']);
        $this->assertSame('Karoo', $eat['person']['first_name']);
    }

    public function test_camscanner_karte_mit_rauschen(): void
    {
        $r = $this->parse(self::CAMSCANNER_KARTE);

        $this->assertSame('Nour', $r['data']['person']['first_name']);
        $this->assertSame('Beispiel', $r['data']['person']['last_name']);
        $this->assertSame('I123456787', $r['data']['gesundheit']['health_insurance_number']);
    }

    public function test_aufenthaltstitel_vorderseite_mit_randrauschen(): void
    {
        $text = "AFTER AUFENTHALTSTITEL YYZYH5XHM +\nNAMEN Vornamen/SURNAMES Forenames j\nA BEISPIEL\nNour ;\n"
            ."GESCHLECHT/ STAATSANGEHÖRIGKEIT/ GEBURTSDATUM\nSEX NATIONALITY DATE OF BIRTH\new ae F SYR 08 09 2001\n"
            ."ART DES TITELS/ TYPE OF PERMIT KARTE GÜLTIG BISICARD EXPIRY\nAUFENTHALTSERLAUBNIS 10 03 2029\nRESIDENCE PERMIT\n";
        $r = $this->parse($text);

        $this->assertSame('aufenthaltstitel', $r['type']);
        $this->assertSame('Beispiel', $r['data']['person']['last_name']);
        $this->assertSame('Nour', $r['data']['person']['first_name']);
        $this->assertSame('2001-09-08', $r['data']['person']['birth_date']);
    }

    // ---- Familienvorschlag ------------------------------------------------

    private function doc(string $typ, array $data): Document
    {
        $path = 'documents/eingang/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4');

        return Document::create([
            'customer_id' => null, 'category' => 'other', 'file_name' => $typ.'.pdf',
            'file_path' => $path, 'disk' => 'local', 'ai_status' => 'done',
            'ai_type' => $typ, 'ai_extracted' => $data,
        ]);
    }

    /** @return list<Document> Die vier Dokumente der Familie wie aus der Kette. */
    private function familie(): array
    {
        $kind = date('Y') - 4;

        return [
            $this->doc('gesundheitskarte', $this->parse(self::MUTTER_SEITE_1)['data']),
            $this->doc('gesundheitskarte', $this->parse(self::VATER_SEITE_2)['data']),
            $this->doc('gesundheitskarte', [
                'person' => ['first_name' => 'Tamer', 'last_name' => 'Beispiel', 'birth_date' => $kind.'-04-20', 'gender' => 'male'],
                'gesundheit' => ['health_insurance_number' => 'T271828184', 'health_insurance_company' => 'DAK-Gesundheit'],
            ]),
            $this->doc('personalausweis', [
                'person' => ['first_name' => 'Lina', 'last_name' => 'Beispiel', 'birth_date' => ($kind + 2).'-02-09'],
            ]),
        ];
    }

    public function test_familie_ohne_beleg_kein_vorschlag_und_kein_kind_als_hauptperson(): void
    {
        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($this->familie());

        $namen = array_map(fn ($p) => $p['first_name'].' '.$p['last_name'], $persons);
        $this->assertEqualsCanonicalizing(['Samira Al Beispiel', 'Karoo Beispiel', 'Tamer Beispiel', 'Lina Beispiel'], $namen);
        foreach ($namen as $n) {
            $this->assertStringNotContainsString('Loben', $n);
        }

        $vorschlag = $service->vorschlag($persons);
        $this->assertNull($vorschlag['haupt_index']);
        $this->assertStringContainsString('nicht belegen', implode(' ', $vorschlag['warnungen']));

        // Versichertennummern bleiben bei ihrer Person.
        $lina = $persons[array_search('Lina', array_column($persons, 'first_name'), true)];
        $this->assertArrayNotHasKey('health_insurance_number', $lina);
        $this->assertTrue($lina['ist_kind']);
    }

    public function test_beleg_der_mutter_macht_sie_zur_hauptperson(): void
    {
        $docs = $this->familie();
        $docs[] = $this->doc('arbeitsvertrag', [
            'person' => ['first_name' => 'Samira', 'last_name' => 'Al Beispiel', 'birth_date' => '1999-01-31'],
        ]);
        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($docs);
        $vorschlag = $service->vorschlag($persons);

        $this->assertSame('Samira', $persons[$vorschlag['haupt_index']]['first_name']);
        $karoo = array_search('Karoo', array_column($persons, 'first_name'), true);
        $tamer = array_search('Tamer', array_column($persons, 'first_name'), true);
        $this->assertSame('Ehepartner', $vorschlag['beziehung'][$karoo]);
        $this->assertSame('Kind', $vorschlag['beziehung'][$tamer]);
        $this->assertSame('familienversichert', $vorschlag['status'][$tamer]);
    }

    public function test_zwei_berufstaetige_eltern_keine_automatische_wahl(): void
    {
        $docs = $this->familie();
        $docs[] = $this->doc('arbeitsvertrag', ['person' => ['first_name' => 'Samira', 'last_name' => 'Al Beispiel']]);
        $docs[] = $this->doc('gehaltsabrechnung', ['person' => ['first_name' => 'Karoo', 'last_name' => 'Beispiel']]);
        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($docs);
        $vorschlag = $service->vorschlag($persons);

        $this->assertNull($vorschlag['haupt_index']);
        $this->assertStringContainsString('Mehrere Personen', implode(' ', $vorschlag['warnungen']));
    }

    public function test_berufstaetiges_kind_wird_gemeldet(): void
    {
        $jahr = date('Y') - 17;
        $docs = [
            $this->doc('arbeitsvertrag', ['person' => ['first_name' => 'Karoo', 'last_name' => 'Beispiel', 'birth_date' => '1993-01-01']]),
            $this->doc('arbeitsvertrag', ['person' => ['first_name' => 'Rami', 'last_name' => 'Beispiel', 'birth_date' => $jahr.'-01-01']]),
        ];
        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($docs);
        $vorschlag = $service->vorschlag($persons);

        $this->assertSame('Karoo', $persons[$vorschlag['haupt_index']]['first_name']);
        $rami = array_search('Rami', array_column($persons, 'first_name'), true);
        $this->assertSame('mitglied', $vorschlag['status'][$rami]);
        $this->assertStringContainsString('minderjaehrig', implode(' ', $vorschlag['warnungen']));
    }

    public function test_erwerbstaetigkeit_erlaubt_ist_kein_beleg(): void
    {
        $docs = [$this->doc('gesundheitskarte', $this->parse(self::VATER_SEITE_2)['data']),
            $this->doc('gesundheitskarte', $this->parse(self::MUTTER_SEITE_1)['data'])];
        $service = app(FamilyBundleService::class);

        $this->assertNull($service->suggestHauptIndex($service->detectPersons($docs)));
    }

    public function test_bestand_wird_als_moegliche_dublette_gemeldet(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $u = User::factory()->create(['role' => 'customer', 'name' => 'Karoo Beispiel']);
        Customer::create(['user_id' => $u->id, 'customer_number' => 'C-DUB1',
            'birth_date' => '1993-01-01', 'address_zip' => '44577']);

        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($this->familie());
        $treffer = $service->bestandPruefen($persons, $admin);

        $karoo = array_search('Karoo', array_column($persons, 'first_name'), true);
        $this->assertSame('C-DUB1', $treffer[$karoo][0]['nummer']);
        $this->assertGreaterThanOrEqual(70, $treffer[$karoo][0]['punkte']);
    }

    // ---- Anlage im CRM ------------------------------------------------------

    public function test_anlage_uebernimmt_nur_angaben_der_hauptperson(): void
    {
        $docs = $this->familie();
        $service = app(FamilyBundleService::class);
        $persons = $service->detectPersons($docs);
        $haupt = array_search('Karoo', array_column($persons, 'first_name'), true);
        $members = [];
        foreach ($persons as $i => $p) {
            if ($i !== $haupt) {
                $members[] = ['index' => $i, 'status' => 'familienversichert', 'relation' => $p['ist_kind'] ? 'Kind' : 'Ehepartner'];
            }
        }

        $res = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson(route('admin.documents.create_customer_batch'), [
                'document_ids' => array_map(fn ($d) => $d->id, $docs),
                'apply_fields' => ['birth_date', 'address', 'health_insurance'],
                // Das Formular war mit dem Namen aus dem Ausweis des KINDES
                // vorbelegt (im Browser nachgestellt): die Akte entsteht
                // trotzdem fuer die gewaehlte Hauptperson.
                'first_name' => 'Lina', 'last_name' => 'Beispiel',
                'family' => ['haupt_index' => $haupt, 'members' => $members, 'switch_reason' => 'wechsel',
                    'old_insurer' => 'DAK-Gesundheit', 'new_insurer' => 'TK'],
            ]);

        $res->assertOk();
        $customer = Customer::findOrFail($res->json('customer_id'));
        $this->assertSame('Karoo Beispiel', $customer->user->name);
        $this->assertStringStartsWith('1993-01-01', (string) $customer->birth_date);
        // Nie die Nummer einer anderen Person.
        $this->assertSame('M314159267', $customer->health_insurance_number);

        $familie = CustomerFamily::where('customer_id', $customer->id)->get();
        $this->assertCount(3, $familie);
        $this->assertSame('K204813573', $familie->firstWhere('name', 'Samira Al Beispiel')->health_insurance_number);
        $this->assertNull($familie->firstWhere('name', 'Lina Beispiel')->health_insurance_number);
        // Alle Dokumente haengen an der Akte.
        foreach ($docs as $d) {
            $this->assertSame((string) $customer->id, (string) $d->fresh()->customer_id);
        }
    }

    public function test_fehler_bei_der_familie_legt_nichts_an(): void
    {
        $docs = $this->familie();
        $pfade = array_map(fn ($d) => $d->file_path, $docs);
        $this->mock(HealthFamilySetupService::class)
            ->shouldReceive('setup')->andThrow(new \RuntimeException('Simulierter Fehler'));
        $vorher = Customer::count();

        $this->withoutExceptionHandling();
        try {
            $this->actingAs(User::factory()->create(['role' => 'admin']))
                ->postJson(route('admin.documents.create_customer_batch'), [
                    'document_ids' => array_map(fn ($d) => $d->id, $docs),
                    'family' => ['haupt_index' => 0, 'members' => [], 'switch_reason' => 'wechsel', 'new_insurer' => 'TK'],
                ]);
            $this->fail('Fehler erwartet');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulierter Fehler', $e->getMessage());
        }

        $this->assertSame($vorher, Customer::count());
        foreach ($docs as $i => $d) {
            $frisch = $d->fresh();
            $this->assertNull($frisch->customer_id);
            $this->assertSame($pfade[$i], $frisch->file_path);
            Storage::disk('local')->assertExists($pfade[$i]);
        }
    }
}
