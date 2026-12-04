<?php

namespace App\Services\Kundendaten;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\KundenFeldherkunft;
use App\Support\Laendercode;
use Carbon\Carbon;

/**
 * Herkunft und Status je Kundenfeld (Universelle Erkennung, Phase 3c;
 * Spec Abschnitte 9, 11, 13).
 *
 * Status:
 *  - automatisch : aus einem Dokument uebernommen, sicher gelesen
 *  - unklar      : aus einem Dokument uebernommen, aber unsicher gelesen
 *                  (Foto/Scan, KI) - ein Mitarbeiter sollte es bestaetigen
 *  - bestaetigt  : von einem Mitarbeiter bestaetigt (oder selbst erfasst)
 *  - korrigiert  : von einem Mitarbeiter geaendert bzw. der Dokumentwert
 *                  wurde bewusst uebernommen
 *  - widerspruch : ein Dokument nennt einen ANDEREN Wert als die Akte. Die
 *                  Akte bleibt unveraendert (nie still ueberschrieben), der
 *                  Dokumentwert steht verschluesselt daneben, bis ein
 *                  Mitarbeiter entscheidet.
 */
final class FeldHerkunft
{
    public const AUTOMATISCH = 'automatisch';
    public const UNKLAR = 'unklar';
    public const BESTAETIGT = 'bestaetigt';
    public const KORRIGIERT = 'korrigiert';
    public const WIDERSPRUCH = 'widerspruch';

    public const STATUS = [
        self::AUTOMATISCH => 'automatisch',
        self::UNKLAR => 'unklar',
        self::BESTAETIGT => 'bestätigt',
        self::KORRIGIERT => 'korrigiert',
        self::WIDERSPRUCH => 'widersprüchlich',
    ];

    /**
     * Felder, deren Dokumentwert ein Mitarbeiter per Knopf uebernehmen darf
     * (Kunde bzw. Familienmitglied). Alles andere laeuft ueber das Formular.
     */
    public const UEBERNEHMBAR_KUNDE = ['birth_date', 'birth_place', 'birth_country', 'nationality', 'nationality_code',
        'marital_status', 'occupation', 'employer_name', 'employer_address', 'gender',
        'health_insurance_company', 'health_insurance_number', 'health_insurance_type', 'health_insurance_status',
        'health_insurance_start', 'pension_insurance_number', 'tax_id', 'iban', 'account_holder', 'bic'];

    public const UEBERNEHMBAR_FAMILIE = ['birth_date', 'birth_place', 'birth_country', 'nationality', 'nationality_code',
        'marital_status', 'gender', 'health_insurance_company', 'health_insurance_number', 'health_insurance_status',
        'health_insurance_start', 'pension_insurance_number', 'tax_id'];

    /**
     * Ein Wert wurde aus einem Dokument in ein LEERES Feld uebernommen.
     * Ein bestaetigter/korrigierter Stand wird dabei nie herabgestuft.
     */
    public function uebernommen(Customer $customer, ?CustomerFamily $mitglied, string $feld, ?Document $document, bool $sicher, ?int $userId): void
    {
        $eintrag = $this->eintrag($customer, $mitglied, $feld);
        if ($eintrag->exists && in_array($eintrag->status, [self::BESTAETIGT, self::KORRIGIERT], true)) {
            return;
        }
        $eintrag->fill([
            'quelle' => $document !== null ? 'dokument' : 'manuell',
            'document_id' => $document?->id,
            'dokument_typ' => $document?->ai_type,
            'status' => $sicher ? self::AUTOMATISCH : self::UNKLAR,
            'abweichender_wert' => null,
            'user_id' => $userId,
        ])->save();
    }

    /**
     * Ein Dokument nennt einen anderen Wert als die Akte: festhalten, NICHT
     * ueberschreiben. Die Herkunft des gespeicherten Werts (quelle) bleibt,
     * document_id zeigt auf das widersprechende Dokument.
     */
    public function widerspruch(Customer $customer, ?CustomerFamily $mitglied, string $feld, Document $document, string $dokumentWert, ?int $userId): void
    {
        $eintrag = $this->eintrag($customer, $mitglied, $feld);
        $eintrag->fill([
            'quelle' => $eintrag->exists ? $eintrag->quelle : 'bestand',
            'document_id' => $document->id,
            'dokument_typ' => $document->ai_type,
            'status' => self::WIDERSPRUCH,
            'abweichender_wert' => $dokumentWert,
            'user_id' => $userId,
        ])->save();
    }

    /** Ein Mitarbeiter hat das Feld im Formular geaendert. */
    public function manuellGeaendert(Customer $customer, ?CustomerFamily $mitglied, string $feld, ?int $userId): void
    {
        $eintrag = $this->eintrag($customer, $mitglied, $feld);
        $eintrag->fill([
            // Ein vorher aus einem Dokument stammender Wert ist jetzt
            // korrigiert; ein frei erfasster ist vom Mitarbeiter bestaetigt.
            'status' => $eintrag->exists ? self::KORRIGIERT : self::BESTAETIGT,
            'quelle' => 'manuell',
            'abweichender_wert' => null,
            'user_id' => $userId,
        ])->save();
    }

    /** Der gespeicherte Wert ist richtig - ein Widerspruch wird verworfen. */
    public function bestaetigen(Customer $customer, ?CustomerFamily $mitglied, string $feld, ?int $userId): ?KundenFeldherkunft
    {
        $eintrag = $this->vorhanden($customer, $mitglied, $feld);
        if ($eintrag === null) {
            return null;
        }
        $verworfen = $eintrag->status === self::WIDERSPRUCH;
        $eintrag->fill(['status' => self::BESTAETIGT, 'abweichender_wert' => null, 'user_id' => $userId])->save();
        $this->protokoll($customer, $mitglied, $feld, $verworfen ? 'widerspruch_verworfen' : 'bestaetigt', $userId);

        return $eintrag;
    }

    /**
     * Der Dokumentwert eines Widerspruchs ist richtig: er ersetzt - auf
     * ausdrueckliche Entscheidung des Mitarbeiters - den gespeicherten Wert.
     */
    public function dokumentwertUebernehmen(Customer $customer, ?CustomerFamily $mitglied, string $feld, ?int $userId): bool
    {
        $erlaubt = $mitglied !== null ? self::UEBERNEHMBAR_FAMILIE : self::UEBERNEHMBAR_KUNDE;
        $eintrag = $this->vorhanden($customer, $mitglied, $feld);
        if ($eintrag === null || $eintrag->status !== self::WIDERSPRUCH || ! in_array($feld, $erlaubt, true)
            || blank($eintrag->abweichender_wert)) {
            return false;
        }
        $ziel = $mitglied ?? $customer;
        $wert = (string) $eintrag->abweichender_wert;
        if ($feld === 'nationality') {
            // Ein MRZ-Code ("IRQ") wird zum Land; der Code zieht passend mit
            // (nie raten: unbekannt -> leer).
            $ziel->nationality_code = Laendercode::code($wert);
            $wert = Laendercode::istCode($wert) ? (string) Laendercode::land($wert) : $wert;
        }
        $ziel->{$feld} = $wert;
        $ziel->save();
        $eintrag->fill(['status' => self::KORRIGIERT, 'quelle' => 'dokument', 'abweichender_wert' => null, 'user_id' => $userId])->save();
        $this->protokoll($customer, $mitglied, $feld, 'dokumentwert_uebernommen', $userId);

        return true;
    }

    /**
     * Alle Eintraege eines Kunden: [person => [feld => Eintrag]], person ''
     * ist der Kunde selbst.
     *
     * @return array<string, array<string, KundenFeldherkunft>>
     */
    public function fuer(Customer $customer): array
    {
        $out = [];
        foreach (KundenFeldherkunft::query()->where('customer_id', $customer->id)->with('document:id,file_name')->get() as $e) {
            $out[(string) $e->person][$e->feld] = $e;
        }

        return $out;
    }

    /**
     * Sind zwei Werte fachlich gleich? Gross/klein, Leerzeichen, Datumsformat
     * und Land/Staatsangehoerigkeit ("Syrien" = "Syrisch" = "SYR") zaehlen
     * nicht als Widerspruch.
     */
    public static function gleich(string $feld, mixed $alt, mixed $neu): bool
    {
        $a = self::normal($feld, $alt);
        $b = self::normal($feld, $neu);
        if ($a === $b) {
            return true;
        }
        if (in_array($feld, ['nationality', 'birth_country'], true)) {
            $ca = Laendercode::code((string) $alt);

            return $ca !== null && $ca === Laendercode::code((string) $neu);
        }

        return false;
    }

    private static function normal(string $feld, mixed $wert): string
    {
        if ($wert instanceof \DateTimeInterface) {
            return $wert->format('Y-m-d');
        }
        $s = trim((string) $wert);
        if (in_array($feld, ['birth_date', 'health_insurance_start'], true) && $s !== '') {
            try {
                return Carbon::parse($s)->format('Y-m-d');
            } catch (\Throwable) {
                return $s;
            }
        }

        return mb_strtolower((string) preg_replace('/\s+/u', '', $s));
    }

    private function eintrag(Customer $customer, ?CustomerFamily $mitglied, string $feld): KundenFeldherkunft
    {
        return KundenFeldherkunft::query()->firstOrNew(
            ['customer_id' => $customer->id, 'person' => self::person($mitglied), 'feld' => $feld],
            ['customer_family_id' => $mitglied?->id]
        );
    }

    private function vorhanden(Customer $customer, ?CustomerFamily $mitglied, string $feld): ?KundenFeldherkunft
    {
        return KundenFeldherkunft::query()->where('customer_id', $customer->id)
            ->where('person', self::person($mitglied))->where('feld', $feld)->first();
    }

    /** '' = der Kunde selbst, sonst die ID des Familienmitglieds. */
    private static function person(?CustomerFamily $mitglied): string
    {
        return $mitglied !== null ? (string) $mitglied->id : '';
    }

    private function protokoll(Customer $customer, ?CustomerFamily $mitglied, string $feld, string $aktion, ?int $userId): void
    {
        // Nur Feldname und Aktion - nie der Wert (KI-Regel: keine
        // Personendaten im Protokoll).
        ActivityLog::create([
            'user_id' => $userId,
            'action' => 'kundenfeld_'.$aktion,
            'entity_type' => 'customer',
            'entity_id' => $customer->id,
            'meta' => json_encode(['feld' => $feld, 'familienmitglied' => $mitglied?->id], JSON_UNESCAPED_UNICODE),
        ]);
    }
}
