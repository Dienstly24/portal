<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;

class GkvFormularTest extends Model
{
    protected $table = 'gkv_formular_tests';

    public const UPDATED_AT = null;

    protected $fillable = ['version_id', 'getestet_von', 'ergebnis', 'notiz', 'leere_felder'];

    protected function casts(): array
    {
        return ['leere_felder' => 'array'];
    }
}
