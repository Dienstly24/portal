<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ScopesCustomerAccess;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Services\Kundendaten\FeldHerkunft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entscheidung eines Mitarbeiters ueber ein Kundenfeld (Phase 3c):
 *  - bestaetigen: der gespeicherte Wert ist richtig (ein Widerspruch wird
 *    verworfen, ein "unklar" gelesener Wert gilt als geprueft)
 *  - uebernehmen: der abweichende Dokumentwert ersetzt den gespeicherten
 *
 * Nie automatisch - nur auf ausdrueckliche Entscheidung.
 */
class KundenFeldherkunftController extends Controller
{
    use ScopesCustomerAccess;

    public function entscheiden(Request $request, string $id, FeldHerkunft $herkunft): JsonResponse
    {
        $this->authorizeCustomerAccess($id);
        $daten = $request->validate([
            'feld' => ['required', 'string', 'regex:/^[a-z_]{2,60}$/'],
            'aktion' => 'required|in:bestaetigen,uebernehmen',
            'person' => 'nullable|string|max:36',
        ]);
        $customer = Customer::findOrFail($id);
        $mitglied = null;
        if (filled($daten['person'] ?? null)) {
            // Nur ein Mitglied DIESES Kunden - nie das eines fremden.
            $mitglied = CustomerFamily::query()->where('customer_id', $customer->id)->findOrFail($daten['person']);
        }

        if ($daten['aktion'] === 'uebernehmen') {
            $ok = $herkunft->dokumentwertUebernehmen($customer, $mitglied, $daten['feld'], auth()->id());

            return response()->json(['ok' => $ok, 'status' => $ok ? FeldHerkunft::KORRIGIERT : null], $ok ? 200 : 422);
        }

        $eintrag = $herkunft->bestaetigen($customer, $mitglied, $daten['feld'], auth()->id());

        return response()->json(['ok' => $eintrag !== null, 'status' => $eintrag?->status], $eintrag !== null ? 200 : 404);
    }
}
