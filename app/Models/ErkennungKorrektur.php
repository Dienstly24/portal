<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eine Korrektur eines Mitarbeiters an einem Erkennungsergebnis
 * (universelle Dokumentenerkennung, 04.12.2026). Geprueftes Wissen fuer
 * VORSCHLAEGE - nie eine automatische Regel. Werte sind verschluesselt.
 *
 * @property int $id
 * @property ?string $document_id
 * @property ?int $user_id
 * @property string $art
 * @property ?string $feld
 * @property ?string $quelle
 * @property ?string $erkannter_typ
 * @property ?string $layout
 * @property mixed $alter_wert
 * @property mixed $neuer_wert
 */
class ErkennungKorrektur extends Model
{
    protected $table = 'erkennung_korrekturen';

    public const ART_TYP = 'typ';
    public const ART_FELD = 'feld';
    public const ART_PERSON = 'person';
    public const ART_ZUORDNUNG = 'zuordnung';

    protected $fillable = ['document_id', 'user_id', 'art', 'feld', 'quelle', 'erkannter_typ', 'layout', 'alter_wert', 'neuer_wert'];

    protected function casts(): array
    {
        return [
            'alter_wert' => 'encrypted',
            'neuer_wert' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
