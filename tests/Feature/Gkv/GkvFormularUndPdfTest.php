<?php

namespace Tests\Feature\Gkv;

use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class GkvFormularUndPdfTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['dienstly24.vermittler_id_default' => 'D24-TEST']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function fassung($kasse, User $admin, ?array $mapping = null): GkvFormularVersion
    {
        $svc = app(GkvFormularService::class);
        $f = $svc->formular($kasse, 'mitgliedsantrag', 'Mitgliedsantrag', $admin);

        return $svc->neueVersion($f, GkvPdfFixture::acroform(), $mapping ?? GkvPdfFixture::mapping(), 'acroform', $admin);
    }

    public function test_fassung_ohne_bestandenen_test_ist_nicht_aktivierbar(): void
    {
        $admin = $this->admin();
        $v = $this->fassung($this->kasse(), $admin);
        $svc = app(GkvFormularService::class);

        try {
            $svc->aktivieren($v, $admin);
            $this->fail('Aktivierung ohne Test muss scheitern');
        } catch (GkvFehler) {
        }
        $svc->testErfassen($v, $admin, 'fehler', 'Datum verrutscht');
        $this->expectException(GkvFehler::class);
        $svc->aktivieren($v, $admin);
    }

    public function test_probelauf_test_ok_aktiviert_und_neuer_antrag_friert_fassung_ein(): void
    {
        $admin = $this->admin();
        $kasse = $this->kasse();
        $svc = app(GkvFormularService::class);
        $v1 = $this->fassung($kasse, $admin);

        $probe = $svc->probelauf($v1);
        $this->assertStringContainsString('(Mustermann) Tj', $probe['pdf']);
        $svc->testErfassen($v1, $admin, 'ok', null, $probe['leere_felder']);
        $svc->aktivieren($v1, $admin);

        $ma = $this->staff();
        $antrag = app(GkvAntragService::class)->anlegen($ma, $this->kunde($ma), $kasse);
        $this->assertSame($v1->id, $antrag->pdf_vorlage_id);

        // Neue Fassung aktivieren: der laufende Antrag behaelt v1
        $v2 = $svc->neueVersion($v1->formular, GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $admin);
        $svc->testErfassen($v2, $admin, 'ok', null);
        $svc->aktivieren($v2, $admin);
        $this->assertSame($v1->id, $antrag->fresh()->pdf_vorlage_id);

        $this->expectException(LogicException::class);
        $antrag->pdf_vorlage_id = $v2->id;
        $antrag->save();
    }

    public function test_fassung_ist_unveraenderlich_und_mapping_wird_geprueft(): void
    {
        $admin = $this->admin();
        $kasse = $this->kasse();
        $v = $this->fassung($kasse, $admin);
        try {
            $v->field_mapping = ['felder' => []];
            $v->save();
            $this->fail('Mapping einer Fassung darf sich nicht aendern');
        } catch (LogicException) {
        }

        $this->expectException(GkvFehler::class);
        $this->fassung($kasse, $admin, ['felder' => [['quelle' => 'kunde.nachname', 'acro' => 'Unbekannt']]]);
    }

    public function test_nur_admin_pflegt_formulare(): void
    {
        $this->expectException(GkvFehler::class);
        app(GkvFormularService::class)->formular($this->kasse(), 'mitgliedsantrag', 'X', $this->staff('manager'));
    }

    public function test_antrags_pdf_wird_internes_dokument_mit_familie_und_verlauf(): void
    {
        $admin = $this->admin();
        $kasse = $this->kasse();
        $svc = app(GkvFormularService::class);
        $v = $this->fassung($kasse, $admin, ['felder' => array_merge(GkvPdfFixture::mapping()['felder'], [
            ['quelle' => 'kunde.iban', 'pos' => ['seite' => 0, 'x' => 50, 'y' => 400, 'w' => 200, 'h' => 12]],
        ])]);
        $svc->testErfassen($v, $admin, 'ok', null);
        $svc->aktivieren($v, $admin);

        $ma = $this->staff();
        $kunde = $this->kunde($ma);
        $kunde->user->update(['name' => 'Yusuf Al Rahman']);
        $kunde->forceFill(['birth_date' => '1980-02-03', 'gender' => 'male', 'iban' => 'DE02120300000000202051'])->save();
        CustomerFamily::create(['customer_id' => $kunde->id, 'name' => 'Lina Al Rahman', 'relation' => 'Tochter', 'birth_date' => '2015-01-01']);
        CustomerFamily::create(['customer_id' => $kunde->id, 'name' => 'Sara Al Rahman', 'relation' => 'Ehefrau', 'birth_date' => '1984-01-01']);

        $antrag = app(GkvAntragService::class)->anlegen($ma, $kunde, $kasse, ['familienversicherung' => 'ja']);
        $r = app(GkvAntragPdfService::class)->erzeugen($antrag, $ma);

        $doc = Document::findOrFail($r['dokument']->id);
        $this->assertSame('internal', $doc->visibility);
        $this->assertSame((string) $kunde->id, (string) $doc->customer_id);
        $pdf = Storage::disk('local')->get($doc->file_path);
        $this->assertStringContainsString('(Al Rahman) Tj', $pdf, 'Namenspartikel gehoert zum Nachnamen');
        $this->assertStringContainsString('(Lina) Tj', $pdf, 'Kind aus der Familie');
        $this->assertStringNotContainsString('(Sara) Tj', $pdf, 'Ehefrau ist kein Kind');
        $this->assertSame(['antrag.beginn'], $r['leere_felder']);
        $this->assertSame($doc->id, $antrag->fresh()->pdf_dokument_id);
        $this->assertTrue($antrag->verlauf()->where('aktion', 'pdf_erzeugt')->exists());
        $this->assertTrue(KundenZugriff::where('aktion', 'view_iban')->where('customer_id', $kunde->id)->exists(), 'IBAN-Zugriff protokolliert');
    }

    public function test_ohne_freigegebenes_formular_kein_pdf(): void
    {
        $ma = $this->staff();
        $antrag = app(GkvAntragService::class)->anlegen($ma, $this->kunde($ma), $this->kasse());
        $this->expectException(GkvFehler::class);
        app(GkvAntragPdfService::class)->erzeugen($antrag, $ma);
    }
}
