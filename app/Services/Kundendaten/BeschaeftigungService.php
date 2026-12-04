<?php

namespace App\Services\Kundendaten;

use App\Models\ActivityLog;
use App\Models\Arbeitgeber;
use App\Models\Beschaeftigung;
use App\Models\Customer;
use App\Models\Document;
use App\Support\Firmenname;
use Illuminate\Support\Facades\DB;

/**
 * Arbeitgeber als eigene Einheit + Beschaeftigungsverlauf (Phase 3d, Spec
 * Abschnitte 7, 8, 11).
 *
 * REGELN:
 * - Je Betrieb genau EIN Arbeitgeber: Abgleich ueber die Betriebsnummer,
 *   sonst den Namensschluessel (ohne Rechtsform) - bei bekannter PLZ nur mit
 *   derselben PLZ (zwei Filialen gleichen Namens in verschiedenen Orten
 *   bleiben getrennt). Vorhandene Werte werden nur ERGAENZT, nie
 *   ueberschrieben.
 * - Dieselbe Beschaeftigung wird aktualisiert (juengerer Abrechnungsmonat
 *   gewinnt fuer Monat/Stunden/Brutto), nie verdoppelt.
 * - ARBEITGEBERWECHSEL: eine neuere Abrechnung eines ANDEREN Arbeitgebers
 *   beendet die bisher aktive Beschaeftigung nicht mit einem erfundenen
 *   Datum - sie wird "beendet" nur, wenn ein Austritt bekannt ist oder der
 *   neue Eintritt NACH dem alten liegt; das Austrittsdatum bleibt dann leer,
 *   wenn es kein Dokument nennt. Die Historie bleibt immer stehen.
 * - Die Alt-Felder customers.employer_name/employer_address spiegeln die
 *   aktuelle Beschaeftigung (nur wenn leer oder bisher derselbe Betrieb).
 */
class BeschaeftigungService
{
    /**
     * Beschaeftigung aus einem Analyse-Ergebnis (data.beschaeftigung)
     * uebernehmen.
     *
     * @param  array<string, mixed>  $daten  validierter Block data.beschaeftigung
     */
    public function ausDokument(Customer $customer, array $daten, ?Document $document, ?int $userId): ?Beschaeftigung
    {
        $ag = is_array($daten['arbeitgeber'] ?? null) ? $daten['arbeitgeber'] : [];
        if (blank($ag['name'] ?? null)) {
            return null;    // ohne Arbeitgeber keine Beschaeftigung
        }

        return DB::transaction(function () use ($customer, $daten, $ag, $document, $userId): Beschaeftigung {
            $arbeitgeber = $this->arbeitgeberFinden($ag);
            $b = $this->passendeBeschaeftigung($customer, $arbeitgeber, $daten);
            $neu = ! $b->exists;

            $monatNeu = $daten['monat'] ?? null;
            $juenger = $monatNeu !== null && ($b->letzter_abrechnungsmonat === null || $monatNeu >= $b->letzter_abrechnungsmonat);

            foreach (['eintritt', 'austritt', 'personalnummer', 'steuerklasse', 'wochenstunden', 'vertragsart', 'taetigkeit'] as $feld) {
                if (blank($b->{$feld}) && ! blank($daten[$feld] ?? null)) {
                    $b->{$feld} = $daten[$feld];
                }
            }
            // Laufende Werte folgen der JUENGSTEN Abrechnung.
            if ($juenger || $neu) {
                if (! blank($daten['steuerklasse'] ?? null)) {
                    $b->steuerklasse = (string) $daten['steuerklasse'];
                }
                foreach (['monatsstunden', 'brutto'] as $feld) {
                    if (! blank($daten[$feld] ?? null)) {
                        $b->{$feld} = (string) $daten[$feld];
                    }
                }
                if ($monatNeu !== null) {
                    $b->letzter_abrechnungsmonat = $monatNeu;
                }
                if ($document !== null && $document->exists) {
                    $b->document_id = (string) $document->id;
                }
            }
            $b->status = $b->austritt !== null && $b->austritt->isPast() ? 'beendet' : 'aktiv';
            $b->user_id ??= $userId;
            $b->save();

            $this->wechselBeruecksichtigen($customer, $b);
            $this->altfelderSpiegeln($customer, $arbeitgeber, $b);

            ActivityLog::create([
                'user_id' => $userId,
                'action' => $neu ? 'beschaeftigung_angelegt' : 'beschaeftigung_aktualisiert',
                'entity_type' => 'customer',
                'entity_id' => $customer->id,
                'meta' => ['beschaeftigung_id' => $b->id, 'arbeitgeber_id' => $arbeitgeber->id,
                    'document_id' => $document?->id],
            ]);

            return $b;
        });
    }

    /**
     * Arbeitgeber finden oder anlegen - je Betrieb genau ein Datensatz.
     *
     * @param  array<string, mixed>  $ag
     */
    public function arbeitgeberFinden(array $ag): Arbeitgeber
    {
        $name = trim((string) $ag['name']);
        $schluessel = Firmenname::schluessel($name);
        $plz = trim((string) ($ag['plz'] ?? ''));
        $bnr = trim((string) ($ag['betriebsnummer'] ?? ''));

        $treffer = null;
        if ($bnr !== '') {
            $treffer = Arbeitgeber::where('betriebsnummer', $bnr)->first();
        }
        if ($treffer === null && $schluessel !== '') {
            $kandidaten = Arbeitgeber::where('schluessel', $schluessel)->get();
            $treffer = $kandidaten->first(fn (Arbeitgeber $a) => $plz !== '' && $a->plz === $plz)
                ?? ($plz === '' ? $kandidaten->first() : $kandidaten->first(fn (Arbeitgeber $a) => blank($a->plz)));
        }

        $arbeitgeber = $treffer ?? new Arbeitgeber(['name' => $name, 'schluessel' => $schluessel]);
        foreach (['rechtsform', 'strasse', 'hausnummer', 'plz', 'ort', 'land', 'betriebsnummer', 'telefon', 'email'] as $feld) {
            if (blank($arbeitgeber->{$feld}) && ! blank($ag[$feld] ?? null)) {
                $arbeitgeber->{$feld} = (string) $ag[$feld];
            }
        }
        if (blank($arbeitgeber->land) && ! blank($arbeitgeber->plz) && preg_match('/^\d{5}$/', (string) $arbeitgeber->plz)) {
            $arbeitgeber->land = 'Deutschland';
        }
        $arbeitgeber->save();

        return $arbeitgeber;
    }

    /**
     * Dieselbe Beschaeftigung: gleicher Arbeitgeber, und - wenn beide einen
     * Eintritt kennen - derselbe Eintritt (ein Wiedereintritt nach Austritt
     * ist eine NEUE Beschaeftigung).
     *
     * @param  array<string, mixed>  $daten
     */
    private function passendeBeschaeftigung(Customer $customer, Arbeitgeber $arbeitgeber, array $daten): Beschaeftigung
    {
        $eintritt = $daten['eintritt'] ?? null;
        $vorhandene = Beschaeftigung::where('customer_id', $customer->id)
            ->where('arbeitgeber_id', $arbeitgeber->id)->orderByDesc('id')->get();
        foreach ($vorhandene as $b) {
            if ($eintritt === null || $b->eintritt === null || $b->eintritt->format('Y-m-d') === $eintritt) {
                return $b;
            }
        }

        return new Beschaeftigung(['customer_id' => $customer->id, 'arbeitgeber_id' => $arbeitgeber->id]);
    }

    /**
     * Wechsel: andere AKTIVE Beschaeftigungen, die eindeutig AELTER sind
     * (frueherer Eintritt bzw. aeltere Abrechnung), werden beendet. Ein
     * Austrittsdatum wird dabei NIE erfunden.
     */
    private function wechselBeruecksichtigen(Customer $customer, Beschaeftigung $aktuell): void
    {
        if ($aktuell->status !== 'aktiv') {
            return;
        }
        $andere = Beschaeftigung::where('customer_id', $customer->id)
            ->where('id', '!=', $aktuell->id)->where('status', 'aktiv')->get();
        foreach ($andere as $b) {
            $aelter = ($aktuell->eintritt !== null && $b->eintritt !== null && $b->eintritt->lt($aktuell->eintritt))
                || ($aktuell->letzter_abrechnungsmonat !== null && $b->letzter_abrechnungsmonat !== null
                    && $b->letzter_abrechnungsmonat < $aktuell->letzter_abrechnungsmonat);
            if ($aelter) {
                $b->status = 'beendet';
                $b->save();
            }
        }
    }

    /** Alt-Felder employer_name/employer_address spiegeln die aktuelle Beschaeftigung. */
    private function altfelderSpiegeln(Customer $customer, Arbeitgeber $arbeitgeber, Beschaeftigung $b): void
    {
        if ($b->status !== 'aktiv') {
            return;
        }
        $aktiv = Beschaeftigung::where('customer_id', $customer->id)->where('status', 'aktiv')->count();
        if ($aktiv !== 1) {
            return; // mehrere aktive (Nebenjob) - nichts behaupten
        }
        $alt = trim((string) $customer->employer_name);
        if ($alt !== '' && Firmenname::schluessel($alt) !== $arbeitgeber->schluessel) {
            // Ein anderer Name stand in der Akte: er war der bisherige
            // Arbeitgeber. Nur ueberschreiben, wenn er als BEENDETE
            // Beschaeftigung im Verlauf steht - sonst nicht still ersetzen.
            $bekannt = Beschaeftigung::where('customer_id', $customer->id)->where('status', 'beendet')
                ->whereHas('arbeitgeber', fn ($q) => $q->where('schluessel', Firmenname::schluessel($alt)))->exists();
            if (! $bekannt) {
                return;
            }
        }
        $customer->forceFill([
            'employer_name' => $arbeitgeber->name,
            'employer_address' => $arbeitgeber->anschrift() !== '' ? $arbeitgeber->anschrift() : $customer->employer_address,
        ])->save();
    }

    /**
     * Manuelle Pflege aus der Kundenakte (anlegen oder aendern).
     *
     * @param  array<string, mixed>  $eingabe  validiert
     */
    public function speichern(Customer $customer, ?Beschaeftigung $b, array $eingabe, int $userId): Beschaeftigung
    {
        return DB::transaction(function () use ($customer, $b, $eingabe, $userId): Beschaeftigung {
            $ag = [
                'name' => $eingabe['arbeitgeber_name'],
                'strasse' => $eingabe['arbeitgeber_strasse'] ?? null,
                'hausnummer' => $eingabe['arbeitgeber_hausnummer'] ?? null,
                'plz' => $eingabe['arbeitgeber_plz'] ?? null,
                'ort' => $eingabe['arbeitgeber_ort'] ?? null,
                'betriebsnummer' => $eingabe['arbeitgeber_betriebsnummer'] ?? null,
                'telefon' => $eingabe['arbeitgeber_telefon'] ?? null,
                'email' => $eingabe['arbeitgeber_email'] ?? null,
                'rechtsform' => Firmenname::rechtsform((string) $eingabe['arbeitgeber_name']),
            ];
            $arbeitgeber = $this->arbeitgeberFinden($ag);
            // Manuell eingegebene Anschrift korrigiert den Stammsatz bewusst.
            foreach (['strasse', 'hausnummer', 'plz', 'ort', 'betriebsnummer', 'telefon', 'email'] as $feld) {
                if (! blank($ag[$feld])) {
                    $arbeitgeber->{$feld} = (string) $ag[$feld];
                }
            }
            $arbeitgeber->save();

            $neu = $b === null;
            $b ??= new Beschaeftigung(['customer_id' => $customer->id]);
            $b->fill([
                'arbeitgeber_id' => $arbeitgeber->id,
                'eintritt' => $eingabe['eintritt'] ?? null,
                'austritt' => $eingabe['austritt'] ?? null,
                'status' => $eingabe['status'],
                'personalnummer' => $eingabe['personalnummer'] ?? null,
                'steuerklasse' => $eingabe['steuerklasse'] ?? null,
                'wochenstunden' => $eingabe['wochenstunden'] ?? null,
                'monatsstunden' => $eingabe['monatsstunden'] ?? null,
                'vertragsart' => $eingabe['vertragsart'] ?? null,
                'taetigkeit' => $eingabe['taetigkeit'] ?? null,
            ]);
            $b->user_id ??= $userId;
            $b->save();

            ActivityLog::create([
                'user_id' => $userId,
                'action' => $neu ? 'beschaeftigung_angelegt' : 'beschaeftigung_geaendert',
                'entity_type' => 'customer',
                'entity_id' => $customer->id,
                'meta' => ['beschaeftigung_id' => $b->id, 'arbeitgeber_id' => $arbeitgeber->id, 'manuell' => true],
            ]);

            return $b;
        });
    }
}
