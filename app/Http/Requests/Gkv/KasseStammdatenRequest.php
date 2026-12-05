<?php

namespace App\Http\Requests\Gkv;

use Illuminate\Foundation\Http\FormRequest;

/** Stammdaten einer Krankenkasse (Anlegen + Bearbeiten). Recht: gkv.manage_companies (Route). */
class KasseStammdatenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gkv.manage_companies');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'name' => 'required|string|max:150',
            'kurzname' => 'nullable|string|max:40',
            'ik_nummer' => 'nullable|digits:9|unique:gkv_krankenkassen,ik_nummer'.($id ? ','.$id : ''),
            'anschrift' => 'nullable|string|max:255',
            'website' => 'nullable|url:https|max:255',
            'telefon' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\/-]+$/'],
            'fax' => ['nullable', 'string', 'max:60', 'regex:/^[0-9 +()\/-]+$/'],
            'email_allgemein' => 'nullable|email|max:190',
            'notiz_intern' => 'nullable|string|max:5000',
            'config' => 'nullable|string|max:5000',
            'logo' => 'nullable|file|mimes:png,jpg,jpeg,webp|mimetypes:image/png,image/jpeg,image/webp|max:1024',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'Name', 'kurzname' => 'Kurzname', 'ik_nummer' => 'IK-Nummer', 'anschrift' => 'Anschrift',
            'website' => 'Website', 'telefon' => 'Telefon', 'fax' => 'Fax', 'email_allgemein' => 'E-Mail', 'logo' => 'Logo'];
    }

    /**
     * Validierte Stammdaten; `config` als Array (leer = null).
     *
     * @return array<string, mixed>|null null bei ungueltigem JSON
     */
    public function stammdaten(): ?array
    {
        $d = $this->safe()->except(['logo', 'config']);
        $roh = trim((string) $this->input('config', ''));
        if ($roh === '') {
            $d['config'] = null;
        } else {
            $config = json_decode($roh, true);
            if (! is_array($config)) {
                return null;
            }
            $d['config'] = $config;
        }

        return $d;
    }
}
