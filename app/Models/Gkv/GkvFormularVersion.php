<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Eine Fassung eines Kassenformulars. Einmal angelegt, aendern sich PDF und
 * Mapping NIE mehr - Antraege zeigen auf genau diese Fassung (pdf_vorlage_id).
 * Eine neue Fassung ist eine neue Zeile.
 * @property array<string, mixed>|null $field_mapping
 * @property Carbon|null $gueltig_ab
 * @property Carbon|null $gueltig_bis
 */
class GkvFormularVersion extends Model
{
    protected $table = 'gkv_formular_versionen';

    public const TYPEN = ['acroform' => 'AcroForm (ausfuellbar)', 'flach' => 'Flach (Koordinaten)', 'scan' => 'Scan (Koordinaten)'];

    protected $fillable = ['formular_id', 'version_nr', 'pdf_pfad', 'pdf_hash', 'pdf_typ', 'field_mapping', 'version_date', 'erstellt_von', 'notiz', 'dateiname', 'gueltig_ab', 'gueltig_bis'];

    protected function casts(): array
    {
        return ['field_mapping' => 'array', 'version_date' => 'date', 'gueltig_ab' => 'date', 'gueltig_bis' => 'date', 'freigegeben_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            foreach (['formular_id', 'version_nr', 'pdf_pfad', 'pdf_hash', 'pdf_typ', 'field_mapping'] as $feld) {
                if ($v->isDirty($feld)) {
                    throw new LogicException('Eine Formularfassung ist unveraenderlich - neue Fassung anlegen.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Formularfassungen werden nie geloescht.'));
    }

    /** @return BelongsTo<GkvFormular, $this> */
    public function formular(): BelongsTo
    {
        return $this->belongsTo(GkvFormular::class, 'formular_id');
    }

    /** @return BelongsTo<User, $this> */
    public function ersteller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'erstellt_von');
    }

    /** @return HasMany<GkvFormularTest, $this> */
    public function tests(): HasMany
    {
        return $this->hasMany(GkvFormularTest::class, 'version_id')->orderByDesc('id');
    }

    /** Letzter Testlauf (oder null). */
    public function letzterTest(): ?GkvFormularTest
    {
        return $this->tests()->first();
    }

    /** Abgelaufen = gueltig_bis liegt vor heute. */
    public function abgelaufen(): bool
    {
        return $this->gueltig_bis !== null && $this->gueltig_bis->lt(now()->startOfDay());
    }

    public function hatErfolgreichenTest(): bool
    {
        return $this->tests()->where('ergebnis', 'ok')->exists();
    }
}
