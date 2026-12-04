<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragVerlauf;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class GkvAntragLebenszyklusTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private GkvAntragService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dienstly24.vermittler_id_default' => 'D24-TEST']);
        $this->service = app(GkvAntragService::class);
    }

    private function antrag(?User $m = null): GkvAntrag
    {
        $m ??= $this->staff();

        return $this->service->anlegen($m, $this->kunde($m), $this->kasse(), ['versicherungsart' => 'pflicht']);
    }

    public function test_voller_weg_bis_abgeschlossen_mit_verlauf_und_genehmiger(): void
    {
        $m = $this->staff();
        $a = $this->antrag($m);
        $this->assertSame('entwurf', $a->status);
        $this->assertMatchesRegularExpression('/^GKV-\d{4}-00001$/', $a->vorgangsnummer);

        foreach (['bereit', 'in_pruefung', 'genehmigt', 'versendet', 'bestaetigt', 'abgeschlossen'] as $s) {
            $a = $this->service->statusWechseln($a, $s, $m);
        }
        $this->assertSame('abgeschlossen', $a->status);
        $this->assertSame($m->id, $a->approved_by);
        $this->assertNotNull($a->bestaetigt_at);
        // angelegt + 6 Statuswechsel
        $this->assertSame(7, GkvAntragVerlauf::where('antrag_id', $a->id)->count());
    }

    public function test_unerlaubter_sprung_wird_abgelehnt(): void
    {
        $m = $this->staff();
        $a = $this->antrag($m);
        $this->expectException(GkvFehler::class);
        $this->service->statusWechseln($a, 'versendet', $m);
    }

    public function test_versand_fehlgeschlagen_und_neuer_versuch(): void
    {
        $m = $this->staff();
        $a = $this->antrag($m);
        foreach (['bereit', 'in_pruefung', 'genehmigt', 'versand_fehlgeschlagen', 'genehmigt', 'versendet'] as $s) {
            $a = $this->service->statusWechseln($a, $s, $m);
        }
        $this->assertSame('versendet', $a->status);
    }

    public function test_ablehnung_ohne_begruendung_scheitert_mit_begruendung_nicht(): void
    {
        $m = $this->staff();
        $a = $this->antrag($m);
        foreach (['bereit', 'in_pruefung', 'genehmigt', 'versendet'] as $s) {
            $a = $this->service->statusWechseln($a, $s, $m);
        }
        try {
            $this->service->statusWechseln($a, 'abgelehnt', $m, '   ');
            $this->fail('Ablehnung ohne Begruendung wurde gespeichert.');
        } catch (GkvFehler) {
        }
        $a = $this->service->statusWechseln($a, 'abgelehnt', $m, 'Vorversicherung fehlt');
        $this->assertSame('Vorversicherung fehlt', $a->abgelehnt_grund);
    }

    public function test_zurueckziehen_nur_admin_mit_begruendung_und_nicht_aus_endzustand(): void
    {
        $m = $this->staff();
        $admin = $this->staff('admin');
        $a = $this->antrag($m);

        try {
            $this->service->statusWechseln($a, 'zurueckgezogen', $m, 'will ich');
            $this->fail('Mitarbeiter durfte zurueckziehen.');
        } catch (GkvFehler) {
        }
        try {
            $this->service->statusWechseln($a, 'zurueckgezogen', $admin);
            $this->fail('Zurueckziehen ohne Begruendung.');
        } catch (GkvFehler) {
        }
        $a = $this->service->statusWechseln($a, 'zurueckgezogen', $admin, 'Kunde hat abgesagt');
        $this->assertSame('zurueckgezogen', $a->status);

        $this->expectException(GkvFehler::class);
        $this->service->statusWechseln($a, 'zurueckgezogen', $admin, 'nochmal');
    }

    public function test_status_und_zuweisung_nur_ueber_den_service(): void
    {
        $a = $this->antrag();
        try {
            $a->forceFill(['status' => 'genehmigt'])->save();
            $this->fail('Status wurde am Service vorbei geaendert.');
        } catch (LogicException) {
        }
        $a->refresh();
        $this->expectException(LogicException::class);
        $a->forceFill(['assigned_to' => $this->staff()->id])->save();
    }

    public function test_created_by_unveraenderlich_und_antrag_nicht_loeschbar(): void
    {
        $a = $this->antrag();
        try {
            $a->forceFill(['created_by' => $this->staff()->id])->save();
            $this->fail('created_by wurde geaendert.');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $a->refresh()->delete();
    }

    public function test_zuweisung_wird_protokolliert_und_aendert_created_by_nicht(): void
    {
        $m = $this->staff();
        $kollege = $this->staff();
        $manager = $this->staff('manager');
        $a = $this->antrag($m);

        try {
            $this->service->zuweisen($a, $kollege, $m);
            $this->fail('Mitarbeiter durfte selbst neu zuweisen.');
        } catch (GkvFehler) {
        }
        $a = $this->service->zuweisen($a, $kollege, $manager, 'Urlaub');
        $this->assertSame($kollege->id, $a->assigned_to);
        $this->assertSame($m->id, $a->created_by);
        $this->assertDatabaseHas('gkv_antrag_zuweisungen', ['antrag_id' => $a->id, 'von_user_id' => $m->id, 'assigned_to' => $kollege->id, 'assigned_by' => $manager->id]);
    }

    public function test_neuer_antrag_landet_in_der_queue_der_kasse(): void
    {
        $zustaendig = $this->staff();
        $m = $this->staff();
        $kasse = $this->kasse(['zustaendig_user_id' => $zustaendig->id]);
        $a = $this->service->anlegen($m, $this->kunde($m), $kasse);
        $this->assertSame($zustaendig->id, $a->assigned_to);
        $this->assertSame($m->id, $a->created_by);
    }

    public function test_inaktive_kasse_nimmt_keine_antraege(): void
    {
        $m = $this->staff();
        $this->expectException(GkvFehler::class);
        $this->service->anlegen($m, $this->kunde($m), $this->kasse(['aktiv' => false]));
    }

    public function test_antragsdaten_liegen_verschluesselt_in_der_datenbank(): void
    {
        $a = $this->antrag();
        $roh = \DB::table('gkv_antraege')->where('id', $a->id)->value('antrag_daten');
        $this->assertStringNotContainsString('pflicht', (string) $roh);
        $this->assertSame(['versicherungsart' => 'pflicht'], $a->fresh()->antrag_daten);
    }

    public function test_startkassen_sind_angelegt_aber_inaktiv(): void
    {
        $this->assertSame(4, GkvKrankenkasse::where('aktiv', false)->count());
        $this->assertDatabaseHas('gkv_krankenkassen', ['kurzname' => 'DAK', 'antrag_email' => null]);
    }
}
