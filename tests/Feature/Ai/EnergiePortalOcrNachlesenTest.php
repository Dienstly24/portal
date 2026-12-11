<?php

namespace Tests\Feature\Ai;

use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Ocr\TesseractTextExtractor;
use Tests\TestCase;

/**
 * Auftragsseite des Energie-Vertriebsportals als Screenshot (Betreiber-Meldung
 * 11.12.2026: "mal fehlt die Handynummer, mal die E-Mail"). Gemessen an zwei
 * echten Mainova-Screenshots: die Standard-Seitenanalyse (PSM 3) liess je Bild
 * andere Zeilen weg (Mail, Konto, BLZ, IBAN), als ein Block gelesen (PSM 6)
 * kam alles an. Der Ersatz-Tesseract gibt die gemessenen MUSTER wieder, mit
 * erfundenen Daten.
 */
class EnergiePortalOcrNachlesenTest extends TestCase
{
    private string $dir;

    private const KOPF = "Ei 1900001 - Mainova AG - Strom Direkt+ 24\n& Herr Max Mustermann\n"
        ."Belieferungsanschrift Anschrift des Kontoinhaber\n"
        ."Herr Max Mustermann Herr Max Mustermann\n"
        ."Musterweg 12 Musterweg 12\n"
        ."60311 Frankfurt am Main 60311 Frankfurt am Main\n"
        ."Tarifübersicht geboren am: 01.02.1990\n";

    private const FUSS = "Produkt Strom Direkt+ 24\nAbnehmer Privat\nTariftyp Strom Belieferung\n"
        ."Auftragsnummer 1900001\nTarifdaten Netzbetreiber Muster-Netz GmbH\n"
        ."Grundpreis 180,50 € / Jahr Vorjahresverbrauch HT 2000 kWh / Jahr\n"
        ."Arbeitspreis 33,82 ct / kWh Neueinzug zum 15.12.2026\n"
        ."24 Monate E-Preisgarantie Zählernummer 1EMH0099999999\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ocr_portal_'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function fakeTesseract(string $ersterLauf, string $blockLauf): void
    {
        file_put_contents($this->dir.'/erster.txt', $ersterLauf);
        file_put_contents($this->dir.'/block.txt', $blockLauf);
        $script = $this->dir.'/tesseract';
        file_put_contents($script, "#!/bin/sh\n"
            ."case \"\$*\" in *--version*) echo 'tesseract 5'; exit 0;; esac\n"
            ."case \"\$*\" in *'--psm 6'*) touch '{$this->dir}/psm6'; cat '{$this->dir}/block.txt';; *) cat '{$this->dir}/erster.txt';; esac\n");
        chmod($script, 0755);
        config(['services.ocr.enabled' => true, 'services.ocr.tesseract_binary' => $script, 'services.ocr.upscale_below_px' => 0]);
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(20, 10);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** Vollstaendige Block-Lesung, wie PSM 6 sie an beiden Bildern lieferte. */
    private function block(): string
    {
        return self::KOPF
            ."Konto: 0532013000\n"
            ."Anbieter Mainova AG Tel: +49 0151 2345678 BLZ: 37040044 (Musterbank)\n"
            ."; Mail: max.mustermann77@web.de IBAN: DE89370400440532013000\n"
            ."Produkt Strom Direkt+ 24 BIC: COBADEFFXXX\n"
            .self::FUSS;
    }

    /** @return array<string, mixed> */
    private function lies(): array
    {
        $text = app(TesseractTextExtractor::class)->extract($this->png(), 'image/png');
        $r = app(DocumentTemplateParser::class)->parse($text);
        $this->assertNotNull($r);

        return $r['data'];
    }

    public function test_fehlende_mail_und_konto_kommen_aus_dem_block_lauf(): void
    {
        // Bild 1: Mail und Konto fehlen, aus "BLZ:" wurde "E".
        $this->fakeTesseract(self::KOPF
            ."Konto:\n"
            ."Anbieter Mainova AG Tel: +49 0151 2345678 E 37040044 (Musterbank)\n"
            ."IBAN: DE89370400440532013000\n"
            .self::FUSS, $this->block());

        $d = $this->lies();

        $this->assertSame('max.mustermann77@web.de', $d['person']['email'] ?? null);
        $this->assertSame('01512345678', $d['person']['phone'] ?? null);
        $this->assertSame('DE89370400440532013000', $d['bank']['iban'] ?? null);
    }

    public function test_fehlende_mail_und_iban_kommen_aus_dem_block_lauf(): void
    {
        // Bild 2: Mail, BLZ und IBAN fehlen.
        $this->fakeTesseract(self::KOPF
            .": 0532013000\n"
            ."Anbieter Mainova AG Tel: +49 0151 2345678\n"
            ."Produkt Strom Direkt+ 24 BIC: COBADEFFXXX\n"
            .self::FUSS, $this->block());

        $d = $this->lies();

        $this->assertSame('max.mustermann77@web.de', $d['person']['email'] ?? null);
        $this->assertSame('DE89370400440532013000', $d['bank']['iban'] ?? null);
    }

    public function test_vollstaendiger_erster_lauf_bleibt(): void
    {
        $vollstaendig = $this->block();
        $this->fakeTesseract($vollstaendig, "Auftragsnummer 1900001\nBelieferung\nkaputt");

        $text = app(TesseractTextExtractor::class)->extract($this->png(), 'image/png');

        $this->assertSame(trim($vollstaendig), $text);
    }

    public function test_andere_dokumente_bekommen_keinen_block_lauf(): void
    {
        $this->fakeTesseract(str_repeat("Sehr geehrte Damen und Herren, dies ist ein Brief.\n", 20), 'egal');

        app(TesseractTextExtractor::class)->extract($this->png(), 'image/png');

        $this->assertFileDoesNotExist($this->dir.'/psm6');
    }

    public function test_logo_rauschen_vor_der_strasse_faellt_weg(): void
    {
        $this->fakeTesseract(str_replace('Herr Max Mustermann Herr Max Mustermann'."\n".'Musterweg', 'Herr Max Mustermann Herr Max Mustermann'."\n".'L Musterweg', $this->block()), 'egal');

        $d = $this->lies();

        $this->assertSame('Musterweg', $d['person']['street'] ?? null);
        $this->assertSame('12', $d['person']['house_number'] ?? null);
    }
}
