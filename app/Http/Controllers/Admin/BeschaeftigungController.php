<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ScopesCustomerAccess;
use App\Http\Controllers\Controller;
use App\Models\Beschaeftigung;
use App\Models\Customer;
use App\Services\Kundendaten\BeschaeftigungService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Beschaeftigung / Arbeitgeber in der Kundenakte pflegen (Phase 3d).
 * Anlegen und Aendern; geloescht wird bewusst nicht - der Verlauf ist die
 * Historie (Spec Abschnitt 8: "Historie bei Arbeitgeberwechsel").
 */
class BeschaeftigungController extends Controller
{
    use ScopesCustomerAccess;

    public function speichern(Request $request, string $id, BeschaeftigungService $service, ?string $beschaeftigung = null): RedirectResponse
    {
        $this->authorizeCustomerAccess($id);
        $customer = Customer::findOrFail($id);
        $b = null;
        if ($beschaeftigung !== null) {
            // Nur eine Beschaeftigung DIESES Kunden - nie die eines fremden.
            $b = Beschaeftigung::where('customer_id', $customer->id)->findOrFail((int) $beschaeftigung);
        }

        $daten = $request->validate([
            'arbeitgeber_name' => 'required|string|max:150',
            'arbeitgeber_strasse' => 'nullable|string|max:120',
            'arbeitgeber_hausnummer' => 'nullable|string|max:20',
            'arbeitgeber_plz' => ['nullable', 'string', 'regex:/^\d{4,5}$/'],
            'arbeitgeber_ort' => 'nullable|string|max:100',
            'arbeitgeber_betriebsnummer' => ['nullable', 'string', 'regex:/^\d{8}$/'],
            'arbeitgeber_telefon' => 'nullable|string|max:40',
            'arbeitgeber_email' => 'nullable|email|max:150',
            'eintritt' => 'nullable|date',
            'austritt' => 'nullable|date|after_or_equal:eintritt',
            'status' => ['required', Rule::in(array_keys(Beschaeftigung::STATUS))],
            'personalnummer' => 'nullable|string|max:20',
            'steuerklasse' => 'nullable|in:1,2,3,4,5,6',
            'wochenstunden' => 'nullable|numeric|min:0|max:80',
            'monatsstunden' => 'nullable|numeric|min:0|max:400',
            'vertragsart' => ['nullable', Rule::in(array_keys(Beschaeftigung::VERTRAGSARTEN))],
            'taetigkeit' => 'nullable|string|max:100',
        ]);

        $service->speichern($customer, $b, $daten, (int) auth()->id());

        return redirect()->to(route('admin.customer', $customer->id).'#beschaeftigung')
            ->with('success', $b === null ? 'Beschäftigung angelegt.' : 'Beschäftigung gespeichert.');
    }
}
