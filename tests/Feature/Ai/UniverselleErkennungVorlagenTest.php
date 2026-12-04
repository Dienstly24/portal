<?php

namespace Tests\Feature\Ai;

use App\Services\Ai\TemplateParsers\GeburtsurkundeParser;
use App\Services\Ai\TemplateParsers\GehaltsabrechnungParser;
use Tests\TestCase;

/**
 * Vorlagen-Nachbesserungen aus Phase 3 (04.12.2026), gemessen an echten
 * Uploads und hier mit SYNTHETISCHEN Nachbildungen festgehalten
 * (tests/Fixtures/Dokumente/*: Chromium-Replik + Tesseract bzw. Aufbau
 * der pdftotext-Textebene, alle Namen/Nummern erfunden, Pruefziffern
 * gueltig erzeugt).
 */
class UniverselleErkennungVorlagenTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Dokumente/'.$name));
    }

    public function test_geburtsurkunde_vom_foto_mit_einfachem_leerzeichen(): void
    {
        // Vorher: "Ort, Tag und Uhrzeit der Geburt" und Beschriftung + Wert
        // mit EINEM Leerzeichen - die Urkunde wurde nicht erkannt.
        $r = (new GeburtsurkundeParser)->parse($this->fixture('geburtsurkunde_foto_ocr.txt'));

        $this->assertNotNull($r);
        $this->assertSame('geburtsurkunde', $r['type']);
        $this->assertSame('Lina', $r['data']['person']['first_name']);
        $this->assertSame('Beispiel', $r['data']['person']['last_name']);
        $this->assertSame('2023-02-09', $r['data']['person']['birth_date']);
        $this->assertSame('Musterstadt', $r['data']['person']['birth_place']);
        $rollen = array_column($r['data']['personen'], 'relation', 'first_name');
        $this->assertSame('mutter', $rollen['Hanan'] ?? null);
        $this->assertSame('vater', $rollen['Samir'] ?? null);
    }

    public function test_brutto_netto_bezuege_datev_textebene(): void
    {
        // Vorher: Titel "Abrechnung der Brutto/Netto-Bezuege" unbekannt,
        // Arbeitgeber in der Absenderzeile mit "*" getrennt, Geburtsdatum
        // nur zweistellig ("140397").
        $r = (new GehaltsabrechnungParser)->parse($this->fixture('brutto_netto_datev_layer.txt'));

        $this->assertNotNull($r);
        $p = $r['data']['person'];
        $this->assertSame('Omar', $p['first_name']);
        $this->assertSame('Beispiel', $p['last_name']);
        $this->assertSame('12345', $p['zip']);
        // Zweistelliges Jahr nur, weil die RVNR dasselbe Datum traegt.
        $this->assertSame('1997-03-14', $p['birth_date']);
        $this->assertSame('Muster Schutz GmbH & Co. KG', $p['employer_name']);
        $this->assertStringContainsString('40210 Düsseldorf', (string) $p['employer_address']);
        $this->assertSame('DAK Gesundheit', $r['data']['gesundheit']['health_insurance_company'] ?? null);
        $this->assertSame('DE89370400440532013000', $r['data']['bank']['iban'] ?? null);
    }

    public function test_zweistelliges_jahr_ohne_passende_rvnr_wird_nicht_uebernommen(): void
    {
        $text = str_replace('13140397M014', '65150288B120', $this->fixture('brutto_netto_datev_layer.txt'));
        $r = (new GehaltsabrechnungParser)->parse($text);

        $this->assertNotNull($r);
        $this->assertArrayNotHasKey('birth_date', $r['data']['person']);
    }

    public function test_verdienstabrechnung_vom_handyfoto(): void
    {
        $r = (new GehaltsabrechnungParser)->parse($this->fixture('verdienstabrechnung_foto_ocr.txt'));

        $this->assertNotNull($r);
        $p = $r['data']['person'];
        $this->assertSame('Omar Beispiel', trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')));
        $this->assertSame('1997-03-14', $p['birth_date']);
        $this->assertSame('Beispiel Logistik Werne GmbH', $p['employer_name']);
        $this->assertSame('AOK Rheinland/Hamburg', $r['data']['gesundheit']['health_insurance_company'] ?? null);
        $this->assertSame('DE89370400440532013000', $r['data']['bank']['iban'] ?? null);
    }
}
