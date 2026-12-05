<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\SicherheitsAlarm;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvBerechtigung;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvKassenBereitschaft;
use App\Services\Gkv\GkvKassenService;
use App\Services\Gkv\GkvVersandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/**
 * GKV-Zentrale Phase 1 (Betreiber-Auftrag 05.12.2026): Krankenkassen-
 * Verwaltung, Kontakte + Empfaenger je Nachrichtenart, Formulare,
 * globale Rechte, Aenderungsverlauf, Uebersicht.
 */
class GkvZentraleTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function png(int $b = 40, int $h = 40): UploadedFile
    {
        $bild = imagecreatetruecolor($b, $h);
        ob_start();
        imagepng($bild);
        $inhalt = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent('logo.png', $inhalt);
    }

    private function formularFreigeben(GkvKrankenkasse $kasse, string $art = 'mitgliedsantrag'): GkvFormularVersion
    {
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($kasse, $art, 'Antrag', $this->admin);
        $v = $svc->neueVersion($f, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $this->admin);
        $svc->testErfassen($v, $this->admin, 'ok', 'geprueft');
        $svc->aktivieren($v, $this->admin);

        return $v;
    }

    // ---------------------------------------------------------- Kassen

    public function test_neue_kasse_ist_inaktiv_und_erst_nach_vollstaendiger_einrichtung_aktivierbar(): void
    {
        $this->actingAs($this->admin)->post(route('admin.gkv.kassen.store'), [
            'name' => 'Muster BKK', 'kurzname' => 'MBKK', 'ik_nummer' => '123456789', 'aktiv' => 1,
        ])->assertRedirect();
        $kasse = GkvKrankenkasse::where('name', 'Muster BKK')->sole();
        $this->assertFalse((bool) $kasse->aktiv, 'aktiv im Formular wird ignoriert');

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.aktivieren', $kasse->id))->assertSessionHas('error');
        $this->assertCount(3, GkvKassenBereitschaft::maengel($kasse));

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.vermittler', $kasse->id), ['vermittler_id' => 'D24-4711'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'antragseingang', 'email' => 'antrag@kasse.example'])->assertSessionHas('success');
        $this->formularFreigeben($kasse);
        $this->assertSame([], GkvKassenBereitschaft::maengel($kasse->fresh()));

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.aktivieren', $kasse->id))->assertSessionHas('success');
        $this->assertTrue((bool) $kasse->fresh()->aktiv);

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.deaktivieren', $kasse->id), [])->assertSessionHasErrors('grund');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.deaktivieren', $kasse->id), ['grund' => 'Vertrag ruht'])->assertSessionHas('success');
        $this->assertFalse((bool) $kasse->fresh()->aktiv);

        $aktionen = GkvAenderung::where('krankenkasse_id', $kasse->id)->orderBy('id')->pluck('aktion')->all();
        foreach (['angelegt', 'hinterlegt', 'fassung_hochgeladen', 'test_ok', 'freigegeben', 'aktiviert', 'deaktiviert'] as $a) {
            $this->assertContains($a, $aktionen);
        }
        $this->assertSame('Vertrag ruht', GkvAenderung::where('aktion', 'deaktiviert')->value('grund'));
    }

    public function test_stammdaten_aenderung_protokolliert_alt_und_neu(): void
    {
        $kasse = $this->kasse(['name' => 'Alt-Kasse']);
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.stammdaten', $kasse->id), [
            'name' => 'Neu-Kasse', 'telefon' => '0800 123', 'website' => 'https://kasse.example',
        ])->assertSessionHas('success');

        $e = GkvAenderung::where('bereich', 'stammdaten')->sole();
        $this->assertSame('Alt-Kasse', $e->alt['name']);
        $this->assertSame('Neu-Kasse', $e->neu['name']);
        $this->assertSame('0800 123', $e->neu['telefon']);
        $this->assertArrayNotHasKey('kurzname', $e->neu, 'nur geaenderte Felder');

        // http statt https wird abgelehnt
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.stammdaten', $kasse->id), ['name' => 'X', 'website' => 'http://kasse.example'])
            ->assertSessionHasErrors('website');
    }

    public function test_logo_wird_neu_kodiert_privat_gespeichert_und_svg_abgelehnt(): void
    {
        $kasse = $this->kasse();
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.stammdaten', $kasse->id), ['name' => $kasse->name, 'logo' => $this->png()])
            ->assertSessionHas('success');
        $pfad = $kasse->fresh()->logo_pfad;
        $this->assertNotNull($pfad);
        Storage::disk('local')->assertExists($pfad);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'nie im oeffentlichen Speicher');
        $this->assertStringStartsWith("\x89PNG", (string) Storage::disk('local')->get($pfad));

        $this->actingAs($this->staff())->get(route('admin.gkv.kasse.logo.bild', $kasse->id))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.stammdaten', $kasse->id), ['name' => $kasse->name, 'logo' => $svg])
            ->assertSessionHasErrors('logo');

        try {
            app(GkvKassenService::class)->logoSetzen($kasse->fresh(), $this->admin, $this->png(3000, 10));
            $this->fail('Riesenbild angenommen');
        } catch (GkvFehler) {
        }
        $this->assertSame($pfad, $kasse->fresh()->logo_pfad);
    }

    public function test_mitarbeiter_ohne_recht_kann_nichts_an_der_kasse_aendern(): void
    {
        $kasse = $this->kasse(['name' => 'Bleibt']);
        $ma = $this->staff();
        $v = $this->formularFreigeben($kasse);

        $anfragen = [
            ['post', route('admin.gkv.kassen.store'), ['name' => 'Neu']],
            ['put', route('admin.gkv.kasse.stammdaten', $kasse->id), ['name' => 'Geaendert']],
            ['post', route('admin.gkv.kasse.deaktivieren', $kasse->id), ['grund' => 'x']],
            ['post', route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'allgemein', 'email' => 'x@y.example']],
            ['put', route('admin.gkv.kasse.versand', $kasse->id), ['versandweg' => 'post']],
            ['post', route('admin.gkv.kasse.rechte', $kasse->id), ['rechte' => [$ma->id => ['senden' => 1]]]],
            ['post', route('admin.gkv.kasse.formular', $kasse->id), ['form_type' => 'mitgliedsantrag']],
            ['post', route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v->id]), []],
            ['post', route('admin.gkv.kasse.formular.mapping', [$kasse->id, $v->id]), ['field_mapping' => '{}']],
        ];
        foreach ($anfragen as [$methode, $url, $daten]) {
            $r = $this->actingAs($ma)->{$methode}($url, $daten);
            $this->assertContains($r->status(), [302, 403], $url);
            $r->assertSessionMissing('success');
        }
        $this->assertSame('Bleibt', $kasse->fresh()->name);
        $this->assertTrue((bool) $kasse->fresh()->aktiv);
        $this->assertSame(0, GkvKassenKontakt::count());
        $this->assertSame(1, GkvFormularVersion::count());

        // Lesen darf er: Kasse, Formular-Vorschau
        $this->actingAs($ma)->get(route('admin.gkv.kasse.show', [$kasse->id, 'formulare']))->assertOk();
        $this->actingAs($ma)->get(route('admin.gkv.kasse.formular.vorschau', [$kasse->id, $v->id]))->assertOk();
    }

    // ---------------------------------------------------------- Kontakte

    public function test_empfaenger_je_nachrichtenart(): void
    {
        $kasse = $this->kasse();
        $svc = app(GkvKassenService::class);
        $allgemein = $svc->kontaktSpeichern($kasse, $this->admin, ['rolle' => 'allgemein', 'email' => 'info@kasse.example']);

        // kein Antragseingang: Antraege fallen NICHT auf den allgemeinen Kontakt
        $this->assertNull($kasse->kontaktFuer('antrag'));
        $this->assertSame($allgemein->id, $kasse->kontaktFuer('rueckfrage')?->id);

        $eingang = $svc->kontaktSpeichern($kasse, $this->admin, ['rolle' => 'antragseingang', 'email' => 'antrag@kasse.example']);
        $spezial = $svc->kontaktSpeichern($kasse, $this->admin, ['rolle' => 'mitgliedschaft', 'email' => 'mitglied@kasse.example']);
        $this->assertSame($eingang->id, $kasse->fresh()->kontaktFuer('antrag')?->id);

        // Admin waehlt fuer Antraege ausdruecklich einen anderen Kontakt
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.versand', $kasse->id), [
            'versandweg' => 'email', 'routing' => ['antrag' => $spezial->id],
        ])->assertSessionHas('success');
        $this->assertSame($spezial->id, $kasse->fresh()->kontaktFuer('antrag')?->id);
        $antrag = app(GkvAntragService::class)->anlegen($this->admin, $this->kunde(), $kasse->fresh());
        $this->assertSame('mitglied@kasse.example', app(GkvVersandService::class)->empfaenger($antrag));

        // deaktivierter Kontakt: Rueckfall auf die Rolle
        $svc->kontaktUmschalten($kasse->fresh(), $this->admin, $spezial);
        $this->assertSame($eingang->id, $kasse->fresh()->kontaktFuer('antrag')?->id);

        // Kontakt einer FREMDEN Kasse ist nicht waehlbar
        $fremd = $svc->kontaktSpeichern($this->kasse(), $this->admin, ['rolle' => 'antragseingang', 'email' => 'x@fremd.example']);
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.versand', $kasse->id), [
            'versandweg' => 'email', 'routing' => ['antrag' => $fremd->id],
        ])->assertSessionHas('error');
        $this->assertSame($spezial->id, $kasse->fresh()->config['routing']['antrag']);

        // Bearbeiten ueber die Oberflaeche wird protokolliert
        $this->actingAs($this->admin)->put(route('admin.gkv.kasse.kontakt.update', [$kasse->id, $eingang->id]), [
            'rolle' => 'antragseingang', 'email' => 'neu@kasse.example', 'abteilung' => 'Mitgliedschaft',
        ])->assertRedirect();
        $e = GkvAenderung::where('bereich', 'kontakt')->where('aktion', 'geaendert')->where('objekt_id', $eingang->id)->sole();
        $this->assertSame('antrag@kasse.example', $e->alt['email']);
        $this->assertSame('neu@kasse.example', $e->neu['email']);

        // Spezifikation 05.12.2026: Mobil und Fax zaehlen jetzt ebenfalls als
        // Kontaktweg - die EINE Meldung "mindestens ein Weg" haengt an `email`.
        // Ohne jeden Weg bleibt es abgelehnt; nur Mobil genuegt.
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'allgemein'])
            ->assertSessionHasErrors(['email']);
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'allgemein', 'mobil' => '0170 123'])
            ->assertSessionHasNoErrors();
    }

    // ---------------------------------------------------------- Formulare

    public function test_formular_original_mapping_gueltigkeit_und_pflichttest(): void
    {
        $kasse = $this->kasse();
        $pdf = GkvPdfFixture::acroform();
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $kasse->id), [
            'form_type' => 'familienantrag', 'bezeichnung' => 'Familienversicherung', 'pdf_typ' => 'acroform',
            'pdf' => UploadedFile::fake()->createWithContent('Familie 2027.pdf', $pdf),
            'field_mapping' => json_encode(GkvPdfFixture::mapping()), 'gueltig_ab' => '2026-01-01', 'gueltig_bis' => '2027-12-31',
        ])->assertSessionHas('success');
        $v1 = GkvFormularVersion::sole();
        $this->assertSame('Familie 2027.pdf', $v1->dateiname);
        $this->assertSame('2027-12-31', $v1->gueltig_bis?->toDateString());

        // Original unveraendert abrufbar
        $r = $this->actingAs($this->admin)->get(route('admin.gkv.kasse.formular.original', [$kasse->id, $v1->id]))->assertOk();
        $this->assertSame(hash('sha256', $pdf), hash('sha256', (string) $r->getContent()));

        // unbekannte Art und vertauschte Gueltigkeit werden abgelehnt
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $kasse->id), [
            'form_type' => 'erfunden', 'bezeichnung' => 'X', 'pdf_typ' => 'acroform',
            'pdf' => UploadedFile::fake()->createWithContent('a.pdf', $pdf), 'field_mapping' => '{}',
        ])->assertSessionHasErrors('form_type');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular', $kasse->id), [
            'form_type' => 'familienantrag', 'bezeichnung' => 'X', 'pdf_typ' => 'acroform',
            'pdf' => UploadedFile::fake()->createWithContent('a.pdf', $pdf), 'field_mapping' => '{}',
            'gueltig_ab' => '2027-01-01', 'gueltig_bis' => '2026-01-01',
        ])->assertSessionHasErrors('gueltig_bis');

        // Freigabe ohne Test: abgelehnt; Fehler-Test ohne Beschreibung: abgelehnt
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v1->id]))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.test', [$kasse->id, $v1->id]), ['ergebnis' => 'fehler'])->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.test', [$kasse->id, $v1->id]), ['ergebnis' => 'fehler', 'notiz' => 'Name verrutscht'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v1->id]))->assertSessionHas('error');

        // Mapping aendern = neue Fassung, v1 bleibt wie sie war
        $neuesMapping = GkvPdfFixture::mapping();
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.formular.mapping', [$kasse->id, $v1->id]), [
            'field_mapping' => json_encode($neuesMapping), 'notiz' => 'Name korrigiert',
        ])->assertSessionHas('success');
        $v2 = GkvFormularVersion::where('version_nr', 2)->sole();
        $this->assertSame($v1->pdf_hash, $v2->pdf_hash, 'dieselbe Original-PDF');
        $this->assertSame('Familie 2027.pdf', $v2->dateiname);
        $this->assertSame(1, (int) $v1->fresh()->version_nr);

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.test', [$kasse->id, $v2->id]), ['ergebnis' => 'ok'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v2->id]))->assertSessionHas('success');
        $this->assertSame($v2->id, (int) $v2->formular->fresh()->aktive_version_id);

        // Fassung einer anderen Kasse ist ueber diese Kasse nicht erreichbar
        $fremd = $this->kasse();
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.formular.original', [$fremd->id, $v1->id]))->assertNotFound();
    }

    public function test_abgelaufene_fassung_wird_nicht_freigegeben_und_macht_die_kasse_unvollstaendig(): void
    {
        $kasse = $this->kasse();
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($kasse, 'mitgliedsantrag', 'Antrag', $this->admin);
        $alt = $svc->neueVersion($f, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $this->admin, null, null,
            ['gueltig_bis' => now()->subDay()->toDateString()]);
        $svc->testErfassen($alt, $this->admin, 'ok', 'geprueft');

        $this->expectException(GkvFehler::class);
        $svc->aktivieren($alt, $this->admin);
    }

    // ---------------------------------------------------------- Rechte

    public function test_globale_rechte_nach_rolle_und_ausdruecklicher_freigabe(): void
    {
        $ma = User::factory()->create(['role' => 'employee']);
        $manager = User::factory()->create(['role' => 'manager']);
        $partner = User::factory()->create(['role' => 'partner']);
        $kunde = User::factory()->create(['role' => 'customer']);
        $inaktiv = User::factory()->create(['role' => 'manager', 'is_active' => false]);

        $this->assertSame(['gkv.view', 'gkv.create_application', 'gkv.edit_application'], GkvBerechtigung::wirksam($ma));
        $this->assertTrue(GkvBerechtigung::darf($manager, 'gkv.review_application'));
        $this->assertFalse(GkvBerechtigung::darf($manager, 'gkv.send_application'));
        $this->assertFalse(GkvBerechtigung::darf($manager, 'gkv.manage_vermittler_id'));
        foreach ([$partner, $kunde, $inaktiv] as $u) {
            $this->assertSame([], GkvBerechtigung::wirksam($u), $u->role);
        }
        $this->assertCount(count(GkvBerechtigung::RECHTE), GkvBerechtigung::wirksam($this->admin));

        // Freigabe ueber GKV -> Einstellungen (nur Admin), protokolliert
        $this->actingAs($manager)->post(route('admin.gkv.einstellungen.speichern', $ma->id), ['rechte' => ['gkv.manage_forms']])
            ->assertStatus(302)->assertSessionMissing('success');
        $this->actingAs($this->admin)->post(route('admin.gkv.einstellungen.speichern', $ma->id), [
            'rechte' => ['gkv.manage_forms', 'gkv.view'], 'beschaeftigungsart' => 'frei',
        ])->assertSessionHas('success');
        $this->assertTrue(GkvBerechtigung::darf($ma, 'gkv.manage_forms'));
        $this->assertSame(['gkv.manage_forms'], GkvBenutzerRecht::where('user_id', $ma->id)->pluck('recht')->all(), 'Rollenrecht wird nicht doppelt gespeichert');
        $this->assertSame('frei', $ma->fresh()->beschaeftigungsart);
        $log = GkvAenderung::where('aktion', 'benutzer_rechte')->sole();
        $this->assertSame([], $log->alt['rechte']);
        $this->assertSame(['gkv.manage_forms'], $log->neu['rechte']);

        // Entzug wirkt sofort (kein Zwischenspeicher)
        $this->actingAs($this->admin)->post(route('admin.gkv.einstellungen.speichern', $ma->id), ['rechte' => []])->assertSessionHas('success');
        $this->assertFalse(GkvBerechtigung::darf($ma, 'gkv.manage_forms'));

        // Partner/Kunde kommen nicht in den Bereich
        foreach ([$partner, $kunde] as $u) {
            $this->assertContains($this->actingAs($u)->get(route('admin.gkv.uebersicht'))->status(), [302, 403]);
        }

        // ein unbekanntes Recht laesst sich nicht vergeben
        $this->actingAs($this->admin)->post(route('admin.gkv.einstellungen.speichern', $ma->id), ['rechte' => ['gkv.alles']])
            ->assertSessionHasErrors('rechte.0');
    }

    public function test_provision_bestaetigen_ist_ein_eigenes_recht(): void
    {
        $ma = User::factory()->create(['role' => 'manager', 'can_manage_commissions' => true]);
        $this->assertTrue(GkvBerechtigung::darf($ma, 'gkv.manage_provisions'), 'bestehendes Provisionsrecht genuegt zum Einlesen');
        $this->assertFalse(GkvBerechtigung::darf($ma, 'gkv.confirm_provisions'));
        $this->actingAs($ma)->get(route('admin.gkv.provisionen.index'))->assertOk();
        $this->actingAs($ma)->post(route('admin.gkv.provisionen.bestaetigen', 1))->assertForbidden();
    }

    // ---------------------------------------------------------- Verlauf

    public function test_aenderungsverlauf_ist_unveraenderlich_und_nur_mit_recht_sichtbar(): void
    {
        $kasse = $this->kasse();
        app(GkvKassenService::class)->vermittlerIdSetzen($kasse, $this->admin, 'NEU-1', 'Wechsel');
        $e = GkvAenderung::firstOrFail();

        try {
            $e->update(['grund' => 'geschoent']);
            $this->fail('Verlauf liess sich aendern');
        } catch (LogicException) {
        }
        try {
            $e->delete();
            $this->fail('Verlauf liess sich loeschen');
        } catch (LogicException) {
        }
        $this->assertSame('Wechsel', $e->fresh()->grund);

        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$kasse->id, 'verlauf']))->assertOk()->assertSee('NEU-1');
        $this->actingAs($this->staff())->get(route('admin.gkv.kasse.show', [$kasse->id, 'verlauf']))->assertForbidden();
    }

    // ---------------------------------------------------------- Uebersicht

    public function test_uebersicht_zeigt_mitarbeitern_nur_eigene_antraege_und_keine_verwaltung(): void
    {
        $kasse = $this->kasse();
        $ich = $this->staff();
        $anderer = $this->staff();
        $meiner = app(GkvAntragService::class)->anlegen($ich, $this->kunde($ich), $kasse);
        $fremder = app(GkvAntragService::class)->anlegen($anderer, $this->kunde($anderer), $kasse);

        $this->actingAs($ich)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee($meiner->vorgangsnummer)->assertDontSee($fremder->vorgangsnummer)
            ->assertDontSee('Offene Sicherheitsalarme')->assertDontSee('Anträge je Kasse und Status');

        // "Handlungsbedarf" (UX 05.12.2026) nennt nur Punkte mit offener
        // Arbeit: ohne offenen Alarm steht dort keiner, mit einem schon.
        $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee($meiner->vorgangsnummer)->assertSee($fremder->vorgangsnummer)
            ->assertDontSee('Offene Sicherheitsalarme')->assertSee('Anträge je Kasse und Status');
        SicherheitsAlarm::create(['typ' => 'massenzugriff', 'user_id' => $anderer->id, 'details' => [], 'dedupe_key' => 'test-ux']);
        $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()->assertSee('Offene Sicherheitsalarme');
        $this->actingAs($ich)->get(route('admin.gkv.uebersicht'))->assertOk()->assertDontSee('Offene Sicherheitsalarme');
    }

    public function test_alle_seiten_der_zentrale_laden_fuer_den_admin(): void
    {
        $kasse = $this->kasse();
        $this->formularFreigeben($kasse);
        app(GkvKassenService::class)->kontaktSpeichern($kasse, $this->admin, ['rolle' => 'antragseingang', 'email' => 'a@kasse.example']);

        foreach (['admin.gkv.uebersicht', 'admin.gkv.kassen', 'admin.gkv.kassen.create', 'admin.gkv.formulare', 'admin.gkv.einstellungen', 'admin.gkv.index'] as $r) {
            $this->actingAs($this->admin)->get(route($r))->assertOk();
        }
        foreach (['stammdaten', 'kontakte', 'vermittler', 'formulare', 'versand', 'berechtigungen', 'verlauf'] as $tab) {
            $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$kasse->id, $tab]))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('admin.gkv.kassen', ['q' => 'Test-Kasse', 'status' => 'aktiv']))->assertOk()->assertSee($kasse->name);
        $this->actingAs($this->admin)->get(route('admin.gkv.kassen', ['status' => 'inaktiv']))->assertOk()->assertDontSee($kasse->name);
    }
}
