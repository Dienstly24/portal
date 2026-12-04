<?php

namespace Tests\Feature\Gkv;

use App\Services\Gkv\Pdf\GkvFeldWerte;
use App\Services\Gkv\Pdf\GkvPdfEngine;
use App\Services\Gkv\Pdf\GkvPdfFeldleser;
use App\Services\Pdf\PdfDocument;
use Tests\TestCase;

class GkvPdfEngineTest extends TestCase
{
    public function test_feldleser_findet_acroform_felder_mit_vollem_namen_und_zustaenden(): void
    {
        $felder = GkvPdfFeldleser::felder(PdfDocument::open(GkvPdfFixture::acroform()));
        $namen = array_column($felder, 'name');

        $this->assertContains('Name', $namen);
        $this->assertContains('Geschlecht', $namen, 'Kind-Widgets erben den Namen des Elternfeldes');
        $name = $felder[array_search('Name', $namen, true)];
        // Rect [100 700 300 716] auf 842 hoher Seite: Anzeige-y = 842 - 716
        $this->assertEqualsWithDelta(126.0, $name['y'], 0.01);
        $this->assertEqualsWithDelta(16.0, $name['h'], 0.01);
        $zustaende = array_merge(...array_column(array_filter($felder, fn ($f) => $f['name'] === 'Geschlecht'), 'zustaende'));
        $this->assertEqualsCanonicalizing(['m', 'w'], $zustaende);
    }

    public function test_fuellt_text_datum_checkbox_radio_und_wiederholte_felder(): void
    {
        $werte = [
            'kunde.nachname' => 'Mustermann', 'kunde.geburtsdatum' => '1985-04-12', 'kunde.geschlecht' => 'female',
            'antrag.familienversicherung' => 'ja', 'familie.kind.1.vorname' => 'Lina', 'familie.kind.2.vorname' => 'Omar',
            'antrag.beginn' => '2027-01-01',
        ];
        $r = (new GkvPdfEngine)->fuellen(GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), $werte);

        $this->assertSame([], $r['leere_felder']);
        $this->assertSame(7, $r['gesetzt']);
        $this->assertStringContainsString('(Mustermann) Tj', $r['pdf']);
        $this->assertStringContainsString('(12.04.1985) Tj', $r['pdf'], 'Datum im deutschen Format');
        $this->assertStringContainsString('(Lina) Tj', $r['pdf']);
        $this->assertStringContainsString('(Omar) Tj', $r['pdf']);
        $this->assertSame(2, substr_count($r['pdf'], '(X) Tj'), 'Familienversicherung + genau EINE Option');
        $this->assertStringStartsWith(GkvPdfFixture::acroform(), $r['pdf'], 'Original bleibt Byte fuer Byte erhalten');
    }

    public function test_bedingung_unterdrueckt_feld_und_leere_pflichtfelder_werden_gemeldet(): void
    {
        $werte = ['kunde.nachname' => 'Mustermann', 'antrag.familienversicherung' => 'nein', 'familie.kind.1.vorname' => 'Lina'];
        $r = (new GkvPdfEngine)->fuellen(GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), $werte);

        $this->assertStringNotContainsString('(Lina) Tj', $r['pdf']);
        $this->assertEqualsCanonicalizing(['kunde.geburtsdatum', 'antrag.beginn'], $r['leere_felder']);
    }

    public function test_flaches_pdf_mit_koordinaten(): void
    {
        $mapping = ['felder' => [['quelle' => 'kunde.vorname', 'pos' => ['seite' => 0, 'x' => 100, 'y' => 200, 'w' => 120, 'h' => 14]]]];
        $r = (new GkvPdfEngine)->fuellen(GkvPdfFixture::flach(), $mapping, ['kunde.vorname' => 'Erika']);

        $this->assertStringContainsString('(Erika) Tj', $r['pdf']);
        $this->assertSame(1, PdfDocument::open($r['pdf'])->pageCount());
    }

    public function test_mapping_pruefung_lehnt_unbekannte_quelle_und_fehlendes_feld_ab(): void
    {
        $namen = GkvPdfFeldleser::namen(PdfDocument::open(GkvPdfFixture::acroform()));
        $this->assertSame([], GkvPdfEngine::pruefe(GkvPdfFixture::mapping(), $namen, 1));

        $fehler = GkvPdfEngine::pruefe(['felder' => [
            ['quelle' => 'kunde.passwort', 'acro' => 'Name'],
            ['quelle' => 'kunde.nachname', 'acro' => 'GibtEsNicht'],
            ['quelle' => 'familie.kind.{n}.vorname', 'acro' => 'Kind{n}_Vorname'],
        ]], $namen, 1);
        $this->assertCount(3, $fehler);
        $this->assertFalse(GkvFeldWerte::istErlaubt('kunde.tax_id'), 'nur Whitelist-Felder');
    }
}
