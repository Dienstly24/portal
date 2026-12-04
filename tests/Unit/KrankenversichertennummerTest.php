<?php

namespace Tests\Unit;

use App\Support\KassenIk;
use App\Support\Krankenversichertennummer;
use PHPUnit\Framework\TestCase;

/**
 * Pruefziffer und OCR-Reparatur der Krankenversichertennummer
 * (Betreiber-Meldung 04.12.2026). Alle Nummern sind ERFUNDEN, aber mit
 * gueltiger Pruefziffer gebildet.
 */
class KrankenversichertennummerTest extends TestCase
{
    public function test_pruefziffer(): void
    {
        $this->assertTrue(Krankenversichertennummer::gueltig('I123456787'));
        $this->assertTrue(Krankenversichertennummer::gueltig('K204813573'));
        $this->assertFalse(Krankenversichertennummer::gueltig('I123456788'));
        $this->assertFalse(Krankenversichertennummer::gueltig('1123456787'));
        $this->assertFalse(Krankenversichertennummer::gueltig(null));
    }

    public function test_verlesener_buchstabe_wird_zurueckgesetzt(): void
    {
        // "I" am Anfang als Ziffer "1" gelesen (gemessen an einer DAK-Karte).
        $this->assertSame('I123456787', Krankenversichertennummer::reparieren('1123456787'));
        // Buchstabe O statt Ziffer 0 - bestaetigt nur durch die Pruefziffer.
        $this->assertSame('K204813573', Krankenversichertennummer::reparieren('K2O4813573'));
        // Zwei verlesene Ziffern auf der Rueckseite ("J" und "S").
        $this->assertSame('M314159267', Krankenversichertennummer::reparieren('M3J41S9267'));
    }

    public function test_nie_raten(): void
    {
        // Falsche Pruefziffer bleibt falsch - es wird nichts "passend gemacht".
        $this->assertNull(Krankenversichertennummer::reparieren('K204813574'));
        // Mehr als zwei Zeichen zuruecksetzen waere Raten.
        $this->assertNull(Krankenversichertennummer::reparieren('KZO48I3573'));
        // Reine Ziffernfolgen einer Traeger-/Kartennummer sind keine KVNR.
        $this->assertSame([], Krankenversichertennummer::alleImText('105830016 9802760010'));
    }

    public function test_ik_ergibt_die_kasse(): void
    {
        $this->assertSame('DAK-Gesundheit', KassenIk::name(KassenIk::imText("105830016  K204813573\nVersicherung")));
        $this->assertNull(KassenIk::imText('999999999'));
    }
}
