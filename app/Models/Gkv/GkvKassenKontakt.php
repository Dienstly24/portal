<?php

namespace App\Models\Gkv;

use Illuminate\Database\Eloquent\Model;

class GkvKassenKontakt extends Model
{
    protected $table = 'gkv_kassen_kontakte';

    public const ROLLEN = [
        'allgemein' => 'Allgemeiner Kontakt',
        'antragseingang' => 'Antragseingang',
        'mitgliedschaft' => 'Mitgliedschaft',
        'familienversicherung' => 'Familienversicherung',
        'rueckfragen' => 'Rückfragen',
        'fehlende_unterlagen' => 'Fehlende Unterlagen',
        'provisionen' => 'Provisionen / Abrechnung',
        'kundenservice' => 'Kundenservice',
    ];

    protected $fillable = ['krankenkasse_id', 'name', 'vorname', 'nachname', 'abteilung', 'funktion', 'email', 'telefon', 'mobil', 'fax', 'rolle', 'region', 'aktiv', 'notiz'];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean'];
    }
}
