<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GkvFormularTest extends Model
{
    protected $table = 'gkv_formular_tests';

    public const UPDATED_AT = null;

    protected $fillable = ['version_id', 'getestet_von', 'ergebnis', 'notiz', 'leere_felder'];

    protected function casts(): array
    {
        return ['leere_felder' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'getestet_von');
    }
}
