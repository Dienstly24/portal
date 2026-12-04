<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Kundenschutz-Protokoll (Tabelle kunden_zugriffslog), append-only.
 * Schreiben NUR ueber protokolliere() - die IP/Geraet kommen aus der
 * laufenden Anfrage, nie aus Nutzereingaben.
 */
class KundenZugriff extends Model
{
    protected $table = 'kunden_zugriffslog';

    public const UPDATED_AT = null;

    public const AKTIONEN = ['view', 'view_telefon', 'view_iban', 'view_dokument', 'download', 'print', 'export_attempt', 'fremdzugriff', 'anlegen'];

    protected $fillable = ['user_id', 'customer_id', 'gkv_antrag_id', 'aktion', 'ip_adresse', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Das Zugriffsprotokoll ist unveraenderlich.'));
        static::deleting(fn () => throw new LogicException('Das Zugriffsprotokoll ist unveraenderlich.'));
    }

    public static function protokolliere(?User $user, ?string $customerId, string $aktion, ?int $antragId = null): self
    {
        if (! in_array($aktion, self::AKTIONEN, true)) {
            throw new LogicException('Unbekannte Zugriffsaktion: '.$aktion);
        }
        $request = app()->bound('request') ? request() : null;

        return self::create([
            'user_id' => $user?->id,
            'customer_id' => $customerId,
            'gkv_antrag_id' => $antragId,
            'aktion' => $aktion,
            'ip_adresse' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }
}
