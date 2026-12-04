<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Vermittler-ID je Kasse auf drei Ebenen (firma / mitarbeiter / vermittler).
 * Je (Kasse, Typ, Inhaber) genau EINE Zeile - erzwungen ueber `link_key`,
 * weil NULL (firma) in einem UNIQUE-Index "immer verschieden" waere.
 */
class GkvVermittlernummer extends Model
{
    protected $table = 'gkv_vermittlernummern';

    public const TYPEN = ['firma', 'mitarbeiter', 'vermittler'];

    protected $fillable = ['krankenkasse_id', 'inhaber_type', 'inhaber_id', 'vermittler_id', 'aktiv'];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $n) {
            if (! in_array($n->inhaber_type, self::TYPEN, true)) {
                throw new InvalidArgumentException('Unbekannter Inhabertyp: '.$n->inhaber_type);
            }
            if ($n->inhaber_type === 'firma') {
                $n->inhaber_id = null;
            } elseif (! $n->inhaber_id) {
                throw new InvalidArgumentException('Eine persoenliche Vermittler-ID braucht einen Inhaber.');
            }
            $n->link_key = $n->krankenkasse_id.':'.$n->inhaber_type.':'.($n->inhaber_id ?? 'firma');
        });
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }
}
