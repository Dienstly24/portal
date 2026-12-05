<?php

namespace App\Models\Gkv;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * GKV-Antrag mit eigenem 10-Stufen-Lebenszyklus.
 *
 * Unveraenderlich nach dem Anlegen: uuid, vorgangsnummer, customer_id,
 * created_by, krankenkasse_id, vermittler_id_used.
 * Status, assigned_to und approved_by aendert NUR der GkvAntragService
 * (protokolliert) - ein direktes save() mit geaendertem Status scheitert.
 *
 * @property int $id
 * @property string $status
 * @property array<string, mixed>|null $antrag_daten
 * @property Carbon|null $beginn_datum
 * @property string|null $mitgliedsnummer
 * @property array<string, mixed>|null $erfassung
 * @property string|null $kunden_zuordnung
 */
class GkvAntrag extends Model
{
    protected $table = 'gkv_antraege';

    public const STATUS = [
        'entwurf', 'bereit', 'in_pruefung', 'genehmigt', 'versendet',
        'versand_fehlgeschlagen', 'bestaetigt', 'abgelehnt', 'zurueckgezogen', 'abgeschlossen',
    ];

    /**
     * Verstaendliche Bezeichnung je Status fuer die Beraterwelt (UX
     * 05.12.2026). Gespeichert und geprueft wird weiter der Schluessel -
     * das hier ist reine Anzeige. Partner sehen weiterhin PARTNER_STATUS.
     */
    public const STATUS_TEXT = [
        'entwurf' => 'Entwurf',
        'bereit' => 'Bereit zur Prüfung',
        'in_pruefung' => 'In Prüfung',
        'genehmigt' => 'Freigegeben – Versand offen',
        'versendet' => 'Versendet – Antwort offen',
        'versand_fehlgeschlagen' => 'Versand fehlgeschlagen',
        'bestaetigt' => 'Von der Kasse bestätigt',
        'abgelehnt' => 'Abgelehnt',
        'zurueckgezogen' => 'Zurückgezogen',
        'abgeschlossen' => 'Abgeschlossen',
    ];

    /** Badge-Klasse je Status (Bausteine aus components.css). */
    public const STATUS_BADGE = [
        'entwurf' => 'badge-open',
        'bereit' => 'badge-pending',
        'in_pruefung' => 'badge-pending',
        'genehmigt' => 'badge-waiting',
        'versendet' => 'badge-waiting',
        'versand_fehlgeschlagen' => 'badge-danger',
        'bestaetigt' => 'badge-active',
        'abgelehnt' => 'badge-rejected',
        'zurueckgezogen' => 'badge-closed',
        'abgeschlossen' => 'badge-closed',
    ];

    /** Arbeitsgruppen fuer Listen-Filter und die Aufgaben der Uebersicht. */
    public const GRUPPEN = [
        'neu' => ['entwurf'],
        'bearbeitung' => ['bereit', 'in_pruefung', 'genehmigt'],
        'offen' => ['entwurf', 'bereit', 'in_pruefung', 'genehmigt', 'versand_fehlgeschlagen'],
    ];

    public const GRUPPEN_TEXT = ['neu' => 'Neu', 'bearbeitung' => 'In Bearbeitung', 'offen' => 'Alle offenen'];

    public static function statusText(?string $status): string
    {
        return self::STATUS_TEXT[$status ?? ''] ?? (string) $status;
    }

    /** Erlaubte Uebergaenge (Spec Abschnitt 5). zurueckgezogen: siehe ZURUECKZIEHBAR. */
    public const UEBERGAENGE = [
        'entwurf' => ['bereit'],
        'bereit' => ['in_pruefung'],
        'in_pruefung' => ['genehmigt', 'entwurf'],
        'genehmigt' => ['versendet', 'versand_fehlgeschlagen'],
        'versand_fehlgeschlagen' => ['genehmigt'],
        'versendet' => ['bestaetigt', 'abgelehnt'],
        'bestaetigt' => ['abgeschlossen'],
        'abgelehnt' => [],
        'zurueckgezogen' => [],
        'abgeschlossen' => [],
    ];

    /** Endzustaende: von hier aus gibt es auch kein Zurueckziehen mehr. */
    public const ENDZUSTAENDE = ['abgelehnt', 'zurueckgezogen', 'abgeschlossen'];

    /** Diese Zustaende verlangen eine Begruendung (notiz). */
    public const BEGRUENDUNG_PFLICHT = ['abgelehnt', 'zurueckgezogen'];

    /** Was ein Partner von einem Status sieht - nie die interne Stufe. */
    public const PARTNER_STATUS = [
        'entwurf' => 'Entwurf',
        'bereit' => 'In Bearbeitung',
        'in_pruefung' => 'In Bearbeitung',
        'genehmigt' => 'In Bearbeitung',
        'versand_fehlgeschlagen' => 'In Bearbeitung',
        'versendet' => 'Versendet',
        'bestaetigt' => 'Bestaetigt',
        'abgeschlossen' => 'Abgeschlossen',
        'abgelehnt' => 'Abgelehnt',
        'zurueckgezogen' => 'Zurueckgezogen',
    ];

    private const UNVERAENDERLICH = ['uuid', 'vorgangsnummer', 'customer_id', 'created_by', 'krankenkasse_id', 'vermittler_id_used'];

    private const NUR_UEBER_SERVICE = ['status', 'assigned_to', 'approved_by', 'kunden_zuordnung'];

    protected $fillable = ['tarif_id', 'antrag_daten', 'erfassung', 'beginn_datum', 'pdf_vorlage_id', 'pdf_dokument_id', 'mitgliedsnummer'];

    protected $hidden = ['antrag_daten', 'erfassung', 'kunden_zuordnung'];

    /** Vom Service gesetzt, solange er Status/Zuweisung aendert. */
    private bool $serviceSchreibt = false;

    protected function casts(): array
    {
        return [
            'antrag_daten' => 'encrypted:array',
            // Personen-/Familiendaten DIESES Antrags (Phase 2) - Quelle des Formulars
            'erfassung' => 'encrypted:array',
            'beginn_datum' => 'date',
            'email_versendet_at' => 'datetime',
            'bestaetigt_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->uuid = $a->uuid ?: (string) Str::uuid();
            if (! in_array($a->status ?? 'entwurf', self::STATUS, true)) {
                throw new LogicException('Unbekannter Antragsstatus.');
            }
            if (trim((string) $a->vermittler_id_used) === '') {
                throw new LogicException('Ein Antrag braucht eine Vermittler-ID.');
            }
        });

        static::updating(function (self $a) {
            foreach (self::UNVERAENDERLICH as $feld) {
                if ($a->isDirty($feld)) {
                    throw new LogicException("Das Feld {$feld} eines GKV-Antrags ist unveraenderlich.");
                }
            }
            if ($a->isDirty('pdf_vorlage_id') && $a->getOriginal('pdf_vorlage_id') !== null) {
                throw new LogicException('Die Formularfassung eines Antrags ist eingefroren.');
            }
            if (! $a->serviceSchreibt) {
                foreach (self::NUR_UEBER_SERVICE as $feld) {
                    if ($a->isDirty($feld)) {
                        throw new LogicException("Das Feld {$feld} aendert nur der GkvAntragService.");
                    }
                }
            }
        });

        static::deleting(fn () => throw new LogicException('GKV-Antraege werden nicht geloescht - zurueckziehen statt loeschen.'));
    }

    /** @internal nur fuer App\Services\Gkv\GkvAntragService */
    public function speichereDurchService(): void
    {
        $this->serviceSchreibt = true;
        try {
            $this->save();
        } finally {
            $this->serviceSchreibt = false;
        }
    }

    /**
     * Row-Level-Isolation (P2). admin sieht alles; Mitarbeiter nur, was
     * sie angelegt haben oder bearbeiten; ein Partner nur die Antraege
     * seiner Partnerfirma. Alle anderen (Kunden, kein Login): nichts.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSichtbarFuer(Builder $query, ?User $user): Builder
    {
        if (! $user || ! ($user->is_active ?? true)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->role === 'admin') {
            return $query;
        }
        if ($user->isStaff()) {
            return $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('assigned_to', $user->id));
        }
        if ($user->role === 'partner') {
            $partnerId = Partner::where('user_id', $user->id)->where('is_active', true)->value('id');

            return $partnerId
                ? $query->where('partner_id', $partnerId)
                : $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('1 = 0');
    }

    public function istSichtbarFuer(?User $user): bool
    {
        return static::query()->sichtbarFuer($user)->whereKey($this->getKey())->exists();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<GkvKrankenkasse, $this> */
    public function krankenkasse(): BelongsTo
    {
        return $this->belongsTo(GkvKrankenkasse::class, 'krankenkasse_id');
    }

    /** @return BelongsTo<GkvTarif, $this> */
    public function tarif(): BelongsTo
    {
        return $this->belongsTo(GkvTarif::class, 'tarif_id');
    }

    /** @return HasMany<GkvAntragVerlauf, $this> */
    public function verlauf(): HasMany
    {
        return $this->hasMany(GkvAntragVerlauf::class, 'antrag_id')->orderBy('id');
    }

    /** @return HasMany<GkvAntragZuweisung, $this> */
    public function zuweisungen(): HasMany
    {
        return $this->hasMany(GkvAntragZuweisung::class, 'antrag_id')->orderBy('id');
    }

    /** @return HasMany<GkvAntragNachricht, $this> */
    public function nachrichten(): HasMany
    {
        return $this->hasMany(GkvAntragNachricht::class, 'antrag_id')->orderByDesc('id');
    }

    /** @return BelongsTo<GkvFormularVersion, $this> */
    public function vorlage(): BelongsTo
    {
        return $this->belongsTo(GkvFormularVersion::class, 'pdf_vorlage_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function pdfDokument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'pdf_dokument_id');
    }

    /** @return BelongsTo<User, $this> */
    public function bearbeiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<GkvAntragDokument, $this> Anhaenge (aktive und entfernte) */
    public function dokumente(): HasMany
    {
        return $this->hasMany(GkvAntragDokument::class, 'antrag_id')->orderBy('id');
    }

    /** @return HasMany<GkvKundenzuordnung, $this> interne Zuordnungs-Historie */
    public function zuordnungen(): HasMany
    {
        return $this->hasMany(GkvKundenzuordnung::class, 'antrag_id')->orderBy('id');
    }

    /**
     * Darf der Nutzer die KUNDENAKTE hinter diesem Antrag sehen? Nein heisst:
     * er arbeitet ausschliesslich mit den Daten, die er selbst erfasst hat
     * (erfassung) - nie mit dem Kundenstamm (Abschnitt 29).
     */
    public function kundenakteSichtbarFuer(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->canAccessCustomer($this->customer_id);
    }

    /** Anzeigename aus Sicht des Nutzers - ohne Akteneinsicht nur der erfasste Name. */
    public function kundenNameFuer(?User $user): string
    {
        $e = (array) ($this->erfassung ?? []);
        $erfasst = trim(($e['vorname'] ?? '').' '.($e['nachname'] ?? ''));
        if ($erfasst !== '' && ! $this->kundenakteSichtbarFuer($user)) {
            return $erfasst;
        }
        if ($this->kundenakteSichtbarFuer($user)) {
            return (string) ($this->customer->user->name ?? $erfasst);
        }
        // Altbestand ohne Erfassung: ein Partner sieht den Namen nur bei
        // einem Kunden SEINER Partnerfirma
        if ($user !== null && $user->role === 'partner' && $this->customer?->partner_id !== null
            && Partner::where('user_id', $user->id)->whereKey($this->customer->partner_id)->exists()) {
            return (string) ($this->customer->user->name ?? 'Kunde');
        }

        return $erfasst !== '' ? $erfasst : 'Kunde';
    }

    /** @return BelongsTo<User, $this> */
    public function ersteller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
