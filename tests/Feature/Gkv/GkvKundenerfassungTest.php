<?php

namespace Tests\Feature\Gkv;

use App\Mail\GkvAntragMail;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Models\KundenZugriff;
use App\Models\Partner;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragPruefung;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvDokumentService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvVersandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Abschnitt 28 (Neuanlage + Unterlagen) und Abschnitt 29 (verdeckte
 * Kundenerkennung). Die Tests pruefen bewusst aus der Rolle des Erfassers,
 * dass er NICHTS ueber vorhandene Kunden erfaehrt - auch nicht ueber
 * Meldungstexte, Weiterleitungen oder IDs.
 */
class GkvKundenerfassungTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        config(['services.document_ai.enabled' => false]);
    }

    /** Vollstaendige Personenangaben (alle Pflichtfelder der Erfassung). */
    private function person(array $ueber = []): array
    {
        return array_merge([
            'vorname' => 'Samira', 'nachname' => 'Haddad', 'geburtsdatum' => '1990-04-12',
            'strasse' => 'Lindenweg', 'hausnummer' => '7', 'plz' => '24103', 'ort' => 'Kiel',
            'email' => 'samira.haddad@example.org',
        ], $ueber);
    }

    /** Bestandskunde im ZENTRALEN Stamm, passend zu person(). */
    private function bestand(?User $betreuer = null, ?Partner $partner = null, array $ueber = []): Customer
    {
        $u = User::factory()->create(['role' => 'customer', 'name' => $ueber['name'] ?? 'Samira Haddad', 'email' => $ueber['email'] ?? 'samira.haddad@example.org']);
        $k = Customer::create([
            'user_id' => $u->id, 'customer_number' => 'B-'.strtoupper(Str::random(8)),
            'first_name' => 'Samira', 'last_name' => 'Haddad', 'birth_date' => $ueber['birth_date'] ?? '1990-04-12',
            'address_street' => $ueber['street'] ?? 'Lindenweg', 'address_house_number' => '7',
            'address_zip' => $ueber['zip'] ?? '24103', 'address_city' => 'Kiel',
            'phone' => '0431 999999', 'partner_id' => $partner?->id,
        ]);
        if ($betreuer) {
            DB::table('employee_customers')->insert(['user_id' => $betreuer->id, 'customer_id' => (string) $k->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        // frisch angelegt ist die ID ein UUID-Objekt - aus der DB ein String
        return $k->fresh();
    }

    private function erfassen(User $ma, GkvKrankenkasse $kasse, array $person, array $extra = [])
    {
        return $this->actingAs($ma)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'person' => $person] + $extra);
    }

    private function zustaendiger(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);

        return $admin;
    }

    private function meldung(string $text): string
    {
        return (string) preg_replace('/GKV-\d{4}-\d{5}/', 'GKV-X', $text);
    }

    // ---------------------------------------------------------------- 28 A

    public function test_28_1_2_neuer_kunde_im_zentralen_stamm_mit_erfasser(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $vorher = Customer::count();

        $this->actingAs($ma)->get(route('admin.gkv.create'))->assertOk()->assertSee('Neue Person erfassen');
        $r = $this->erfassen($ma, $kasse, $this->person());

        $antrag = GkvAntrag::firstOrFail();
        $r->assertRedirect(route('admin.gkv.show', $antrag->uuid));
        $this->assertSame($vorher + 1, Customer::count(), 'genau EIN neuer Kunde im zentralen Stamm');
        $kunde = Customer::findOrFail($antrag->customer_id);
        $this->assertSame('Samira Haddad', $kunde->user->name);
        $this->assertSame('1990-04-12', substr((string) $kunde->birth_date, 0, 10));
        $this->assertSame($ma->id, (int) $kunde->acquired_by);
        $this->assertNotEmpty($kunde->customer_number);
        $this->assertSame('neu', GkvKundenzuordnung::where('antrag_id', $antrag->id)->value('art'));
        $this->assertSame('Samira', $antrag->erfassung['vorname']);
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('gkv_kunden'), 'keine parallele GKV-Kundentabelle');
    }

    public function test_28_3_sichtbarer_doppel_eintrag_warnt_und_legt_nichts_an(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $eigen = $this->bestand($ma);
        $vorher = Customer::count();

        $this->erfassen($ma, $kasse, $this->person())
            ->assertSessionHas('duplikate', fn ($d) => $d[0]['id'] === (string) $eigen->id);
        $this->assertSame($vorher, Customer::count());
        $this->assertSame(0, GkvAntrag::count());

        // ausdruecklich andere Person -> nur mit Begruendung
        $this->erfassen($ma, $kasse, $this->person(), ['andere_person' => 1])->assertSessionHas('error');
        $this->erfassen($ma, $kasse, $this->person(), ['andere_person' => 1, 'andere_person_grund' => 'Ausweis zeigt anderes Geburtsjahr'])->assertRedirect();
        $this->assertSame($vorher + 1, Customer::count());
        $this->assertSame('andere_person_bestaetigt', GkvKundenzuordnung::firstOrFail()->art);
    }

    public function test_28_4_bestandskunde_waehlen_und_fremder_kunde_bleibt_unsichtbar(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $eigen = $this->bestand($ma);
        $fremd = $this->bestand($this->staff(), null, ['name' => 'Omar Fremd', 'email' => 'omar@example.org']);

        $this->actingAs($ma)->get(route('admin.gkv.create', ['kunde' => (string) $eigen->id]))->assertOk()->assertSee($eigen->customer_number);
        $this->actingAs($ma)->get(route('admin.gkv.create', ['suche' => 'Fremd']))->assertOk()->assertDontSee('Omar Fremd');

        $this->actingAs($ma)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'customer_id' => (string) $eigen->id])->assertRedirect();
        $this->assertSame((string) $eigen->id, (string) GkvAntrag::firstOrFail()->customer_id);

        // fremde ID und erfundene ID: dieselbe Antwort, kein Antrag
        $a = $this->actingAs($ma)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'customer_id' => (string) $fremd->id]);
        $b = $this->actingAs($ma)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'customer_id' => (string) Str::uuid()]);
        $this->assertSame(session()->get('error'), 'Kunde nicht gefunden.');
        $a->assertSessionHas('error', 'Kunde nicht gefunden.');
        $b->assertSessionHas('error', 'Kunde nicht gefunden.');
        $this->assertSame(1, GkvAntrag::count());
        $this->assertTrue(KundenZugriff::where('user_id', $ma->id)->where('aktion', 'fremdzugriff')->where('customer_id', $fremd->id)->exists());
    }

    // ---------------------------------------------------------------- 28 B-F

    public function test_28_5_bis_12_unterlagen_pruefen_anhaengen_kundenakte_und_wiederverwenden(): void
    {
        $kasse = $this->kasse();
        $kasse->forceFill(['config' => ['unterlagen' => [['typ' => 'ausweis', 'regel' => 'immer'], ['typ' => 'aufenthaltstitel', 'regel' => 'nicht_deutsch']]]])->save();
        $ma = $this->staff();
        $this->erfassen($ma, $kasse, $this->person(['staatsangehoerigkeit' => 'deutsch']))->assertRedirect();
        $antrag = GkvAntrag::firstOrFail();

        // 28.6: fehlende Unterlage erkannt, keine unnoetige (deutsch -> kein Aufenthaltstitel)
        $p = GkvAntragPruefung::fuer($antrag->fresh());
        $this->assertSame(['ausweis'], array_column($p['unterlagen'], 'typ'));
        $this->assertFalse($p['vollstaendig']);
        $this->assertContains('Fehlende Unterlage: Personalausweis oder Reisepass', $p['probleme']);

        // 28.7: PDF und Bild zusammen hochladen
        $pdf = UploadedFile::fake()->createWithContent('ausweis.pdf', GkvPdfFixture::acroform());
        $png = UploadedFile::fake()->image('ausweis-rueckseite.png', 200, 120);
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen', $antrag->uuid), ['dateien' => [$pdf, $png], 'dokumenttyp' => 'ausweis'])
            ->assertSessionHas('success');
        $anhaenge = GkvAntragDokument::where('antrag_id', $antrag->id)->get();
        $this->assertCount(2, $anhaenge);

        // 28.8 + 28.11: liegen in der Kundenakte DIESES Kunden
        foreach ($anhaenge as $an) {
            $doc = Document::findOrFail($an->document_id);
            $this->assertSame((string) $antrag->customer_id, (string) $doc->customer_id);
            Storage::disk('local')->assertExists($doc->file_path);
            $this->assertSame('ungeprueft', $an->status);
        }
        // Technische Pruefung: eine als PDF getarnte Textdatei wird abgelehnt
        $falsch = UploadedFile::fake()->createWithContent('falsch.pdf', 'kein pdf');
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen', $antrag->uuid), ['dateien' => [$falsch]]);
        $this->assertSame(2, GkvAntragDokument::where('antrag_id', $antrag->id)->count());

        // hochgeladen != geprueft: Pruefliste bleibt offen
        $this->assertFalse(GkvAntragPruefung::fuer($antrag->fresh())['vollstaendig']);
        // Die Pruefung ist ein INTERNER Schritt (Folgeauftrag zu PR 456): der
        // Erfasser ohne Akteneinsicht bestaetigt seine Uploads nie selbst.
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen.pruefen', [$antrag->uuid, $anhaenge->first()->id]), ['status' => 'geprueft', 'dokumenttyp' => 'ausweis', 'mitsenden' => 1])
            ->assertSessionHas('error', 'Unterlagen prüft der Innendienst.');
        $innendienst = User::factory()->create(['role' => 'admin']);
        foreach ($anhaenge as $an) {
            $this->actingAs($innendienst)->post(route('admin.gkv.unterlagen.pruefen', [$antrag->uuid, $an->id]), ['status' => 'geprueft', 'dokumenttyp' => 'ausweis', 'mitsenden' => 1, 'gueltig_bis' => now()->addYears(3)->format('Y-m-d')])
                ->assertSessionHas('success');
        }
        $p = GkvAntragPruefung::fuer($antrag->fresh());
        $this->assertTrue($p['vollstaendig'], implode(' | ', $p['probleme']));
        $this->assertCount(2, $p['versand']['dateien']);

        // 28.12: zweiter Antrag desselben Kunden -> Unterlage wiederverwendbar, aber nicht automatisch gueltig.
        // Die Zustaendigkeit fuer die Akte vergibt der Innendienst (nie die Erfassung selbst).
        DB::table('employee_customers')->insert(['user_id' => $ma->id, 'customer_id' => (string) $antrag->customer_id, 'created_at' => now(), 'updated_at' => now()]);
        $zweiter = app(GkvAntragService::class)->anlegen($ma, Customer::findOrFail($antrag->customer_id), $this->kasse());
        $vorhanden = app(GkvDokumentService::class)->wiederverwendbar($zweiter, $ma);
        $this->assertCount(2, $vorhanden);
        $doc = $vorhanden->first();
        $doc->forceFill(['gueltig_bis' => now()->subDay()->format('Y-m-d')])->save();
        $this->assertContains('abgelaufen seit '.now()->subDay()->format('d.m.Y'), GkvDokumentService::warnungen($doc->fresh(), 'ausweis'));
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen.zuordnen', $zweiter->uuid), ['document_id' => $doc->id, 'dokumenttyp' => 'ausweis'])->assertSessionHas('success');
        $neu = GkvAntragDokument::where('antrag_id', $zweiter->id)->firstOrFail();
        $this->assertSame('ungeprueft', $neu->status, 'wiederverwendet heisst nicht geprueft');
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen.pruefen', [$zweiter->uuid, $neu->id]), ['status' => 'geprueft', 'dokumenttyp' => 'ausweis'])
            ->assertSessionHas('error');
        $this->assertSame('ungeprueft', $neu->fresh()->status, 'abgelaufener Nachweis wird nicht als geprueft akzeptiert');
    }

    public function test_28_9_10_15_versand_nur_nach_pruefung_mit_allen_anhaengen(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasse = $this->kasse();
        $svcF = app(GkvFormularService::class);
        $v = $svcF->neueVersion($svcF->formular($kasse, 'mitgliedsantrag', 'MA', $admin), GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $admin);
        $svcF->testErfassen($v, $admin, 'ok', null);
        $svcF->aktivieren($v, $admin);
        $kasse->forceFill(['config' => array_merge((array) $kasse->fresh()->config, ['unterlagen' => [['typ' => 'ausweis', 'regel' => 'immer']]])])->save();
        GkvKassenKontakt::create(['krankenkasse_id' => $kasse->id, 'rolle' => 'antragseingang', 'email' => 'antrag@kasse.example', 'aktiv' => true]);

        $ma = $this->staff();
        $this->erfassen($ma, $kasse, $this->person(), ['beginn_datum' => now()->addMonth()->format('Y-m-d')])->assertRedirect();
        $antrag = GkvAntrag::firstOrFail();
        app(GkvAntragPdfService::class)->erzeugen($antrag, $ma);
        $svc = app(GkvAntragService::class);
        $antrag = $svc->statusWechseln($antrag->fresh(), 'bereit', $ma);
        $antrag = $svc->statusWechseln($antrag->fresh(), 'in_pruefung', $ma);

        // Freigabe gesperrt, solange die Unterlage fehlt
        try {
            $svc->statusWechseln($antrag->fresh(), 'genehmigt', $ma);
            $this->fail('Freigabe ohne Unterlage darf nicht gehen');
        } catch (GkvFehler $e) {
            $this->assertStringContainsString('Fehlende Unterlage', $e->getMessage());
        }

        $this->actingAs($ma)->post(route('admin.gkv.unterlagen', $antrag->uuid), ['dateien' => [
            UploadedFile::fake()->createWithContent('ausweis.pdf', GkvPdfFixture::acroform()),
            UploadedFile::fake()->image('meldebescheinigung.jpg', 300, 300),
        ], 'dokumenttyp' => 'ausweis']);
        $anhaenge = GkvAntragDokument::where('antrag_id', $antrag->id)->get();
        $this->assertCount(2, $anhaenge);
        // ungeprueft -> weiterhin gesperrt
        $this->expectsGkvFehler(fn () => $svc->statusWechseln($antrag->fresh(), 'genehmigt', $ma));
        // Pruefen: Innendienst mit Akteneinsicht (nicht der Erfasser)
        foreach ($anhaenge as $an) {
            app(GkvDokumentService::class)->pruefen($antrag->fresh(), $admin, $an->id, ['status' => 'geprueft', 'dokumenttyp' => 'ausweis', 'mitsenden' => true]);
        }
        $antrag = $svc->statusWechseln($antrag->fresh(), 'genehmigt', $ma);
        Mail::assertNothingSent(); // Freigabe allein sendet nichts

        $antrag = app(GkvVersandService::class)->senden($antrag->fresh(), $ma);
        $this->assertSame('versendet', $antrag->status);
        Mail::assertSent(GkvAntragMail::class, fn (GkvAntragMail $m) => count($m->attachments()) === 3
            && str_contains($m->mailText(), 'ausweis.pdf') && str_contains($m->mailText(), 'meldebescheinigung.jpg'));
        $this->assertSame(2, GkvAntragDokument::where('antrag_id', $antrag->id)->whereNotNull('versendet_at')->count());
    }

    private function expectsGkvFehler(callable $f): void
    {
        try {
            $f();
        } catch (GkvFehler) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('GkvFehler erwartet');
    }

    public function test_28_13_14_zugriffe_protokolliert_und_nur_fuer_berechtigte(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $this->erfassen($ma, $kasse, $this->person())->assertRedirect();
        $antrag = GkvAntrag::firstOrFail();
        $this->actingAs($ma)->post(route('admin.gkv.unterlagen', $antrag->uuid), ['dateien' => [UploadedFile::fake()->createWithContent('ausweis.pdf', GkvPdfFixture::acroform())]]);
        $an = GkvAntragDokument::firstOrFail();

        $link = GkvDokumentService::link($an, $ma, true);
        $this->actingAs($ma)->get($link)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue(KundenZugriff::where('user_id', $ma->id)->where('aktion', 'upload')->exists());
        $this->assertTrue(KundenZugriff::where('user_id', $ma->id)->where('aktion', 'view_dokument')->exists());

        // ohne Signatur / fremder Nutzer mit fremdem Link
        $this->actingAs($ma)->get(route('gkv.anhang.datei', ['anhang' => $an->id, 'u' => $ma->id]))->assertForbidden();
        $anderer = $this->staff();
        $this->actingAs($anderer)->get($link)->assertForbidden();
        $this->actingAs($anderer)->get(GkvDokumentService::link($an, $anderer, true))->assertNotFound();
        $this->actingAs($anderer)->get(route('admin.gkv.show', $antrag->uuid))->assertNotFound();
        $this->assertTrue(KundenZugriff::where('user_id', $anderer->id)->where('aktion', 'fremdzugriff')->exists());

        // Partner ohne Bezug
        $partner = $this->partner();
        $this->actingAs(User::findOrFail($partner->user_id))->get(route('partner.gkv.show', $antrag->uuid))->assertNotFound();
    }

    // ---------------------------------------------------------------- 29

    public function test_29_1_bis_6_verdeckt_eindeutig_kein_hinweis_kein_duplikat_keine_akte(): void
    {
        $kasse = $this->kasse();
        $alt = $this->staff();
        $bekannt = $this->bestand($alt);
        $altAntrag = app(GkvAntragService::class)->anlegen($alt, $bekannt, $kasse);
        $freier = $this->staff();
        $freier->forceFill(['beschaeftigungsart' => 'frei'])->save();
        $vorher = Customer::count();

        // Vergleichsfall: eine wirklich neue Person
        $neu = $this->erfassen($freier, $kasse, $this->person(['vorname' => 'Lina', 'nachname' => 'Neumann', 'geburtsdatum' => '1985-02-02', 'email' => 'lina@example.org', 'strasse' => 'Ostweg', 'plz' => '20095']));
        $neuMeldung = $this->meldung((string) session('success'));
        $this->assertSame($vorher + 1, Customer::count());

        $r = $this->erfassen($freier, $kasse, $this->person());
        $r->assertSessionMissing('duplikate')->assertSessionMissing('warning')->assertSessionMissing('error');
        $this->assertSame($neuMeldung, $this->meldung((string) session('success')), '29.2: dieselbe Rueckmeldung wie bei einer neuen Person');
        $antrag = GkvAntrag::where('created_by', $freier->id)->orderByDesc('id')->firstOrFail();
        $r->assertRedirect(route('admin.gkv.show', $antrag->uuid));
        $this->assertSame($neu->headers->get('Location') !== null, $r->headers->get('Location') !== null);

        // 29.4/29.5: intern zugeordnet, kein zweiter Kunde
        $this->assertSame((string) $bekannt->id, (string) $antrag->customer_id);
        $this->assertSame($vorher + 1, Customer::count());
        $this->assertSame('bestand_automatisch', GkvKundenzuordnung::where('antrag_id', $antrag->id)->value('art'));
        // keine Kontrolle durch die Erkennung
        $this->assertFalse(DB::table('employee_customers')->where('user_id', $freier->id)->where('customer_id', $bekannt->id)->exists());

        // 29.3: weder Akte noch Altvorgaenge noch Stammdaten sichtbar
        $seite = $this->actingAs($freier)->get(route('admin.gkv.show', $antrag->uuid))->assertOk();
        $seite->assertDontSee($bekannt->customer_number)->assertDontSee(route('admin.customer', $bekannt->id))
            ->assertDontSee('0431 999999')->assertDontSee($altAntrag->vorgangsnummer)->assertDontSee('Kundenzuordnung (intern)');
        $this->assertNotSame(200, $this->actingAs($freier)->get(route('admin.customer', $bekannt->id))->status());
        $this->actingAs($freier)->get(route('admin.gkv.show', $altAntrag->uuid))->assertNotFound();
        $this->actingAs($freier)->get(route('admin.gkv.index'))->assertDontSee($altAntrag->vorgangsnummer);
        $this->actingAs($freier)->get(route('admin.gkv.zuordnungen'))->assertForbidden();
        $this->actingAs($freier)->get(route('admin.gkv.create', ['suche' => 'Haddad']))->assertDontSee($bekannt->customer_number);
    }

    public function test_29_unsicher_geht_in_pruefung_admin_entscheidet_und_zustaendigkeit(): void
    {
        $kasse = $this->kasse();
        $bekannt = $this->bestand($this->staff(), null, ['zip' => '99999', 'street' => 'Ganz Andere Strasse', 'email' => 'alt@example.org']);
        $ma = $this->staff();
        $vorher = Customer::count();

        // Name + Geburtsdatum, sonst nichts gleich -> unsicher
        $this->erfassen($ma, $kasse, $this->person())->assertSessionMissing('duplikate')->assertRedirect();
        $antrag = GkvAntrag::firstOrFail();
        $z = GkvKundenzuordnung::where('antrag_id', $antrag->id)->firstOrFail();
        $this->assertSame('pruefung', $z->art);
        $this->assertSame('offen', $z->status);
        $this->assertSame($vorher + 1, Customer::count(), 'vorlaeufiger Kunde, nichts ueberschrieben');
        $this->assertNotSame((string) $bekannt->id, (string) $antrag->customer_id);
        $this->assertSame('Ganz Andere Strasse', $bekannt->fresh()->address_street);

        // 29.8: Admin sieht Historie und Kandidaten, Erfasser nicht
        $admin = $this->zustaendiger();
        $this->actingAs($admin)->get(route('admin.gkv.zuordnungen'))->assertOk()->assertSee($antrag->vorgangsnummer)->assertSee($bekannt->customer_number);
        $this->actingAs($admin)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->assertSee('Kundenzuordnung (intern)');
        $this->actingAs($ma)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->assertDontSee($bekannt->customer_number);

        // Mitarbeiter mit "alle Kunden sehen" aber ohne das Recht: kein Zugang
        $sieht = $this->staff();
        $sieht->forceFill(['can_see_all_customers' => true])->save();
        $this->actingAs($sieht)->post(route('admin.gkv.zuordnungen.entscheiden', $z->id), ['entscheidung' => 'gleiche_person', 'kunde_id' => $bekannt->id, 'notiz' => 'x'])->assertForbidden();

        // 29.10: Entscheidung durch Berechtigten, ohne Notiz nicht
        $this->actingAs($admin)->post(route('admin.gkv.zuordnungen.entscheiden', $z->id), ['entscheidung' => 'gleiche_person', 'kunde_id' => $bekannt->id, 'notiz' => ''])->assertSessionHasErrors('notiz');
        $this->actingAs($admin)->post(route('admin.gkv.zuordnungen.entscheiden', $z->id), ['entscheidung' => 'gleiche_person', 'kunde_id' => $bekannt->id, 'notiz' => 'Ausweis verglichen'])
            ->assertSessionHas('success');
        $this->assertSame((string) $bekannt->id, (string) $antrag->fresh()->customer_id);
        $this->assertSame($vorher, Customer::count(), 'vorlaeufiger Kunde zusammengefuehrt');
        $z->refresh();
        $this->assertSame('gleiche_person', $z->entscheidung);
        $this->assertSame($admin->id, (int) $z->entschieden_von);
        // 29.9: Erfasser bekommt dadurch KEINEN Aktenzugriff
        $this->assertFalse($ma->fresh()->canAccessCustomer($bekannt->id));
        $this->actingAs($ma)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->assertDontSee($bekannt->customer_number);
        // revisionssicher: zweite Entscheidung unmoeglich
        $this->actingAs($admin)->post(route('admin.gkv.zuordnungen.entscheiden', $z->id), ['entscheidung' => 'andere_person', 'notiz' => 'doch nicht'])->assertSessionHas('error');
        $this->expectException(\LogicException::class);
        $z->delete();
    }

    public function test_29_andere_person_und_zustaendigkeit_nur_durch_entscheidung(): void
    {
        $kasse = $this->kasse();
        $bekannt = $this->bestand($this->staff(), null, ['zip' => '99999', 'street' => 'Ganz Andere Strasse', 'email' => 'alt@example.org']);
        $ma = $this->staff();
        $this->erfassen($ma, $kasse, $this->person())->assertRedirect();
        $antrag = GkvAntrag::firstOrFail();
        $z = GkvKundenzuordnung::firstOrFail();
        $admin = $this->zustaendiger();

        $this->actingAs($admin)->post(route('admin.gkv.zuordnungen.entscheiden', $z->id), ['entscheidung' => 'andere_person', 'notiz' => 'andere Mutter laut Urkunde', 'zustaendig' => 1])
            ->assertSessionHas('success');
        $this->assertNotSame((string) $bekannt->id, (string) $antrag->fresh()->customer_id);
        $this->assertTrue($ma->fresh()->canAccessCustomer($antrag->customer_id), 'Zustaendigkeit nur durch die ausdrueckliche Entscheidung');
        $this->assertFalse($ma->fresh()->canAccessCustomer($bekannt->id));
    }

    public function test_29_7_9_partner_erfaehrt_nichts_und_bekommt_keine_kontrolle(): void
    {
        $kasse = $this->kasse();
        $partnerA = $this->partner();
        $bekannt = $this->bestand(null, $partnerA);
        $altAntrag = app(GkvAntragService::class)->anlegen(User::factory()->create(['role' => 'admin']), $bekannt, $kasse, [], null, (string) $partnerA->id);
        $partnerB = $this->partner();
        $userB = User::findOrFail($partnerB->user_id);

        $antwort = fn (array $person) => $this->actingAs($userB)->post(route('partner.gkv.erfassen'), ['krankenkasse_uuid' => $kasse->uuid, 'person' => $person]);
        $neu = $antwort($this->person(['vorname' => 'Lina', 'nachname' => 'Neumann', 'geburtsdatum' => '1985-02-02', 'email' => 'lina@example.org', 'strasse' => 'Ostweg', 'plz' => '20095']));
        $neuMeldung = $this->meldung((string) session('success'));
        $r = $antwort($this->person());
        $r->assertSessionMissing('duplikate')->assertSessionMissing('error')->assertSessionMissing('warning');
        $this->assertSame($neuMeldung, $this->meldung((string) session('success')));
        $this->assertSame(302, $neu->status());
        $this->assertSame(302, $r->status());

        $antrag = GkvAntrag::where('created_by', $userB->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame((string) $bekannt->id, (string) $antrag->customer_id, 'intern richtig zugeordnet');
        $this->assertSame((string) $partnerA->id, (string) $bekannt->fresh()->partner_id, 'Partnerzuordnung unveraendert');

        $this->actingAs($userB)->get(route('partner.gkv.show', $antrag->uuid))->assertOk()
            ->assertSee('Samira Haddad')->assertDontSee($bekannt->customer_number)->assertDontSee('0431 999999');
        $this->actingAs($userB)->get(route('partner.gkv'))->assertOk()->assertDontSee($altAntrag->vorgangsnummer)->assertDontSee($bekannt->customer_number);
        $this->actingAs($userB)->get(route('partner.gkv.show', $altAntrag->uuid))->assertNotFound();
        $this->assertNotSame(200, $this->actingAs($userB)->get(route('partner.customer', $bekannt->id))->status());

        // UUID-Raten ueber den Bestandskunden-Weg: fremd und erfunden gleich
        $fremd = $this->actingAs($userB)->post(route('partner.gkv.store'), ['kunde_uuid' => (string) $bekannt->id, 'krankenkasse_uuid' => $kasse->uuid]);
        $fremdMeldung = session('error');
        $this->actingAs($userB)->post(route('partner.gkv.store'), ['kunde_uuid' => (string) Str::uuid(), 'krankenkasse_uuid' => $kasse->uuid]);
        $this->assertSame($fremdMeldung, session('error'));
        $fremd->assertSessionHas('error');
    }

    public function test_29_partner_sieht_nur_eigene_unterlagen_am_verdeckt_zugeordneten_antrag(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staff();
        $bekannt = $this->bestand($ma);
        // Innendienst-Unterlage am Altvorgang
        $alt = app(GkvAntragService::class)->anlegen($ma, $bekannt, $kasse);
        app(GkvDokumentService::class)->hochladen($alt, $ma, [UploadedFile::fake()->createWithContent('innendienst-ausweis.pdf', GkvPdfFixture::acroform())], 'ausweis');

        $partner = $this->partner();
        $user = User::findOrFail($partner->user_id);
        $this->actingAs($user)->post(route('partner.gkv.erfassen'), ['krankenkasse_uuid' => $kasse->uuid, 'person' => $this->person()])->assertRedirect();
        $antrag = GkvAntrag::where('created_by', $user->id)->firstOrFail();
        $this->assertSame((string) $bekannt->id, (string) $antrag->customer_id);

        $this->actingAs($user)->post(route('partner.gkv.unterlagen', $antrag->uuid), ['dateien' => [UploadedFile::fake()->createWithContent('innendienst-ausweis.pdf', GkvPdfFixture::acroform())]])
            ->assertSessionHas('success');
        // gleicher Inhalt wie das fremde Dokument -> trotzdem eigene Datei (kein Hinweis per Dubletten-Abgleich)
        $eigen = GkvAntragDokument::where('antrag_id', $antrag->id)->firstOrFail();
        $this->assertSame($user->id, (int) $eigen->hinzugefuegt_von);
        $this->assertCount(0, app(GkvDokumentService::class)->wiederverwendbar($antrag, $user)->filter(fn ($d) => (int) $d->uploaded_by !== $user->id));
        $altDoc = GkvAntragDokument::where('antrag_id', $alt->id)->firstOrFail();
        $this->actingAs($user)->get(GkvDokumentService::link($altDoc, $user, true))->assertNotFound();
        $this->actingAs($user)->get(route('partner.gkv.show', $antrag->uuid))->assertOk()->assertDontSee('Weitere');
    }

    public function test_recht_kundenzuordnung_hat_keine_rolle_von_haus_aus(): void
    {
        $manager = $this->staff('manager');
        $this->actingAs($manager)->get(route('admin.gkv.zuordnungen'))->assertForbidden();
        GkvBenutzerRecht::create(['user_id' => $manager->id, 'recht' => 'gkv.manage_kundenzuordnung']);
        $this->actingAs($manager)->get(route('admin.gkv.zuordnungen'))->assertOk();
    }
}
