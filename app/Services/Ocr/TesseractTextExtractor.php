<?php

namespace App\Services\Ocr;

use App\Support\ExifAusrichtung;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Kostenlose OCR-Basisebene (Tesseract) fuer den Smart Document Upload.
 *
 * Bewusst nur mit ausdruecklicher Konfiguration aktiv (OCR_ENABLED=true),
 * NICHT allein anhand vorhandener Systembinaries: ein zufaellig auf dem
 * Server/CI-Runner installiertes Tesseract soll nicht unbemerkt das
 * Analyse-Verhalten aendern (z.B. in Tests). Der Betreiber schaltet die
 * Stufe bewusst per .env frei, nachdem `tesseract-ocr`, `tesseract-ocr-deu`
 * und (fuer PDFs) `poppler-utils` auf dem Server installiert sind.
 *
 * Faellt jede Extraktion aus irgendeinem Grund aus (Binary fehlt, Timeout,
 * kaputtes Bild), wird '' zurueckgegeben statt eine Exception zu werfen -
 * die OCR-Stufe darf den Upload/die restliche Analyse nie blockieren.
 */
class TesseractTextExtractor implements LiestErsatzfassung, TextExtractorInterface
{
    /** Harte Obergrenze fuer PDF-Seiten, die rasterisiert/OCR-gelesen werden. */
    private const MAX_PDF_PAGES = 20;

    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
    ];

    public function isAvailable(): bool
    {
        if (! config('services.ocr.enabled')) {
            return false;
        }
        return $this->binaryWorks($this->tesseractBinary(), ['--version']);
    }

    public function extract(string $binary, string $mime): string
    {
        if (! $this->isAvailable()) {
            return '';
        }

        $dir = sys_get_temp_dir().'/dienstly_ocr_'.bin2hex(random_bytes(8));
        if (! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            return '';
        }

        try {
            $images = $mime === 'application/pdf'
                ? $this->rasterizePdf($binary, $dir)
                : $this->writeSingleImage($binary, $mime, $dir);

            // Hartes Gesamt-Zeitbudget: OCR darf niemals das Job-Timeout
            // sprengen (sonst wird der Worker mitten im Lauf gekillt und das
            // Dokument bleibt in 'processing' haengen). Ist das Budget
            // erschoepft, wird mit dem bisher Gelesenen weitergemacht -
            // reicht das nicht, eskaliert DocumentAnalyzer ohnehin zur KI.
            $deadline = microtime(true) + max(5, (int) config('services.ocr.max_seconds', 60));

            // Seiten wie bei pdftotext mit Form-Feed ("\f") trennen: nur so
            // koennen die Vorlagen-Parser auch bei einem SCAN die Regel
            // "Auftrag = nur die Formularseite" anwenden (ReadsDocumentPages)
            // - sonst zaehlt der Rechtstext der Folgeseiten wieder mit und
            // verstummt den Parser (z.B. "Beratungsprotokollen" im
            // Datenschutzhinweis).
            $pages = [];
            foreach ($images as $image) {
                if (microtime(true) >= $deadline) {
                    Log::warning('OCR-Zeitbudget erschoepft - Teilergebnis nach '.count($pages).' Seiten.');
                    break;
                }
                $pages[] = trim($this->portalSeiteNachlesen(
                    $this->kartenNachlesen($this->ocrImage($image), $image, $deadline), $image, $deadline,
                    $mime === 'application/pdf' ? null : $dir.'/input.'.(self::IMAGE_EXTENSIONS[$mime] ?? '')));
            }

            if ($mime !== 'application/pdf' && count($pages) === 1 && microtime(true) < $deadline) {
                $pages[0] = $this->mrzImOriginalNachlesen($pages[0], $images[0], $dir, $mime);
            }

            return trim(implode("\f", $pages), " \t\n\r\0\x0B\f");
        } catch (\Throwable $e) {
            Log::warning('OCR-Extraktion fehlgeschlagen: '.$e->getMessage());
            return '';
        } finally {
            $this->cleanup($dir);
        }
    }

    /**
     * Ausweiskarten: MRZ im ORIGINAL nachlesen, wenn die Vergroesserung sie
     * verschluckt hat (Betreiber-Meldung 30.09.2026, am eingesandten Foto
     * einer Personalausweis-Rueckseite gemessen): in Originalgroesse liest
     * Tesseract die drei MRZ-Zeilen, nach dem Verdoppeln - egal ob 1,5x, 2x
     * oder 3x - stuft es den Block vor dem Hologramm als Bild ein und gibt
     * NICHTS davon aus. Ohne MRZ fehlt der Rueckseite aber genau das, woran
     * sie erkannt wird.
     *
     * Die Stichwoerter sind WORTANFAENGE: am zweiten Foto (30.09.2026) kam
     * die vergroesserte Fassung als "Anschrif/Addrenn", "Heighr/Tanlike"
     * an - mit ganzen Woertern loeste das Nachlesen nie aus.
     *
     * Bewusst eng: nur wenn das Bild vergroessert wurde, der Text nach einer
     * Karten-Rueckseite aussieht und KEINE "<<"-Zeile enthaelt. Dann kostet
     * es einen zweiten Tesseract-Lauf, und uebernommen werden NUR die
     * MRZ-artigen Zeilen - der uebrige Text steht nicht doppelt da (sonst
     * saehe das Foto nach zwei Karten aus).
     */
    private function mrzImOriginalNachlesen(string $text, string $gelesen, string $dir, string $mime): string
    {
        $original = $dir.'/input.'.(self::IMAGE_EXTENSIONS[$mime] ?? '');
        if ($gelesen === $original || ! is_file($original) || str_contains($text, '<<')
            || ! preg_match('/ANSCHRI|ADRES|ADDRE|AUGENFARB|EYE COLOU|GR(?:[OÖ]|OE)(?:SS|ß)E|HEIGHT|TAILLE|GEBURTSORT|BEH(?:[OÖ]|OE)RDE|AUTHOR|B(?:Ü|UE)RGERMEIST|ANMERKUNG|K[UÜ]NSTLER|AUFENTHALT|PERSONALAUSW/iu', $text)) {
            return $text;
        }

        $mrz = [];
        foreach (preg_split('/\R/u', $this->ocrImage($original)) ?: [] as $zeile) {
            $kompakt = (string) preg_replace('/\s+/u', '', $zeile);
            if (str_contains($kompakt, '<<') && strlen($kompakt) >= 24) {
                $mrz[] = trim($zeile);
            }
        }

        return $mrz === [] ? $text : $text."\n".implode("\n", $mrz);
    }

    /** @return list<string> Pfade der rasterisierten Seiten (leer, wenn poppler-utils fehlt). */
    private function rasterizePdf(string $binary, string $dir): array
    {
        if (! $this->binaryWorks($this->pdftoppmBinary(), ['-v'])) {
            return [];
        }

        $pdfPath = $dir.'/source.pdf';
        file_put_contents($pdfPath, $binary);

        // Niedrigere DPI (Default 150 statt 200) reicht fuer OCR voellig aus,
        // halbiert aber Pixelzahl und Rechenzeit; die Seitenzahl fuer OCR ist
        // bewusst begrenzt (Default 10), da fuer Typ-Erkennung + Basisfelder
        // die ersten Seiten genuegen - so bleibt der Lauf im Zeitbudget.
        $dpi = (string) max(72, (int) config('services.ocr.dpi', 150));
        $maxPages = (string) max(1, (int) config('services.ocr.max_pages', 10));
        $prefix = $dir.'/page';
        $process = new Process([
            $this->pdftoppmBinary(), '-png', '-r', $dpi, '-f', '1', '-l', $maxPages, $pdfPath, $prefix,
        ]);
        $process->setTimeout(60);
        $process->run();
        if (! $process->isSuccessful()) {
            return [];
        }

        $files = glob($prefix.'*.png') ?: [];
        sort($files, SORT_NATURAL);
        return $files;
    }

    /** @return list<string> */
    private function writeSingleImage(string $binary, string $mime, string $dir): array
    {
        $ext = self::IMAGE_EXTENSIONS[$mime] ?? null;
        if ($ext === null) {
            return [];
        }
        $path = $dir.'/input.'.$ext;
        file_put_contents($path, $binary);

        return [$this->upscaleIfSmall($this->aufrichten($path, $dir), $dir)];
    }

    /**
     * Hochkant gespeicherte Handyfotos VOR der OCR aufrichten (KI-132): das
     * Telefon vermerkt die Drehung nur im EXIF-Feld, Tesseract wertet es
     * nicht aus und liest seitlich. Am eingesandten Fahrzeugschein gemessen:
     * ohne Aufrichten 3 Zeilen Text, aufgerichtet Kennzeichen, FIN, Halter
     * und Anschrift. Faellt etwas aus, bleibt das Original.
     */
    private function aufrichten(string $path, string $dir): string
    {
        $orientierung = ExifAusrichtung::lesen($path);
        if ($orientierung === 1 || ! function_exists('imagecreatefromstring')) {
            return $path;
        }

        try {
            $bild = @imagecreatefromstring((string) file_get_contents($path));
            if ($bild === false) {
                return $path;
            }
            $bild = ExifAusrichtung::anwenden($bild, $orientierung);
            $ziel = $dir.'/input-aufgerichtet.png';
            $ok = imagepng($bild, $ziel);
            imagedestroy($bild);

            return ($ok && is_file($ziel)) ? $ziel : $path;
        } catch (\Throwable $e) {
            Log::warning('OCR: Aufrichten des Bildes fehlgeschlagen: '.$e->getMessage());
            return $path;
        }
    }

    /**
     * KLEINE Bilder vor der OCR vergroessern (Lehre 16.08.2026, mit
     * Chromium+Tesseract nachgestellt): Bildschirmfotos kommen mit ~150 dpi
     * und feiner Schrift; Tesseract verwechselt darin regelmaessig aehnliche
     * Zeichen ("NOLADE21RDB" -> "NOLADE2IRDB", "Tariftyp" -> "Tarityp"). Eine
     * einfache Verdopplung (bikubisch) behebt genau diese Verwechslungen -
     * gratis, ohne KI. Groessere Aufnahmen (Handyfotos) bleiben unveraendert,
     * denn dort bringt Skalieren nichts und kostet nur Rechenzeit.
     *
     * Faellt irgendetwas aus (kein GD, kaputtes Bild, Speicher), wird das
     * Original weiterverwendet - die OCR-Stufe darf nie blockieren.
     */
    private function upscaleIfSmall(string $path, string $dir): string
    {
        $grenze = max(0, (int) config('services.ocr.upscale_below_px', 2600));
        if ($grenze === 0 || ! extension_loaded('gd')) {
            return $path;
        }

        try {
            $info = @getimagesize($path);
            if (! is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
                return $path;
            }
            [$breite, $hoehe] = $info;
            if (max($breite, $hoehe) >= $grenze) {
                return $path;
            }

            $quelle = @imagecreatefromstring((string) file_get_contents($path));
            if ($quelle === false) {
                return $path;
            }
            $ziel = @imagecreatetruecolor($breite * 2, $hoehe * 2);
            if ($ziel === false) {
                imagedestroy($quelle);
                return $path;
            }
            $ok = imagecopyresampled($ziel, $quelle, 0, 0, 0, 0, $breite * 2, $hoehe * 2, $breite, $hoehe);
            $gross = $dir.'/input-2x.png';
            $ok = $ok && imagepng($ziel, $gross);
            imagedestroy($quelle);
            imagedestroy($ziel);

            return ($ok && is_file($gross)) ? $gross : $path;
        } catch (\Throwable $e) {
            Log::warning('OCR: Vergroessern des Bildes fehlgeschlagen: '.$e->getMessage());
            return $path;
        }
    }

    /**
     * KARTEN mit einem zweiten Lauf als EIN Textblock lesen (Betreiber-Meldung
     * 20.11.2026, an der eingesandten BIG-Gesundheitskarte und der girocard
     * gemessen): die Standard-Seitenanalyse (PSM 3) stuft die hellen
     * Feldkaesten einer Karte auf farbigem Grund als BILD ein und gibt von
     * der Gesundheitskarte nur Kopfzeile und Kartennummer aus - Name,
     * Geburtsdatum und Versichertennummer fehlten, das Dokument lief zur
     * bezahlten KI. Als ein Block gelesen (PSM 6) kamen alle Felder an.
     *
     * Bewusst nur bei DUENNEM Ergebnis (`ocr.zweiter_lauf_unter_zeichen`,
     * Standard 600): ein Brief oder Formular liefert im ersten Lauf viel Text
     * und bleibt unveraendert - die Parser sind darauf eingestellt. Gewonnen
     * hat der Lauf mit MEHR lesbaren Woertern (lateinische Buchstaben und
     * Ziffern, mind. 3 Zeichen) - nie eine Mischung aus beiden, sonst saehe
     * eine Karte aus wie zwei. Bei Gleichstand bleibt der erste Lauf.
     */
    private function kartenNachlesen(string $text, string $path, float $deadline): string
    {
        $grenze = (int) config('services.ocr.zweiter_lauf_unter_zeichen', 600);
        if ($grenze <= 0 || mb_strlen(trim($text)) >= $grenze || microtime(true) >= $deadline) {
            return $text;
        }
        $sieger = $text;
        $block = $this->ocrImage($path, '6');
        if (self::lesbareWoerter($block) > self::lesbareWoerter($sieger)) {
            $sieger = $block;
        }

        // Graustufen (KI-132, am Fahrzeugschein-Foto gemessen): der gruen
        // gemusterte Grund verschluckt in Farbe die Schrift - als Block
        // gelesen kamen 42 lesbare Woerter, in Graustufen 86, darunter
        // Ueberschrift, Kennzeichen, Halter und Anschrift. Wie oben gewinnt
        // der Lauf mit MEHR lesbaren Woertern, nie eine Mischung.
        if (microtime(true) < $deadline && ($grau = $this->graustufen($path)) !== null) {
            $grauBlock = $this->ocrImage($grau, '6');
            if (self::lesbareWoerter($grauBlock) > self::lesbareWoerter($sieger)) {
                $sieger = $grauBlock;
            }
        }

        return $sieger;
    }

    /**
     * AUFTRAGSSEITE eines Vertriebsportals als EIN Block nachlesen
     * (Betreiber-Meldung 11.12.2026, an zwei Mainova-Screenshots desselben
     * Kunden gemessen: "mal fehlt die Handynummer, mal die E-Mail").
     * Die Seite hat zwei bis drei Spalten mit gepunktet unterstrichenen
     * Beschriftungen (Tel:, Mail:, Konto:, BLZ:). Die Standard-Seitenanalyse
     * (PSM 3) ordnet diese Spalten je Bild anders - und laesst dabei ganze
     * Zeilen weg: im einen Bild fehlten Mail, Konto und die BLZ-Beschriftung
     * (aus "BLZ:" wurde "E", die Telefonzeile war dadurch unlesbar), im
     * anderen Mail, BLZ und IBAN. Welche Zeile verloren geht, haengt an
     * Pixeln, nicht am Inhalt - deshalb "manchmal". Als ein Block gelesen
     * (PSM 6) kamen in BEIDEN Bildern alle Angaben zeilenweise an.
     *
     * Bewusst eng: nur bei einer Auftragsseite (Auftragsnummer + Belieferung
     * bzw. Kontoinhaber). Gewonnen hat der Lauf mit MEHR Kontakt- und
     * Bankangaben, nie eine Mischung; bei Gleichstand bleibt der fruehere.
     */
    private function portalSeiteNachlesen(string $text, string $path, float $deadline, ?string $original = null): string
    {
        if (microtime(true) >= $deadline
            || ! preg_match('/Auftragsnummer/iu', $text)
            || ! preg_match('/Belieferung|Kontoinhaber/iu', $text)) {
            return $text;
        }

        // Zuerst das ORIGINAL, wenn das Bild vergroessert wurde: ein
        // Retina-Screenshot (rund 1800 px breit) liegt unter der
        // Vergroesserungsgrenze, hat aber laengst grosse Schrift - nach dem
        // Verdoppeln las Tesseract am zweiten Mainova-Bild in der E-Mail "s13" statt
        // "513" und ein "L" vor der Strasse. Das Original gewinnt bei Gleichstand.
        $sieger = $text;
        $kandidaten = $original !== null && $original !== $path && is_file($original)
            ? [$original, $path] : [$path];
        foreach ($kandidaten as $bild) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $block = $this->ocrImage($bild, '6');
            if (self::kontaktAngaben($block) > self::kontaktAngaben($sieger)) {
                $sieger = $block;
            }
        }

        return $sieger;
    }

    /** Anzahl der gelesenen Kontakt- und Bankangaben einer Auftragsseite. */
    private static function kontaktAngaben(string $text): int
    {
        $muster = [
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu',
            '/\bTel(?:efon)?\s*:?\s*\+?[0-9][0-9 \/-]{6,}/iu',
            '/\b(?:Mobil|Handy)\s*:?\s*\+?[0-9][0-9 \/-]{6,}/iu',
            '/\bKonto\s*:?\s*[0-9]{5,}/iu',
            '/\bBLZ\s*:?\s*[0-9]{8}/iu',
            '/\bIBAN\s*:?\s*[A-Z]{2}[0-9]{2}/iu',
            '/\bBIC\s*:?\s*[A-Z]{6}/iu',
        ];
        $n = 0;
        foreach ($muster as $m) {
            $n += preg_match($m, $text);
        }

        return $n;
    }

    /**
     * Ersatzlesung fuer Karten auf FARBIGEM Grund (Betreiber-Meldung
     * 04.12.2026, CamScanner-Scans von Aufenthaltstitel und DAK-Karte): die
     * normale Lesung lieferte "10 an MUSTER" ohne Vornamen bzw. "Lina Muster
     * er" - kein Parser griff. Gelesen wird eine Schwarz-Weiss-Fassung, bei
     * der ein Bildpunkt nur dann Schrift ist, wenn ALLE drei Farbkanaele
     * dunkel sind (Maximum der Kanaele unter der Schwelle). Der gruene bzw.
     * rosa Untergrund ist in mindestens einem Kanal hell und faellt weg, die
     * schwarze Schrift bleibt. Gemessen an beiden Scans: Vorname, Nachname,
     * Geburtsdatum, Dokument- und Versichertennummer vollstaendig.
     */
    public function ersatzfassung(string $binary, string $mime): string
    {
        if (! $this->isAvailable() || ! function_exists('imagecreatefromstring')) {
            return '';
        }
        $dir = sys_get_temp_dir().'/dienstly_ocr_'.bin2hex(random_bytes(8));
        if (! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            return '';
        }
        try {
            $images = $mime === 'application/pdf'
                ? $this->rasterizePdf($binary, $dir)
                : $this->writeSingleImage($binary, $mime, $dir);
            $deadline = microtime(true) + max(5, (int) config('services.ocr.max_seconds', 60));
            $pages = [];
            foreach (array_slice($images, 0, 3) as $image) {
                if (microtime(true) >= $deadline) {
                    break;
                }
                $sw = $this->kanalSchwarzweiss($image, (int) config('services.ocr.ersatz_schwelle', 110));
                $pages[] = $sw !== null ? trim($this->ocrImage($sw, '6')) : '';
            }

            return trim(implode("\f", $pages), " \t\n\r\0\x0B\f");
        } catch (\Throwable $e) {
            Log::warning('OCR-Ersatzlesung fehlgeschlagen: '.$e->getMessage());
            return '';
        } finally {
            $this->cleanup($dir);
        }
    }

    /** Schwarz-Weiss nach dem hellsten Farbkanal; null bei Fehler. */
    private function kanalSchwarzweiss(string $path, int $schwelle): ?string
    {
        $bild = @imagecreatefromstring((string) file_get_contents($path));
        if ($bild === false) {
            return null;
        }
        $b = imagesx($bild);
        $h = imagesy($bild);
        $ziel = imagecreate($b, $h);
        imagecolorallocate($ziel, 255, 255, 255);
        $schwarz = imagecolorallocate($ziel, 0, 0, 0);
        $echtfarbe = imageistruecolor($bild);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $b; $x++) {
                $c = imagecolorat($bild, $x, $y);
                if (! $echtfarbe) {
                    $f = imagecolorsforindex($bild, $c);
                    $max = max($f['red'], $f['green'], $f['blue']);
                } else {
                    $max = max(($c >> 16) & 255, ($c >> 8) & 255, $c & 255);
                }
                if ($max < $schwelle) {
                    imagesetpixel($ziel, $x, $y, $schwarz);
                }
            }
        }
        $datei = dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'-kanal.png';
        $ok = imagepng($ziel, $datei);
        imagedestroy($bild);
        imagedestroy($ziel);

        return $ok ? $datei : null;
    }

    /** Graustufen-Fassung neben dem Bild; null, wenn GD fehlt oder etwas ausfaellt. */
    private function graustufen(string $path): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagefilter')) {
            return null;
        }
        try {
            $bild = @imagecreatefromstring((string) file_get_contents($path));
            if ($bild === false) {
                return null;
            }
            $ziel = dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'-grau.png';
            $ok = imagefilter($bild, IMG_FILTER_GRAYSCALE) && imagepng($bild, $ziel);
            imagedestroy($bild);

            return ($ok && is_file($ziel)) ? $ziel : null;
        } catch (\Throwable $e) {
            Log::warning('OCR: Graustufen-Fassung fehlgeschlagen: '.$e->getMessage());
            return null;
        }
    }

    /** Anzahl lesbarer Woerter (Latein/Ziffern, mind. 3 Zeichen) - Mass fuer "mehr gelesen". */
    public static function lesbareWoerter(string $text): int
    {
        return (int) preg_match_all('/[A-Za-z\x{00C4}\x{00D6}\x{00DC}\x{00E4}\x{00F6}\x{00FC}\x{00DF}0-9]{3,}/u', $text);
    }

    private function ocrImage(string $path, ?string $psm = null): string
    {
        $process = new Process([
            $this->tesseractBinary(), $path, 'stdout', '-l', (string) config('services.ocr.languages', 'deu+eng'),
            ...($psm !== null ? ['--psm', $psm] : []),
        ]);
        $process->setTimeout(max(5, (int) config('services.ocr.page_timeout', 20)));
        $process->run();
        if ($process->isSuccessful()) {
            return $process->getOutput();
        }
        // Frueher verstummte OCR hier komplett: eine fehlende Sprachdatei
        // (z.B. tesseract-ocr-ara bei OCR_LANGUAGES=deu+eng+ara) laesst
        // tesseract auf JEDER Seite mit Nicht-Null aussteigen, das Ergebnis
        // war '' und alles eskalierte still zum bezahlten KI-Vision. Jetzt
        // wird der Grund protokolliert (mit `ocr:check` gezielt pruefbar).
        Log::warning('OCR (tesseract) Seite fehlgeschlagen (Sprachen '
            .config('services.ocr.languages', 'deu+eng').'): '
            .trim($process->getErrorOutput()));
        return '';
    }

    /**
     * Binary-Probe mit Cache - aber nur ERFOLGE werden gecacht. Ein
     * transienter Fehler (z.B. 5s-Timeout unter Last) darf die Stufe nicht
     * fuer die gesamte Worker-Lebensdauer (queue:work laeuft stundenlang)
     * lahmlegen und alles still zum bezahlten KI-Vision umleiten - er wird
     * beim naechsten Dokument erneut geprueft.
     */
    private function binaryWorks(string $binary, array $args): bool
    {
        static $cache = [];
        $key = $binary.' '.implode(' ', $args);
        if (! empty($cache[$key])) {
            return true;
        }
        try {
            $process = new Process([$binary, ...$args]);
            $process->setTimeout(5);
            $process->run();
            if ($process->isSuccessful()) {
                return $cache[$key] = true;
            }
        } catch (\Throwable) {
            // Nicht cachen - beim naechsten Aufruf erneut versuchen.
        }
        return false;
    }

    private function tesseractBinary(): string
    {
        return (string) config('services.ocr.tesseract_binary', 'tesseract');
    }

    private function pdftoppmBinary(): string
    {
        return (string) config('services.ocr.pdftoppm_binary', 'pdftoppm');
    }

    private function cleanup(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
}
