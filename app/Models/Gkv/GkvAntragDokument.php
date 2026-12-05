<?php

namespace App\Models\Gkv;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Anhang eines GKV-Antrags: ein VERWEIS auf ein Dokument der zentralen
 * Kundenakte (`documents`), keine Kopie. Dasselbe Dokument kann so bei
 * spaeteren Antraegen wiederverwendet werden; je Antrag wird es eigens
 * geprueft (ein vorhandenes Dokument gilt nie automatisch als gueltig).
 *
 * Entfernen ist ein Vermerk (entfernt_at) - die Zeile bleibt als Historie.
 */
class GkvAntragDokument extends Model
{
    protected $table = 'gkv_antrag_dokumente';

    public const STATUS = ['ungeprueft' => 'Ungeprüft', 'geprueft' => 'Geprüft', 'abgelehnt' => 'Abgelehnt'];

    protected $fillable = ['antrag_id', 'document_id', 'dokumenttyp', 'status', 'mitsenden', 'hinzugefuegt_von', 'notiz'];

    protected function casts(): array
    {
        return ['mitsenden' => 'boolean', 'geprueft_at' => 'datetime', 'entfernt_at' => 'datetime', 'versendet_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $d) {
            foreach (['antrag_id', 'document_id'] as $feld) {
                if ($d->isDirty($feld)) {
                    throw new LogicException("Das Feld {$feld} eines Anhangs ist unveraenderlich.");
                }
            }
            if ($d->getOriginal('versendet_at') !== null && $d->isDirty(['status', 'mitsenden', 'entfernt_at', 'dokumenttyp'])) {
                throw new LogicException('Ein bereits versendeter Anhang wird nicht mehr geaendert.');
            }
        });
        static::deleting(fn () => throw new LogicException('Anhaenge werden nicht geloescht - entfernen statt loeschen.'));
    }

    public function aktiv(): bool
    {
        return $this->entfernt_at === null;
    }

    /** @return BelongsTo<GkvAntrag, $this> */
    public function antrag(): BelongsTo
    {
        return $this->belongsTo(GkvAntrag::class, 'antrag_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function dokument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function hinzugefuegtVon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hinzugefuegt_von');
    }

    /** @return BelongsTo<User, $this> */
    public function geprueftVon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'geprueft_von');
    }
}
