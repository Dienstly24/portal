<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $zeile_inhalt
 */
class GkvProvisionAbgleich extends Model
{
    protected $table = 'gkv_provision_abgleich';

    protected $fillable = ['import_id', 'zeile', 'zeile_inhalt', 'betrag', 'matched_antrag_id', 'match_konfidenz', 'match_grund', 'status', 'bearbeitet_von', 'bearbeitet_at'];

    protected function casts(): array
    {
        return ['zeile_inhalt' => 'encrypted:array', 'betrag' => 'decimal:2', 'match_konfidenz' => 'decimal:2', 'bearbeitet_at' => 'datetime'];
    }

    /** @return BelongsTo<GkvProvisionImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(GkvProvisionImport::class, 'import_id');
    }

    /** @return BelongsTo<GkvAntrag, $this> */
    public function antrag(): BelongsTo
    {
        return $this->belongsTo(GkvAntrag::class, 'matched_antrag_id');
    }
}
