<?php

namespace Tests\Feature\Ai;

use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Ai\TemplateParsers\HeiratsurkundeParser;
use App\Services\Ai\Universal\UniverselleKlassifikation;
use Tests\TestCase;

/**
 * Heiratsurkunde (Phase 3, 04.12.2026): vorher wurde die beglaubigte
 * Uebersetzung einer Heiratsurkunde mit angeheftetem Finanzamtsschreiben
 * zur "Rechnung". Synthetische Daten im Aufbau der gemessenen OCR:
 * Spalten "Ehemann | Ehefrau", Namen durch EIN Leerzeichen getrennt.
 */
class HeiratsurkundeParserTest extends TestCase
{
    private function spaltenOcr(string $namenszeile = 'Vor- u, Nachname Omar Beispiel Lina Al Muster'): string
    {
        return implode("\n", [
            'Beglaubigte Übersetzung aus dem Arabischen',
            'Innenministerium',
            'Heiratsurkunde',
            'Bescheinigung Nr. 11111111',
            '— Ehemann Ehefrau',
            $namenszeile,
            'Name des Vaters Karim Beispiel Sami Al Muster',
            'Geburtsdatum und -ort Musterstadt, 01.02.1990 | Beispielort, 03.04.1995',
            'Religion Islam Islam',
            'Nationalität Syrisch Syrisch',
            'Standesamt Musterstadt Musterstadt',
            'Datum der Eheschließung 05.06.2019',
        ])."\f".implode("\n", [
            'Finanzamt Musterstadt',
            'Mitteilung über die steuerliche Identifikationsnummer',
            'Herrn Max Fremd',
        ]);
    }

    public function test_liest_beide_ehegatten_aus_der_spalten_ocr(): void
    {
        $r = (new HeiratsurkundeParser)->parse($this->spaltenOcr());

        $this->assertNotNull($r);
        $this->assertSame('heiratsurkunde', $r['type']);
        $p = $r['data']['person'];
        $this->assertSame('Omar', $p['first_name']);
        $this->assertSame('Beispiel', $p['last_name']);
        $this->assertSame('1990-02-01', $p['birth_date']);
        $this->assertSame('Musterstadt', $p['birth_place']);
        $this->assertSame('male', $p['gender']);

        $this->assertCount(1, $r['data']['personen']);
        $partner = $r['data']['personen'][0];
        $this->assertSame('Lina', $partner['first_name']);
        $this->assertSame('Al Muster', $partner['last_name']);
        $this->assertSame('1995-04-03', $partner['birth_date']);
        $this->assertSame('ehepartner', $partner['relation']);
        $this->assertStringContainsString('05.06.2019', $r['summary']);
        // Die angeheftete Seite (Finanzamt) liefert keine Person.
        $this->assertStringNotContainsString('Fremd', json_encode($r['data']));
    }

    public function test_mehrdeutige_namenszeile_wird_nicht_geraten(): void
    {
        // Vier Woerter ohne Partikel: "Omar Beispiel Lina Muster" liesse sich
        // 1|3, 2|2 und 3|1 teilen - es wird nichts zugeordnet.
        $r = (new HeiratsurkundeParser)->parse($this->spaltenOcr('Vor- u, Nachname Omar Ali Beispiel Lina Muster'));

        // Ohne sicher getrennte Namen gibt die Vorlage auf; die universelle
        // Klassifikation erkennt den Typ trotzdem (ohne Namen zu raten).
        $this->assertNull($r);
        $k = (new UniverselleKlassifikation)->klassifiziere($this->spaltenOcr('Vor- u, Nachname Omar Ali Beispiel Lina Muster'));
        $this->assertSame('heiratsurkunde', $k['typ']);
    }

    public function test_textebene_mit_spaltenabstand(): void
    {
        $text = implode("\n", [
            'Heiratsurkunde',
            '                     Ehemann                    Ehefrau',
            'Vor- und Nachname    Omar Ali Beispiel          Lina Muster',
            'Geburtsdatum und -ort Musterstadt, 01.02.1990    Beispielort, 03.04.1995',
            'Nationalität         Syrisch                    Syrisch',
            'Datum der Eheschließung 05.06.2019',
        ]);
        $r = (new HeiratsurkundeParser)->parse($text);

        $this->assertNotNull($r);
        $this->assertSame('Omar Ali', $r['data']['person']['first_name']);
        $this->assertSame('Beispiel', $r['data']['person']['last_name']);
        $this->assertSame('Muster', $r['data']['personen'][0]['last_name']);
    }

    public function test_hinweis_auf_eheurkunde_im_kleingedruckten_loest_nicht_aus(): void
    {
        $text = "Antrag auf Familienversicherung\nNachweis z.B. durch Eheurkunde oder Geburtsurkunde\nName, Vorname (Mitglied)";
        $this->assertNull((new HeiratsurkundeParser)->parse($text));
    }

    public function test_steht_in_der_echten_kette_vor_der_geburtsurkunde(): void
    {
        $r = app(DocumentTemplateParser::class)->parse($this->spaltenOcr());
        $this->assertSame('heiratsurkunde', $r['type'] ?? null);
    }
}
