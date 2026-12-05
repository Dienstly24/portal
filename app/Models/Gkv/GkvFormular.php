<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GkvFormular extends Model
{
    protected $table = 'gkv_formulare';

    /** Formulararten (frei erweiterbar: weitere Arten = weitere Zeile hier). */
    public const ARTEN = [
        'mitgliedsantrag' => 'Mitgliedsantrag',
        'familienantrag' => 'Familienantrag',
        'bonusantrag' => 'Bonusantrag',
        'befreiungsantrag' => 'Befreiungsantrag',
        'einwilligung' => 'Einwilligung',
        'weitere' => 'Weitere Dokumente',
    ];

    protected $fillable = ['krankenkasse_id', 'form_type', 'bezeichnung', 'aktive_version_id'];

    /** @return HasMany<GkvFormularVersion, $this> */
    public function versionen(): HasMany
    {
        return $this->hasMany(GkvFormularVersion::class, 'formular_id')->orderByDesc('version_nr');
    }

    /** @return BelongsTo<GkvFormularVersion, $this> */
    public function aktiveVersion(): BelongsTo
    {
        return $this->belongsTo(GkvFormularVersion::class, 'aktive_version_id');
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }
}
