<?php

namespace App\Models\Gkv;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Interne Kundenzuordnung einer GKV-Erfassung (Abschnitt 29) - revisions-
 * sicher: art, Kunde, Kandidaten und Erfasser sind nach dem Anlegen
 * unveraenderlich; geschrieben wird danach nur noch die Entscheidung der
 * internen Pruefung, und zwar genau EINMAL. Geloescht wird nie.
 *
 * NIE an Erfasser ausgeben, die die Kundenakte nicht sehen duerfen: diese
 * Zeile ist genau die Information, ob jemand schon Kunde ist.
 *
 * @property array<int, array<string, mixed>>|null $kandidaten
 */
class GkvKundenzuordnung extends Model
{
    protected $table = 'gkv_kundenzuordnungen';

    public const ARTEN = [
        'neu' => 'Neuer Kunde angelegt',
        'bestand_ausgewaehlt' => 'Bestehender Kunde ausgewählt',
        'bestand_automatisch' => 'Intern eindeutig zugeordnet',
        'pruefung' => 'Interne Prüfung (unsichere Übereinstimmung)',
        'andere_person_bestaetigt' => 'Möglicher Treffer – als andere Person bestätigt',
    ];

    public const ENTSCHEIDUNGEN = ['gleiche_person' => 'Gleiche Person (zusammengeführt)', 'andere_person' => 'Andere Person'];

    private const FEST = ['antrag_id', 'art', 'kunde_id', 'kandidaten', 'erfasst_von', 'partner_id', 'grund', 'created_at'];

    protected $fillable = ['antrag_id', 'art', 'status', 'kunde_id', 'kandidaten', 'erfasst_von', 'partner_id', 'grund'];

    protected $hidden = ['kandidaten'];

    protected function casts(): array
    {
        return ['kandidaten' => 'encrypted:array', 'entschieden_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $z) {
            foreach (self::FEST as $feld) {
                if ($z->isDirty($feld)) {
                    throw new LogicException("Das Feld {$feld} einer Kundenzuordnung ist unveraenderlich.");
                }
            }
            if ($z->getOriginal('entscheidung') !== null) {
                throw new LogicException('Eine getroffene Entscheidung wird nicht mehr geaendert.');
            }
        });
        static::deleting(fn () => throw new LogicException('Kundenzuordnungen werden nicht geloescht.'));
    }

    /** @return BelongsTo<GkvAntrag, $this> */
    public function antrag(): BelongsTo
    {
        return $this->belongsTo(GkvAntrag::class, 'antrag_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function kunde(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'kunde_id');
    }

    /** @return BelongsTo<User, $this> */
    public function erfasser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'erfasst_von');
    }

    /** @return BelongsTo<User, $this> */
    public function entscheider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entschieden_von');
    }
}
