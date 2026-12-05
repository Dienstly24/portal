<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SicherheitsAlarm extends Model
{
    protected $table = 'sicherheits_alarme';

    public const TYPEN = [
        'massenzugriff' => 'Viele Kundenakten in kurzer Zeit',
        'fremdzugriffe' => 'Wiederholte Zugriffe auf fremde Kunden',
        'neue_ip' => 'Anmeldung von neuer IP-Adresse',
        'bulk_api' => 'Massenhafte API-Anfragen',
        'export_versuch' => 'Exportversuch',
        'verdeckte_treffer' => 'Auffällig viele Erfassungen bereits bekannter Personen',
    ];

    protected $fillable = ['typ', 'user_id', 'details', 'dedupe_key', 'erledigt_at', 'erledigt_von'];

    protected function casts(): array
    {
        return ['details' => 'array', 'erledigt_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
