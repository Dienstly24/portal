<?php

namespace Tests\Feature\Ai;

use App\Models\Document;
use App\Services\Ai\Contracts\DocumentAiProviderInterface;
use App\Services\Ai\Contracts\DocumentTemplateParser;
use App\Services\Ai\DocumentAnalyzer;
use App\Services\Ai\RelevantPageSelector;
use App\Services\Ocr\LiestErsatzfassung;
use App\Services\Ocr\PdfTextLayerExtractor;
use App\Services\Ocr\TesseractTextExtractor;
use App\Services\Ocr\TextExtractorInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ersatzlesung fuer Karten auf farbigem Grund (Betreiber-Meldung
 * 04.12.2026): CamScanner-Scans von Aufenthaltstitel und DAK-Karte lieferten
 * in der normalen OCR keinen verwertbaren Namen ("10 an MUSTER", kein
 * Vorname) - kein Parser griff, das Dokument landete als "Sonstiges". Die
 * Schwarz-Weiss-Fassung nach dem hellsten Farbkanal las alles. Die Texte
 * sind nachgebildet, Namen und Nummern erfunden.
 */
class OcrErsatzlesungTest extends TestCase
{
    use RefreshDatabase;

    private const ERSTE_LESUNG = "~ Gesundheitskarte\nN 574116 G2.1\n4 £\nwy\nNo ur Bei sp\nDAK-Gesundheit a\nVersicherung Versichertennummer\nMit CamScanner gescannt";

    private const ERSATZ = "Gesundheitskarte\nNour Beispiel |\nDAK-Gesundheit\n105830016 1123456787 FAR BSHZERTIFIKAT\nVersicherung Versichertennummer";

    private function ocr(): TextExtractorInterface
    {
        return new class(self::ERSTE_LESUNG, self::ERSATZ) implements LiestErsatzfassung, TextExtractorInterface {
            public int $ersatzAufrufe = 0;
            public function __construct(private string $erste, private string $ersatz) {}
            public function isAvailable(): bool { return true; }
            public function extract(string $binary, string $mime): string { return $this->erste; }
            public function ersatzfassung(string $binary, string $mime): string { $this->ersatzAufrufe++;
            return $this->ersatz; }
        };
    }

    private function ohneTextebene(): PdfTextLayerExtractor
    {
        return new class extends PdfTextLayerExtractor {
            public function __construct() {}
            public function isAvailable(): bool { return false; }
            public function extract(string $binary): string { return ''; }
        };
    }

    private function ohneKi(): DocumentAiProviderInterface
    {
        return new class implements DocumentAiProviderInterface {
            public function isEnabled(): bool { return false; }
            public function model(): string { return 'keine'; }
            public function analyze(string $binary, string $mime, string $ocrText, bool $preferText = false): ?array { return null; }
        };
    }

    public function test_kein_treffer_in_der_ersten_lesung_dann_ersatzlesung(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('docs/k.jpg', 'x');
        $doc = Document::create(['category' => 'other', 'file_name' => 'k.jpg', 'file_path' => 'docs/k.jpg',
            'disk' => 'local', 'visibility' => 'internal', 'ai_status' => 'pending']);

        $ocr = $this->ocr();
        $analyzer = new DocumentAnalyzer($this->ohneKi(), $ocr, $this->ohneTextebene(), new RelevantPageSelector,
            app(DocumentTemplateParser::class));
        $r = $analyzer->analyze($doc);

        $this->assertSame(1, $ocr->ersatzAufrufe);
        $this->assertSame('gesundheitskarte', $r['type']);
        $this->assertSame('Nour', $r['data']['person']['first_name']);
        $this->assertSame('I123456787', $r['data']['gesundheit']['health_insurance_number']);
    }

    public function test_schwarzweiss_nach_dem_hellsten_kanal(): void
    {
        // Gruener Kartengrund (hell im Gruenkanal) mit schwarzer Schrift:
        // nur die Schrift bleibt schwarz.
        $bild = imagecreatetruecolor(4, 1);
        imagesetpixel($bild, 0, 0, imagecolorallocate($bild, 40, 200, 90));  // Grund
        imagesetpixel($bild, 1, 0, imagecolorallocate($bild, 20, 20, 20));   // Schrift
        imagesetpixel($bild, 2, 0, imagecolorallocate($bild, 230, 120, 160)); // rosa Grund
        imagesetpixel($bild, 3, 0, imagecolorallocate($bild, 60, 70, 50));   // Schrift
        $pfad = sys_get_temp_dir().'/kanal_'.bin2hex(random_bytes(4)).'.png';
        imagepng($bild, $pfad);

        $methode = new \ReflectionMethod(TesseractTextExtractor::class, 'kanalSchwarzweiss');
        $ziel = $methode->invoke(new TesseractTextExtractor, $pfad, 110);
        $sw = imagecreatefrompng($ziel);
        $farbe = fn (int $x) => imagecolorsforindex($sw, imagecolorat($sw, $x, 0))['red'];

        $this->assertSame([255, 0, 255, 0], [$farbe(0), $farbe(1), $farbe(2), $farbe(3)]);
        @unlink($pfad);
        @unlink($ziel);
    }
}
