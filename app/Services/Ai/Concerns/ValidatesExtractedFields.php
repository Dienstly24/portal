<?php

namespace App\Services\Ai\Concerns;

use App\Models\Contract;

use App\Models\ContractVehicleDetail;
use App\Models\MeterReading;
use App\Services\Ai\KrankenkasseType;
use App\Support\Anschrift;
use App\Support\FinNormierung;
use App\Support\Firmenname;
use App\Support\Kennung;
use App\Support\PersonenName;

/**
 * Harte Validierung extrahierter Dokumentfelder - unabhaengig davon, ob
 * die Rohdaten von einem KI-Anbieter (Freitext-JSON) oder der OCR-
 * Heuristik (Regex-Treffer) stammen: unbekannte Werte, kaputte Datums-
 * angaben oder unplausible Zahlen werden verworfen bzw. bereinigt, eine
 * Halluzination/ein Regex-Fehltreffer darf nie falsche Stammdaten erzeugen.
 */
trait ValidatesExtractedFields
{
    private function validatedPerson(mixed $in): array
    {
        if (! is_array($in)) return [];
        $gender = $in['gender'] ?? null;
        $marital = $in['marital_status'] ?? null;
        [$street, $houseNumber] = $this->splitStreetAndHouseNumber(
            $in['street'] ?? null,
            $in['house_number'] ?? null
        );
        // Namenspartikel gehoeren an den NACHNAMEN ("Yusuf Al Rahman" ist
        // Yusuf + Al Rahman, nicht "Yusuf Al" + Rahman). Die Regel steht hier,
        // weil JEDE Quelle hier durchlaeuft - Parser, KI und OCR-Heuristik -
        // genau wie die Trennung von Strasse und Hausnummer.
        [$vorname, $nachname] = PersonenName::teile(
            $this->cleanString($in['first_name'] ?? null, 80),
            $this->cleanString($in['last_name'] ?? null, 80)
        );

        return array_filter([
            'first_name' => $vorname,
            'last_name' => $nachname,
            'birth_date' => $this->cleanDate($in['birth_date'] ?? null),
            'birth_place' => $this->cleanString($in['birth_place'] ?? null, 100),
            'street' => $this->cleanString($street, 120),
            'house_number' => $this->cleanString($houseNumber, 10),
            'zip' => $this->cleanZip($in['zip'] ?? null),
            'city' => $this->cleanString($in['city'] ?? null, 100),
            'email' => $this->cleanEmail($in['email'] ?? null),
            'phone' => $this->cleanString($in['phone'] ?? null, 40),
            'nationality' => $this->cleanString($in['nationality'] ?? null, 60),
            'id_number' => $this->cleanString($in['id_number'] ?? null, 40),
            // Firmenname (z.B. bei einem Gewerbe-Energievertrag: "Bisso
            // Shawarma Einzeluntern.") - fliesst in die Kundenanlage.
            'company_name' => $this->cleanString($in['company_name'] ?? null, 150),
            // Beruf + Arbeitgeber (Name und Anschrift der Firma) - z.B. aus
            // dem Arbeitsvertrag oder der Gehaltsabrechnung. NICHT mit
            // company_name verwechseln (das ist die eigene Firma des Kunden).
            'occupation' => $this->cleanString($in['occupation'] ?? null, 100),
            'employer_name' => $this->cleanString($in['employer_name'] ?? null, 150),
            'employer_address' => $this->cleanString($in['employer_address'] ?? null, 200),
            // Steuer-ID (Phase 3d): nur mit gueltiger Pruefziffer (MOD 11,10).
            // Sie ist NIE die Sozialversicherungs- oder die KV-Nummer - jede
            // Nummer hat ihr eigenes Feld (Spec Abschnitt 7).
            'tax_id' => $this->cleanTaxId($in['tax_id'] ?? null),
            // Geschlecht/Familienstand nur aus eindeutigen Quellen (z.B. das
            // strukturierte Kranken-Beitrittsformular) - Wertelisten wie in der
            // Kundenakte, Unbekanntes faellt heraus.
            'gender' => in_array($gender, ['male', 'female'], true) ? $gender : null,
            'marital_status' => in_array($marital, ['ledig', 'verheiratet', 'geschieden', 'verwitwet'], true) ? $marital : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Strasse und Hausnummer trennen - EINE Regel fuer ALLE Quellen.
     *
     * Lehre 28.08.2026 (gemeldet am CHECK24-Beratungsprotokoll): jeder
     * Vorlagen-Parser spaltet die Hausnummer selbst ab, die KI-Antwort und
     * die OCR-Heuristik aber nicht. Ein Modell, das die Anschrift so
     * abschreibt, wie sie im Dokument steht ("Hintere Gasse 23"), liefert
     * `street` mit Nummer und `house_number` leer - in der Kundenakte bleibt
     * das Feld "Hausnummer" dann leer, obwohl die Nummer gelesen wurde. Weil
     * jede Quelle durch diese Validierung laeuft, gehoert die Regel hierher
     * und nicht in den 25. Parser.
     *
     * KONSERVATIV: getrennt wird nur, wenn vor der Nummer noch ein
     * BUCHSTABEN-Teil steht ("Hintere Gasse"), sonst bliebe aus "23" eine
     * Strasse ohne Namen. Steht die Nummer bereits im eigenen Feld, wird sie
     * am Ende der Strasse nur ENTFERNT (sonst stuende "Hintere Gasse 23 23"
     * in der Akte) - der bereits erkannte Wert wird nie ueberschrieben.
     *
     * @return array{0:?string,1:?string} [Strasse, Hausnummer]
     */
    private function splitStreetAndHouseNumber(mixed $street, mixed $houseNumber): array
    {
        // Die Regel selbst steht in App\Support\Anschrift::trenne() - dieselbe
        // Stelle benutzt das Bearbeiten-Formular der Kundenakte. Zwei Fassungen
        // derselben Regel liefen frueher auseinander.
        return Anschrift::trenne($street, $houseNumber);
    }

    /**
     * Liste weiterer Personen im Dokument (z.B. Buendel mehrerer
     * Gesundheitskarten einer Familie, Familienbescheinigung). Jede Person
     * durchlaeuft dieselbe harte Validierung; zusaetzlich sind Geschlecht und
     * Versichertennummer erlaubt. Hart auf 10 begrenzt.
     */
    private function validatedPersons(mixed $in): array
    {
        if (! is_array($in)) return [];
        $out = [];
        foreach (array_slice(array_values($in), 0, 10) as $entry) {
            if (! is_array($entry)) continue;
            $person = $this->validatedPerson($entry);
            $gender = $entry['gender'] ?? null;
            if (in_array($gender, ['male', 'female'], true)) {
                $person['gender'] = $gender;
            }
            $kvnr = $this->cleanString($entry['health_insurance_number'] ?? null, 30);
            if ($kvnr !== null) {
                $person['health_insurance_number'] = $kvnr;
            }
            // Verwandtschaftsrolle (z.B. aus der Geburtsurkunde: mutter/vater/
            // kind) - Basis fuer die automatische Familienverknuepfung. Nur
            // aus der Werteliste, Unbekanntes faellt heraus.
            $relation = $entry['relation'] ?? null;
            if (in_array($relation, ['mutter', 'vater', 'kind', 'ehepartner', 'angehoerig'], true)) {
                $person['relation'] = $relation;
            }
            if (($person['first_name'] ?? '') !== '' || ($person['last_name'] ?? '') !== '') {
                $out[] = $person;
            }
        }
        return $out;
    }

    /**
     * Energie-Felder (Strom-/Gas-Auftrag, Zaehlerfoto). Zaehlerstand und
     * Verbrauch nur in plausiblen Grenzen; MaLo-ID muss dem Format (11
     * Ziffern) entsprechen, sonst wird sie verworfen.
     */
    private function validatedEnergy(mixed $in): array
    {
        if (! is_array($in)) return [];
        $malo = $this->cleanString($in['malo_id'] ?? null, 20);
        if ($malo !== null && ! preg_match('/^\d{11}$/', $malo)) {
            $malo = null;
        }
        $reading = $in['meter_reading'] ?? null;
        $consumption = $in['consumption_kwh'] ?? null;
        // Zaehlwerk (OBIS) nur aus dem bekannten Katalog - ein Zweirichtungs-
        // zaehler zaehlt Bezug UND Einspeisung, die nie vermischt werden duerfen.
        $register = $this->cleanString($in['meter_register'] ?? null, 10);
        if ($register !== null && ! isset(MeterReading::REGISTERS[$register])) {
            $register = null;
        }
        $unit = $this->cleanString($in['meter_unit'] ?? null, 10);
        if ($unit !== null && ! in_array($unit, ['kWh', 'm³'], true)) {
            $unit = null;
        }
        // Tarifpreise: Arbeitspreis in ct/kWh, Grundpreis in EUR/Monat -
        // Grenzen bewusst weit, aber so eng, dass ein verrutschter Wert
        // (z.B. der Jahres-Grundpreis in der Monatsspalte) auffaellt.
        $working = $in['working_price'] ?? null;
        $base = $in['base_price'] ?? null;
        return array_filter([
            'meter_number' => $this->cleanString($in['meter_number'] ?? null, 30),
            'malo_id' => $malo,
            'working_price' => (is_numeric($working) && $working > 0 && $working < 200) ? round((float) $working, 3) : null,
            'base_price' => (is_numeric($base) && $base > 0 && $base < 1000) ? round((float) $base, 2) : null,
            'meter_reading' => (is_numeric($reading) && $reading >= 0 && $reading < 100000000) ? round((float) $reading, 1) : null,
            'meter_register' => $register,
            'meter_unit' => $unit,
            'consumption_kwh' => (is_numeric($consumption) && $consumption > 0 && $consumption < 1000000) ? (int) $consumption : null,
            'tariff' => $this->cleanString($in['tariff'] ?? null, 80),
            'customer_number' => $this->cleanString($in['customer_number'] ?? null, 40),
            // Netzbetreiber (verteilt die Energie im Netzgebiet) - aus der
            // Vertragsbestaetigung; eigene Spalte am Energievertrag.
            'grid_operator' => $this->cleanString($in['grid_operator'] ?? null, 120),
            // Vorversorger (bisheriger Lieferant beim Wechsel) + dessen
            // Kundennummer - aus dem Strom-/Gas-Auftrag.
            'previous_provider' => $this->cleanString($in['previous_provider'] ?? null, 150),
            'previous_customer_number' => $this->cleanString($in['previous_customer_number'] ?? null, 60),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Internet-/DSL-Felder (Auftragsbestaetigung). Preise nur in plausiblen
     * Grenzen; Aktionsdauer als kleine Monatszahl. has_router als Wahrheitswert
     * (auch false bleibt erhalten). Betrag immer positiv (ein Bonus/Cashback
     * steht im Dokument als Abzug "-155,00 EUR" -> Betrag = Magnitude).
     */
    private function validatedInternet(mixed $in): array
    {
        if (! is_array($in)) return [];
        $euro = fn ($v) => (is_numeric($v) && $v >= 0 && $v < 100000) ? round((float) $v, 2) : null;
        $months = $in['price_initial_months'] ?? null;
        $minDuration = $in['min_duration_months'] ?? null;
        $out = array_filter([
            'tariff' => $this->cleanString($in['tariff'] ?? null, 120),
            'speed' => $this->cleanString($in['speed'] ?? null, 30),
            'upload_speed' => $this->cleanString($in['upload_speed'] ?? null, 30),
            'price_initial' => $euro($in['price_initial'] ?? null),
            'price_initial_months' => (is_numeric($months) && $months > 0 && $months <= 60) ? (int) $months : null,
            'price_regular' => $euro($in['price_regular'] ?? null),
            'router_name' => $this->cleanString($in['router_name'] ?? null, 120),
            'router_price' => $euro($in['router_price'] ?? null),
            'bonus_amount' => $euro($in['bonus_amount'] ?? null),
            'voucher_amount' => $euro($in['voucher_amount'] ?? null),
            // Einmalige Kosten (Bereitstellung/Anschluss, Versand) und die
            // Mindestlaufzeit in Monaten - Betreiber-Vorgabe 10.08.2026:
            // der Auftrag soll VOLLSTAENDIG in der Vertragsakte stehen.
            'setup_fee' => $euro($in['setup_fee'] ?? null),
            'shipping_fee' => $euro($in['shipping_fee'] ?? null),
            'min_duration_months' => (is_numeric($minDuration) && $minDuration > 0 && $minDuration <= 60) ? (int) $minDuration : null,
        ], fn ($v) => $v !== null && $v !== '');
        // Router als eingeschlossen werten, wenn ausdruecklich gesetzt oder ein
        // Router-Modell/Preis erkannt wurde.
        if (array_key_exists('has_router', $in)) {
            $out['has_router'] = (bool) $in['has_router'];
        } elseif (isset($out['router_name']) || isset($out['router_price'])) {
            $out['has_router'] = true;
        }
        return $out;
    }

    private function validatedInsurance(mixed $in): array
    {
        if (! is_array($in)) return [];
        $sparte = $in['sparte'] ?? null;
        $sparte = (is_string($sparte) && isset(Contract::TYPES[$sparte])) ? $sparte : null;
        // Untergruppe (z.B. Mitgliedschafts-Stufe basis/plus/premium beim
        // Schutzbrief/Mobilclub) - nur gueltige Schluessel der jeweiligen Sparte.
        $subtype = $in['subtype'] ?? null;
        $subtype = ($sparte !== null && is_string($subtype)
            && isset(Contract::SUBTYPES[$sparte][$subtype])) ? $subtype : null;
        $interval = $in['premium_interval'] ?? null;
        $premium = $in['premium_amount'] ?? null;
        return array_filter([
            'insurer' => $this->cleanString($in['insurer'] ?? null, 120),
            'contract_number' => $this->cleanString($in['contract_number'] ?? null, 60),
            // Referenz-/Vorgangsnummer der Antragsstrecke (Portal-Referenz,
            // Auftrags-, Vorgangs- oder Protokollnummer). NICHT die
            // Vertragsnummer - aber die Bruecke, um spaetere Post
            // (Bestaetigung, Provisions-/Abrechnungsdatei) demselben Vertrag
            // zuzuordnen.
            'reference_number' => $this->cleanString($in['reference_number'] ?? null, 60),
            'sparte' => $sparte,
            'subtype' => $subtype,
            'start_date' => $this->cleanDate($in['start_date'] ?? null),
            'end_date' => $this->cleanDate($in['end_date'] ?? null),
            'premium_amount' => (is_numeric($premium) && $premium > 0 && $premium < 1000000) ? round((float) $premium, 2) : null,
            'premium_interval' => in_array($interval, Contract::premiumIntervalKeys(), true) ? $interval : null,
            // Vorversicherung (bisheriger Versicherer bei einem Wechsel). Bei
            // Kfz wird sie in contract_vehicle_details festgehalten; sonst reine
            // Anzeige-Info fuer den Mitarbeiter.
            'previous_insurer' => $this->cleanString($in['previous_insurer'] ?? null, 120),
            // Vertragsnummer beim Vorversicherer (Vorvertrag) - z.B. aus dem
            // Beratungsprotokoll oder einem Schreiben des alten Versicherers.
            'previous_contract_number' => $this->cleanString($in['previous_contract_number'] ?? null, 60),
            // Seit wann beim Vorversicherer (Freitext, z.B. "länger als 3 Jahre").
            'previous_insurance_since' => $this->cleanString($in['previous_insurance_since'] ?? null, 60),
            // Hat der Vorversicherer gekuendigt? (false MUSS erhalten bleiben.)
            'previous_insurance_terminated' => is_bool($in['previous_insurance_terminated'] ?? null)
                ? $in['previous_insurance_terminated'] : null,
            // Tarif-/Produktbezeichnung (z.B. "Magenta Zuhause L" beim
            // Internet-Auftrag) - Anzeige-Info.
            'tariff' => $this->cleanString($in['tariff'] ?? null, 80),
            // Stufe des Dokuments: 'antrag' (Auftrag/Antrag, noch nicht
            // bestaetigt) oder 'vertrag' (Police/Vertragsbestaetigung). Steuert
            // im Dokumenten-Eingang, ob ein spaeteres Dokument den vorhandenen
            // Antrags-Vertrag ERGAENZT statt ein Duplikat anzulegen.
            'document_stage' => in_array($in['document_stage'] ?? null,
                [Contract::STAGE_ANTRAG, Contract::STAGE_VERTRAG], true)
                ? $in['document_stage'] : null,
            // Spaetester erwarteter Beginn in Tagen NACH dem Upload (z.B.
            // Stadtwerke-Wechsel: 14 Tage Kuendigungsfrist + Bearbeitung = 20).
            // Nur gesetzt, wenn das Dokument selbst KEIN Beginndatum nennt;
            // die Vertragsanlage rechnet daraus den voraussichtlichen Beginn.
            'expected_start_within_days' => (is_numeric($in['expected_start_within_days'] ?? null)
                && (int) $in['expected_start_within_days'] >= 1
                && (int) $in['expected_start_within_days'] <= 60)
                ? (int) $in['expected_start_within_days'] : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function validatedVehicle(mixed $in): array
    {
        if (! is_array($in)) return [];
        $plate = $this->cleanString($in['license_plate'] ?? null, 15);
        // ISO 3779: O/I sind in einer FIN verlesene 0/1 und werden mit
        // Hinweis korrigiert; Q oder ein unplausibles Format -> keine FIN
        // (KI-149, App\Support\FinNormierung).
        $finPruefung = FinNormierung::ausDokument($this->cleanString($in['vin'] ?? null, 20));
        $vin = $finPruefung['fin'];
        // Wahrheitswerte (Deckung) nur uebernehmen, wenn eindeutig bool-artig.
        $bool = function ($v): ?bool {
            if (is_bool($v)) return $v;
            if (in_array($v, ['true', '1', 1, 'ja'], true)) return true;
            if (in_array($v, ['false', '0', 0, 'nein'], true)) return false;
            return null;
        };
        // Selbstbeteiligung/Fahrleistung nur in plausiblen Grenzen.
        $intInRange = function ($v, int $min, int $max): ?int {
            if (! is_numeric($v)) return null;
            $n = (int) round((float) $v);
            return ($n >= $min && $n <= $max) ? $n : null;
        };
        $holder = $in['holder_type'] ?? null;
        $holder = in_array($holder, ['versicherungsnehmer', 'abweichender_halter'], true) ? $holder : null;

        // Zusatzleistungen: nur bekannte Katalog-Schluessel (Whitelist), in der
        // Katalog-Reihenfolge. Geratenes/Unbekanntes faellt heraus.
        $extras = null;
        if (is_array($in['extras'] ?? null)) {
            $extras = array_values(array_intersect(
                array_keys(ContractVehicleDetail::EXTRAS),
                $in['extras']
            ));
            $extras = $extras !== [] ? $extras : null;
        }

        return array_filter([
            'license_plate' => $plate !== null ? mb_strtoupper($plate) : null,
            'vin' => $vin,
            'vin_hinweis' => $finPruefung['hinweis'],
            // Fahrzeugart nur aus der bekannten Werteliste (PKW, LKW ...).
            'vehicle_type' => isset(ContractVehicleDetail::VEHICLE_TYPES[$in['vehicle_type'] ?? null])
                ? $in['vehicle_type'] : null,
            'hsn' => $this->cleanString($in['hsn'] ?? null, 6),
            'tsn' => $this->cleanString($in['tsn'] ?? null, 5),
            'manufacturer' => $this->cleanString($in['manufacturer'] ?? null, 60),
            'model' => $this->cleanString($in['model'] ?? null, 80),
            'first_registration' => $this->cleanDate($in['first_registration'] ?? null),
            // Zulassung auf den Versicherungsnehmer ("Erstzulassung auf VN") -
            // wann das Fahrzeug zu DIESEM Halter kam.
            'acquisition_date' => $this->cleanDate($in['acquisition_date'] ?? null),
            // Motorleistung in kW (Zulassungsbescheinigung Feld P.2 bzw.
            // "Staerke in kW" im Antrag) - gleiche Grenzen wie im Formular.
            'power_kw' => $intInRange($in['power_kw'] ?? null, 1, 2000),
            // Kilometerstand bei Vertragsbeginn (steht so im Versicherungsschein).
            'initial_mileage' => $intInRange($in['initial_mileage'] ?? null, 0, 2000000),
            // Kraftstoff nur aus der bekannten Werteliste (Benzin, Diesel ...);
            // die Antraege schreiben ihn ausgeschrieben ("Diesel").
            'fuel_type' => $this->cleanFuelType($in['fuel_type'] ?? null),
            // Getriebe nur aus der Werteliste; Farbe (Feld R) als Text.
            'transmission' => $this->cleanTransmission($in['transmission'] ?? null),
            'color' => $this->cleanColor($in['color'] ?? null),
            // Schadenfreiheitsklasse (Haftpflicht/Vollkasko) - nur wenn sie einer
            // gueltigen SF-Klasse entspricht (M, S, 0, 1/2, SF 1-50).
            'sf_liability_class' => $this->cleanSfClass($in['sf_liability_class'] ?? null),
            'sf_comprehensive_class' => $this->cleanSfClass($in['sf_comprehensive_class'] ?? null),
            // Art der Einstufung: tatsaechlich vs. Sondereinstufung (nicht
            // uebertragbar) + echte (uebertragbare) Klasse + Grund - nur aus
            // den bekannten Wertelisten.
            'sf_liability_type' => in_array($in['sf_liability_type'] ?? null, array_keys(ContractVehicleDetail::SF_TYPES), true)
                ? $in['sf_liability_type'] : null,
            'sf_liability_special_reason' => in_array($in['sf_liability_special_reason'] ?? null, array_keys(ContractVehicleDetail::SF_SPECIAL_REASONS), true)
                ? $in['sf_liability_special_reason'] : null,
            'sf_liability_real_class' => $this->cleanSfClass($in['sf_liability_real_class'] ?? null),
            // Zusaetzliche, klar abgrenzbare Tarif-/Fahrzeugfakten (z.B. aus
            // dem CHECK24-Beratungsprotokoll). Ungenaue/geschaetzte Angaben
            // fallen durch die harte Validierung heraus.
            'has_teilkasko' => $bool($in['has_teilkasko'] ?? null),
            'teilkasko_deductible' => $intInRange($in['teilkasko_deductible'] ?? null, 0, 5000),
            'has_vollkasko' => $bool($in['has_vollkasko'] ?? null),
            'vollkasko_deductible' => $intInRange($in['vollkasko_deductible'] ?? null, 0, 5000),
            'extras' => $extras,
            'holder_type' => $holder,
            'annual_mileage' => $intInRange($in['annual_mileage'] ?? null, 0, 200000),
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function validatedHealth(mixed $in): array
    {
        if (! is_array($in)) return [];
        $company = $this->cleanString($in['health_insurance_company'] ?? null, 120);
        $type = $in['health_insurance_type'] ?? null;
        $type = in_array($type, ['gesetzlich', 'privat'], true) ? $type : null;
        // Fehlt der Typ, aber der Kassenname ist eindeutig -> automatisch
        // ableiten (GKV -> gesetzlich, PKV -> privat). Sonst leer lassen.
        if ($type === null && $company !== null) {
            $type = KrankenkasseType::resolve($company);
        }
        return array_filter([
            'health_insurance_company' => $company,
            'health_insurance_number' => $this->cleanString($in['health_insurance_number'] ?? null, 30),
            'health_insurance_type' => $type,
            // Rentenversicherungs-/Sozialversicherungsnummer (aus dem
            // Beitrittsformular). Speicherung in customer.pension_insurance_number.
            'pension_number' => $this->cleanString($in['pension_number'] ?? null, 30),
            // Bisherige/letzte Krankenkasse (Vorversicherung) - reine Anzeige
            // fuer den Mitarbeiter, keine Kundenspalte.
            'previous_insurer' => $this->cleanString($in['previous_insurer'] ?? null, 120),
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function validatedBank(mixed $in): array
    {
        if (! is_array($in)) return [];
        $iban = $in['iban'] ?? null;
        if (is_string($iban)) {
            $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
            if (! preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban)) {
                $iban = null;
            }
        } else {
            $iban = null;
        }
        return array_filter([
            'iban' => $iban,
            'bic' => $this->cleanString($in['bic'] ?? null, 11),
            'account_holder' => $this->cleanString($in['account_holder'] ?? null, 120),
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function cleanTaxId(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $digits = (string) preg_replace('/\s+/', '', (string) $value);

        return Kennung::steuerId($digits) ? $digits : null;
    }

    /**
     * Beschaeftigung aus einer Entgeltabrechnung/einem Arbeitsvertrag
     * (Phase 3d): Eintritt/Austritt, Personalnummer, Steuerklasse, Stunden,
     * Abrechnungsmonat, Brutto und der Arbeitgeber als eigener Block.
     * Unplausibles faellt heraus - nie raten.
     *
     * @return array<string, mixed>
     */
    private function validatedBeschaeftigung(mixed $in): array
    {
        if (! is_array($in)) {
            return [];
        }
        $ag = is_array($in['arbeitgeber'] ?? null) ? $in['arbeitgeber'] : [];
        $agName = $this->cleanString($ag['name'] ?? null, 150);
        $arbeitgeber = $agName === null ? [] : array_filter([
            'name' => $agName,
            'rechtsform' => Firmenname::rechtsform($agName),
            'strasse' => $this->cleanString($ag['strasse'] ?? null, 120),
            'hausnummer' => $this->cleanString($ag['hausnummer'] ?? null, 20),
            'plz' => $this->cleanZip($ag['plz'] ?? null),
            'ort' => $this->cleanString($ag['ort'] ?? null, 100),
            'betriebsnummer' => is_string($ag['betriebsnummer'] ?? null) && preg_match('/^\d{8}$/', $ag['betriebsnummer']) ? $ag['betriebsnummer'] : null,
        ], fn ($v) => $v !== null && $v !== '');

        $stunden = function (mixed $v, float $max): ?float {
            if (! is_numeric($v)) {
                return null;
            }
            $f = round((float) $v, 2);

            return $f > 0 && $f <= $max ? $f : null;
        };
        $monat = is_string($in['monat'] ?? null) && preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $in['monat']) ? $in['monat'] : null;
        $stkl = is_scalar($in['steuerklasse'] ?? null) && preg_match('/^[1-6]$/', (string) $in['steuerklasse']) ? (string) $in['steuerklasse'] : null;
        $brutto = is_numeric($in['brutto'] ?? null) && (float) $in['brutto'] > 0 && (float) $in['brutto'] < 1000000 ? round((float) $in['brutto'], 2) : null;
        $eintritt = $this->cleanDate($in['eintritt'] ?? null);
        $austritt = $this->cleanDate($in['austritt'] ?? null);
        if ($eintritt !== null && $austritt !== null && $austritt < $eintritt) {
            $austritt = null;   // Widerspruch: lieber leer als falsch
        }
        $art = $in['vertragsart'] ?? null;

        return array_filter([
            'arbeitgeber' => $arbeitgeber,
            'personalnummer' => is_scalar($in['personalnummer'] ?? null) && preg_match('/^[A-Z0-9\-\/]{1,20}$/i', (string) $in['personalnummer']) ? (string) $in['personalnummer'] : null,
            'steuerklasse' => $stkl,
            'eintritt' => $eintritt,
            'austritt' => $austritt,
            'monat' => $monat,
            'monatsstunden' => $stunden($in['monatsstunden'] ?? null, 400),
            'wochenstunden' => $stunden($in['wochenstunden'] ?? null, 80),
            'vertragsart' => in_array($art, ['vollzeit', 'teilzeit', 'minijob', 'midijob', 'ausbildung', 'befristet'], true) ? $art : null,
            'taetigkeit' => $this->cleanString($in['taetigkeit'] ?? null, 100),
            'brutto' => $brutto,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    private function cleanString(mixed $value, int $max): ?string
    {
        if (! is_string($value)) return null;
        $value = trim($value);
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function cleanDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $m)) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? trim($value) : null;
    }

    private function cleanZip(mixed $value): ?string
    {
        if (! is_string($value)) return null;
        $value = trim($value);
        return preg_match('/^\d{4,5}$/', $value) ? $value : null;
    }

    private function cleanEmail(mixed $value): ?string
    {
        if (! is_string($value)) return null;
        $value = trim($value);
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? mb_substr($value, 0, 190) : null;
    }

    /**
     * SF-Klasse auf den Schluessel bringen ("SF 2" -> "2", "Klasse M" -> "M")
     * und gegen die gueltigen Klassen pruefen (M, S, 0, 1/2, 1-50). Alles
     * andere wird verworfen - lieber leer als eine falsche Einstufung.
     */
    /**
     * Kraftstoff auf den Katalog abbilden. Die Antraege schreiben ihn
     * ausgeschrieben ("Diesel", "Super Benzin", "Plug-in-Hybrid").
     */
    private function cleanFuelType(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = mb_strtolower(trim($value));
        if ($v === '') {
            return null;
        }
        if (isset(ContractVehicleDetail::FUEL_TYPES[$v])) {
            return $v;
        }

        return match (true) {
            str_contains($v, 'plug') => 'plugin_hybrid',
            str_contains($v, 'hybrid') => 'hybrid',
            str_contains($v, 'diesel') => 'diesel',
            str_contains($v, 'benzin'), str_contains($v, 'super') => 'benzin',
            str_contains($v, 'elektro'), str_contains($v, 'strom') => 'elektro',
            str_contains($v, 'autogas'), str_contains($v, 'lpg') => 'autogas',
            str_contains($v, 'erdgas'), str_contains($v, 'cng') => 'erdgas',
            str_contains($v, 'wasserstoff') => 'wasserstoff',
            default => null,
        };
    }

    private function cleanTransmission(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = mb_strtolower(trim($value));
        if (isset(ContractVehicleDetail::TRANSMISSIONS[$v])) {
            return $v;
        }

        return match (true) {
            str_contains($v, 'automat') => 'automatik',
            str_contains($v, 'schalt'), str_contains($v, 'manuell'), str_contains($v, 'hand') => 'schaltgetriebe',
            default => null,
        };
    }

    /** Farbe als Text ("WEISS" -> "Weiss"), nur Buchstaben/Leerzeichen/Bindestrich. */
    private function cleanColor(mixed $value): ?string
    {
        $v = $this->cleanString($value, 40);
        if ($v === null || ! preg_match('/^[\p{L}][\p{L} \-\/]{1,39}$/u', $v)) {
            return null;
        }
        $v = str_replace(['ß', 'ẞ'], 'ss', $v);

        return mb_convert_case(mb_strtolower($v), MB_CASE_TITLE);
    }

    private function cleanSfClass(mixed $value): ?string
    {
        if (! is_string($value)) return null;
        $s = trim($value);
        if ($s === '') return null;
        if (preg_match('/(?:SF|Klasse)?\s*(\d{1,2}\/\d|\d{1,2}|[MS])\b/i', $s, $m)) {
            $key = strtoupper($m[1]);
            return in_array($key, ContractVehicleDetail::sfClassKeys(), true) ? $key : null;
        }
        return null;
    }
}
