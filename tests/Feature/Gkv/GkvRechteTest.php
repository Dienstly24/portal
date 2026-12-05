<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GkvRechteTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_ohne_recht_erstellen_kein_antrag(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staffOhneRechte();
        $this->expectException(GkvFehler::class);
        $this->expectExceptionMessage('erstellen');
        app(GkvAntragService::class)->anlegen($ma, $this->kunde($ma), $kasse);
    }

    public function test_recht_gilt_nur_fuer_die_eigene_kasse(): void
    {
        $kasseA = $this->kasse();
        $kasseB = $this->kasse();
        $ma = $this->staffOhneRechte();
        $this->recht($ma->id, $kasseA->id, true, false, false);
        $kunde = $this->kunde($ma);

        $this->assertNotNull(app(GkvAntragService::class)->anlegen($ma, $kunde, $kasseA));
        $this->expectException(GkvFehler::class);
        app(GkvAntragService::class)->anlegen($ma, $kunde, $kasseB);
    }

    public function test_genehmigen_und_senden_brauchen_eigene_rechte(): void
    {
        $kasse = $this->kasse();
        $ma = $this->staffOhneRechte();
        $this->recht($ma->id, $kasse->id, true, false, false);
        $svc = app(GkvAntragService::class);
        $a = $svc->anlegen($ma, $this->kunde($ma), $kasse);
        $svc->statusWechseln($a, 'bereit', $ma);
        $svc->statusWechseln($a, 'in_pruefung', $ma);

        try {
            $svc->statusWechseln($a, 'genehmigt', $ma);
            $this->fail('genehmigen ohne Recht');
        } catch (GkvFehler) {
        }
        $this->recht($ma->id, $kasse->id, true, false, true);
        // Seit der GKV-Zentrale (05.12.2026) gehoert zusaetzlich das GLOBALE
        // Recht dazu - das Kassenrecht allein genuegt nicht mehr.
        try {
            $svc->statusWechseln($a, 'genehmigt', $ma);
            $this->fail('genehmigen ohne globales Recht gkv.review_application');
        } catch (GkvFehler) {
        }
        GkvBenutzerRecht::create(['user_id' => $ma->id, 'recht' => 'gkv.review_application']);
        $svc->statusWechseln($a, 'genehmigt', $ma);

        $this->expectException(GkvFehler::class);
        $svc->statusWechseln($a, 'versendet', $ma);
    }

    public function test_admin_braucht_keine_kassenrechte(): void
    {
        $kasse = $this->kasse();
        $admin = User::factory()->create(['role' => 'admin']);
        $a = app(GkvAntragService::class)->anlegen($admin, $this->kunde(), $kasse);
        $this->assertSame('entwurf', $a->status);
    }
}
