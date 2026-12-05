<?php

namespace Tests\Feature\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Services\Gkv\GkvErfassung;
use App\Services\Gkv\GkvKundenerfassungService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * Abnahmekriterium 16 unter ECHTER Gleichzeitigkeit: zwei Prozesse erfassen
 * dieselbe Person im selben Augenblick (MySQL, gemeinsame Sperre ueber den
 * Datenbank-Cache wie in Produktion). Erwartet: genau EIN Kunde, zwei
 * Antraege - der zweite intern verdeckt zugeordnet.
 *
 * Laeuft nur auf MySQL mit pcntl (CI-Job test-mysql); in SQLite (:memory:)
 * kann ein zweiter Prozess die Datenbank nicht sehen. Bewusst OHNE
 * RefreshDatabase: die Kindprozesse muessen die Daten des Elternprozesses
 * sehen (eine offene Test-Transaktion verbirgt sie). Danach stellt
 * migrate:fresh den leeren Ausgangszustand fuer die folgenden Tests her.
 */
class GkvParallelErfassungMysqlTest extends TestCase
{
    use GkvTestDaten;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Nur auf MySQL mit pcntl/posix (CI-Job test-mysql).');
        }
        if (! RefreshDatabaseState::$migrated) {
            Artisan::call('migrate:fresh', ['--force' => true]);
            RefreshDatabaseState::$migrated = true;
        }
        // Sperre wie in Produktion ueber die Datenbank (prozessuebergreifend)
        config(['cache.default' => 'database', 'services.document_ai.enabled' => false]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'mysql' && function_exists('pcntl_fork')) {
            // Leerer, migrierter Ausgangszustand fuer alle folgenden Tests
            Artisan::call('migrate:fresh', ['--force' => true]);
        }
        parent::tearDown();
    }

    public function test_zwei_prozesse_erfassen_gleichzeitig_dieselbe_person(): void
    {
        $kasse = $this->kasse();
        $erfasser = [$this->staff(), $this->staff()];
        $person = GkvErfassung::normalisiere([
            'vorname' => 'Mira', 'nachname' => 'Parallel', 'geburtsdatum' => '1993-09-09',
            'strasse' => 'Hafenstrasse', 'hausnummer' => '1', 'plz' => '24103', 'ort' => 'Kiel', 'email' => 'mira.parallel@example.org',
        ]);
        $start = microtime(true) + 1.0;
        $dateien = [];

        DB::disconnect(); // keine geteilte Verbindung in die Kindprozesse
        $pids = [];
        foreach ($erfasser as $i => $user) {
            $dateien[$i] = tempnam(sys_get_temp_dir(), 'gkvpar');
            $pid = pcntl_fork();
            if ($pid === 0) {
                $ergebnis = 'ok';
                try {
                    DB::purge();
                    app('cache')->forgetDriver('database');
                    while (microtime(true) < $start) {
                        usleep(200);
                    }
                    app(GkvKundenerfassungService::class)->erfassen($user, $person, $kasse);
                } catch (Throwable $e) {
                    $ergebnis = get_class($e).': '.$e->getMessage();
                }
                file_put_contents($dateien[$i], $ergebnis);
                posix_kill(getmypid(), SIGKILL); // ohne Shutdown-Routinen des Testlaufs
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();

        $ergebnisse = array_map(fn ($f) => (string) file_get_contents($f), $dateien);
        array_map('unlink', $dateien);
        $this->assertSame(['ok', 'ok'], $ergebnisse);
        $this->assertSame(1, Customer::where('birth_date', '1993-09-09')->count(), 'kein unkontrolliertes Duplikat');
        $this->assertSame(2, GkvAntrag::count());
        $this->assertSame(1, GkvAntrag::distinct()->count('customer_id'));
        $this->assertEqualsCanonicalizing(['neu', 'bestand_automatisch'], GkvKundenzuordnung::pluck('art')->all());
    }
}
