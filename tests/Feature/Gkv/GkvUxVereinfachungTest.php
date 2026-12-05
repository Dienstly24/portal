<?php

namespace Tests\Feature\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvKassenBereitschaft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * UX-Vereinfachung der GKV-Zentrale (05.12.2026): gruppierte Navigation,
 * gefuehrte Kassen-Einrichtung, Uebersicht "Handlungsbedarf", lesbare
 * Status. Geprueft wird vor allem, dass die vereinfachte Oberflaeche
 * NICHTS sichtbar macht, was vorher verborgen war.
 */
class GkvUxVereinfachungTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        config(['services.document_ai.enabled' => false]);
        $this->admin = User::factory()->create(['role' => 'admin', 'can_see_all_customers' => true]);
    }

    private function formularFreigeben(GkvKrankenkasse $kasse): void
    {
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($kasse, 'mitgliedsantrag', 'Antrag', $this->admin);
        $v = $svc->neueVersion($f, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $this->admin);
        $svc->testErfassen($v, $this->admin, 'ok', 'geprueft');
        $svc->aktivieren($v, $this->admin);
    }

    // ------------------------------------------------------------ Navigation

    public function test_navigation_zeigt_nur_erlaubte_punkte_in_drei_gruppen(): void
    {
        $this->kasse();
        $frei = $this->staff();

        $html = $this->actingAs($frei)->get(route('admin.gkv.uebersicht'))->assertOk()->getContent();
        foreach (['Tägliche Arbeit', 'Verwaltung', 'Neuer Antrag', 'Kunden &amp; Anträge', 'Krankenkassen'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach ([route('admin.gkv.zuordnungen'), route('admin.gkv.einstellungen'), route('admin.gkv.sicherheit'),
            route('admin.gkv.provisionen.index'), route('admin.gkv.postfach'), route('admin.gkv.versand'), route('admin.gkv.verlauf')] as $url) {
            $this->assertStringNotContainsString('href="'.$url.'"', $html, 'kein Menuepunkt ohne Recht: '.$url);
        }

        $html = $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()->getContent();
        foreach ([route('admin.gkv.zuordnungen'), route('admin.gkv.einstellungen'), route('admin.gkv.sicherheit'),
            route('admin.gkv.provisionen.index'), route('admin.gkv.postfach'), route('admin.gkv.versand'), route('admin.gkv.verlauf'),
            route('admin.gkv.formulare')] as $url) {
            $this->assertStringContainsString('href="'.$url.'"', $html);
        }
        $this->assertStringContainsString('Erweitert', $html);
    }

    public function test_kundenzuordnung_nur_fuer_berechtigte_sichtbar_auch_nicht_als_aufgabe(): void
    {
        $kasse = $this->kasse();
        $erfasser = $this->staff();
        $antrag = GkvAntragService::class;
        $a = app($antrag)->anlegen($erfasser, $this->kunde($erfasser), $kasse);
        GkvKundenzuordnung::create(['antrag_id' => $a->id, 'kunde_id' => $a->customer_id, 'art' => 'pruefung', 'status' => 'offen', 'kandidaten' => [], 'erfasst_von' => $erfasser->id]);

        // Mitarbeiter mit dem Recht, aber OHNE "alle Kunden sehen": weiterhin nichts
        $halb = $this->staff();
        GkvBenutzerRecht::create(['user_id' => $halb->id, 'recht' => 'gkv.manage_kundenzuordnung']);
        foreach ([$erfasser, $halb] as $u) {
            $this->actingAs($u)->get(route('admin.gkv.uebersicht'))->assertOk()
                ->assertDontSee('Offene Kundenzuordnungen')->assertDontSee('href="'.route('admin.gkv.zuordnungen').'"', false);
        }

        $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee('Offene Kundenzuordnungen')->assertSee('href="'.route('admin.gkv.zuordnungen').'"', false);
    }

    public function test_sammelansichten_versand_und_verlauf_nur_mit_recht_und_rein_lesend(): void
    {
        $kasse = $this->kasse(['name' => 'Lese-Kasse']);
        GkvAenderung::create(['krankenkasse_id' => $kasse->id, 'bereich' => 'stammdaten', 'aktion' => 'geaendert', 'neu' => ['name' => 'Lese-Kasse'], 'user_id' => $this->admin->id]);
        $frei = $this->staff();

        $this->assertContains($this->actingAs($frei)->get(route('admin.gkv.versand'))->status(), [403]);
        $this->assertContains($this->actingAs($frei)->get(route('admin.gkv.verlauf'))->status(), [403]);

        $this->actingAs($this->admin)->get(route('admin.gkv.versand'))->assertOk()->assertSee('Lese-Kasse')->assertSee('fehlt');
        $this->actingAs($this->admin)->get(route('admin.gkv.verlauf'))->assertOk()->assertSee('Lese-Kasse');
        // Wer nur den Kassenverlauf darf, sieht auch die Sammelansicht
        $vid = $this->staff();
        GkvBenutzerRecht::create(['user_id' => $vid->id, 'recht' => 'gkv.manage_vermittler_id']);
        $this->actingAs($vid)->get(route('admin.gkv.verlauf'))->assertOk();
    }

    // ------------------------------------------------- Gefuehrte Einrichtung

    public function test_einrichtung_zeigt_schritte_fehlendes_und_fuehrt_zum_naechsten_schritt(): void
    {
        $this->actingAs($this->admin)->post(route('admin.gkv.kassen.store'), ['name' => 'Schritt BKK'])
            ->assertRedirect();
        $kasse = GkvKrankenkasse::where('name', 'Schritt BKK')->sole();
        // Nach dem Anlegen geht es direkt zum ersten offenen Schritt
        $this->actingAs($this->admin)->post(route('admin.gkv.kassen.store'), ['name' => 'Zweite BKK'])
            ->assertRedirect(route('admin.gkv.kasse.show', [GkvKrankenkasse::where('name', 'Zweite BKK')->value('id'), 'vermittler']));

        $s = GkvKassenBereitschaft::schritte($kasse);
        $this->assertSame('erledigt', $s[1]['zustand']);
        $this->assertSame('offen', $s[2]['zustand']);
        $this->assertSame('offen', $s[3]['zustand']);
        $this->assertSame('offen', $s[4]['zustand']);
        $this->assertSame('optional', $s[5]['zustand']);
        $this->assertSame('offen', $s[6]['zustand']);
        $this->assertStringContainsString('Schritt 2, 3, 4', $s[6]['fehlt'][0]);
        $this->assertSame(2, GkvKassenBereitschaft::naechsterSchritt($kasse)['nr']);

        $seite = $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', $kasse->id))->assertOk();
        $seite->assertSee('Einrichtung fortsetzen: Vermittler-ID')->assertSee('Vermittler-ID fehlt')
            ->assertSee('Einrichtung: 1 von 5 Pflichtschritten erledigt')->assertSee('Erst möglich, wenn Schritt 2, 3, 4 erledigt sind.');

        // Schritt fuer Schritt: der Knopf wandert mit
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.vermittler', $kasse->id), ['vermittler_id' => 'D24-0815'])->assertSessionHas('success');
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', $kasse->id))->assertSee('Einrichtung fortsetzen: Ansprechpartner &amp; Versand', false);
        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.kontakt', $kasse->id), ['rolle' => 'antragseingang', 'email' => 'antrag@schritt.example'])->assertSessionHas('success');
        $this->formularFreigeben($kasse);

        $kasse->refresh();
        $this->assertNull(collect(GkvKassenBereitschaft::schritte($kasse))->take(5)->firstWhere('zustand', 'offen'));
        $this->assertSame(6, GkvKassenBereitschaft::naechsterSchritt($kasse)['nr']);
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', $kasse->id))->assertOk()
            ->assertDontSee('Einrichtung fortsetzen:')->assertSee('kann jetzt aktiviert werden');

        $this->actingAs($this->admin)->post(route('admin.gkv.kasse.aktivieren', $kasse->id))->assertSessionHas('success');
        $this->assertNull(GkvKassenBereitschaft::naechsterSchritt($kasse->fresh()));
        $this->assertSame(['erledigt' => 5, 'gesamt' => 5], GkvKassenBereitschaft::fortschritt($kasse->fresh()));
    }

    public function test_schritte_und_aktivierungsregel_widersprechen_sich_nie(): void
    {
        foreach ([['vermittler_id' => null], [], ['versandweg' => 'portal']] as $attr) {
            $kasse = $this->kasse($attr + ['aktiv' => false]);
            $offenePflicht = collect(GkvKassenBereitschaft::schritte($kasse))->take(5)->where('zustand', 'offen')->pluck('fehlt')->flatten()->all();
            $this->assertSame(GkvKassenBereitschaft::maengel($kasse), $offenePflicht);
        }
    }

    public function test_alte_reiter_adressen_bleiben_gueltig_und_zeigen_die_zusammengefasste_seite(): void
    {
        $kasse = $this->kasse();
        foreach (['stammdaten', 'kontakte', 'vermittler', 'formulare', 'versand', 'berechtigungen', 'verlauf'] as $tab) {
            $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$kasse->id, $tab]))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$kasse->id, 'versand']))->assertOk()
            ->assertSee('Ansprechpartner')->assertSee('Versand an die Kasse');
        $this->actingAs($this->admin)->get(route('admin.gkv.kasse.show', [$kasse->id, 'formulare']))->assertOk()
            ->assertSee('Erforderliche Dokumente');
        // Ohne Recht bleiben die erweiterten Reiter gesperrt (unveraendert)
        $this->assertSame(403, $this->actingAs($this->staff())->get(route('admin.gkv.kasse.show', [$kasse->id, 'berechtigungen']))->status());
    }

    // ------------------------------------------------------------ Uebersicht

    /**
     * Beweis-Test: die Liste "Neueste Anträge" zeigte den Namen aus dem
     * KUNDENSTAMM ($a->customer->user->name). Wurde eine erfasste Person
     * verdeckt einem Bestandskunden zugeordnet, sah der freie Erfasser dort
     * den gespeicherten Namen der Bestandsakte - ein Hinweis, dass die
     * Person bereits Kunde ist (Abschnitt 29).
     */
    public function test_uebersicht_verraet_freiem_mitarbeiter_keinen_namen_aus_dem_kundenstamm(): void
    {
        $kasse = $this->kasse();
        $betreuer = $this->staff();
        $u = User::factory()->create(['role' => 'customer', 'name' => 'Samira Haddad', 'email' => 'samira.haddad@example.org']);
        $k = Customer::create([
            'user_id' => $u->id, 'customer_number' => 'B-'.strtoupper(Str::random(8)),
            'first_name' => 'Samira', 'last_name' => 'Haddad', 'birth_date' => '1990-04-12',
            'address_street' => 'Lindenweg', 'address_house_number' => '7', 'address_zip' => '24103', 'address_city' => 'Kiel',
        ])->fresh();
        DB::table('employee_customers')->insert(['user_id' => $betreuer->id, 'customer_id' => (string) $k->id, 'created_at' => now(), 'updated_at' => now()]);

        $frei = $this->staff();
        $this->actingAs($frei)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'person' => [
            'vorname' => 'Samira', 'nachname' => 'Haddad', 'geburtsdatum' => '1990-04-12',
            'strasse' => 'Lindenweg', 'hausnummer' => '7', 'plz' => '24103', 'ort' => 'Kiel', 'email' => 'samira.haddad@example.org',
        ]])->assertRedirect();
        $antrag = GkvAntrag::where('created_by', $frei->id)->latest('id')->firstOrFail();
        $this->assertSame((string) $k->id, (string) $antrag->customer_id, 'Voraussetzung: verdeckt dem Bestandskunden zugeordnet');
        // Der Stamm fuehrt die Person inzwischen unter anderem Namen (Heirat,
        // Korrektur im Innendienst) - genau diesen darf der Erfasser nie sehen
        $u->forceFill(['name' => 'Samira Haddad-Bestandsname'])->save();

        $this->actingAs($frei)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee($antrag->vorgangsnummer)->assertSee('Samira Haddad')->assertDontSee('Bestandsname');
        // Mit Akteneinsicht (Betreuerin) darf der Stammname erscheinen
        $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()->assertSee('Samira Haddad-Bestandsname');
    }

    public function test_handlungsbedarf_verlinkt_aufgaben_und_zeigt_nur_offene_arbeit(): void
    {
        $kasse = $this->kasse(['name' => 'Aufgaben-Kasse']);
        $ich = $this->staff();

        $this->actingAs($ich)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee('Alles erledigt')->assertDontSee('Neue Anträge (Entwurf)');

        $a = app(GkvAntragService::class)->anlegen($ich, $this->kunde($ich), $kasse);
        $this->actingAs($ich)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee('Neue Anträge (Entwurf)')->assertSee('href="'.route('admin.gkv.index', ['gruppe' => 'neu']).'"', false)
            // Kassen-Einrichtung ist Verwaltung - nicht fuer den Mitarbeiter
            ->assertDontSee('Krankenkassen nicht vollständig eingerichtet');

        // Die verlinkte Liste filtert tatsaechlich auf die Gruppe
        $this->actingAs($ich)->get(route('admin.gkv.index', ['gruppe' => 'neu']))->assertOk()->assertSee($a->vorgangsnummer);
        $this->actingAs($ich)->get(route('admin.gkv.index', ['gruppe' => 'bearbeitung']))->assertOk()->assertDontSee($a->vorgangsnummer);

        $this->actingAs($this->admin)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee('Krankenkassen nicht vollständig eingerichtet')->assertSee('Einrichtung fortsetzen');
    }

    public function test_fehlende_unterlagen_zaehlen_beim_erfasser_nur_eigene_anhaenge(): void
    {
        $kasse = $this->kasse();
        $kasse->forceFill(['config' => ['unterlagen' => [['typ' => 'ausweis', 'regel' => 'immer']]]])->save();
        $ich = $this->staff();
        $a = app(GkvAntragService::class)->anlegen($ich, $this->kunde($ich), $kasse);

        $this->actingAs($ich)->get(route('admin.gkv.uebersicht'))->assertOk()
            ->assertSee('Anträge mit fehlenden Unterlagen')->assertSee('href="'.route('admin.gkv.show', $a->uuid).'"', false);
    }

    public function test_status_erscheinen_lesbar(): void
    {
        $kasse = $this->kasse();
        $ich = $this->staff();
        $a = app(GkvAntragService::class)->anlegen($ich, $this->kunde($ich), $kasse);
        $this->actingAs($ich)->get(route('admin.gkv.index'))->assertOk()->assertSee('Entwurf')->assertDontSee('>entwurf<', false);
        $this->actingAs($ich)->get(route('admin.gkv.show', $a->uuid))->assertOk()->assertSee('Entwurf');
        foreach (GkvAntrag::STATUS as $s) {
            $this->assertArrayHasKey($s, GkvAntrag::STATUS_TEXT);
            $this->assertArrayHasKey($s, GkvAntrag::STATUS_BADGE);
        }
    }
}
