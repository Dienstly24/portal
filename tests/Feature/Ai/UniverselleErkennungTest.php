<?php

namespace Tests\Feature\Ai;

use App\Models\Document;
use App\Models\ErkennungKorrektur;
use App\Services\Ai\Universal\KorrekturWissen;
use App\Services\Ai\Universal\Seitenanalyse;
use App\Services\Ai\Universal\UniversalDocumentRecognizer;
use App\Services\Ai\Universal\UniverselleFelder;
use App\Services\Ai\Universal\UniverselleKlassifikation;
use App\Services\Health\FamilyBundleService;
use App\Support\Kennung;
use App\Support\Krankenkassenname;
use App\Support\Laendercode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Universelle Dokumentenerkennung (Phase 3, 04.12.2026). Alle Daten
 * synthetisch; Pruefziffern gueltig erzeugt (keine echten Nummern).
 */
class UniverselleErkennungTest extends TestCase
{
    use RefreshDatabase;

    // --- Kennungen, die sich selbst pruefen ---------------------------------

    public function test_rentenversicherungsnummer_pruefziffer_und_geburtsdatum(): void
    {
        $this->assertTrue(Kennung::rentenversicherungsnummer('13140397M014'));
        $this->assertTrue(Kennung::rentenversicherungsnummer('65150288B120'));
        $this->assertFalse(Kennung::rentenversicherungsnummer('13140397M015'));
        $this->assertSame('140397', Kennung::geburtsdatumAusRvnr('13140397M014'));
        $this->assertSame(['13140397M014'], Kennung::rentenversicherungsnummernImText("SV-Nr. 13 140397 M 014\nfoo"));
    }

    public function test_steuer_id_pruefziffer_und_nur_beschriftet(): void
    {
        $this->assertTrue(Kennung::steuerId('86402735191'));
        $this->assertFalse(Kennung::steuerId('86402735192'));
        $this->assertSame('86402735191', Kennung::steuerIdImText('Steuer-ID: 86 402 735 191'));
        // Ohne Beschriftung ist eine 11-stellige Zahl keine Steuer-ID.
        $this->assertNull(Kennung::steuerIdImText('Telefon 86402735191'));
    }

    public function test_iban_pruefziffer(): void
    {
        $this->assertTrue(Kennung::iban('DE89370400440532013000'));
        $this->assertFalse(Kennung::iban('DE89370400440532013001'));
        $this->assertSame(['DE89370400440532013000'], Kennung::ibansImText('IBAN DE89 3704 0044 0532 0130 00'));
    }

    public function test_krankenkassenname_eindeutig_sonst_nichts(): void
    {
        $this->assertSame('DAK-Gesundheit', Krankenkassenname::imText('Krankenkasse DAK-Gesundheit 14,60'));
        $this->assertNull(Krankenkassenname::imText('Wechsel von der BARMER zur Techniker Krankenkasse'));
    }

    public function test_laendercode_nie_geraten(): void
    {
        $this->assertSame('Syrien', Laendercode::land('SYR'));
        $this->assertSame('Syrisch', Laendercode::adjektiv('syr'));
        $this->assertNull(Laendercode::land('XYZ'));
        $this->assertFalse(Laendercode::istCode('Syrisch'));
    }

    // --- Klassifikation nach Punkten -----------------------------------------

    public function test_unbekanntes_dokument_bleibt_sonstiges_mit_vorschlaegen(): void
    {
        $k = (new UniverselleKlassifikation)->klassifiziere("Einladung zum Sommerfest\nWir freuen uns auf Sie.");
        $this->assertSame('sonstiges', $k['typ']);
        $this->assertSame(UniverselleKlassifikation::UNBEKANNT, $k['sicherheit']);
    }

    public function test_ueberschrift_allein_ist_nur_vermutet(): void
    {
        $k = (new UniverselleKlassifikation)->klassifiziere("SCHULBESCHEINIGUNG\nMax Muster");
        $this->assertSame('schulbescheinigung', $k['typ']);
        $this->assertSame(UniverselleKlassifikation::VERMUTET, $k['sicherheit']);
    }

    public function test_abrechnung_der_bezuege_ist_keine_rechnung(): void
    {
        $text = "Abrechnung der Brutto/Netto-Bezüge Oktober 2026\nLohnsteuer 120,00\nSolidaritätszuschlag 0,00\nGesamtbrutto 2.400,00\nAuszahlungsbetrag 1.700,00";
        $k = (new UniverselleKlassifikation)->klassifiziere($text);
        $this->assertSame('gehaltsabrechnung', $k['typ']);
        $this->assertSame(UniverselleKlassifikation::ERKANNT, $k['sicherheit']);
    }

    public function test_aufenthaltsgestattung_ueber_auflagen_trotz_zerlegter_ueberschrift(): void
    {
        // So kommt das Handyfoto aus der OCR: Ueberschrift zerlegt, die
        // festen Auflagen-Texte des Vordrucks bleiben lesbar.
        $text = "Seriennummer des Klebeetiketts:\nnthaltsgestattund\nr g des AsylverfahrenS\nRäumliche Beschränkung: Der Aufenthalt wird beschränkt auf:\nDie Wohnsitznahme ist auf das Stadtgebiet Musterstadt beschränkt.";
        $k = (new UniverselleKlassifikation)->klassifiziere($text);
        $this->assertSame('aufenthaltsgestattung', $k['typ']);

        $mitEtikett = "Aufenthaltsgestattung zur Durchführung des Asylverfahrens\nNAD<<BEISPIEL<<OMAR<<<<<<<<\nRäumliche Beschränkung";
        $k = (new UniverselleKlassifikation)->klassifiziere($mitEtikett);
        $this->assertSame('aufenthaltsgestattung', $k['typ']);
        $this->assertSame(UniverselleKlassifikation::ERKANNT, $k['sicherheit']);
    }

    // --- Seiten mit Rolle ----------------------------------------------------

    public function test_seiten_mehrseitig_mit_folgeseite_und_angeheftetem_dokument(): void
    {
        $text = "Heiratsurkunde\nEhemann Ehefrau\nDatum der Eheschließung 05.06.2019\fweiterer Text ohne Ueberschrift\fFinanzamt Musterstadt\nMitteilung über die steuerliche Identifikationsnummer\nIdentifikationsnummer 86402735191";
        $seiten = (new Seitenanalyse)->analysiere($text);
        $this->assertSame(['heiratsurkunde', 'heiratsurkunde', 'steuerbescheinigung'], array_column($seiten, 'typ'));
        $this->assertSame(['seite', 'folgeseite', 'seite'], array_column($seiten, 'rolle'));
    }

    public function test_ausweis_rueckseite_an_der_mrz(): void
    {
        $vorne = "AUFENTHALTSTITEL\nName Beispiel\nVorname Omar\nGeburtsdatum 01.02.1990\nArt des Titels";
        $hinten = "Aufenthaltstitel\nAnschrift Musterweg 7\nAugenfarbe braun\nARD<<BEISPIEL<<OMAR<<<<<<<";
        $seiten = (new Seitenanalyse)->analysiere($vorne."\f".$hinten);
        $this->assertSame('vorderseite', $seiten[0]['rolle']);
        $this->assertSame('rueckseite', $seiten[1]['rolle']);
    }

    // --- Felder ohne Vorlage ---------------------------------------------------

    public function test_felder_nur_beschriftet_und_mehrere_personen_werden_nicht_vermischt(): void
    {
        $text = "Bescheinigung\nFamilienname: Beispiel\nVorname: Omar\nGeburtsdatum: 01.02.1990\nGeburtsort: Aleppo; SYR\nStaatsangehörigkeit: SYR\nAnschrift: Musterweg 7, 12345 Musterstadt";
        $f = (new UniverselleFelder)->lies($text, true);
        $this->assertSame('Beispiel', $f['person']['last_name']);
        $this->assertSame('Omar', $f['person']['first_name']);
        $this->assertSame('1990-02-01', $f['person']['birth_date']);
        // Code hinter dem Ort ist das Geburtsland, nicht der Ort.
        $this->assertSame('Aleppo', $f['person']['birth_place']);
        $this->assertSame('Syrien', $f['person']['nationality']);
        $this->assertSame('12345', $f['person']['zip']);
        $this->assertSame('pruefen', $f['feldstatus']['person.last_name']['status']);

        // Zwei verschiedene Familiennamen (Kind, Mutter) -> keiner wird geraten.
        $zwei = "Kind\nFamilienname: Beispiel\nMutter\nFamilienname: Muster";
        $this->assertArrayNotHasKey('last_name', (new UniverselleFelder)->lies($zwei, false)['person']);
    }

    public function test_mehrere_ibans_sind_ein_widerspruch(): void
    {
        $f = (new UniverselleFelder)->lies("IBAN DE89370400440532013000\nIBAN DE77100100100123456789", false);
        $this->assertSame([], $f['bank']);
        $this->assertSame('widerspruch', $f['feldstatus']['bank.iban']['status']);
    }

    // --- Umschlag data.erkennung ---------------------------------------------

    public function test_umschlag_an_jedem_ergebnis(): void
    {
        $r = new UniversalDocumentRecognizer;
        $ohne = $r->ohneVorlage("Einladung zum Sommerfest\nIBAN DE89370400440532013000", true, null);
        $this->assertSame('sonstiges', $ohne['type']);
        $this->assertStringContainsString('Unbekannter Dokumenttyp', $ohne['summary']);

        $mit = $r->umschlag($ohne + ['source' => 'ocr'], "Einladung zum Sommerfest\nIBAN DE89370400440532013000", true);
        $e = $mit['data']['erkennung'];
        $this->assertSame('unbekannt', $e['sicherheit']);
        $this->assertSame('universell', $e['quelle']);
        $this->assertContains(UniversalDocumentRecognizer::HINWEIS_UNBEKANNT, $e['hinweise']);
        // Gueltige Pruefziffer ist auch aus einem Foto "sicher".
        $this->assertSame('sicher', $e['felder']['bank.iban']['status']);
        $this->assertSame(40, strlen($e['layout']));
    }

    public function test_layoutkennung_ohne_personendaten(): void
    {
        $a = UniversalDocumentRecognizer::layoutKennung("Heiratsurkunde\nEhemann Omar Beispiel\nEhefrau Lina Muster");
        $b = UniversalDocumentRecognizer::layoutKennung("Heiratsurkunde\nEhemann Karl Anders\nEhefrau Eva Fremd");
        $this->assertSame($a, $b);
    }

    public function test_korrekturen_werden_vorschlag_aber_nie_angewandt(): void
    {
        $wissen = new KorrekturWissen;
        $layout = str_repeat('a', 40);
        foreach ([1, 2] as $n) {
            $doc = $this->doc('sonstiges', []);
            $wissen->erfasse($doc, ErkennungKorrektur::ART_TYP, null, 'sonstiges', 'heiratsurkunde', null);
            ErkennungKorrektur::latest('id')->first()->update(['layout' => $layout]);
        }
        $v = $wissen->vorschlaege($layout, 'sonstiges');
        $this->assertSame('heiratsurkunde', $v[0]['typ']);
        $this->assertSame(2, $v[0]['anzahl']);
        // Alte/neue Werte liegen verschluesselt in der Datenbank.
        $roh = \DB::table('erkennung_korrekturen')->value('neuer_wert');
        $this->assertNotSame('heiratsurkunde', $roh);
    }

    // --- Familie: Beziehungen aus Urkunden ------------------------------------

    public function test_heirats_und_geburtsurkunde_belegen_die_beziehungen(): void
    {
        $docs = [
            $this->doc('arbeitsvertrag', ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'birth_date' => '1990-02-01']),
            $this->doc('heiratsurkunde', ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'birth_date' => '1990-02-01'],
                [['first_name' => 'Lina', 'last_name' => 'Muster', 'birth_date' => '1995-04-03', 'relation' => 'ehepartner']]),
            $this->doc('geburtsurkunde', ['first_name' => 'Sara', 'last_name' => 'Beispiel', 'birth_date' => '2020-05-06'],
                [['first_name' => 'Lina', 'last_name' => 'Muster', 'relation' => 'mutter'], ['first_name' => 'Omar', 'last_name' => 'Beispiel', 'relation' => 'vater']]),
        ];
        $svc = app(FamilyBundleService::class);
        $personen = $svc->detectPersons($docs);
        $this->assertCount(3, $personen);
        $bez = $svc->beziehungen($docs, $personen);
        $this->assertContains('ehe', array_column($bez, 'art'));
        $this->assertContains('eltern', array_column($bez, 'art'));

        $v = $svc->vorschlag($personen, $bez);
        $namen = array_map(fn ($p) => $p['first_name'], $personen);
        $haupt = array_search('Omar', $namen, true);
        $this->assertSame($haupt, $v['haupt_index']);
        // Anderer Familienname - die Ehe ist trotzdem belegt.
        $this->assertSame('Ehepartner', $v['beziehung'][array_search('Lina', $namen, true)]);
        $this->assertSame('Kind', $v['beziehung'][array_search('Sara', $namen, true)]);
        $this->assertArrayHasKey(array_search('Lina', $namen, true), $v['beziehung_beleg']);
    }

    /** @param array<string,mixed> $person @param list<array<string,mixed>> $personen */
    private function doc(string $typ, array $person, array $personen = []): Document
    {
        $d = new Document;
        $d->forceFill(['id' => (string) Str::uuid(), 'ai_type' => $typ, 'ai_extracted' => ['person' => $person, 'personen' => $personen]]);

        return $d;
    }
}
