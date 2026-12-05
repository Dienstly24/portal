<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein auf der OFFIZIELLEN Website einer Kasse gefundenes PDF (GKV Punkt 7).
 *
 * Ein Fund ist NIE eine Formularfassung. `vorschlag_art` ist nur ein
 * Vorschlag aus Linktext/Adresse und gilt nie als Einstufung; die Art
 * (`art`) setzt erst ein Mensch bei der Pruefung. Produktiv wird ein Fund
 * nur ueber den bestehenden Weg: Uebernahme als neue Fassung -> Test ->
 * Freigabe. Jede neue Datei an derselben Adresse ist ein NEUER Fund mit
 * `vorgaenger_id` - fruehere Funde (und damit uebernommene Fassungen)
 * bleiben unveraendert nachvollziehbar.
 */
class GkvDokumentFund extends Model
{
    protected $table = 'gkv_dokument_funde';

    public const STATUS_TEXT = [
        'neu' => 'Neu gefunden – Prüfung offen',
        'geaendert' => 'Neue Fassung gefunden – Prüfung offen',
        'uebernommen' => 'Als Formularfassung übernommen',
        'verworfen' => 'Verworfen',
        'nicht_mehr_verfuegbar' => 'Auf der Website nicht mehr verfügbar',
    ];

    public const STATUS_BADGE = [
        'neu' => 'badge-pending', 'geaendert' => 'badge-pending', 'uebernommen' => 'badge-active', 'verworfen' => 'badge-closed', 'nicht_mehr_verfuegbar' => 'badge-closed',
    ];

    /** Status, die noch eine menschliche Entscheidung brauchen. */
    public const OFFEN = ['neu', 'geaendert'];

    /**
     * Die DREI benoetigten Dokumentarten (Betreiber-Spezifikation 05.12.2026).
     * Alles andere (Befreiung, Kuendigung, Aenderungen, SEPA, Einwilligungen,
     * Bescheinigungen ...) wird weder gesucht noch geladen noch angezeigt.
     */
    public const ARTEN = ['mitgliedsantrag', 'familienantrag', 'bonusantrag'];

    protected $fillable = ['krankenkasse_id', 'quelle_url', 'quelle_hash', 'gefunden_auf', 'linktext', 'dateiname', 'sha256', 'bytes', 'etag', 'last_modified',
        'datei_pfad', 'status', 'vorschlag_art', 'art', 'vorgaenger_id', 'formular_version_id', 'geprueft_von', 'geprueft_at', 'pruef_notiz',
        'abgerufen_at'];

    protected function casts(): array
    {
        return ['geprueft_at' => 'datetime', 'abgerufen_at' => 'datetime'];
    }

    /** @return array<string, string> Art => Bezeichnung (nur die drei benoetigten) */
    public static function arten(): array
    {
        return array_intersect_key(GkvFormular::ARTEN, array_flip(self::ARTEN));
    }

    public function offen(): bool
    {
        return in_array($this->status, self::OFFEN, true);
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }

    /** @return BelongsTo<self, $this> */
    public function vorgaenger(): BelongsTo
    {
        return $this->belongsTo(self::class, 'vorgaenger_id');
    }

    /** @return BelongsTo<GkvFormularVersion, $this> */
    public function formularVersion(): BelongsTo
    {
        return $this->belongsTo(GkvFormularVersion::class, 'formular_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pruefer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'geprueft_von');
    }
}
