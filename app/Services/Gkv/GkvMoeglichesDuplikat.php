<?php

namespace App\Services\Gkv;

use App\Models\Customer;

/**
 * Moeglicher Doppel-Eintrag bei der Erfassung - wird NUR geworfen, wenn der
 * Erfasser die gefundenen Kunden ohnehin sehen darf (eigenes Portfolio bzw.
 * "alle Kunden"). Treffer ausserhalb seiner Sicht erfaehrt er nie
 * (Abschnitt 29) - die behandelt der Dienst verdeckt.
 */
class GkvMoeglichesDuplikat extends GkvFehler
{
    /** @param  list<array{kunde: Customer, score: int, gruende: list<string>}>  $treffer */
    public function __construct(public readonly array $treffer)
    {
        parent::__construct('Möglicherweise ist diese Person bereits als Kunde erfasst. Bitte prüfen.');
    }
}
