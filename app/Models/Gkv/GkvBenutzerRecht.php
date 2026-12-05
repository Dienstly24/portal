<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;

/** Ausdruecklich erteiltes globales GKV-Recht (siehe App\Services\Gkv\GkvBerechtigung). */
class GkvBenutzerRecht extends Model
{
    protected $table = 'gkv_benutzer_rechte';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'recht', 'erteilt_von'];
}
