<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Herkunft und Status EINES Kundenfelds (Phase 3c). `person` ist '' fuer den
 * Kunden selbst, sonst die ID des Familienmitglieds. Der abweichende Wert
 * eines Dokuments ist verschluesselt - er ist ein Personendatum.
 *
 * @property string $feld
 * @property string $quelle
 * @property string $status
 * @property string|null $abweichender_wert
 */
class KundenFeldherkunft extends Model
{
    protected $table = 'kunden_feldherkunft';

    protected $fillable = ['customer_id', 'customer_family_id', 'person', 'feld', 'quelle', 'document_id',
        'dokument_typ', 'status', 'abweichender_wert', 'user_id'];

    protected function casts(): array
    {
        return ['abweichender_wert' => 'encrypted'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
