<?php

namespace Tests\Feature\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvProvision;
use App\Models\User;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvProvisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GkvProvisionTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['dienstly24.vermittler_id_default' => 'D24-TEST']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function versendet($kasse, string $name, string $geb, ?string $mitglied = null): GkvAntrag
    {
        $kunde = $this->kunde();
        $kunde->user->update(['name' => $name]);
        $kunde->forceFill(['birth_date' => $geb])->save();
        $svc = app(GkvAntragService::class);
        $a = $svc->anlegen($this->admin, $kunde, $kasse);
        foreach (['bereit', 'in_pruefung', 'genehmigt', 'versendet'] as $s) {
            $a = $svc->statusWechseln($a, $s, $this->admin, 'Test');
        }
        if ($mitglied) {
            $a->mitgliedsnummer = $mitglied;
            $a->save();
        }

        return $a->fresh();
    }

    public function test_konfidenzstufen_und_name_allein_ist_kein_treffer(): void
    {
        $kasse = $this->kasse();
        $a1 = $this->versendet($kasse, 'Erika Mustermann', '1985-04-12', 'M-111');
        $a2 = $this->versendet($kasse, 'Omar Haddad', '1990-01-01');
        $a3 = $this->versendet($kasse, 'Jan Petersen', '1970-07-07');

        $csv = "Vorgangsnummer;Mitgliedsnummer;Nachname;Vorname;Geburtsdatum;Betrag\n"
            ."{$a1->vorgangsnummer};;Mustermann;Erika;12.04.1985;50,00\n"   // 100
            .";M-111;Mustermann;Erika;12.04.1985;50,00\n"                   // 95
            .";;Hadad;Omar;01.01.1990;40,00\n"                              // 80 (unscharf)
            .";;Petersen;Klaus;07.07.1970;30,00\n"                          // 50
            .";;Mustermann;Erika;;20,00\n"                                  // 0: Name allein
            ."{$a2->vorgangsnummer};;Fremd;Name;02.02.1999;10,00\n";        // 0: Nummer ohne Name/Geb.
        $import = app(GkvProvisionService::class)->importieren($kasse, '2027-01', $csv, 'jan.csv', $this->admin);
        $z = $import->zeilen()->get()->keyBy('zeile');

        $this->assertSame([100, 95, 80, 50, 0, 0], $z->map(fn ($r) => (int) $r->match_konfidenz)->values()->all());
        $this->assertSame(['hoch', 'hoch', 'mittel', 'niedrig', 'kein_match', 'kein_match'], $z->pluck('status')->values()->all());
        $this->assertSame($a3->id, (int) $z[4]->matched_antrag_id);
        $this->assertStringContainsString('Name allein', $z[5]->match_grund);
        $this->assertSame(0, GkvProvision::count(), 'nichts wird automatisch gebucht');
    }

    public function test_mehrdeutig_waehlt_keinen(): void
    {
        $kasse = $this->kasse();
        $this->versendet($kasse, 'Ali Muster', '1980-01-01');
        $this->versendet($kasse, 'Ali Muster', '1980-01-01');
        $import = app(GkvProvisionService::class)->importieren($kasse, '2027-01', "Nachname;Vorname;Geburtsdatum;Betrag\nMuster;Ali;01.01.1980;10\n", 'a.csv', $this->admin);
        $z = $import->zeilen()->first();
        $this->assertSame('mehrdeutig', $z->status);
        $this->assertNull($z->matched_antrag_id);
    }

    public function test_bestaetigen_mit_duplikat_warnung_und_rechtepruefung(): void
    {
        $kasse = $this->kasse();
        $a = $this->versendet($kasse, 'Erika Mustermann', '1985-04-12');
        $svc = app(GkvProvisionService::class);
        $csv = "Vorgangsnummer;Nachname;Vorname;Geburtsdatum;Betrag\n{$a->vorgangsnummer};Mustermann;Erika;12.04.1985;50,00\n";
        $i1 = $svc->importieren($kasse, '2027-01', $csv, 'a.csv', $this->admin);
        $i2 = $svc->importieren($kasse, '2027-01', $csv."\n", 'b.csv', $this->admin);

        $ohneRecht = User::factory()->create(['role' => 'manager', 'can_manage_commissions' => false]);
        try {
            $svc->bestaetigen($i1->zeilen()->first(), $a->id, $ohneRecht);
            $this->fail('ohne provisionen-verwalten');
        } catch (GkvFehler) {
        }

        $p = $svc->bestaetigen($i1->zeilen()->first(), $a->id, $this->admin);
        $this->assertSame('vorschlag', $p->match_typ);
        $this->assertSame('50.00', (string) $p->betrag);

        try {
            $svc->bestaetigen($i2->zeilen()->first(), $a->id, $this->admin);
            $this->fail('Duplikat muss warnen');
        } catch (GkvFehler $e) {
            $this->assertStringContainsString('DUPLIKAT', $e->getMessage());
        }
        $svc->bestaetigen($i2->zeilen()->first(), $a->id, $this->admin, trotzDuplikat: true);
        $this->assertSame(2, GkvProvision::where('antrag_id', $a->id)->count());
    }

    public function test_gleiche_datei_wird_nicht_zweimal_eingelesen(): void
    {
        $kasse = $this->kasse();
        $csv = "Nachname;Betrag\nX;1\n";
        app(GkvProvisionService::class)->importieren($kasse, '2027-01', $csv, 'a.csv', $this->admin);
        $this->expectException(GkvFehler::class);
        app(GkvProvisionService::class)->importieren($kasse, '2027-02', $csv, 'a.csv', $this->admin);
    }
}
