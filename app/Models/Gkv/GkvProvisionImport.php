<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GkvProvisionImport extends Model
{
    protected $table = 'gkv_provision_importe';

    protected $fillable = ['krankenkasse_id', 'monat', 'datei_pfad', 'datei_hash', 'importiert_von', 'anzahl_zeilen', 'status'];

    /** @return HasMany<GkvProvisionAbgleich, $this> */
    public function zeilen(): HasMany
    {
        return $this->hasMany(GkvProvisionAbgleich::class, 'import_id')->orderBy('zeile');
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }
}
