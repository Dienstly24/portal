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
            'abteilung' => 'nullable|string|max:100',
            'funktion' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:190|required_without:telefon',
            'telefon' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\/-]+$/', 'required_without:email'],
            'region' => 'nullable|string|max:100',
            'notiz' => 'nullable|string|max:1000',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.required_without' => 'Bitte E-Mail oder Telefon angeben.', 'telefon.required_without' => 'Bitte E-Mail oder Telefon angeben.'];
    }
}
