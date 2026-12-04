<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GkvTarif extends Model
{
    protected $table = 'gkv_tarife';

    protected $fillable = ['krankenkasse_id', 'name', 'zusatzbeitrag_prozent', 'gueltig_ab', 'gueltig_bis', 'aktiv'];

    protected function casts(): array
    {
        return ['zusatzbeitrag_prozent' => 'decimal:2', 'gueltig_ab' => 'date', 'gueltig_bis' => 'date', 'aktiv' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->uuid = $t->uuid ?: (string) Str::uuid());
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }
}
