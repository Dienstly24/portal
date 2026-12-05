<?php

namespace App\Http\Requests\Gkv;

use App\Models\Gkv\GkvKassenKontakt;
use Illuminate\Foundation\Http\FormRequest;

/** Ansprechpartner einer Kasse. Recht: gkv.manage_contacts. */
class KontaktRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gkv.manage_contacts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rolle' => 'required|in:'.implode(',', array_keys(GkvKassenKontakt::ROLLEN)),
            'name' => 'nullable|string|max:150',
            'vorname' => 'nullable|string|max:100',
            'nachname' => 'nullable|string|max:100',
            'abteilung' => 'nullable|string|max:100',
            'funktion' => 'nullable|string|max:100',
            // Kein Feld ist einzeln Pflicht - aber ein Kontakt ohne jeden Weg ist keiner.
            'email' => 'nullable|email|max:190|required_without_all:telefon,mobil,fax',
            'telefon' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\/-]+$/'],
            'mobil' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\/-]+$/'],
            'fax' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\/-]+$/'],
            'region' => 'nullable|string|max:100',
            'notiz' => 'nullable|string|max:1000',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.required_without_all' => 'Bitte mindestens E-Mail, Telefon, Mobil oder Fax angeben.'];
    }
}
