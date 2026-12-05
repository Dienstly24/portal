<?php

namespace App\Http\Requests\Gkv;

use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use Illuminate\Foundation\Http\FormRequest;

/** Neue Formularfassung hochladen. Recht: gkv.manage_forms. */
class FormularUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gkv.manage_forms');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'form_type' => 'required|in:'.implode(',', array_keys(GkvFormular::ARTEN)),
            'bezeichnung' => 'required|string|max:150',
            'pdf' => 'required|file|mimes:pdf|mimetypes:application/pdf|max:20480',
            'pdf_typ' => 'required|in:'.implode(',', array_keys(GkvFormularVersion::TYPEN)),
            'field_mapping' => 'required|string|max:100000',
            'gueltig_ab' => 'nullable|date',
            'gueltig_bis' => 'nullable|date|after_or_equal:gueltig_ab',
            'notiz' => 'nullable|string|max:1000',
        ];
    }

    /** @return array<string, mixed>|null */
    public function mapping(): ?array
    {
        $m = json_decode((string) $this->input('field_mapping'), true);

        return is_array($m) ? $m : null;
    }
}
