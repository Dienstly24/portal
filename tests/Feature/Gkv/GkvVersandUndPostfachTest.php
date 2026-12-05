<?php

namespace Tests\Feature\Gkv;

use App\Mail\GkvAntragMail;
use App\Mail\GkvAntwortMail;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Models\Gkv\GkvKassenKontakt;
use App\Models\Task;
use App\Models\User;
use App\Services\Gkv\GkvAntragPdfService;
use App\Services\Gkv\GkvAntragService;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvPostfachService;
use App\Services\Gkv\GkvVersandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GkvVersandUndPostfachTest extends TestCase
{
    use GkvTestDaten;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        config(['dienstly24.vermittler_id_default' => 'D24-TEST', 'dienstly24.gkv_postfach' => 'kv@dienstly24.de']);
    }

    /** @return array{0: GkvAntrag, 1: User} */
    private function genehmigterAntrag(array $kasseAttr = []): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasse = $this->kasse($kasseAttr);
        $svcF = app(GkvFormularService::class);
        $v = $svcF->neueVersion($svcF->formular($kasse, 'mitgliedsantrag', 'MA', $admin), GkvPdfFixture::acroform(), GkvPdfFixture::mapping(), 'acroform', $admin);
        $svcF->testErfassen($v, $admin, 'ok', null);
        $svcF->aktivieren($v, $admin);

        $ma = $this->staff();
        $svc = app(GkvAntragService::class);
        $a = $svc->anlegen($ma, $this->kunde($ma), $kasse);
        app(GkvAntragPdfService::class)->erzeugen($a, $ma);
        foreach (['bereit', 'in_pruefung', 'genehmigt'] as $s) {
            $a = $svc->statusWechseln($a->fresh(), $s, $ma);
        }

        return [$a->fresh(), $ma];
    }

    public function test_versand_geht_an_antragseingang_und_setzt_versendet(): void
    {
        [$a, $ma] = $this->genehmigterAntrag(['antrag_email' => 'fallback@kasse.example']);
        GkvKassenKontakt::create(['krankenkasse_id' => $a->krankenkasse_id, 'rolle' => 'antragseingang', 'email' => 'antrag@kasse.example', 'aktiv' => true]);

        $a = app(GkvVersandService::class)->senden($a, $ma);

        $this->assertSame('versendet', $a->status);
        $this->assertNotNull($a->fresh()->email_versendet_at);
        Mail::assertSent(GkvAntragMail::class, fn ($m) => $m->hasTo('antrag@kasse.example')
            && str_contains($m->betreff(), $a->vorgangsnummer) && str_contains($m->betreff(), 'D24-TEST'));
        $this->assertTrue(GkvAntragNachricht::where('antrag_id', $a->id)->where('richtung', 'ausgehend')->exists());
    }

    public function test_kein_versand_ohne_genehmigung_oder_bei_portal_kasse(): void
    {
        [$a, $ma] = $this->genehmigterAntrag(['antrag_email' => 'a@kasse.example', 'versandweg' => 'portal']);
        try {
            app(GkvVersandService::class)->senden($a, $ma);
            $this->fail('Portal-Kasse darf nicht per Mail gehen');
        } catch (GkvFehler) {
        }
        Mail::assertNothingSent();
        $this->assertSame('genehmigt', $a->fresh()->status);
    }

    private function mail(string $betreff, string $an = 'kv@dienstly24.de', string $text = 'Hallo'): EmailMessage
    {
        $konto = EmailAccount::firstOrCreate(['email_address' => 'kv@dienstly24.de'], ['name' => 'KV', 'provider' => 'imap']);

        return EmailMessage::create([
            'email_account_id' => $konto->id, 'message_uid' => 'INBOX:'.Str::random(10),
            'from_address' => 'service@kasse.example', 'to_address' => $an, 'subject' => $betreff,
            'body_text' => $text, 'received_at' => now(),
        ]);
    }

    public function test_mail_mit_vorgangsnummer_wird_zugeordnet_ohne_statuswechsel_und_ohne_antwort(): void
    {
        [$a, $ma] = $this->genehmigterAntrag(['antrag_email' => 'a@kasse.example']);
        $a = app(GkvVersandService::class)->senden($a, $ma);

        $m = $this->mail('Re: Mitgliedsantrag '.$a->vorgangsnummer.' - Antrag bestaetigt');
        $n = app(GkvPostfachService::class)->verarbeite($m);

        $this->assertNotNull($n);
        $this->assertSame('automatisch', $n->zuordnung);
        $this->assertSame('versendet', $a->fresh()->status, 'P4: eine Mail aendert nie den Status');
        Mail::assertSentCount(1); // nur der Antrag selbst - keine automatische Antwort
        $task = Task::where('email_message_id', $m->id)->first();
        $this->assertNotNull($task);
        $this->assertSame($ma->id, (int) $task->assigned_to);
        $this->assertNull(app(GkvPostfachService::class)->verarbeite($m), 'nie doppelt');
    }

    public function test_mehrdeutige_oder_fremde_mail_wird_nicht_automatisch_zugeordnet(): void
    {
        [$a, $ma] = $this->genehmigterAntrag();
        $svc = app(GkvPostfachService::class);

        $this->assertNull($svc->verarbeite($this->mail('GKV-2026-00001 und GKV-2026-00002')));
        $this->assertNull($svc->verarbeite($this->mail('Ohne Nummer')));
        $this->assertNull($svc->verarbeite($this->mail($a->vorgangsnummer, 'info@dienstly24.de')->setRelation('account', null)));

        $m = $this->mail('Rueckfrage ohne Nummer');
        $n = $svc->manuellZuordnen($m, $a, $ma);
        $this->assertSame('manuell', $n->zuordnung);
    }

    public function test_antwort_schreibt_ein_mensch_und_traegt_die_vorgangsnummer(): void
    {
        [$a, $ma] = $this->genehmigterAntrag();
        app(GkvPostfachService::class)->antworten($a, $ma, 'service@kasse.example', 'Rueckfrage', 'Bitte um Stand.');

        Mail::assertSent(GkvAntwortMail::class, fn ($m) => $m->hasTo('service@kasse.example'));
        $this->assertTrue(GkvAntragNachricht::where('antrag_id', $a->id)->where('betreff', 'like', '%'.$a->vorgangsnummer.'%')->exists());
    }
}
