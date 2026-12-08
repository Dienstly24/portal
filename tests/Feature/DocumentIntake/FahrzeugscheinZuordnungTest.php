<?php

namespace Tests\Feature\DocumentIntake;

use App\Jobs\AnalyzeDocumentJob;
use App\Models\Contract;
use App\Models\ContractVehicleDetail;
use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use App\Services\Ai\Contracts\DocumentAiProviderInterface;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Ai\DocumentAnalyzer;
use App\Services\Ai\RelevantPageSelector;
use App\Services\Ai\TemplateParsers\FahrzeugscheinParser;
use App\Services\DocumentIntake\DocumentIntakeService;
use App\Services\Ocr\PdfTextLayerExtractor;
use App\Services\Ocr\TextExtractorInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Betreiber-Wunsch 23.11.2026 (KI-130), neu gefasst 08.12.2026 (KI-149):
 * aus dem Fahrzeugschein NUR die Fahrzeugdaten, Suche nur ueber die FIN,
 * Zuordnung erst nach Bestaetigung (FahrzeugscheinBestaetigungTest). Die Fixtures sind Tesseract-Ausgaben einer
 * Chromium-Nachbildung des Scheins mit ERFUNDENEN Daten - einmal als PNG
 * (dort fehlt die FIN), einmal JPEG-komprimiert (Spalten vermischt).
 */
class FahrzeugscheinZuordnungTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'ZFA25000001234567';

    private function ocr(string $variante): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/fahrzeugschein_ocr_'.$variante.'.txt'));
    }

    private function kunde(string $name): Customer
    {
        $user = User::factory()->create(['role' => 'customer', 'name' => $name, 'email' => Str::slug($name).Str::random(4).'@example.com']);

        return Customer::create(['user_id' => $user->id, 'customer_number' => (string) random_int(2600000, 2699999)]);
    }

    private function kfzVertrag(Customer $kunde, array $fahrzeug): Contract
    {
        $c = Contract::create([
            'customer_id' => $kunde->id, 'type' => 'kfz', 'insurer' => 'Itzehoer Versicherungen',
            'status' => 'active', 'contract_number' => 'T-'.random_int(1000, 9999),
        ]);
        ContractVehicleDetail::create(['contract_id' => $c->id] + $fahrzeug);

        return $c;
    }

    private function analysiere(string $text): Document
    {
        Storage::fake('local');
        $path = 'documents/eingang/'.uniqid().'.jpg';
        Storage::disk('local')->put($path, 'bild');
        $doc = Document::create([
            'category' => 'other', 'file_name' => 'Fahrzeugschein.jpg', 'file_path' => $path,
            'disk' => 'local', 'visibility' => 'internal', 'ai_status' => 'pending',
        ]);

        $ocr = new class($text) implements TextExtractorInterface {
            public function __construct(private string $text) {}
            public function isAvailable(): bool { return true; }
            public function extract(string $binary, string $mime): string { return $this->text; }
        };
        $keineTextebene = new class extends PdfTextLayerExtractor {
            public function __construct() {}
            public function isAvailable(): bool { return false; }
            public function extract(string $binary): string { return ''; }
        };
        $keineKi = new class implements DocumentAiProviderInterface {
            public function isEnabled(): bool { return false; }
            public function model(): string { return 'keins'; }
            public function analyze(string $binary, string $mime, string $ocrText, bool $preferText = false): ?array { return null; }
        };
        $analyzer = new DocumentAnalyzer($keineKi, $ocr, $keineTextebene, new RelevantPageSelector, app(DocumentTemplateParser::class));

        (new AnalyzeDocumentJob($doc->id))->handle($analyzer, app(DocumentIntakeService::class));

        return $doc->fresh();
    }

    /** Die EINZIGEN Felder, die ein Fahrzeugschein liefern darf (KI-149). */
    private function assertNurFahrzeugfelder(array $r): void
    {
        $this->assertSame([], array_diff(array_keys($r['data']['kfz']), FahrzeugscheinParser::FELDER));
        $this->assertSame([], $r['data']['person'], 'Halterdaten werden nie gelesen.');
        $this->assertSame([], $r['data']['personen']);
    }

    /** [ohne Fix rot] KI-149: nur Fahrzeugdaten - kein Kennzeichen, keine Halterdaten. */
    public function test_parser_liest_den_komprimierten_schein(): void
    {
        $r = (new FahrzeugscheinParser)->parse($this->ocr('jpeg'));

        $this->assertNotNull($r);
        $this->assertSame('fahrzeugschein', $r['type']);
        $k = $r['data']['kfz'];
        $this->assertSame(self::VIN, $k['vin']);
        $this->assertSame('4136', $k['hsn']);
        $this->assertSame('ADM', $k['tsn']);
        $this->assertSame('2007-06-14', $k['first_registration']);
        $this->assertSame('FIAT', $k['manufacturer']);
        $this->assertSame('Ducato', $k['model']);
        $this->assertSame('diesel', $k['fuel_type']);

        $this->assertNurFahrzeugfelder($r);
        $this->assertArrayNotHasKey('license_plate', $k);
        $this->assertArrayNotHasKey('acquisition_date', $k);
        foreach (['KI AB 123', 'Haddad', 'Musterweg', '24103'] as $verboten) {
            $this->assertStringNotContainsString($verboten, $r['summary'].$r['title']);
        }
    }

    /** Fehlt die FIN in der OCR, bleibt sie leer - geraten wird sie nicht. */
    public function test_ohne_lesbare_fin_bleiben_die_fahrzeugdaten(): void
    {
        $r = (new FahrzeugscheinParser)->parse($this->ocr('png'));

        $this->assertNotNull($r);
        $this->assertArrayNotHasKey('vin', $r['data']['kfz']);
        $this->assertSame('4136', $r['data']['kfz']['hsn']);
        $this->assertNurFahrzeugfelder($r);
        $this->assertStringContainsString('FIN nicht lesbar', $r['summary']);
    }

    /** Feld D.1 ohne Laenderkennung, Farbe (R) und Getriebe. */
    public function test_marke_farbe_und_getriebe(): void
    {
        $text = "Zulassungsbescheinigung Teil I\nAmtliches Kennzeichen\nB XY 999\n"
            ."Name oder Firmenname Muster\nVorname Erika\nAnschrift Beispielstr. 1 10115 Berlin\n"
            ."VOLKSWAGEN GOLF\nWVWZZZ1KZAW123456\n12.03.2015 0603 BJM123\n"
            ."Benzin Automatik\nFarbe GRAU\n";

        $r = (new FahrzeugscheinParser)->parse($text);

        $k = $r['data']['kfz'];
        $this->assertSame('VOLKSWAGEN', $k['manufacturer']);
        $this->assertSame('GOLF', $k['model']);
        $this->assertSame('WVWZZZ1KZAW123456', $k['vin']);
        $this->assertSame('0603', $k['hsn']);
        $this->assertSame('BJM', $k['tsn']);
        $this->assertSame('2015-03-12', $k['first_registration']);
        $this->assertSame('benzin', $k['fuel_type']);
        $this->assertSame('automatik', $k['transmission']);
        $this->assertSame('Grau', $k['color']);
        $this->assertNurFahrzeugfelder($r);
        $this->assertStringNotContainsString('XY 999', $r['summary']);
    }

    /** [ohne Fix rot] KI-149: OCR liest 0 als "O" -> FIN korrigiert, Hinweis in der Zusammenfassung. */
    public function test_fin_mit_o_wird_korrigiert_und_vorgeschlagen(): void
    {
        $kunde = $this->kunde('Erika Muster');
        $this->kfzVertrag($kunde, ['vin' => 'WVWZZZ1KZAW023456']);
        $text = "Zulassungsbescheinigung Teil I\nAmtliches Kennzeichen\nVOLKSWAGEN GOLF\n"
            ."WVWZZZIKZAWO23456\n12.03.2015 0603 BJM123\n";

        $doc = $this->analysiere($text);

        $this->assertSame('fahrzeugschein', $doc->ai_type);
        $this->assertSame('WVWZZZ1KZAW023456', $doc->ai_extracted['kfz']['vin']);
        $this->assertArrayNotHasKey('vin_hinweis', $doc->ai_extracted['kfz']);
        $this->assertStringContainsString('FIN korrigiert (O als 0, I als 1 gelesen) – bitte prüfen', $doc->ai_summary);
        $this->assertSame((string) $kunde->id, $doc->ai_extracted['match']['customer_id']);
        $this->assertSame('confirm', $doc->ai_extracted['match']['tier'], 'Korrigierte FIN bleibt ein Vorschlag.');
        $this->assertNull($doc->customer_id);
    }

    /** [ohne Fix rot] Q: keine FIN, Hinweis zur manuellen Pruefung. */
    public function test_fin_mit_q_wird_nicht_uebernommen(): void
    {
        $r = (new FahrzeugscheinParser)->parse("Zulassungsbescheinigung Teil I\nAmtliches Kennzeichen\n"
            ."VOLKSWAGEN GOLF\nWVWZZZ1KZAWQ23456\n12.03.2015 0603 BJM123\n");

        $this->assertArrayNotHasKey('vin', $r['data']['kfz']);
        $this->assertStringContainsString('FIN enthält Q – bitte manuell prüfen', $r['summary']);
    }

    /** Saubere und verlesene Fassung derselben FIN zaehlen einmal - ohne Korrektur-Hinweis. */
    public function test_saubere_fassung_schlaegt_verlesene(): void
    {
        $r = (new FahrzeugscheinParser)->parse("Zulassungsbescheinigung Teil I\nAmtliches Kennzeichen\n"
            ."VOLKSWAGEN GOLF\nWVWZZZ1KZAWO23456\nWVWZZZ1KZAW023456\n12.03.2015 0603 BJM123\n");

        $this->assertSame('WVWZZZ1KZAW023456', $r['data']['kfz']['vin']);
        $this->assertStringNotContainsString('korrigiert', $r['summary']);
    }

    /** Auch ein KI-Ergebnis wird auf die Fahrzeugfelder beschnitten. */
    public function test_ki_ergebnis_wird_beschnitten(): void
    {
        $r = FahrzeugscheinParser::nurFahrzeugdaten([
            'type' => 'fahrzeugschein', 'confidence' => 90,
            'summary' => 'Halter Max Mustermann, Kennzeichen KI-AB 1',
            'data' => [
                'person' => ['last_name' => 'Mustermann', 'street' => 'Weg'],
                'kfz' => ['vin' => self::VIN, 'license_plate' => 'KI-AB 1', 'acquisition_date' => '2026-01-01',
                    'power_kw' => 88, 'hsn' => '413600', 'tsn' => 'ADM00123', 'color' => 'Weiss'],
            ],
        ]);

        $this->assertNurFahrzeugfelder($r);
        $this->assertSame(['vin' => self::VIN, 'tsn' => 'ADM', 'color' => 'Weiss'], $r['data']['kfz'], 'HSN nur 4-stellig.');
        $this->assertStringNotContainsString('Mustermann', $r['summary']);
        $this->assertStringNotContainsString('KI-AB', $r['summary']);
    }

    /** [ohne Fix rot] FIN gefunden -> nur VORSCHLAG, nie automatische Zuordnung. */
    public function test_fin_wird_nur_vorgeschlagen(): void
    {
        $kunde = $this->kunde('Rami Haddad');
        $this->kunde('Andere Person');
        $vertrag = $this->kfzVertrag($kunde, ['vin' => self::VIN, 'license_plate' => 'KI-AB 123']);

        $doc = $this->analysiere($this->ocr('jpeg'));

        $this->assertSame('fahrzeugschein', $doc->ai_type);
        $this->assertSame('fin', $doc->ai_extracted['match']['via']);
        $this->assertSame('confirm', $doc->ai_extracted['match']['tier']);
        $this->assertSame(self::VIN, $doc->ai_extracted['match']['fin']);
        $this->assertSame((string) $kunde->id, $doc->ai_extracted['match']['customer_id']);
        $this->assertNull($doc->customer_id, 'Erst nach Bestaetigung.');
        $this->assertNull($vertrag->fresh()->vehicleDetail->hsn, 'Nichts wird ohne Bestaetigung gespeichert.');
        $this->assertSame([], $doc->ai_extracted['person']);
        $this->assertArrayNotHasKey('kunden_im_text', $doc->ai_extracted);
    }

    /** Kennzeichen/Name fuehren beim Fahrzeugschein zu keinem Kunden mehr. */
    public function test_ohne_fin_kein_treffer_ueber_kennzeichen(): void
    {
        $kunde = $this->kunde('Karim Haddad');
        $this->kfzVertrag($kunde, ['license_plate' => 'KI-AB 123']);

        $doc = $this->analysiere($this->ocr('png'));

        $this->assertNull($doc->ai_extracted['match']);
        $this->assertNull($doc->customer_id);
    }

    /** Dieselbe FIN bei zwei Kunden -> nicht raten. */
    public function test_fin_bei_zwei_kunden_wird_nicht_zugeordnet(): void
    {
        $this->kfzVertrag($this->kunde('Rami Haddad'), ['vin' => self::VIN]);
        $this->kfzVertrag($this->kunde('Sami Haddad'), ['vin' => self::VIN]);

        $match = app(DocumentIntakeService::class)->findVehicleMatch(['kfz' => ['vin' => self::VIN]]);

        $this->assertNull($match);
    }

    /**
     * KI-132: echtes Handyfoto, aufgerichtet und in Graustufen gelesen - die
     * kleinen Beschriftungen fehlen, die Ueberschrift heisst "Teil |".
     * Fixture = die Tesseract-Ausgabe mit ausgetauschten Daten.
     */
    public function test_handyfoto_ohne_lesbare_beschriftungen(): void
    {
        $r = (new FahrzeugscheinParser)->parse($this->ocr('handyfoto'));

        $this->assertNotNull($r, 'Vorher: kein Parser, das Foto landete als "Sonstiges".');
        $k = $r['data']['kfz'];
        $this->assertSame('WEA0B000X0AB12345', $k['vin'], 'So gelesen - verlesen, aber nicht "repariert".');
        $this->assertSame('0005', $k['hsn']);
        $this->assertSame('733', $k['tsn'], 'TSN darf rein numerisch sein (Feld 2.2 "73301A").');
        $this->assertSame('2006-05-03', $k['first_registration']);
        $this->assertNurFahrzeugfelder($r);

        $kette = app(DocumentTemplateParser::class)->parse($this->ocr('handyfoto'));
        $this->assertSame('fahrzeugschein', $kette['type'] ?? null);
    }

    /** Verlesene FIN (ein Zeichen) -> Vorschlag "aehnlich", nie automatisch. */
    public function test_verlesene_fin_ist_nur_vorschlag(): void
    {
        $kunde = $this->kunde('Rami Haddad');
        $vertrag = $this->kfzVertrag($kunde, ['vin' => 'WBA0B000X0AB12345', 'license_plate' => 'KI-X 77']);

        $doc = $this->analysiere($this->ocr('handyfoto'));

        $this->assertSame('fin_aehnlich', $doc->ai_extracted['match']['via']);
        $this->assertSame('confirm', $doc->ai_extracted['match']['tier']);
        $this->assertNull($doc->customer_id);
        $this->assertSame('WBA0B000X0AB12345', $vertrag->fresh()->vehicleDetail->vin, 'Die erfasste FIN bleibt.');
    }

    /** Verlesene FIN allein ist nur ein Vorschlag; zeigt das Kennzeichen auf jemand anderen -> nichts. */
    public function test_verlesene_fin_ohne_kennzeichen_ist_vorschlag(): void
    {
        $kunde = $this->kunde('Rami Haddad');
        $this->kfzVertrag($kunde, ['vin' => 'WBA0B000X0AB12345']);
        $service = app(DocumentIntakeService::class);
        $kfz = ['vin' => 'WEA0B000X0AB12345'];

        $match = $service->findVehicleMatch(['kfz' => $kfz]);
        $this->assertSame('confirm', $match['tier']);
        $this->assertSame('fin_aehnlich', $match['via']);

        $this->kfzVertrag($this->kunde('Peter Schmidt'), ['license_plate' => 'KI-X 77']);
        $this->assertNull($service->findVehicleMatch(['kfz' => $kfz + ['license_plate' => 'KI X 77']]));

        $this->assertNull($service->findVehicleMatch(['kfz' => ['vin' => 'WEA0B000X0AB12399']]), 'Zwei Zeichen anders = andere FIN.');
    }

    public function test_teil_zwei_und_andere_dokumente_werden_nicht_beansprucht(): void
    {
        $parser = new FahrzeugscheinParser;

        $this->assertNull($parser->parse(str_replace('Teil I', 'Teil II', $this->ocr('jpeg'))));
        $this->assertNull($parser->parse("Antrag Kfz-Versicherung\nBitte Fahrzeugschein beilegen.\nKennzeichen KI AB 123"));
        $this->assertNull($parser->parse((string) file_get_contents(base_path('tests/Fixtures/itzehoer_kfz_police.txt'))));
        $this->assertNull($parser->parse(str_replace('Zulassungsbescheinigung', 'Versicherungsschein Zulassungsbescheinigung', $this->ocr('handyfoto'))));
    }
}
