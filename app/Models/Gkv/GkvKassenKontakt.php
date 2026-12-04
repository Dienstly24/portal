<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;

class GkvKassenKontakt extends Model
{
    protected $table = 'gkv_kassen_kontakte';

    public const ROLLEN = ['antragseingang' => 'Antragseingang', 'rueckfragen' => 'Rueckfragen', 'kundenservice' => 'Kundenservice'];

    protected $fillable = ['krankenkasse_id', 'name', 'email', 'telefon', 'rolle', 'region', 'aktiv', 'notiz'];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean'];
    }
}
