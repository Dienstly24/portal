<?php

namespace Tests\Unit;

use App\Support\FinNormierung;
use PHPUnit\Framework\TestCase;

/**
 * KI-149 (Betreiber-Vorgabe 08.12.2026): eine FIN aus einem Dokument enthaelt
 * nach ISO 3779 nie I/O/Q. O/I sind verlesene 0/1 und werden MIT Hinweis
 * korrigiert; Q hat keinen eindeutigen Ersatz -> keine FIN, nur Hinweis.
 */
class FinNormierungTest extends TestCase
{
    public function test_o_wird_null_mit_hinweis(): void
    {
        $r = FinNormierung::ausDokument('WVWZZZ1KZAWO23456');
        $this->assertSame('WVWZZZ1KZAW023456', $r['fin']);
        $this->assertSame('FIN korrigiert (O als 0 gelesen) – bitte prüfen', $r['hinweis']);
    }

    public function test_i_wird_eins_und_kleinschreibung_leerzeichen(): void
    {
        $r = FinNormierung::ausDokument(' wvwzzzIkzaw 123456 ');
        $this->assertSame('WVWZZZ1KZAW123456', $r['fin']);
        $this->assertSame('FIN korrigiert (I als 1 gelesen) – bitte prüfen', $r['hinweis']);

        $beide = FinNormierung::ausDokument('WVWZZZIKZAWO23456');
        $this->assertSame('WVWZZZ1KZAW023456', $beide['fin']);
        $this->assertStringContainsString('O als 0, I als 1', (string) $beide['hinweis']);
    }

    public function test_q_ergibt_keine_fin_aber_hinweis(): void
    {
        $r = FinNormierung::ausDokument('WVWZZZ1KZAWQ23456');
        $this->assertNull($r['fin']);
        $this->assertSame('FIN enthält Q – bitte manuell prüfen', $r['hinweis']);
    }

    public function test_saubere_fin_ohne_hinweis_und_unplausibles_wird_verworfen(): void
    {
        $this->assertSame(['fin' => 'WVWZZZ1KZAW123456', 'hinweis' => null], FinNormierung::ausDokument('WVWZZZ1KZAW123456'));
        $this->assertSame(['fin' => null, 'hinweis' => null], FinNormierung::ausDokument('ABC-12'));
        $this->assertSame(['fin' => null, 'hinweis' => null], FinNormierung::ausDokument(null));
    }
}
