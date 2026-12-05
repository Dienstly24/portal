<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Aenderungsverlauf der GKV-Einstellungen - APPEND-ONLY.
 * Eine Zeile wird nie geaendert und nie geloescht (Modell-Guard); es gibt
 * dafuer auch keine Route.
 *
 * @property array<string, mixed>|null $alt
 * @property array<string, mixed>|null $neu
 */
class GkvAenderung extends Model
{
    protected $table = 'gkv_aenderungen';

    public const UPDATED_AT = null;

    public const BEREICHE = [
        'stammdaten' => 'Stammdaten', 'status' => 'Status', 'logo' => 'Logo', 'kontakt' => 'Kontakte',
        'vermittler_id' => 'Vermittler-ID', 'formular' => 'PDF & Formulare', 'versand' => 'E-Mail & Versand',
        'rechte' => 'Berechtigungen', 'unterlagen' => 'Unterlagen & Anhänge',
    ];

    protected $fillable = ['krankenkasse_id', 'bereich', 'aktion', 'objekt_id', 'alt', 'neu', 'grund', 'user_id'];

    protected function casts(): array
    {
        return ['alt' => 'array', 'neu' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Der Aenderungsverlauf ist unveraenderlich.'));
        static::deleting(fn () => throw new LogicException('Der Aenderungsverlauf wird nicht geloescht.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }
}
