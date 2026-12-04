<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ein Arbeitgeber als EIGENE Einheit (Phase 3d). Mehrere Kunden koennen
 * beim selben Betrieb beschaeftigt sein - je Betrieb genau ein Datensatz
 * (Abgleich ueber `schluessel` + PLZ bzw. Betriebsnummer, siehe
 * App\Services\Kundendaten\BeschaeftigungService).
 *
 * @property int $id
 * @property string $name
 * @property string $schluessel
 * @property string|null $rechtsform
 * @property string|null $strasse
 * @property string|null $hausnummer
 * @property string|null $plz
 * @property string|null $ort
 * @property string|null $land
 * @property string|null $betriebsnummer
 * @property string|null $telefon
 * @property string|null $email
 */
class Arbeitgeber extends Model
{
    protected $table = 'arbeitgeber';

    protected $fillable = ['name', 'schluessel', 'rechtsform', 'strasse', 'hausnummer', 'plz', 'ort', 'land',
        'betriebsnummer', 'telefon', 'email'];

    /** @return HasMany<Beschaeftigung, $this> */
    public function beschaeftigungen(): HasMany
    {
        return $this->hasMany(Beschaeftigung::class, 'arbeitgeber_id');
    }

    /** Anschrift als eine Zeile ("Strasse 1, 12345 Ort") - leer, wenn unbekannt. */
    public function anschrift(): string
    {
        $strasse = trim(($this->strasse ?? '').' '.($this->hausnummer ?? ''));
        $ort = trim(($this->plz ?? '').' '.($this->ort ?? ''));

        return implode(', ', array_filter([$strasse, $ort], fn ($t) => $t !== ''));
    }
}
