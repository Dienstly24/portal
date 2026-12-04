<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only: jede Aenderung von gkv_antraege.assigned_to. */
class GkvAntragZuweisung extends Model
{
    protected $table = 'gkv_antrag_zuweisungen';

    public const UPDATED_AT = null;

    protected $fillable = ['antrag_id', 'von_user_id', 'assigned_to', 'assigned_by', 'notiz'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Zuweisungen sind unveraenderlich.'));
        static::deleting(fn () => throw new LogicException('Zuweisungen sind unveraenderlich.'));
    }
}
