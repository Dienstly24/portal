<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only: Verlaufszeilen werden nie geaendert oder geloescht. */
class GkvAntragVerlauf extends Model
{
    protected $table = 'gkv_antrag_verlauf';

    public const UPDATED_AT = null;

    protected $fillable = ['antrag_id', 'user_id', 'aktion', 'von_status', 'zu_status', 'notiz'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Der Antragsverlauf ist unveraenderlich.'));
        static::deleting(fn () => throw new LogicException('Der Antragsverlauf ist unveraenderlich.'));
    }
}
