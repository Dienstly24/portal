<?php

namespace Tests\Feature\Gkv;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\Gkv\GkvAntragVerlauf;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Models\KundenZugriff;
use App\Models\SicherheitsAlarm;
use App\Models\User;
use App\Services\Gkv\GkvAntragPruefung;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvDokumentService;
use App\Services\Gkv\GkvErfassung;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKundenerfassungService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Folgeauftrag nach PR 456: DREI getrennte Berechtigungsbereiche.
 *
 * 1. Kundenerkennung (intern, verdeckt)
 * 2. Kundenverantwortung (nur die Verwaltung)
 * 3. Vorgangsberechtigung: der freie Mitarbeiter verfolgt und bearbeitet
 *    SEINEN Antrag - ohne jede Einsicht in die zentrale Kundenakte.
 *
 * Die Faelle sind nach den Abnahmekriterien 1-16 des Auftrags benannt und
 * pruefen aus der Rolle des Erfassers bzw. eines Angreifers.
 */
class GkvVorgangsberechtigungTest extends TestCase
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

    /** @return array<string, string> */
    private function person(array $ueber = []): array
    {
        return array_merge([
            'vorname' => 'Samira', 'nachname' => 'Haddad', 'geburtsdatum' => '1990-04-12',
            'strasse' => 'Lindenweg', 'hausnummer' => '7', 'plz' => '24103', 'ort' => 'Kiel',
            'email' => 'samira.haddad@example.org',
        ], $ueber);
    }

    /** Freier Mitarbeiter: GKV-Rechte, aber KEIN Kundenportfolio. */
    private function freier(): User
    {
        return $this->staff();
    }

    /**
     * Bestandskunde mit allem, was der Erfasser NIE sehen darf: Betreuer,
     * frueherer Antrag mit interner Notiz, altes Dokument in der Akte.
     *
     * @return array{kunde: Customer, betreuer: User, alt: GkvAntrag, dok: Document}
     */
    private function bestandMitAkte(GkvKrankenkasse $kasse, array $ueber = []): array
    {
        $betreuer = $this->staff();
        $betreuer->forceFill(['name' => 'Betreuerin Brandt'])->save();
        $vn = $ueber['vorname'] ?? 'Samira';
        $nn = $ueber['nachname'] ?? 'Haddad';
        // Gleiche Adresse wie in person(): Geburtsdatum + Name + E-Mail = eindeutig
        $u = User::factory()->create(['role' => 'customer', 'name' => $vn.' '.$nn, 'email' => $ueber['email'] ?? mb_strtolower($vn.'.'.$nn).'@example.org']);
        $k = Customer::create([
            'user_id' => $u->id, 'customer_number' => 'B-'.strtoupper(Str::random(8)),
            'first_name' => $ueber['vorname'] ?? 'Samira', 'last_name' => $ueber['nachname'] ?? 'Haddad',
            'birth_date' => $ueber['geburtsdatum'] ?? '1990-04-12',
            'address_street' => 'Lindenweg', 'address_house_number' => '7', 'address_zip' => '24103', 'address_city' => 'Kiel',
            'iban' => 'DE89370400440532013000',
        ])->fresh();
        DB::table('employee_customers')->insert(['user_id' => $betreuer->id, 'customer_id' => (string) $k->id, 'created_at' => now(), 'updated_at' => now()]);

        $alt = app(GkvAntragService::class)->anlegen($betreuer, $k, $kasse);
        app(GkvAntragService::class)->verlauf($alt, $betreuer, 'notiz', null, null, 'ALT-INTERN: Kundin hatte Beitragsrueckstand');

        $id = (string) Str::uuid();
        Storage::disk('local')->put('customers/'.$k->id.'/documents/'.$id.'.pdf', GkvPdfFixture::acroform());
        $dok = Document::create([
            'id' => $id, 'customer_id' => (string) $k->id, 'category' => 'identity',
            'file_name' => 'Alter_Ausweis_Samira_2019.pdf', 'file_path' => 'customers/'.$k->id.'/documents/'.$id.'.pdf',
            'disk' => 'local', 'visibility' => 'internal', 'uploaded_by' => $betreuer->id,
            'file_size' => 1000, 'content_hash' => hash('sha256', 'alt'), 'nachweis_typ' => 'ausweis',
        ]);

        return ['kunde' => $k, 'betreuer' => $betreuer, 'alt' => $alt->fresh(), 'dok' => $dok];
    }

    private function erfassen(User $wer, GkvKrankenkasse $kasse, array $person)
    {
        return $this->actingAs($wer)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'person' => $person]);
    }

    private function neuester(User $erfasser): GkvAntrag
    {
        return GkvAntrag::where('created_by', $erfasser->id)->latest('id')->firstOrFail();
    }

    // ------------------------------------------------------------ 1 bis 5

    public function test_abnahme_1_bis_5_freier_mitarbeiter_verfolgt_und_bearbeitet_eigenen_antrag(): void
    {
        $kasse = $this->kasse();
        $frei = $this->freier();

        // 1. komplett neuer Kunde
        $r = $this->erfassen($frei, $kasse, $this->person(['vorname' => 'Lena', 'nachname' => 'Novak', 'geburtsdatum' => '1985-02-03']));
        $antrag = $this->neuester($frei);
        $r->assertRedirect(route('admin.gkv.show', $antrag->uuid));
        $this->assertFalse($frei->canAccessCustomer($antrag->customer_id), 'Vorgangsberechtigung gibt KEINE Akteneinsicht');

        // 2. spaeter oeffnen und verfolgen (Liste + Detail)
        $this->actingAs($frei)->get(route('admin.gkv.index'))->assertOk()->assertSee($antrag->vorgangsnummer);
        $seite = $this->actingAs($frei)->get(route('admin.gkv.show', $antrag->uuid))->assertOk();
        // 3. eigene Erfassung
        $seite->assertSee('Lena')->assertSee('Novak')->assertSee('03.02.1985');
        // 5. Status - seit der UX-Vereinfachung 05.12.2026 als lesbare
        // Bezeichnung (GkvAntrag::STATUS_TEXT) statt als interner Schluessel
        $seite->assertSee('Entwurf');

        // 4. eigene Anhaenge hochladen und sehen
        $this->actingAs($frei)->post(route('admin.gkv.unterlagen', $antrag->uuid), [
            'dateien' => [UploadedFile::fake()->createWithContent('mein_ausweis.pdf', GkvPdfFixture::acroform())], 'dokumenttyp' => 'ausweis',
        ])->assertSessionHas('success');
        $this->actingAs($frei)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->assertSee('mein_ausweis.pdf');

        // Bearbeiten im Rahmen der Rechte: Antragsdaten
        $this->actingAs($frei)->post(route('admin.gkv.daten', $antrag->uuid), ['beginn_datum' => now()->addMonth()->format('Y-m-d'), 'person' => $this->person(['vorname' => 'Lena', 'nachname' => 'Novak-Berg', 'geburtsdatum' => '1985-02-03'])])
            ->assertSessionHas('success');
        $this->assertSame('Novak-Berg', $antrag->fresh()->erfassung['nachname']);
        // Status weiterfuehren
        $this->actingAs($frei)->post(route('admin.gkv.status', $antrag->uuid), ['status' => 'bereit'])->assertSessionHasNoErrors();
    }

    // ----------------------------------------------------------- 6 bis 11

    public function test_abnahme_6_bis_11_verdeckt_erkannt_ohne_jeden_einblick_in_die_akte(): void
    {
        $kasse = $this->kasse();
        $b = $this->bestandMitAkte($kasse);
        $frei = $this->freier();
        $zustaendigVorher = DB::table('employee_customers')->where('customer_id', (string) $b['kunde']->id)->pluck('user_id')->all();
        $stammVorher = $b['kunde']->fresh()->only(['first_name', 'last_name', 'birth_date', 'iban', 'partner_id', 'acquired_by', 'created_by', 'address_street']);

        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $antrag = $this->neuester($frei);

        // 10. intern erkannt: der Antrag laeuft unter dem Bestandskunden
        $this->assertSame((string) $b['kunde']->id, (string) $antrag->customer_id);
        $this->assertSame(1, Customer::where('birth_date', '1990-04-12')->count(), 'kein Duplikat');

        // Innendienst haengt den ALTEN Nachweis an, schreibt intern + Rueckmeldung
        $admin = User::factory()->create(['role' => 'admin']);
        app(GkvDokumentService::class)->zuordnen($antrag, $admin, (string) $b['dok']->id, 'ausweis');
        app(GkvAntragService::class)->statusWechseln($antrag->fresh(), 'bereit', $admin, 'INTERN-NEU: Bestandskundin, siehe Altvorgang');
        $this->actingAs($admin)->post(route('admin.gkv.rueckmeldung', $antrag->uuid), ['text' => 'Bitte die Rueckseite des Ausweises nachreichen.'])->assertSessionHas('success');

        $html = $this->actingAs($frei)->get(route('admin.gkv.show', $antrag->uuid))->assertOk()->getContent();
        // 5. Fortschritt + an ihn gerichtete Rueckmeldung
        // (Statusbezeichnungen lesbar seit UX 05.12.2026, Schluessel entwurf -> bereit)
        $this->assertStringContainsString('Entwurf → Bereit zur Prüfung', $html);
        $this->assertStringContainsString('Bitte die Rueckseite des Ausweises nachreichen.', $html);
        // 6. kein Weg zur Akte, keine Kundennummer
        $this->assertStringNotContainsString(route('admin.customer', $b['kunde']->id), $html);
        $this->assertStringNotContainsString($b['kunde']->customer_number, $html);
        $this->assertStringNotContainsString((string) $b['kunde']->id, $html);
        // 7. keine frueheren Antraege
        $this->assertStringNotContainsString($b['alt']->vorgangsnummer, $html);
        // 8. keine alten Dokumente (auch nicht als Name oder Anzahl)
        $this->assertStringNotContainsString('Alter_Ausweis_Samira_2019.pdf', $html);
        $this->assertStringNotContainsString('vom Innendienst ergänzt', $html);
        // 9. keine internen Notizen, kein Betreuer, keine Bestandsdaten
        $this->assertStringNotContainsString('INTERN-NEU', $html);
        $this->assertStringNotContainsString('ALT-INTERN', $html);
        $this->assertStringNotContainsString('Betreuerin Brandt', $html);
        $this->assertStringNotContainsString('0532013000', $html);
        $this->assertStringNotContainsString('Kundenzuordnung (intern)', $html);
        $this->assertStringNotContainsString('Kassen-Postfach', $html);

        // 6. Akte direkt: kein Zugriff
        $this->assertContains($this->actingAs($frei)->get(route('admin.customer', $b['kunde']->id))->status(), [403, 404]);
        // 7. frueherer Antrag direkt: 404
        $this->actingAs($frei)->get(route('admin.gkv.show', $b['alt']->uuid))->assertNotFound();
        // 8. altes Dokument: weder ueber die Dokumentenroute noch ueber den Anhang-Link
        $this->assertContains($this->actingAs($frei)->get(route('admin.documents.download', $b['dok']->id))->status(), [403, 404]);
        $fremd = GkvAntragDokument::where('antrag_id', $antrag->id)->where('document_id', $b['dok']->id)->firstOrFail();
        $this->actingAs($frei)->get(URL::temporarySignedRoute('gkv.anhang.datei', now()->addMinutes(5), ['anhang' => $fremd->id, 'u' => $frei->id]))->assertNotFound();
        // Suche im Kundenstamm liefert nichts
        $this->actingAs($frei)->getJson(route('admin.customers.search', ['q' => 'Haddad']))->assertDontSee($b['kunde']->customer_number);

        // 11. Zustaendigkeit und Stammdaten unveraendert
        $this->assertSame($zustaendigVorher, DB::table('employee_customers')->where('customer_id', (string) $b['kunde']->id)->pluck('user_id')->all());
        $this->assertSame($stammVorher, $b['kunde']->fresh()->only(array_keys($stammVorher)));
        $this->assertNotSame((int) $frei->id, (int) $b['kunde']->fresh()->acquired_by);
    }

    public function test_erfasser_kann_fremde_anhaenge_weder_uebernehmen_pruefen_noch_entfernen(): void
    {
        $kasse = $this->kasse();
        $b = $this->bestandMitAkte($kasse);
        $frei = $this->freier();
        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $antrag = $this->neuester($frei);
        $admin = User::factory()->create(['role' => 'admin']);
        $fremd = app(GkvDokumentService::class)->zuordnen($antrag, $admin, (string) $b['dok']->id, 'ausweis');

        // Uebernehmen haette die erkannten Werte des ALTEN Nachweises (Bestandsdaten) in seine Erfassung kopiert
        foreach ([
            ['admin.gkv.unterlagen.uebernehmen', ['felder' => ['nachname']]],
            ['admin.gkv.unterlagen.entfernen', []],
            ['admin.gkv.unterlagen.pruefen', ['status' => 'geprueft', 'dokumenttyp' => 'ausweis']],
        ] as [$route, $daten]) {
            $this->actingAs($frei)->post(route($route, [$antrag->uuid, $fremd->id]), $daten)->assertSessionHas('error');
        }
        $this->assertNull($fremd->fresh()->entfernt_at);
        $this->assertSame('ungeprueft', $fremd->fresh()->status);
        // Zuordnen eines Akten-Dokuments per manipulierter ID
        $this->actingAs($frei)->post(route('admin.gkv.unterlagen.zuordnen', $antrag->uuid), ['document_id' => (string) $b['dok']->id])
            ->assertSessionHas('error', 'Dokument nicht gefunden.');
        // Wiederverwendung zeigt ihm keine Akten-Dokumente
        $this->assertCount(0, app(GkvDokumentService::class)->wiederverwendbar($antrag, $frei));
        $this->assertGreaterThan(0, KundenZugriff::where('user_id', $frei->id)->where('aktion', 'fremdzugriff')->count());
    }

    public function test_kein_kassen_schriftverkehr_und_keine_rueckmeldung_durch_den_erfasser(): void
    {
        $kasse = $this->kasse();
        $this->bestandMitAkte($kasse);
        $frei = $this->freier();
        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $antrag = $this->neuester($frei);

        $this->actingAs($frei)->post(route('admin.gkv.antworten', $antrag->uuid), ['an' => 'kasse@example.org', 'betreff' => 'x', 'text' => 'y'])->assertNotFound();
        Mail::assertNothingSent();
        $this->actingAs($frei)->post(route('admin.gkv.rueckmeldung', $antrag->uuid), ['text' => 'selbst'])->assertSessionHas('error');
        $this->assertSame(0, GkvAntragVerlauf::where('antrag_id', $antrag->id)->where('fuer_erfasser', true)->count());
    }

    // ------------------------------------------------------------------ 12

    public function test_abnahme_12_anderer_mitarbeiter_und_anderer_partner_haben_keinen_zugriff(): void
    {
        $kasse = $this->kasse();
        $frei = $this->freier();
        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $antrag = $this->neuester($frei);

        $kollege = $this->freier();
        $this->actingAs($kollege)->get(route('admin.gkv.show', $antrag->uuid))->assertNotFound();
        $this->actingAs($kollege)->post(route('admin.gkv.status', $antrag->uuid), ['status' => 'bereit'])->assertNotFound();
        $this->actingAs($kollege)->post(route('admin.gkv.unterlagen', $antrag->uuid), ['dateien' => [UploadedFile::fake()->createWithContent('x.pdf', GkvPdfFixture::acroform())]])->assertNotFound();

        $p = $this->partner();
        $this->actingAs($p->user)->get(route('partner.gkv.show', $antrag->uuid))->assertNotFound();
        $this->actingAs($p->user)->getJson(route('api.partner.gkv.antrag', $antrag->uuid))->assertNotFound();
        $this->actingAs($p->user)->post(route('partner.gkv.unterlagen', $antrag->uuid), ['dateien' => [UploadedFile::fake()->createWithContent('x.pdf', GkvPdfFixture::acroform())]])->assertNotFound();
        // Rollen-Middleware: Partner/Kunde kommen gar nicht in die Beraterwelt (Umleitung bzw. 403)
        $this->assertContains($this->actingAs($p->user)->get(route('admin.gkv.show', $antrag->uuid))->status(), [302, 403]);
        $kunde = User::factory()->create(['role' => 'customer']);
        $this->assertContains($this->actingAs($kunde)->get(route('admin.gkv.show', $antrag->uuid))->status(), [302, 403]);
        $this->assertSame('entwurf', $antrag->fresh()->status);
        $this->assertSame(0, GkvAntragDokument::where('antrag_id', $antrag->id)->count());
    }

    /** Rollen-Matrix ueber die schreibenden Endpunkte: niemand ausser Berechtigten aendert etwas. */
    public function test_rollen_matrix_aller_antrags_endpunkte(): void
    {
        $kasse = $this->kasse();
        $frei = $this->freier();
        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $antrag = $this->neuester($frei);
        $endpunkte = [
            ['get', 'admin.gkv.show', []],
            ['post', 'admin.gkv.status', ['status' => 'bereit']],
            ['post', 'admin.gkv.zuweisen', ['user_id' => $frei->id]],
            ['post', 'admin.gkv.daten', ['beginn_datum' => '2027-01-01']],
            ['post', 'admin.gkv.pdf', []],
            ['post', 'admin.gkv.senden', []],
            ['post', 'admin.gkv.antworten', ['an' => 'a@example.org', 'betreff' => 'b', 'text' => 'c']],
            ['post', 'admin.gkv.rueckmeldung', ['text' => 'x']],
            ['post', 'admin.gkv.unterlagen.zuordnen', ['document_id' => (string) Str::uuid()]],
        ];
        $rollen = [
            'kollege ohne Bezug' => [$this->freier(), [404]],
            'support ohne GKV-Recht' => [$this->staffOhneRechte('support'), [403, 404]],
            'partner' => [$this->partner()->user, [302, 403]],
            'kunde' => [User::factory()->create(['role' => 'customer']), [302, 403]],
        ];
        foreach ($rollen as $name => [$wer, $erwartet]) {
            foreach ($endpunkte as [$methode, $route, $daten]) {
                $status = $this->actingAs($wer)->{$methode}(route($route, $antrag->uuid), $daten)->status();
                $this->assertContains($status, $erwartet, "$name -> $route lieferte $status");
            }
        }
        $this->assertSame('entwurf', $antrag->fresh()->status);
        $this->assertSame(0, GkvAntragVerlauf::where('antrag_id', $antrag->id)->where('aktion', '!=', 'angelegt')->count());
    }

    // ------------------------------------------------------------------ 13

    public function test_abnahme_13_manipulierte_uuids_und_urls_geben_keinen_zugriff(): void
    {
        $kasse = $this->kasse();
        $b = $this->bestandMitAkte($kasse);
        $frei = $this->freier();
        $this->erfassen($frei, $kasse, $this->person(['vorname' => 'Lena', 'nachname' => 'Novak', 'geburtsdatum' => '1985-02-03']))->assertRedirect();
        $eigen = $this->neuester($frei);

        // Unbekannte und fremde UUID: dieselbe Antwort (404)
        $this->actingAs($frei)->get(route('admin.gkv.show', (string) Str::uuid()))->assertNotFound();
        $this->actingAs($frei)->get(route('admin.gkv.show', $b['alt']->uuid))->assertNotFound();
        $this->actingAs($frei)->get('/admin/gkv/antrag/'.$b['alt']->id)->assertNotFound();
        $this->actingAs($frei)->get('/admin/gkv/antrag/..%2F'.$b['alt']->uuid)->assertNotFound();

        // Bestandskunden-ID im Formular: gleiche Meldung wie eine erfundene ID
        $m1 = $this->actingAs($frei)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'customer_id' => (string) $b['kunde']->id])->getSession()->get('error');
        $m2 = $this->actingAs($frei)->post(route('admin.gkv.store'), ['krankenkasse_id' => $kasse->id, 'customer_id' => (string) Str::uuid()])->getSession()->get('error');
        $this->assertSame('Kunde nicht gefunden.', $m1);
        $this->assertSame($m1, $m2);
        $vorschau = $this->actingAs($frei)->get(route('admin.gkv.create', ['kunde' => (string) $b['kunde']->id]))->assertOk();
        $vorschau->assertDontSee('Haddad')->assertDontSee($b['kunde']->customer_number);

        // PDF-Download des fremden Antrags: weder mit fremdem noch mit eigenem Nutzer im Link
        $altPdf = Document::create(['id' => (string) Str::uuid(), 'customer_id' => (string) $b['kunde']->id, 'category' => 'other', 'file_name' => 'alt.pdf',
            'file_path' => 'x/alt.pdf', 'disk' => 'local', 'visibility' => 'internal', 'file_size' => 1]);
        $b['alt']->forceFill(['pdf_dokument_id' => $altPdf->id])->save();
        $this->actingAs($frei)->get(URL::temporarySignedRoute('gkv.dokument.datei', now()->addMinutes(5), ['dokument' => $altPdf->id, 'u' => $frei->id]))->assertNotFound();
        $this->actingAs($frei)->get(URL::temporarySignedRoute('gkv.dokument.datei', now()->addMinutes(5), ['dokument' => $altPdf->id, 'u' => $b['betreuer']->id]))->assertForbidden();
        $this->actingAs($frei)->get(route('gkv.dokument.datei', ['dokument' => $altPdf->id, 'u' => $frei->id]))->assertForbidden(); // ohne Signatur

        // Anhang-ID eines fremden Antrags an den EIGENEN Antrag gehaengt
        $fremd = app(GkvDokumentService::class)->zuordnen($b['alt'], $b['betreuer'], (string) $b['dok']->id, 'ausweis');
        $this->actingAs($frei)->post(route('admin.gkv.unterlagen.entfernen', [$eigen->uuid, $fremd->id]))->assertSessionHas('error');
        $this->actingAs($frei)->get(URL::temporarySignedRoute('gkv.anhang.datei', now()->addMinutes(5), ['anhang' => $fremd->id, 'u' => $frei->id]))->assertNotFound();
        $this->assertNull($fremd->fresh()->entfernt_at);
        $this->assertGreaterThanOrEqual(3, KundenZugriff::where('user_id', $frei->id)->where('aktion', 'fremdzugriff')->count());
    }

    // ------------------------------------------------------------------ 14

    public function test_abnahme_14_neu_verdeckt_und_pruefung_sind_von_aussen_nicht_unterscheidbar(): void
    {
        $kasse = $this->kasse();
        // verdeckt eindeutig
        $this->bestandMitAkte($kasse);
        // unsicher: zwei Bestandskunden mit gleichem Geburtsdatum und aehnlichem Namen
        $this->bestandMitAkte($kasse, ['vorname' => 'Carla', 'nachname' => 'Weber', 'geburtsdatum' => '1977-07-07']);
        $this->bestandMitAkte($kasse, ['vorname' => 'Carla', 'nachname' => 'Webers', 'geburtsdatum' => '1977-07-07', 'email' => 'c.webers@example.org']);

        $faelle = [
            'neu' => $this->person(['vorname' => 'Lena', 'nachname' => 'Novak', 'geburtsdatum' => '1985-02-03', 'email' => 'lena.novak@example.org']),
            'verdeckt' => $this->person(),
            'pruefung' => $this->person(['vorname' => 'Carla', 'nachname' => 'Weber', 'geburtsdatum' => '1977-07-07', 'email' => 'carla.privat@example.org']),
        ];
        $spuren = [];
        foreach ($faelle as $art => $person) {
            $frei = $this->freier();
            $r = $this->erfassen($frei, $kasse, $person);
            $antrag = $this->neuester($frei);
            $seite = $this->actingAs($frei)->get(route('admin.gkv.show', $antrag->uuid));
            preg_match_all('/<h3[^>]*>(.*?)<\/h3>/s', (string) $seite->getContent(), $karten);
            $spuren[$art] = [
                'status' => $r->status(),
                'ziel' => str_replace($antrag->uuid, 'UUID', (string) $r->headers->get('Location')),
                'meldung' => preg_replace('/GKV-\d{4}-\d{5}/', 'GKV-X', (string) $r->getSession()->get('success')),
                'fehler' => $r->getSession()->get('error'),
                'warnung' => $r->getSession()->get('warning'),
                'seite' => $seite->status(),
                'karten' => $karten[1],
                'antrag_status' => $antrag->status,
                'akte' => $frei->canAccessCustomer($antrag->customer_id),
            ];
        }
        // intern tatsaechlich drei verschiedene Wege ...
        $this->assertEqualsCanonicalizing(['neu', 'bestand_automatisch', 'pruefung'], GkvKundenzuordnung::pluck('art')->all());
        // ... von aussen identisch
        $this->assertSame($spuren['neu'], $spuren['verdeckt']);
        $this->assertSame($spuren['neu'], $spuren['pruefung']);
        $this->assertFalse($spuren['neu']['akte']);
    }

    public function test_abnahme_14_antwortzeit_gleicht_sich_an_auch_bei_fehlern(): void
    {
        config(['dienstly24.gkv_erfassung.mindestdauer_ms' => 300]);
        $kasse = $this->kasse();
        $this->bestandMitAkte($kasse);
        $svc = app(GkvKundenerfassungService::class);
        $mess = function (callable $f): float {
            $t = hrtime(true);
            try {
                $f();
            } catch (GkvFehler) {
            }

            return (hrtime(true) - $t) / 1e6;
        };
        $neu = $mess(fn () => $svc->erfassen($this->freier(), GkvErfassung::normalisiere($this->person(['vorname' => 'Lena', 'nachname' => 'Novak', 'geburtsdatum' => '1985-02-03'])), $kasse));
        $verdeckt = $mess(fn () => $svc->erfassen($this->freier(), GkvErfassung::normalisiere($this->person()), $kasse));
        $fehler = $mess(fn () => $svc->erfassen($this->freier(), GkvErfassung::normalisiere($this->person()), $this->kasse(['vermittler_id' => null])));
        $bestandFremd = $mess(fn () => $svc->mitBestandskunde($this->freier(), (string) Str::uuid(), $kasse));

        foreach (compact('neu', 'verdeckt', 'fehler', 'bestandFremd') as $art => $ms) {
            $this->assertGreaterThanOrEqual(300, $ms, "$art war schneller als die Mindestdauer");
        }
        $this->assertLessThan(120, abs($neu - $verdeckt), "neu {$neu} ms gegen verdeckt {$verdeckt} ms");
        $this->assertSame(2, GkvKundenzuordnung::count());
    }

    public function test_serien_erfassung_wird_gebremst_und_meldet_verdeckte_treffer_an_die_admins(): void
    {
        config(['dienstly24.gkv_erfassung.pro_minute' => 3, 'dienstly24.sicherheit.verdeckte_treffer_anzahl' => 2]);
        $kasse = $this->kasse();
        User::factory()->create(['role' => 'admin']);
        $this->bestandMitAkte($kasse);
        $this->bestandMitAkte($kasse, ['vorname' => 'Omar', 'nachname' => 'Saleh', 'geburtsdatum' => '1969-11-30']);
        $frei = $this->freier();

        $this->erfassen($frei, $kasse, $this->person())->assertRedirect();
        $this->assertSame(0, SicherheitsAlarm::where('typ', 'verdeckte_treffer')->count());
        $r = $this->erfassen($frei, $kasse, $this->person(['vorname' => 'Omar', 'nachname' => 'Saleh', 'geburtsdatum' => '1969-11-30', 'email' => 'omar.saleh@example.org']));
        $r->assertRedirect()->assertSessionHas('success');
        $alarm = SicherheitsAlarm::where('typ', 'verdeckte_treffer')->firstOrFail();
        $this->assertSame((int) $frei->id, (int) $alarm->user_id);
        $this->assertStringNotContainsString('Haddad', json_encode($alarm->details));

        $this->erfassen($frei, $kasse, $this->person(['vorname' => 'Lena', 'nachname' => 'Novak', 'geburtsdatum' => '1985-02-03']))->assertRedirect();
        // vierte Erfassung in der Minute: gebremst - unabhaengig vom Ergebnis
        $this->erfassen($frei, $kasse, $this->person(['vorname' => 'Neu', 'nachname' => 'Person', 'geburtsdatum' => '2000-01-01']))->assertStatus(429);
        $this->assertSame(3, GkvAntrag::where('created_by', $frei->id)->count());
    }

    // ------------------------------------------------------------------ 15

    public function test_abnahme_15_abgelaufene_dokumente_werden_nie_wieder_bestaetigt(): void
    {
        $kasse = $this->kasse(['config' => ['unterlagen' => [['typ' => 'ausweis', 'regel' => 'immer']]]]);
        $b = $this->bestandMitAkte($kasse);
        $b['dok']->forceFill(['gueltig_bis' => now()->subDays(3)->format('Y-m-d')])->save();
        $admin = User::factory()->create(['role' => 'admin']);
        $antrag = app(GkvAntragService::class)->anlegen($admin, $b['kunde'], $kasse);
        $svc = app(GkvDokumentService::class);

        // wiederverwendet -> ungeprueft, mit Warnung
        $a = $svc->zuordnen($antrag, $admin, (string) $b['dok']->id, 'ausweis');
        $this->assertSame('ungeprueft', $a->status);
        $this->assertNotEmpty(array_filter(GkvDokumentService::warnungen($b['dok']->fresh(), 'ausweis'), fn ($w) => str_contains($w, 'abgelaufen')));

        // nicht bestaetigbar: weder ohne Datum noch mit einem NEUEN, spaeteren Datum
        foreach ([[], ['gueltig_bis' => now()->addYears(5)->format('Y-m-d')]] as $extra) {
            try {
                $svc->pruefen($antrag->fresh(), $admin, $a->id, ['status' => 'geprueft', 'dokumenttyp' => 'ausweis'] + $extra);
                $this->fail('abgelaufenes Dokument wurde bestaetigt');
            } catch (GkvFehler) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('ungeprueft', $a->fresh()->status);
        $this->assertSame(now()->subDays(3)->format('Y-m-d'), $b['dok']->fresh()->gueltig_bis->format('Y-m-d'), 'urspruengliche Gueltigkeit bleibt');

        // Entfernen und erneut zuordnen macht es nicht gueltig
        $svc->entfernen($antrag->fresh(), $admin, $a->id);
        $a2 = $svc->zuordnen($antrag->fresh(), $admin, (string) $b['dok']->id, 'ausweis');
        $this->assertSame('ungeprueft', $a2->status);
        // in einem ANDEREN Antrag ebenso
        $zweiter = app(GkvAntragService::class)->anlegen($admin, $b['kunde'], $this->kasse());
        $a3 = $svc->zuordnen($zweiter, $admin, (string) $b['dok']->id, 'ausweis');
        $this->assertSame('ungeprueft', $a3->status);
        $this->assertFalse(GkvAntragPruefung::fuer($antrag->fresh())['vollstaendig']);

        // ein GUELTIGES Dokument wird geprueft - und das ist protokolliert
        $neu = $svc->hochladen($antrag->fresh(), $admin, [UploadedFile::fake()->createWithContent('neu.pdf', GkvPdfFixture::acroform())], 'ausweis')[0];
        $this->assertSame('ungeprueft', $neu->status, 'hochgeladen ist nicht geprueft');
        $svc->pruefen($antrag->fresh(), $admin, $neu->id, ['status' => 'geprueft', 'dokumenttyp' => 'ausweis', 'gueltig_bis' => now()->addYears(2)->format('Y-m-d'), 'mitsenden' => true]);
        $this->assertSame('geprueft', $neu->fresh()->status);
        $this->assertSame((int) $admin->id, (int) $neu->fresh()->geprueft_von);
        $this->assertTrue(KundenZugriff::where('user_id', $admin->id)->where('aktion', 'pruefen')->where('gkv_antrag_id', $antrag->id)->exists());
        $this->assertTrue(GkvAntragVerlauf::where('antrag_id', $antrag->id)->where('notiz', 'like', '%Geprüft%')->exists()
            || GkvAntragVerlauf::where('antrag_id', $antrag->id)->where('notiz', 'like', 'Anhang #'.$neu->id.'%')->exists());

        // laeuft ein geprueftes Dokument spaeter ab, ist der Antrag wieder offen
        Document::whereKey($neu->document_id)->update(['gueltig_bis' => now()->subDay()->format('Y-m-d')]);
        $p = GkvAntragPruefung::fuer($antrag->fresh());
        $this->assertFalse($p['vollstaendig']);
        $this->assertNotEmpty(array_filter($p['probleme'], fn ($x) => str_contains($x, 'abgelaufen')));
    }

    // ------------------------------------------------------------------ 16

    public function test_abnahme_16_doppelte_erfassung_derselben_person_ergibt_keinen_zweiten_kunden(): void
    {
        $kasse = $this->kasse();
        $eins = $this->freier();
        $zwei = $this->freier();
        $vorher = Customer::count();

        $this->erfassen($eins, $kasse, $this->person())->assertRedirect();
        $this->erfassen($zwei, $kasse, $this->person())->assertRedirect();

        $this->assertSame($vorher + 1, Customer::count());
        $this->assertSame((string) $this->neuester($eins)->customer_id, (string) $this->neuester($zwei)->customer_id);
        // keiner bekommt dadurch Akteneinsicht
        $this->assertFalse($zwei->canAccessCustomer($this->neuester($zwei)->customer_id));
        $this->actingAs($zwei)->get(route('admin.gkv.show', $this->neuester($eins)->uuid))->assertNotFound();

        // Unsicher (andere E-Mail, sonst gleich): vorlaeufiger Datensatz MIT
        // offener interner Pruefung - kontrolliert, nie still ein zweiter Kunde
        $drei = $this->freier();
        $this->erfassen($drei, $kasse, $this->person(['email' => 'andere@example.org']))->assertRedirect();
        $z = GkvKundenzuordnung::where('antrag_id', $this->neuester($drei)->id)->firstOrFail();
        $this->assertSame('pruefung', $z->art);
        $this->assertSame('offen', $z->status);
    }

    public function test_abnahme_16_gleichzeitige_erfassung_wartet_auf_die_sperre(): void
    {
        config(['dienstly24.gkv_erfassung.sperre_warten_s' => 1]);
        $kasse = $this->kasse();
        $frei = $this->freier();
        $erfassung = GkvErfassung::normalisiere($this->person());
        $vorher = Customer::count();

        // Eine andere Anfrage haelt gerade die Sperre fuer dieses Geburtsdatum
        $sperre = Cache::lock('gkv-erfassung:'.sha1((string) $erfassung['geburtsdatum']), 30);
        $this->assertTrue($sperre->get());
        try {
            app(GkvKundenerfassungService::class)->erfassen($frei, $erfassung, $kasse);
            $this->fail('Erfassung lief an der Sperre vorbei');
        } catch (GkvFehler $e) {
            $this->assertStringContainsString('erneut absenden', $e->getMessage());
        } finally {
            $sperre->release();
        }
        $this->assertSame($vorher, Customer::count(), 'nichts angelegt, solange die Sperre gehalten wird');

        // danach laeuft sie normal
        app(GkvKundenerfassungService::class)->erfassen($frei, $erfassung, $kasse);
        $this->assertSame($vorher + 1, Customer::count());
    }
}
