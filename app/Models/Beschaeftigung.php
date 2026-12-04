<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Eine Beschaeftigung eines Kunden bei einem Arbeitgeber (Phase 3d). Der
 * Verlauf bleibt erhalten: ein Wechsel legt eine neue Zeile an, die alte
 * bleibt als Historie stehen. Personalnummer und Brutto sind verschluesselt.
 *
 * @property int $id
 * @property string $customer_id
 * @property int $arbeitgeber_id
 * @property Carbon|null $eintritt
 * @property Carbon|null $austritt
 * @property string $status
 * @property string|null $personalnummer
 * @property string|null $steuerklasse
 * @property string|null $wochenstunden
 * @property string|null $monatsstunden
 * @property string|null $vertragsart
 * @property string|null $taetigkeit
 * @property string|null $letzter_abrechnungsmonat
 * @property string|null $brutto
 * @property string|null $document_id
 * @property-read Arbeitgeber $arbeitgeber
 */
class Beschaeftigung extends Model
{
    protected $table = 'beschaeftigungen';

    public const STATUS = [
        'aktiv' => 'Aktiv',
        'beendet' => 'Beendet',
        'unbekannt' => 'Unbekannt',
    ];

    public const VERTRAGSARTEN = [
        'vollzeit' => 'Vollzeit',
        'teilzeit' => 'Teilzeit',
        'minijob' => 'Minijob',
        'midijob' => 'Midijob',
        'ausbildung' => 'Ausbildung',
        'befristet' => 'Befristet',
    ];

    protected $fillable = ['customer_id', 'arbeitgeber_id', 'eintritt', 'austritt', 'status', 'personalnummer',
        'steuerklasse', 'wochenstunden', 'monatsstunden', 'vertragsart', 'taetigkeit', 'letzter_abrechnungsmonat',
        'brutto', 'document_id', 'user_id'];

    protected function casts(): array
    {
        return [
            'eintritt' => 'date',
            'austritt' => 'date',
            'personalnummer' => 'encrypted',
            'brutto' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Arbeitgeber, $this> */
    public function arbeitgeber(): BelongsTo
    {
        return $this->belongsTo(Arbeitgeber::class, 'arbeitgeber_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
