<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Krankenkasse der Universal-Engine: alles Kassenspezifische steht in
 * `config` (JSON) und in den Zeilen der Kasse - nie im Code.
 * @property array<string, mixed>|null $config
 */
class GkvKrankenkasse extends Model
{
    protected $table = 'gkv_krankenkassen';

    public const VERSANDWEGE = ['email', 'portal', 'post'];

    protected $fillable = ['name', 'kurzname', 'ik_nummer', 'versandweg', 'antrag_email', 'portal_url', 'zustaendig_user_id', 'config', 'aktiv'];

    protected function casts(): array
    {
        return ['config' => 'array', 'aktiv' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $k) => $k->uuid = $k->uuid ?: (string) Str::uuid());
    }

    /** @return HasMany<GkvTarif, $this> */
    public function tarife(): HasMany
    {
        return $this->hasMany(GkvTarif::class, 'krankenkasse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function zustaendig(): BelongsTo
    {
        return $this->belongsTo(User::class, 'zustaendig_user_id');
    }
}
