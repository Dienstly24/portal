<?php

namespace Tests\Feature\Gkv;

use App\Jobs\GkvKassenAbgleichJob;
use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvDokumentFund;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\InternalNotification;
use App\Models\User;
use App\Services\Gkv\GkvDokumentSuche;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvKassenAutomatik;
use App\Services\Gkv\GkvKassenService;
use App\Services\Gkv\GkvStammdatenAbgleich;
use App\Services\Gkv\GkvWebAbruf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Selektive, automatisierte Krankenkassen-Verwaltung (Betreiber-Spezifikation
 * 05.12.2026). Die Website der Kasse ist ein Http::fake - die Tests pruefen
 * vor allem die Grenzen: nur ausgewaehlte Kassen, nur die drei Arten, nur
 * die eigene Domain, nichts doppelt laden, nie Ansprechpartner oder von Hand
 * gepflegte Werte anfassen, nie ohne Freigabe produktiv.
 */
class GkvKassenAutomatisierungTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private User $admin;

    /** @var array<string, \Closure|array{0: int, 1: string, 2?: array<string, string>}> "METHOD url" => Antwort */
    private array $web = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.gkv_web.dns_pruefung' => false]);
        $this->admin = User::factory()->create(['role' => 'admin', 'can_see_all_customers' => true]);
        Http::fake(function (Request $r) {
            $schluessel = $r->method().' '.$r->url();
            $a = $this->web[$schluessel] ?? null;
            if ($a instanceof \Closure) {
                $a = $a($r);
            }

            return $a === null ? Http::response('', 404) : Http::response($a[1], $a[0], $a[2] ?? []);
        });
    }

    private const PDF_MITGLIED = "%PDF-1.4\n% Mitgliedsantrag v1\n%%EOF";

    private const PDF_FAMILIE = "%PDF-1.4\n% Familienversicherung v1\n%%EOF";

    /** Eine kleine offizielle Website: Startseite, Impressum, Formularseite. */
    private function website(array $pdfs = ['mitglied', 'familie', 'ausgeschlossen', 'fremd']): void
    {
        $html = '<html><head><title>Testkasse - Ihre Krankenkasse</title></head><body>'
            .'<a href="/impressum">Impressum</a> <a href="/service/formulare">Formulare &amp; Downloads</a></body></html>';
        $links = [];
        if (in_array('mitglied', $pdfs, true)) {
            $links[] = '<a href="/media/mitgliedsantrag.pdf">Mitgliedsantrag (PDF)</a>';
            $this->web['GET https://www.testkasse.de/media/mitgliedsantrag.pdf'] = [200, self::PDF_MITGLIED, ['ETag' => '"m1"', 'Content-Type' => 'application/pdf']];
            $this->web['HEAD https://www.testkasse.de/media/mitgliedsantrag.pdf'] = [200, '', ['ETag' => '"m1"']];
        }
        if (in_array('familie', $pdfs, true)) {
            $links[] = '<a href="/media/antrag-familienversicherung.pdf">Familienversicherung</a>';
            $this->web['GET https://www.testkasse.de/media/antrag-familienversicherung.pdf'] = [200, self::PDF_FAMILIE, ['ETag' => '"f1"']];
            $this->web['HEAD https://www.testkasse.de/media/antrag-familienversicherung.pdf'] = [200, '', ['ETag' => '"f1"']];
        }
        if (in_array('ausgeschlossen', $pdfs, true)) {
            $links[] = '<a href="/media/befreiungsantrag.pdf">Befreiungsantrag</a>';
            $links[] = '<a href="/media/sepa-mandat-mitgliedschaft.pdf">SEPA-Mandat Mitgliedschaft</a>';
            $links[] = '<a href="/media/kuendigung.pdf">Kündigung der Mitgliedschaft</a>';
            $this->web['GET https://www.testkasse.de/media/befreiungsantrag.pdf'] = [200, "%PDF-1.4\n% befreiung", []];
        }
        if (in_array('fremd', $pdfs, true)) {
            $links[] = '<a href="https://www.andere-kasse.de/mitgliedsantrag.pdf">Mitgliedsantrag andere Kasse</a>';
            $links[] = '<a href="https://www.testkasse.de.evil.example/mitgliedsantrag.pdf">Mitgliedsantrag Spiegel</a>';
        }
        $this->web['GET https://www.testkasse.de/'] = [200, $html, ['Content-Type' => 'text/html; charset=utf-8']];
        $this->web['GET https://www.testkasse.de/service/formulare'] = [200, '<html><body>'.implode(' ', $links).'</body></html>', ['Content-Type' => 'text/html']];
        $this->web['GET https://www.testkasse.de/impressum'] = [200, '<html><body><h1>Impressum</h1><p>Testkasse<br>Hauptstraße 12<br>20095 Hamburg</p>'
            .'<p>Telefon: 040 123456-0<br>Telefax: 040 123456-99<br>E-Mail: service@testkasse.de</p>'
            .'<p>Institutionskennzeichen (IK): 101234567</p><p>Steuernummer 123456789</p></body></html>', ['Content-Type' => 'text/html']];
    }

    private function testkasse(array $attr = []): GkvKrankenkasse
    {
        $k = $this->kasse(array_merge(['name' => 'Testkasse', 'website' => 'https://www.testkasse.de', 'aktiv' => false], $attr));

        return $k;
    }

    private function auswaehlen(GkvKrankenkasse $k): GkvKrankenkasse
    {
        $k->forceFill(['auto_abgleich' => true])->save();

        return $k->fresh();
    }

    private function getAufrufe(string $url): int
    {
        return count(Http::recorded(fn (Request $r) => $r->method() === 'GET' && $r->url() === $url));
    }

    // ------------------------------------------------------------ Kassenliste

    public function test_kassenliste_legt_die_sechs_kassen_inaktiv_an_und_ordnet_vorhandene_zu(): void
    {
        // Bestand aus der Phase-1-Migration (vier Kassen, Namen ohne Umlaut)
        $kkh = GkvKrankenkasse::where('name', 'Kaufmaennische Krankenkasse - KKH')->firstOrFail();
        $dak = GkvKrankenkasse::where('name', 'DAK-Gesundheit')->firstOrFail();
        $vorher = GkvKrankenkasse::count();

        $erg = app(GkvStammdatenAbgleich::class)->importieren();

        $this->assertEqualsCanonicalizing(['kkh', 'dak', 'novitas', 'viactiv'], $erg['zugeordnet']);
        $this->assertEqualsCanonicalizing(['big', 'mobil'], $erg['angelegt']);
        $this->assertSame($vorher + 2, GkvKrankenkasse::count());
        $this->assertSame('kkh', $kkh->fresh()->katalog_schluessel);
        $this->assertSame('dak', $dak->fresh()->katalog_schluessel);
        foreach (['kkh', 'dak', 'novitas', 'viactiv', 'big', 'mobil'] as $s) {
            $k = GkvKrankenkasse::where('katalog_schluessel', $s)->firstOrFail();
            $this->assertFalse((bool) $k->aktiv, $s.' entsteht inaktiv');
            $this->assertFalse((bool) $k->auto_abgleich, $s.' entsteht ohne automatische Beschaffung');
        }
        $this->assertSame(6, GkvKrankenkasse::whereNotNull('katalog_schluessel')->count());
        $this->assertSame('BIG direkt gesund', GkvKrankenkasse::where('katalog_schluessel', 'big')->value('name'));
        $this->assertSame('Mobil Krankenkasse', GkvKrankenkasse::where('katalog_schluessel', 'mobil')->value('name'));

        // IK von der Versichertenkarte ist NUR ein Vorschlag - nie eingetragen, nie "geprueft".
        $dak = $dak->fresh();
        $this->assertNull($dak->ik_nummer);
        $this->assertSame('vorschlag', GkvStammdatenAbgleich::pruefstand($dak, 'ik_nummer')['zustand']);
        $this->assertSame('105830016', GkvStammdatenAbgleich::pruefstand($dak, 'ik_nummer')['vorschlag']);
        // Fuer KKH gibt es keine belegte IK - es wird keine erfunden.
        $this->assertNull(GkvStammdatenAbgleich::pruefstand($kkh->fresh(), 'ik_nummer')['vorschlag']);

        // Idempotent: zweiter Lauf legt nichts doppelt an
        app(GkvStammdatenAbgleich::class)->importieren();
        $this->assertSame(6, GkvKrankenkasse::whereNotNull('katalog_schluessel')->count());
        Http::assertNothingSent();
    }

    public function test_mehrdeutiger_name_wird_nie_geraten(): void
    {
        $dak = GkvKrankenkasse::where('name', 'DAK-Gesundheit')->firstOrFail();
        $this->kasse(['name' => 'DAK Gesundheit', 'aktiv' => false]); // gleiche Vergleichsform

        $erg = app(GkvStammdatenAbgleich::class)->importieren();

        $this->assertNotContains('dak', $erg['zugeordnet']);
        $this->assertNotContains('dak', $erg['angelegt']);
        $this->assertNull($dak->fresh()->katalog_schluessel);
    }

    // ------------------------------------------------------------ nur ausgewaehlte Kassen

    public function test_nicht_ausgewaehlte_kassen_erzeugen_keinen_abruf(): void
    {
        $this->website();
        $k = $this->testkasse();
        app(GkvStammdatenAbgleich::class)->importieren();

        $this->artisan('gkv:kassen-abgleich')->assertSuccessful();
        $this->assertNull(app(GkvKassenAutomatik::class)->lauf($k));
        Http::assertNothingSent();
        $this->assertSame(0, GkvDokumentFund::count());
    }

    public function test_auswaehlen_stoesst_die_erste_pruefung_an_abwaehlen_loescht_nichts(): void
    {
        Bus::fake();
        $k = $this->testkasse();
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.automatik', $k->id), ['an' => 1])->assertRedirect();
        $this->assertTrue((bool) $k->fresh()->auto_abgleich);
        Bus::assertDispatched(GkvKassenAbgleichJob::class, fn ($j) => $j->kasseId === $k->id);

        $fund = GkvDokumentFund::create(['krankenkasse_id' => $k->id, 'quelle_url' => 'https://www.testkasse.de/a.pdf', 'quelle_hash' => hash('sha256', 'x'),
            'sha256' => str_repeat('a', 64), 'datei_pfad' => 'gkv/funde/x.pdf', 'status' => 'neu']);
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.automatik', $k->id), ['an' => 0])->assertRedirect();
        $this->assertFalse((bool) $k->fresh()->auto_abgleich);
        $this->assertNotNull($fund->fresh(), 'Abwaehlen loescht keine Funde');
        $this->assertTrue(GkvAenderung::where('krankenkasse_id', $k->id)->where('bereich', 'automatik')->where('aktion', 'ausgeschaltet')->exists());
    }

    public function test_nur_berechtigte_duerfen_auswaehlen(): void
    {
        $k = $this->testkasse();
        $ma = $this->staff();
        $this->actingAs($ma)->post(route('admin.gkv.kasse.automatik', $k->id), ['an' => 1])->assertForbidden();
        $this->assertFalse((bool) $k->fresh()->auto_abgleich);
    }

    public function test_quartalsintervall_und_faelligkeit(): void
    {
        $this->website();
        $k = $this->auswaehlen($this->testkasse());
        $this->assertTrue(GkvKassenAutomatik::faellig($k));

        $this->artisan('gkv:kassen-abgleich')->assertSuccessful();
        $k->refresh();
        $this->assertFalse(GkvKassenAutomatik::faellig($k));
        $this->assertTrue(GkvKassenAutomatik::naechstePruefung($k)->isSameDay(now()->addMonthsNoOverflow(3)));

        // Taeglicher Lauf vor Ablauf: KEIN Netzabruf
        $vorher = count(Http::recorded());
        $this->travel(2)->months();
        $this->artisan('gkv:kassen-abgleich')->assertSuccessful();
        $this->assertSame($vorher, count(Http::recorded()));

        $this->travel(1)->months();
        $this->travel(1)->days();
        $this->assertTrue(GkvKassenAutomatik::faellig($k->fresh()));

        config(['services.gkv_web.pruef_intervall_monate' => 6]);
        $this->assertFalse(GkvKassenAutomatik::faellig($k->fresh()), 'Intervall ist zentral einstellbar');
    }

    // ------------------------------------------------------------ Stammdaten

    public function test_stammdaten_werden_aus_impressum_uebernommen_mit_quelle_und_datum(): void
    {
        $this->website();
        $k = $this->auswaehlen($this->testkasse());

        $erg = app(GkvStammdatenAbgleich::class)->abgleichen($k);

        $this->assertTrue($erg['ok']);
        $k->refresh();
        $this->assertSame('101234567', $k->ik_nummer);
        $this->assertSame('Hauptstraße 12, 20095 Hamburg', $k->anschrift);
        $this->assertSame('040 123456-0', $k->telefon);
        $this->assertSame('040 123456-99', $k->fax);
        $this->assertSame('service@testkasse.de', $k->email_allgemein);
        $p = GkvStammdatenAbgleich::pruefstand($k, 'ik_nummer');
        $this->assertSame('geprueft', $p['zustand']);
        $this->assertSame('https://www.testkasse.de/impressum', $p['quelle']);
        $this->assertNotNull($p['stand']);
    }

    public function test_von_hand_gepflegte_werte_werden_nie_ueberschrieben(): void
    {
        $this->website();
        $k = $this->auswaehlen($this->testkasse(['telefon' => '0800 999', 'anschrift' => 'Postfach 1, 20000 Hamburg']));

        app(GkvStammdatenAbgleich::class)->abgleichen($k);
        $k->refresh();
        $this->assertSame('0800 999', $k->telefon);
        $this->assertSame('Postfach 1, 20000 Hamburg', $k->anschrift);
        $p = GkvStammdatenAbgleich::pruefstand($k, 'telefon');
        $this->assertSame('abweichend', $p['zustand']);
        $this->assertSame('040 123456-0', $p['vorschlag']);

        // Ein automatisch geschriebener Wert, den ein Mensch spaeter aendert, bleibt ebenfalls.
        app(GkvKassenService::class)->stammdatenSpeichern($k, $this->admin, ['name' => $k->name, 'fax' => '040 777']);
        app(GkvStammdatenAbgleich::class)->abgleichen($k->fresh());
        $this->assertSame('040 777', $k->fresh()->fax);

        // Bewusste Uebernahme per Klick
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.vorschlag', [$k->id, 'telefon']))->assertRedirect();
        $this->assertSame('040 123456-0', $k->fresh()->telefon);
    }

    public function test_freistehende_neunstellige_zahl_ist_keine_ik_und_zwei_iks_sind_nicht_eindeutig(): void
    {
        $this->assertArrayNotHasKey('ik_nummer', GkvStammdatenAbgleich::impressumLesen("Steuernummer 123456789\nRegister 987654321"));
        $this->assertArrayNotHasKey('ik_nummer', GkvStammdatenAbgleich::impressumLesen("IK: 101111111\nIK-Nummer: 102222222"));
        $this->assertSame('101111111', GkvStammdatenAbgleich::impressumLesen("IK-Nummer: 101111111\nIK 101111111")['ik_nummer']);
    }

    public function test_seite_ohne_kassennamen_wird_nicht_als_quelle_verwendet(): void
    {
        $this->web['GET https://www.testkasse.de/'] = [200, '<html><title>Domain zu verkaufen</title><a href="/impressum">Impressum</a></html>', ['Content-Type' => 'text/html']];
        $this->web['GET https://www.testkasse.de/impressum'] = [200, 'IK: 109999999', ['Content-Type' => 'text/html']];
        $k = $this->auswaehlen($this->testkasse());

        $this->assertFalse(app(GkvStammdatenAbgleich::class)->abgleichen($k)['ok']);
        $this->assertNull($k->fresh()->ik_nummer);
    }

    public function test_ansprechpartner_und_vermittler_id_bleiben_bei_der_automatik_unberuehrt(): void
    {
        $this->website();
        $k = $this->auswaehlen($this->testkasse());
        $kontakt = GkvKassenKontakt::create(['krankenkasse_id' => $k->id, 'vorname' => 'Eva', 'nachname' => 'Muster', 'name' => 'Eva Muster',
            'email' => 'eva@example.org', 'telefon' => '0123', 'rolle' => 'antragseingang', 'aktiv' => true]);
        $vorher = $kontakt->fresh()->toArray();

        app(GkvKassenAutomatik::class)->lauf($k);

        $this->assertSame($vorher, $kontakt->fresh()->toArray());
        $this->assertSame(1, GkvKassenKontakt::where('krankenkasse_id', $k->id)->count(), 'keine Kontakte automatisch angelegt');
        $this->assertSame('D24-TEST', $k->fresh()->vermittlerId());
    }

    // ------------------------------------------------------------ Dokumentsuche

    public function test_nur_die_drei_arten_von_der_eigenen_domain_werden_geladen(): void
    {
        $this->website();
        $k = $this->auswaehlen($this->testkasse());

        $erg = app(GkvDokumentSuche::class)->suchen($k);

        $this->assertTrue($erg['ok']);
        $this->assertSame(2, $erg['neu']);
        $this->assertEqualsCanonicalizing(['mitgliedsantrag', 'familienantrag'], GkvDokumentFund::pluck('vorschlag_art')->all());
        $this->assertSame(['neu'], GkvDokumentFund::distinct()->pluck('status')->all());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'befreiung') || str_contains($r->url(), 'sepa') || str_contains($r->url(), 'kuendigung'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'andere-kasse') || str_contains($r->url(), 'evil.example'));
        $fund = GkvDokumentFund::where('vorschlag_art', 'mitgliedsantrag')->firstOrFail();
        $this->assertSame('https://www.testkasse.de/media/mitgliedsantrag.pdf', $fund->quelle_url);
        $this->assertSame('https://www.testkasse.de/service/formulare', $fund->gefunden_auf);
        $this->assertSame('mitgliedsantrag.pdf', $fund->dateiname);
        $this->assertSame(hash('sha256', self::PDF_MITGLIED), $fund->sha256);
        $this->assertSame('"m1"', $fund->etag);
        $this->assertNull($fund->art, 'die Art setzt erst ein Mensch');
        Storage::disk('local')->assertExists($fund->datei_pfad);
    }

    public function test_unveraenderte_dokumente_werden_nicht_erneut_geladen(): void
    {
        $this->website(['mitglied']);
        $k = $this->auswaehlen($this->testkasse());
        app(GkvDokumentSuche::class)->suchen($k);
        $this->assertSame(1, $this->getAufrufe('https://www.testkasse.de/media/mitgliedsantrag.pdf'));

        $erg = app(GkvDokumentSuche::class)->suchen($k);

        $this->assertSame(1, $this->getAufrufe('https://www.testkasse.de/media/mitgliedsantrag.pdf'), 'HEAD mit gleichem ETag - kein Download');
        $this->assertSame(1, $erg['unveraendert']);
        $this->assertSame(1, GkvDokumentFund::count());
    }

    public function test_geaenderte_datei_wird_neue_fassung_mit_vorgaenger_alte_bleibt(): void
    {
        $this->website(['mitglied']);
        $k = $this->auswaehlen($this->testkasse());
        app(GkvDokumentSuche::class)->suchen($k);
        $alt = GkvDokumentFund::firstOrFail();

        $neuPdf = "%PDF-1.4\n% Mitgliedsantrag v2\n%%EOF";
        $this->web['HEAD https://www.testkasse.de/media/mitgliedsantrag.pdf'] = [200, '', ['ETag' => '"m2"']];
        $this->web['GET https://www.testkasse.de/media/mitgliedsantrag.pdf'] = function (Request $r) use ($neuPdf) {
            $this->assertSame('"m1"', $r->header('If-None-Match')[0] ?? null, 'bedingter Abruf');

            return [200, $neuPdf, ['ETag' => '"m2"']];
        };
        $erg = app(GkvDokumentSuche::class)->suchen($k);

        $this->assertSame(1, $erg['geaendert']);
        $neu = GkvDokumentFund::latest('id')->firstOrFail();
        $this->assertSame('geaendert', $neu->status);
        $this->assertSame($alt->id, $neu->vorgaenger_id);
        $this->assertNotNull($alt->fresh());
        Storage::disk('local')->assertExists($alt->datei_pfad);
    }

    public function test_bereits_hinterlegte_fassung_wird_wiederverwendet(): void
    {
        $k = $this->auswaehlen($this->testkasse());
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($k, 'mitgliedsantrag', 'Antrag', $this->admin);
        $v = $svc->neueVersion($f, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $this->admin);
        $svc->testErfassen($v, $this->admin, 'ok', 'geprueft');
        $svc->aktivieren($v, $this->admin);
        $this->website([]);
        $this->web['GET https://www.testkasse.de/service/formulare'] = [200, '<a href="/m/mitgliedsantrag.pdf">Mitgliedsantrag</a>', ['Content-Type' => 'text/html']];
        $this->web['GET https://www.testkasse.de/m/mitgliedsantrag.pdf'] = [200, GkvPdfFixture::acroform(), []];

        $erg = app(GkvDokumentSuche::class)->suchen($k);

        $this->assertSame(0, $erg['neu']);
        $this->assertSame(0, GkvDokumentFund::count(), 'gleiche Pruefsumme wie die freigegebene Fassung - kein Fund');
        $this->assertSame('hinterlegt', GkvKassenAutomatik::dokumentStatus($k)['mitgliedsantrag']['status']);
    }

    public function test_robots_txt_wird_beachtet(): void
    {
        $this->website(['mitglied']);
        $this->web['GET https://www.testkasse.de/robots.txt'] = [200, "User-agent: *\nDisallow: /media/\n", []];
        $k = $this->auswaehlen($this->testkasse());

        app(GkvDokumentSuche::class)->suchen($k);

        $this->assertSame(0, $this->getAufrufe('https://www.testkasse.de/media/mitgliedsantrag.pdf'));
        $this->assertSame(0, GkvDokumentFund::count());
    }

    public function test_dokumentstatus_fehlt_wird_geprueft_nicht_verfuegbar_zur_freigabe(): void
    {
        $this->website(['mitglied']);
        $k = $this->auswaehlen($this->testkasse());
        $s = GkvKassenAutomatik::dokumentStatus($k);
        $this->assertSame(['mitgliedsantrag', 'familienantrag', 'bonusantrag'], array_keys($s), 'nur die drei Arten');
        $this->assertSame('fehlt', $s['bonusantrag']['status'], 'vor der Suche heisst es "fehlt", nicht "nicht verfuegbar"');

        app(GkvKassenAutomatik::class)->lauf($k);
        $s = GkvKassenAutomatik::dokumentStatus($k->fresh());
        $this->assertSame('wird_geprueft', $s['mitgliedsantrag']['status']);
        $this->assertSame('nicht_verfuegbar', $s['bonusantrag']['status']);
        $this->assertSame('nicht_verfuegbar', $s['familienantrag']['status']);

        // Befreiungsantrag existiert als Bestand - er erscheint NICHT im Status.
        GkvFormular::create(['krankenkasse_id' => $k->id, 'form_type' => 'befreiungsantrag', 'bezeichnung' => 'Befreiung']);
        $this->assertArrayNotHasKey('befreiungsantrag', GkvKassenAutomatik::dokumentStatus($k->fresh()));
        $html = $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$k->id, 'formulare']))->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="befreiungsantrag"', $html);
    }

    public function test_netzfehler_ergibt_nie_nicht_verfuegbar(): void
    {
        $k = $this->auswaehlen($this->testkasse()); // keine Website im Fake -> 404
        app(GkvKassenAutomatik::class)->lauf($k);
        $this->assertSame('fehlt', GkvKassenAutomatik::dokumentStatus($k->fresh())['mitgliedsantrag']['status']);
    }

    public function test_erschoepftes_zeitbudget_bricht_ab_und_ergibt_nie_nicht_verfuegbar(): void
    {
        // Der Job darf nie laenger laufen als das retry_after seiner
        // Warteschlange; die Suche haelt deshalb ein Zeitbudget ein. Ist es
        // erschoepft, gilt die Suche als unvollstaendig.
        config(['services.gkv_web.lauf_budget_sekunden' => 0]);
        $k = $this->auswaehlen($this->testkasse());
        $this->website([]);
        $erg = app(GkvDokumentSuche::class)->suchen($k);
        $this->assertFalse($erg['ok']);
        $this->assertStringContainsString('Zeitbudget', $erg['meldung']);
        app(GkvKassenAutomatik::class)->lauf($k);
        $this->assertSame('fehlt', GkvKassenAutomatik::dokumentStatus($k->fresh())['mitgliedsantrag']['status']);
    }

    // ------------------------------------------------------------ Pruefung und Freigabe

    public function test_fund_wird_erst_nach_bestaetigung_fassung_und_erst_nach_freigabe_produktiv(): void
    {
        $k = $this->auswaehlen($this->testkasse());
        $this->website([]);
        $this->web['GET https://www.testkasse.de/service/formulare'] = [200, '<a href="/m/mitgliedsantrag.pdf">Mitgliedsantrag</a>', ['Content-Type' => 'text/html']];
        $this->web['GET https://www.testkasse.de/m/mitgliedsantrag.pdf'] = [200, GkvPdfFixture::acroform(), []];
        app(GkvDokumentSuche::class)->suchen($k);
        $fund = GkvDokumentFund::firstOrFail();
        $daten = ['fund_id' => $fund->id, 'form_type' => 'mitgliedsantrag', 'bezeichnung' => 'Mitgliedsantrag', 'pdf_typ' => 'acroform',
            'field_mapping' => json_encode(GkvPdfFixture::mapping())];

        // Ohne Bestaetigung: nichts
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $k->id), $daten)->assertSessionHasErrors('fund_bestaetigt');
        // Ohne Formularrecht: 403
        $this->actingAs($this->staff())->post(route('admin.gkv.kasse.formular', $k->id), $daten + ['fund_bestaetigt' => 1])->assertForbidden();
        // Andere Art als die drei: abgelehnt
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $k->id), ['form_type' => 'befreiungsantrag', 'fund_bestaetigt' => 1] + $daten)
            ->assertSessionHas('error');
        $this->assertSame(0, GkvFormularVersion::count());

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $k->id), $daten + ['fund_bestaetigt' => 1])->assertSessionHas('success');

        $fund->refresh();
        $this->assertSame('uebernommen', $fund->status);
        $this->assertSame('mitgliedsantrag', $fund->art);
        $v = GkvFormularVersion::findOrFail($fund->formular_version_id);
        $this->assertNull($v->freigegeben_at, 'keine automatische Freigabe');
        $this->assertNull(GkvFormular::where('krankenkasse_id', $k->id)->value('aktive_version_id'));
        $this->assertSame('zur_freigabe', GkvKassenAutomatik::dokumentStatus($k)['mitgliedsantrag']['status']);
        $this->assertSame(hash('sha256', GkvPdfFixture::acroform()), $v->pdf_hash);
    }

    public function test_aktualisierung_laesst_die_freigegebene_fassung_in_gebrauch(): void
    {
        $k = $this->auswaehlen($this->testkasse());
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($k, 'mitgliedsantrag', 'Antrag', $this->admin);
        $v = $svc->neueVersion($f, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $this->admin);
        $svc->testErfassen($v, $this->admin, 'ok', 'geprueft');
        $svc->aktivieren($v, $this->admin);
        $this->website(['mitglied']);

        app(GkvDokumentSuche::class)->suchen($k);

        $this->assertSame('aktualisierung', GkvKassenAutomatik::dokumentStatus($k)['mitgliedsantrag']['status']);
        $this->assertSame($v->id, (int) $f->fresh()->aktive_version_id);
    }

    public function test_verwerfen_braucht_grund_und_recht(): void
    {
        $this->website(['mitglied']);
        $k = $this->auswaehlen($this->testkasse());
        app(GkvDokumentSuche::class)->suchen($k);
        $fund = GkvDokumentFund::firstOrFail();

        $this->actingAs($this->staff())->post(route('admin.gkv.kasse.fund.verwerfen', [$k->id, $fund->id]), ['grund' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.fund.verwerfen', [$k->id, $fund->id]), [])->assertSessionHasErrors('grund');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.fund.verwerfen', [$k->id, $fund->id]), ['grund' => 'Falsche Art'])->assertSessionHas('success');
        $this->assertSame('verworfen', $fund->fresh()->status);

        // Fremde Kasse ueber die URL: 404
        $andere = $this->testkasse(['name' => 'Andere', 'website' => null]);
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.fund.datei', [$andere->id, $fund->id]))->assertNotFound();
    }

    public function test_administrator_wird_ueber_neue_dokumente_benachrichtigt(): void
    {
        $this->website(['mitglied']);
        $k = $this->auswaehlen($this->testkasse());
        $ma = $this->staff();

        app(GkvKassenAutomatik::class)->lauf($k);

        $this->assertTrue(InternalNotification::where('user_id', $this->admin->id)->where('title', 'like', '%Testkasse%')->exists());
        $this->assertFalse(InternalNotification::where('user_id', $ma->id)->exists(), 'nur wer Formulare/Kassen pflegt');

        // Zweiter Lauf ohne Aenderung: keine neue Glocke
        $anzahl = InternalNotification::count();
        $this->travel(1)->hours();
        app(GkvKassenAutomatik::class)->lauf($k->fresh());
        $this->assertSame($anzahl, InternalNotification::count());
    }

    // ------------------------------------------------------------ Ansprechpartner

    public function test_ansprechpartner_mit_allen_feldern_mehrere_je_kasse_und_loeschen(): void
    {
        $k = $this->testkasse();
        $felder = ['rolle' => 'allgemein', 'vorname' => 'Eva', 'nachname' => 'Muster', 'funktion' => 'Vertriebsleitung', 'abteilung' => 'Vertrieb',
            'telefon' => '040 1', 'mobil' => '0170 1', 'email' => 'eva@example.org', 'fax' => '040 2', 'notiz' => 'intern'];
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $k->id), $felder)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $k->id), ['rolle' => 'antragseingang', 'nachname' => 'Zweiter', 'mobil' => '0171 2'])->assertSessionHasNoErrors();

        $this->assertSame(2, GkvKassenKontakt::where('krankenkasse_id', $k->id)->count());
        $eva = GkvKassenKontakt::where('nachname', 'Muster')->firstOrFail();
        $this->assertSame('Eva Muster', $eva->name);
        $this->assertSame('0170 1', $eva->mobil);
        $this->assertSame('040 2', $eva->fax);

        // Ohne jeden Kontaktweg: abgelehnt
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $k->id), ['rolle' => 'allgemein', 'vorname' => 'Leer'])->assertSessionHasErrors('email');

        app(GkvKassenService::class)->versandSpeichern($k, $this->admin, ['versandweg' => 'email'], ['antrag' => $eva->id]);
        $this->actingAs($this->staff())->delete(route('admin.gkv.kasse.kontakt.loeschen', [$k->id, $eva->id]))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.gkv.kasse.kontakt.loeschen', [$k->id, $eva->id]))->assertRedirect();

        $this->assertNull($eva->fresh());
        $this->assertArrayNotHasKey('routing', $k->fresh()->config ?? [], 'Verweis im Versand-Routing entfernt');
        $log = GkvAenderung::where('bereich', 'kontakt')->where('aktion', 'geloescht')->firstOrFail();
        $this->assertSame('Eva Muster', $log->alt['name']);
    }

    // ------------------------------------------------------------ Abruf-Schutz

    public function test_abruf_nur_https_eigene_domain_kein_ip_literal(): void
    {
        $web = new GkvWebAbruf('testkasse.de');
        $this->assertTrue($web->erlaubt('https://www.testkasse.de/x.pdf'));
        $this->assertTrue($web->erlaubt('https://testkasse.de/x.pdf'));
        $this->assertFalse($web->erlaubt('http://www.testkasse.de/x.pdf'));
        $this->assertFalse($web->erlaubt('https://www.testkasse.de.evil.example/x.pdf'));
        $this->assertFalse($web->erlaubt('https://eviltestkasse.de/x.pdf'));
        $this->assertFalse($web->erlaubt('https://user:pw@www.testkasse.de/'));
        $this->assertFalse($web->erlaubt('https://www.testkasse.de:8443/'));
        $this->assertFalse($web->erlaubt('https://127.0.0.1/'));
    }

    public function test_weiterleitung_auf_fremde_domain_wird_nicht_verfolgt(): void
    {
        $this->web['GET https://www.testkasse.de/'] = [302, '', ['Location' => 'https://intern.example/']];
        $k = $this->auswaehlen($this->testkasse());

        $this->assertFalse(app(GkvStammdatenAbgleich::class)->abgleichen($k)['ok']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'intern.example'));
    }

    public function test_dns_pruefung_sperrt_interne_adressen(): void
    {
        config(['services.gkv_web.dns_pruefung' => true]);
        $web = new GkvWebAbruf('localhost');
        $this->assertNull($web->hole('https://localhost/'));
        Http::assertNothingSent();
    }
}
