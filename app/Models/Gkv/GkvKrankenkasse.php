<?php

namespace App\Models\Gkv;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Krankenkasse der Universal-Engine: alles Kassenspezifische steht in
 * `config` (JSON) und in den Zeilen der Kasse - nie im Code.
 * @property array<string, mixed>|null $config
 * @property array<string, array<string, mixed>>|null $stammdaten_quelle
 * @property array<string, mixed>|null $abgleich
 */
class GkvKrankenkasse extends Model
{
    protected $table = 'gkv_krankenkassen';

    public const VERSANDWEGE = ['email', 'portal', 'post'];

    protected $fillable = ['name', 'kurzname', 'ik_nummer', 'anschrift', 'website', 'telefon', 'fax', 'email_allgemein', 'notiz_intern', 'versandweg', 'antrag_email', 'portal_url', 'zustaendig_user_id', 'config'];

    /** Nachrichtenarten, fuer die je Kasse ein Kontakt bestimmt wird (config.routing). */
    public const NACHRICHTENARTEN = [
        'antrag' => 'Neuer Antrag',
        'rueckfrage' => 'Rückfrage',
        'unterlagen' => 'Fehlende Unterlagen',
        'provision' => 'Provision / Abrechnung',
    ];

    /** Standard-Rolle eines Kontakts je Nachrichtenart, wenn kein Kontakt bestimmt ist. */
    public const ROUTING_STANDARD = [
        'antrag' => 'antragseingang', 'rueckfrage' => 'rueckfragen',
        'unterlagen' => 'fehlende_unterlagen', 'provision' => 'provisionen',
    ];

    protected function casts(): array
    {
        return ['config' => 'array', 'aktiv' => 'boolean', 'stammdaten_quelle' => 'array', 'abgleich' => 'array', 'auto_abgleich' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $k) => $k->uuid = $k->uuid ?: (string) Str::uuid());
    }

    /** @return HasMany<GkvDokumentFund, $this> */
    public function dokumentFunde(): HasMany
    {
        return $this->hasMany(GkvDokumentFund::class, 'krankenkasse_id');
    }

    /** @return HasMany<GkvTarif, $this> */
    public function tarife(): HasMany
    {
        return $this->hasMany(GkvTarif::class, 'krankenkasse_id');
    }

    /** @return HasMany<GkvKassenKontakt, $this> */
    public function kontakte(): HasMany
    {
        return $this->hasMany(GkvKassenKontakt::class, 'krankenkasse_id');
    }

    /** @return HasMany<GkvFormular, $this> */
    public function formulare(): HasMany
    {
        return $this->hasMany(GkvFormular::class, 'krankenkasse_id');
    }

    /** Die EINE Unternehmens-Vermittler-ID dieser Kasse (oder null). */
    public function vermittlerId(): ?string
    {
        $wert = GkvVermittlernummer::where('krankenkasse_id', $this->id)->where('inhaber_type', 'firma')
            ->where('aktiv', true)->value('vermittler_id');

        return is_string($wert) && trim($wert) !== '' ? trim($wert) : null;
    }

    /**
     * Kontakt fuer eine Nachrichtenart: der in config.routing bestimmte
     * (nur wenn aktiv und mit E-Mail), sonst der erste aktive Kontakt der
     * Standard-Rolle, sonst (ausser bei Antraegen) der allgemeine Kontakt.
     */
    public function kontaktFuer(string $art): ?GkvKassenKontakt
    {
        $id = (int) (($this->config ?? [])['routing'][$art] ?? 0);
        $basis = GkvKassenKontakt::where('krankenkasse_id', $this->id)->where('aktiv', true)->whereNotNull('email')->where('email', '!=', '');
        if ($id > 0 && ($k = (clone $basis)->whereKey($id)->first())) {
            return $k;
        }
        $rolle = self::ROUTING_STANDARD[$art] ?? null;
        $treffer = $rolle ? (clone $basis)->where('rolle', $rolle)->orderBy('id')->first() : null;
        // Ein ANTRAG geht nie still an die allgemeine Adresse: dafuer muss
        // der Kontakt ausdruecklich bestimmt sein (Antragseingang/Routing).
        if ($treffer || $art === 'antrag') {
            return $treffer;
        }

        return (clone $basis)->where('rolle', 'allgemein')->orderBy('id')->first();
    }

    /** Kurzzeichen fuer Karten ohne Logo (keine fremden Markenbilder im Repo). */
    public function kuerzel(): string
    {
        $basis = trim((string) ($this->kurzname ?: $this->name));

        return mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', $basis) ?: '?', 0, 3));
    }

    /** @return BelongsTo<User, $this> */
    public function zustaendig(): BelongsTo
    {
        return $this->belongsTo(User::class, 'zustaendig_user_id');
    }
}
