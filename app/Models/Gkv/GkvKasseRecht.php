<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;

class GkvKasseRecht extends Model
{
    protected $table = 'gkv_kasse_rechte';

    protected $fillable = ['user_id', 'krankenkasse_id', 'darf_erstellen', 'darf_senden', 'darf_genehmigen'];

    protected function casts(): array
    {
        return ['darf_erstellen' => 'boolean', 'darf_senden' => 'boolean', 'darf_genehmigen' => 'boolean'];
    }
}
