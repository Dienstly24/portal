<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvVermittlernummer;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\VermittlerIdResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class VermittlerIdTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    public function test_eigene_id_schlaegt_firmen_id_und_config(): void
    {
        config(['dienstly24.vermittler_id_default' => 'CFG-1']);
        $kasse = $this->kasse();
        $m = $this->staff();
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'FIRMA-1']);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'mitarbeiter', 'inhaber_id' => $m->id, 'vermittler_id' => 'EIGEN-1']);

        $this->assertSame('EIGEN-1', app(VermittlerIdResolver::class)->fuer($kasse, $m));
        $this->assertSame('FIRMA-1', app(VermittlerIdResolver::class)->fuer($kasse, $this->staff()));
    }

    public function test_partner_nutzt_seine_vermittler_nummer(): void
    {
        $kasse = $this->kasse();
        $p = $this->partner();
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'FIRMA-1']);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'vermittler', 'inhaber_id' => $p->user_id, 'vermittler_id' => 'VM-7']);
        // eine "mitarbeiter"-Nummer desselben Kontos zaehlt fuer den Partner nicht
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'mitarbeiter', 'inhaber_id' => $p->user_id, 'vermittler_id' => 'FALSCH']);

        $this->assertSame('VM-7', app(VermittlerIdResolver::class)->fuer($kasse, $p->user));
    }

    public function test_inaktive_nummern_zaehlen_nicht_und_config_ist_letzte_stufe(): void
    {
        config(['dienstly24.vermittler_id_default' => 'CFG-1']);
        $kasse = $this->kasse();
        $m = $this->staff();
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'mitarbeiter', 'inhaber_id' => $m->id, 'vermittler_id' => 'ALT', 'aktiv' => false]);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'ALT-F', 'aktiv' => false]);

        $this->assertSame('CFG-1', app(VermittlerIdResolver::class)->fuer($kasse, $m));
    }

    public function test_ohne_jede_id_entsteht_kein_antrag(): void
    {
        config(['dienstly24.vermittler_id_default' => null]);
        $kasse = $this->kasse();
        $m = $this->staff();
        $kunde = $this->kunde($m);

        try {
            app(GkvAntragService::class)->anlegen($m, $kunde, $kasse);
            $this->fail('Antrag ohne Vermittler-ID wurde angelegt.');
        } catch (GkvFehler) {
        }
        $this->assertDatabaseCount('gkv_antraege', 0);
    }

    public function test_vermittler_id_used_ist_eingefroren(): void
    {
        $kasse = $this->kasse();
        $m = $this->staff();
        $firma = GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'ALT-ID']);
        $antrag = app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $kasse);

        // ID-Wechsel in den Einstellungen: alter Antrag bleibt, neuer nimmt die neue ID
        $firma->update(['vermittler_id' => 'NEU-ID']);
        $neu = app(GkvAntragService::class)->anlegen($m, $this->kunde($m), $kasse);
        $this->assertSame('ALT-ID', $antrag->fresh()->vermittler_id_used);
        $this->assertSame('NEU-ID', $neu->vermittler_id_used);

        // und niemand kann sie am Antrag aendern
        $this->expectException(LogicException::class);
        $antrag->forceFill(['vermittler_id_used' => 'MANIPULIERT'])->save();
    }

    public function test_je_kasse_und_inhaber_nur_eine_nummer_auch_fuer_firma(): void
    {
        $kasse = $this->kasse();
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'A']);

        $this->expectException(QueryException::class);
        GkvVermittlernummer::create(['krankenkasse_id' => $kasse->id, 'inhaber_type' => 'firma', 'vermittler_id' => 'B']);
    }
}
