<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GkvProvision extends Model
{
    protected $table = 'gkv_provisionen';

    protected $fillable = ['antrag_id', 'krankenkasse_id', 'abgleich_id', 'monat', 'betrag', 'mitgliedsnummer', 'match_typ', 'match_bestaetigt_von', 'bestaetigt_am'];

    protected function casts(): array
    {
        return ['betrag' => 'decimal:2', 'bestaetigt_am' => 'datetime'];
    }

    /** @return BelongsTo<GkvAntrag, $this> */
    public function antrag(): BelongsTo
    {
        return $this->belongsTo(GkvAntrag::class, 'antrag_id');
    }
}
