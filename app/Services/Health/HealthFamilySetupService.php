<?php

namespace App\Services\Health;

use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Services\ContractHistoryService;
use App\Services\Kundendaten\FeldHerkunft;
use App\Support\Laendercode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Richtet nach der Mitarbeiter-Entscheidung den Krankenkassen-Fall ein
 * (Betreiber-Ablauf "Familie + Kassenwechsel"):
 *
 * - Der HAUPTVERSICHERTE ist der Kunde; die uebrigen Personen werden als
 *   Familienmitglieder angelegt (Status je Person: familienversichert oder
 *   eigenes Mitglied - die UI fragt den Mitarbeiter, Vorschlag: Vater).
 * - Das Wirksamkeitsdatum kommt aus HealthInsuranceSwitchCalculator
 *   (new_job sofort; wechsel/sonder: 1. des Monats +3).
 * - Bis zum Wirksamkeitsdatum bleibt der Kunde bei der ALTEN Kasse
 *   (health_insurance_company); der neue Vertrag steht auf 'pending' und wird
 *   am Stichtag automatisch aktiv (Befehl health:apply-due-switches).
 * - Der Verlauf (contract_histories) haelt fest: alte Kasse bis Stichtag-1,
 *   neue Kasse ab Stichtag, inkl. Grund und Rolle.
 */
class HealthFamilySetupService
{
    public function __construct(
        private readonly HealthInsuranceSwitchCalculator $calculator,
        private readonly ContractHistoryService $history,
    ) {
    }

    /**
     * @param list<array<string,mixed>> $persons  Personen des Vorgangs (FamilyBundleService)
     * @param array{haupt_index:int,members?:list<array{index:int,status?:string,relation?:string}>,
     *              switch_reason:string,job_start?:?string,old_insurer?:?string,new_insurer:string,
     *              submitted_at?:?string,source_document_id?:?string,created_by?:?int} $options
     * @return array{effective_date:string,contract_id:string,family_created:int,is_sonder:bool,mitglieder:array<int,string>}
     */
    public function setup(Customer $customer, array $persons, array $options): array
    {
        // Vertrag, Verlauf und Familienmitglieder entstehen ganz oder gar
        // nicht (innerhalb einer aeusseren Transaktion als Sicherungspunkt).
        return DB::transaction(fn () => $this->einrichten($customer, $persons, $options));
    }

    /**
     * @param list<array<string,mixed>> $persons
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function einrichten(Customer $customer, array $persons, array $options): array
    {
        $reason = $options['switch_reason'];
        if (! $this->calculator->isValidReason($reason)) {
            throw new \InvalidArgumentException('Unbekannter Wechsel-Grund: '.$reason);
        }

        $submitted = CarbonImmutable::parse($options['submitted_at'] ?? now()->toDateString());
        $jobStart = filled($options['job_start'] ?? null) ? CarbonImmutable::parse($options['job_start']) : null;
        $effective = $this->calculator->effectiveDate($submitted, $reason, $jobStart);

        $haupt = $persons[$options['haupt_index']] ?? [];
        $oldInsurer = $options['old_insurer'] ?? ($haupt['company'] ?? null);
        $newInsurer = $options['new_insurer'];

        // 1) Gesundheitsdaten des Kunden: KV-Nummer aus der Karte; die Kasse
        //    bleibt bis zum Stichtag die ALTE (Ist-Zustand).
        $updates = array_filter([
            'health_insurance_number' => blank($customer->health_insurance_number) ? ($haupt['health_insurance_number'] ?? null) : null,
            'health_insurance_company' => blank($customer->health_insurance_company) ? $oldInsurer : null,
        ], fn ($v) => filled($v));
        if ($updates !== []) {
            $customer->fill($updates)->save();
        }

        // 2) Neuer Kranken-Vertrag: pending bis zum Stichtag (der Befehl
        //    health:apply-due-switches aktiviert ihn und stellt die Kasse um).
        $contract = Contract::create([
            'customer_id' => $customer->id,
            'type' => 'krankenversicherung',
            'insurer' => $newInsurer,
            'status' => 'pending',
            'start_date' => $effective->toDateString(),
        ]);

        // 3) Verlauf: alte Kasse (laufend) + neue Kasse ab Stichtag - record()
        //    beendet den alten Zeitraum automatisch am Stichtag-1.
        if (filled($oldInsurer)) {
            $this->history->record([
                'customer_id' => (string) $customer->id,
                'branch' => 'krankenversicherung',
                'provider' => $oldInsurer,
                'role' => 'hauptversichert',
                'reason' => 'bestand',
                'created_by' => $options['created_by'] ?? null,
            ]);
        }
        $this->history->record([
            'customer_id' => (string) $customer->id,
            'contract_id' => (string) $contract->id,
            'branch' => 'krankenversicherung',
            'provider' => $newInsurer,
            'role' => 'hauptversichert',
            'effective_from' => $effective->toDateString(),
            'reason' => $reason,
            'source_document_id' => $options['source_document_id'] ?? null,
            'created_by' => $options['created_by'] ?? null,
        ]);

        // 4) Familienmitglieder anlegen (Mitarbeiter hat Status + Beziehung
        //    je Person entschieden; nicht ausgewaehlte werden uebersprungen).
        $created = 0;
        // Personen-Index -> angelegtes Familienmitglied (fuer die Zuordnung
        // der Dokumente dieser Person, documents.customer_family_id).
        $mitglieder = [];
        foreach (($options['members'] ?? []) as $member) {
            $person = $persons[$member['index'] ?? -1] ?? null;
            if ($person === null || (int) ($member['index'] ?? -1) === (int) $options['haupt_index']) {
                continue;
            }
            $status = in_array($member['status'] ?? null, array_keys(CustomerFamily::HEALTH_STATUS), true)
                ? $member['status'] : 'familienversichert';
            // Staatsangehoerigkeit: ein MRZ-Code ("SYR") wird zum Land, der
            // Code bleibt daneben; ein unbekannter Code wird nie geraten.
            $nat = filled($person['nationality'] ?? null) ? trim((string) $person['nationality']) : null;
            $natCode = $nat !== null ? Laendercode::code($nat) : null;
            if ($nat !== null && Laendercode::istCode($nat)) {
                $nat = Laendercode::land($nat);
            }
            $mitglied = CustomerFamily::create([
                'customer_id' => $customer->id,
                'name' => trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')),
                'relation' => $member['relation'] ?? 'Familienmitglied',
                'birth_date' => $person['birth_date'] ?? null,
                'gender' => $person['gender'] ?? null,
                'nationality' => $nat,
                'nationality_code' => $natCode,
                'health_insurance_status' => $status,
                'health_insurance_company' => $newInsurer,
                'health_insurance_number' => $person['health_insurance_number'] ?? null,
                'health_insurance_start' => $effective->toDateString(),
            ]);
            $mitglieder[(int) $member['index']] = (string) $mitglied->id;
            $this->herkunftErfassen($customer, $mitglied, $person, $options['created_by'] ?? null);
            $created++;
        }

        // 5) Stichtag schon erreicht (new_job sofort): direkt umstellen.
        if ($effective->lessThanOrEqualTo(CarbonImmutable::parse(now()->toDateString()))) {
            $contract->update(['status' => 'active']);
            $customer->fill(['health_insurance_company' => $newInsurer])->save();
        }

        ActivityLog::create([
            'user_id' => $options['created_by'] ?? null,
            'action' => 'health_switch_setup',
            'entity_type' => 'customer',
            'entity_id' => $customer->id,
            'meta' => json_encode([
                'reason' => $reason,
                'sonder' => $this->calculator->isSonder($reason),
                'effective' => $effective->toDateString(),
                'from' => $oldInsurer,
                'to' => $newInsurer,
                'family_created' => $created,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'effective_date' => $effective->toDateString(),
            'contract_id' => (string) $contract->id,
            'family_created' => $created,
            'is_sonder' => $this->calculator->isSonder($reason),
            'mitglieder' => $mitglieder,
        ];
    }
    /**
     * Phase 3c: Herkunft der aus Dokumenten uebernommenen Felder eines neuen
     * Familienmitglieds. Nannten zwei Dokumente Verschiedenes, wird das Feld
     * als Widerspruch mit dem anderen Wert festgehalten - entschieden wird in
     * der Kundenakte, nie automatisch.
     *
     * @param array<string, mixed> $person
     */
    private function herkunftErfassen(Customer $customer, CustomerFamily $mitglied, array $person, ?int $userId): void
    {
        $dokumentIds = array_values(array_filter([...(array) ($person['eigene_dokumente'] ?? []), ...(array) ($person['dokumente'] ?? [])]));
        $dokumente = Document::query()->whereIn('id', $dokumentIds)->get()->keyBy(fn (Document $d) => (string) $d->id);
        $haupt = $dokumente->get((string) ($dokumentIds[0] ?? ''));
        $herkunft = app(FeldHerkunft::class);
        $widersprueche = (array) ($person['widersprueche'] ?? []);

        foreach (['birth_date', 'gender', 'nationality', 'health_insurance_number'] as $feld) {
            if (blank($mitglied->{$feld})) {
                continue;
            }
            $herkunft->uebernommen($customer, $mitglied, $feld, $haupt, true, $userId);
            $w = $widersprueche[$feld] ?? null;
            $dok = is_array($w) ? $dokumente->get((string) ($w['dokument'] ?? '')) : null;
            if (is_array($w) && $dok !== null && ! FeldHerkunft::gleich($feld, $mitglied->{$feld}, $w['wert'] ?? '')) {
                $herkunft->widerspruch($customer, $mitglied, $feld, $dok, (string) $w['wert'], $userId);
            }
        }
    }
}
