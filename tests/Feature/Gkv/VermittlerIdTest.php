<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAenderung;
use App\Models\Gkv\GkvBenutzerRecht;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvKassenService;
use App\Services\Gkv\VermittlerIdResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Vermittler-ID (Betreiber-Auftrag 05.12.2026 - ERSETZT die Regel vom
 * 04.12.2026 "eigene ID -> Firmen-ID -> Konfiguration"):
 * genau EINE ID je Kasse, die des Unternehmens. Mitarbeiter, freie
 * Mitarbeiter und Partner bekommen keine eigene; die Konfiguration
 * GKV_VERMITTLER_ID_DEFAULT gibt es nicht mehr (keine erfundenen Nummern).
 * Die frueheren Faelle "eigene ID schlaegt Firmen-ID" sind deshalb bewusst
 * durch die Gegenprobe ersetzt.
 */
class VermittlerIdTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    public function test_firmen_id_gilt_fuer_alle_auch_bei_altbestand_persoenlicher_ids(): void
    {
        $kasse = $this->kasse(['vermittler_id' => 'FIRMA-1']);
        $m = $this->staff();
        $frei = $this->staff();
        $frei->forceFill(['beschaeftigungsart' => 'frei'])->save();
        $p = $this->partner();
        // Altbestand aus Phase 2 (direkt in die Tabelle - neue sind gesperrt)
        DB::table('gkv_vermittlernummern')->insert([
            ['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'mitarbeiter', 'inhaber_id' => $m->id, 'link_key' => $kasse->id.':mitarbeiter:'.$m->id, 'vermittler_id' => 'EIGEN-1', 'aktiv' => true, 'created_at' => now(), 'updated_at' => now()],
            ['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'vermittler', 'inhaber_id' => $p->user_id, 'link_key' => $kasse->id.':vermittler:'.$p->user_id, 'vermittler_id' => 'VM-7', 'aktiv' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $r = app(VermittlerIdResolver::class);
        $this->assertSame('FIRMA-1', $r->fuer($kasse, $m));
        $this->assertSame('FIRMA-1', $r->fuer($kasse, $frei));
        $this->assertSame('FIRMA-1', $r->fuer($kasse, $p->user));
        $this->assertSame('FIRMA-1', app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $kasse)->vermittler_id_used);
    }

    public function test_neue_persoenliche_ids_werden_abgelehnt(): void
    {
        $kasse = $this->kasse();
        $m = $this->staff();

        $this->expectException(LogicException::class);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'mitarbeiter', 'inhaber_id' => $m->id, 'vermittler_id' => 'EIGEN-2']);
    }

    public function test_ohne_firmen_id_entsteht_kein_antrag_und_die_konfiguration_zaehlt_nicht(): void
    {
        config(['dienstly24.vermittler_id_default' => 'CFG-1']);
        $kasse = $this->kasse(['vermittler_id' => null]);
        $inaktiv = $this->kasse(['vermittler_id' => 'ALT-F']);
        GkvVermittlernummer::where('krankenkasse_id', $inaktiv->id)->update(['aktiv' => false]);
        $m = $this->staff();

        foreach ([$kasse, $inaktiv] as $k) {
            try {
                app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $k);
                $this->fail('Antrag ohne Vermittler-ID wurde angelegt.');
            } catch (GkvFehler) {
            }
        }
        $this->assertDatabaseCount('gkv_antraege', 0);
    }

    public function test_aenderung_gilt_nur_fuer_neue_antraege_und_wird_protokolliert(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasse = $this->kasse(['vermittler_id' => 'ALT-ID']);
        $m = $this->staff();
        $alt = app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $kasse);

        $svc = app(GkvKassenService::class);
        try {
            $svc->vermittlerIdSetzen($kasse, $admin, 'NEU-ID', null);
            $this->fail('Aenderung ohne Grund');
        } catch (GkvFehler) {
        }
        $svc->vermittlerIdSetzen($kasse, $admin, 'NEU-ID', 'Neue Vereinbarung mit der Kasse');
        $neu = app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $kasse);

        $this->assertSame('ALT-ID', $alt->fresh()->vermittler_id_used);
        $this->assertSame('NEU-ID', $neu->vermittler_id_used);
        $this->assertSame(1, GkvVermittlernummer::where('krankenkasse_id', $kasse->id)->count(), 'eine Zeile je Kasse, keine zweite');
        $log = GkvAenderung::where('bereich', 'vermittler_id')->sole();
        $this->assertSame(['vermittler_id' => 'ALT-ID'], $log->alt);
        $this->assertSame(['vermittler_id' => 'NEU-ID'], $log->neu);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('Neue Vereinbarung mit der Kasse', $log->grund);

        $this->expectException(LogicException::class);
        $alt->forceFill(['vermittler_id_used' => 'MANIPULIERT'])->save();
    }

    public function test_mitarbeiter_duerfen_die_id_nicht_aendern(): void
    {
        $kasse = $this->kasse(['vermittler_id' => 'FIRMA-1']);
        foreach (['employee', 'support', 'manager'] as $rolle) {
            $u = $this->staff($rolle);
            $this->actingAs($u)->post(route('admin.gkv.kasse.vermittler', $kasse->id), ['vermittler_id' => 'HACK', 'grund' => 'x'])->assertForbidden();
            try {
                app(GkvKassenService::class)->vermittlerIdSetzen($kasse, $u, 'HACK', 'x');
                $this->fail("Rolle {$rolle} durfte die ID aendern");
            } catch (GkvFehler) {
            }
        }
        $this->assertSame('FIRMA-1', $kasse->fresh()->vermittlerId());

        // ausdruecklich erteiltes Recht genuegt
        $befugt = $this->staff('manager');
        GkvBenutzerRecht::create(['user_id' => $befugt->id, 'recht' => 'gkv.manage_vermittler_id']);
        $this->actingAs($befugt)->post(route('admin.gkv.kasse.vermittler', $kasse->id), ['vermittler_id' => 'FIRMA-2', 'grund' => 'Korrektur'])
            ->assertSessionHas('success');
        $this->assertSame('FIRMA-2', $kasse->fresh()->vermittlerId());
    }

    public function test_je_kasse_nur_eine_firmen_id(): void
    {
        $kasse = $this->kasse(['vermittler_id' => 'A']);

        $this->expectException(QueryException::class);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'B']);
    }
}
