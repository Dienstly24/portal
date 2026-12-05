<?php

namespace App\Services\Gkv;

use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Services\Gkv\Pdf\GkvFeldWerte;

/**
 * Die Personen- und Familiendaten EINES GKV-Antrags (gkv_antraege.erfassung).
 *
 * Warum eine eigene Momentaufnahme statt direkt die Kundenakte: wer erfasst,
 * arbeitet ausschliesslich mit den Daten, die er selbst eingegeben hat oder
 * sehen darf (Abschnitt 29). Wird die Person intern einem bestehenden Kunden
 * zugeordnet, darf weder das Formular noch die Oberflaeche dessen
 * gespeicherte Daten zeigen - und der Kundenstamm wird nie ungeprueft mit
 * neuen Angaben ueberschrieben. Das Formular liest deshalb NUR diese Daten.
 */
class GkvErfassung
{
    public const PERSON = [
        'vorname' => 'Vorname', 'nachname' => 'Nachname', 'geburtsdatum' => 'Geburtsdatum', 'geschlecht' => 'Geschlecht',
        'geburtsort' => 'Geburtsort', 'staatsangehoerigkeit' => 'Staatsangehörigkeit', 'familienstand' => 'Familienstand',
        'strasse' => 'Straße', 'hausnummer' => 'Hausnummer', 'plz' => 'PLZ', 'ort' => 'Ort',
        'telefon' => 'Telefon', 'email' => 'E-Mail', 'versichertennummer' => 'Krankenversichertennummer',
        'rentenversicherungsnummer' => 'Rentenversicherungsnummer', 'beruf' => 'Beruf',
        'arbeitgeber' => 'Arbeitgeber', 'arbeitgeber_anschrift' => 'Anschrift des Arbeitgebers',
        'iban' => 'IBAN', 'bic' => 'BIC', 'kontoinhaber' => 'Kontoinhaber',
    ];

    /** Ohne diese Angaben ist kein Mitgliedsantrag vollstaendig. */
    public const PFLICHT = ['vorname', 'nachname', 'geburtsdatum', 'strasse', 'hausnummer', 'plz', 'ort'];

    public const FAMILIE = ['rolle', 'vorname', 'nachname', 'geburtsdatum', 'geschlecht', 'versichertennummer', 'geburtsort', 'staatsangehoerigkeit'];

    public const ROLLEN = ['ehepartner' => 'Ehe-/Lebenspartner', 'kind' => 'Kind'];

    public const MAX_FAMILIE = 8;

    /** @return array<string, mixed> Validierungsregeln, Praefix z.B. "person." */
    public static function regeln(string $praefix = 'person.', string $familie = 'familie', string $pflicht = 'required'): array
    {
        $r = [];
        foreach (array_keys(self::PERSON) as $f) {
            $r[$praefix.$f] = match ($f) {
                'geburtsdatum' => 'nullable|date|before:today|after:1900-01-01',
                'email' => 'nullable|email|max:190',
                'geschlecht' => 'nullable|in:male,female,diverse',
                'plz' => 'nullable|string|max:10',
                'iban' => 'nullable|string|max:40',
                default => 'nullable|string|max:190',
            };
        }
        foreach (['vorname', 'nachname', 'geburtsdatum'] as $f) {
            $r[$praefix.$f] = $pflicht.'|'.substr($r[$praefix.$f], strlen('nullable|'));
        }
        $r[$familie] = 'nullable|array|max:'.self::MAX_FAMILIE;
        $r[$familie.'.*.rolle'] = 'nullable|in:'.implode(',', array_keys(self::ROLLEN));
        $r[$familie.'.*.vorname'] = 'nullable|string|max:120';
        $r[$familie.'.*.nachname'] = 'nullable|string|max:120';
        $r[$familie.'.*.geburtsdatum'] = 'nullable|date|before_or_equal:today';
        $r[$familie.'.*.geschlecht'] = 'nullable|in:male,female,diverse';
        $r[$familie.'.*.versichertennummer'] = 'nullable|string|max:30';
        $r[$familie.'.*.geburtsort'] = 'nullable|string|max:120';
        $r[$familie.'.*.staatsangehoerigkeit'] = 'nullable|string|max:80';

        return $r;
    }

    /**
     * Bereinigt eine Eingabe: nur bekannte Felder, Leerzeichen weg, leere
     * Familienzeilen fallen weg.
     *
     * @param  array<string, mixed>  $person
     * @param  array<int, mixed>  $familie
     * @return array<string, mixed>
     */
    public static function normalisiere(array $person, array $familie = []): array
    {
        $out = [];
        foreach (array_keys(self::PERSON) as $f) {
            $v = trim((string) ($person[$f] ?? ''));
            if ($v !== '') {
                $out[$f] = $f === 'iban' ? strtoupper(preg_replace('/\s+/', '', $v)) : ($f === 'email' ? mb_strtolower($v) : $v);
            }
        }
        $mitglieder = [];
        foreach (array_slice(array_values($familie), 0, self::MAX_FAMILIE) as $m) {
            if (! is_array($m)) {
                continue;
            }
            $zeile = [];
            foreach (self::FAMILIE as $f) {
                $v = trim((string) ($m[$f] ?? ''));
                if ($v !== '') {
                    $zeile[$f] = $v;
                }
            }
            if (($zeile['vorname'] ?? '') === '' && ($zeile['nachname'] ?? '') === '') {
                continue;
            }
            $zeile['rolle'] = isset(self::ROLLEN[$zeile['rolle'] ?? '']) ? $zeile['rolle'] : 'kind';
            $mitglieder[] = $zeile;
        }
        if ($mitglieder !== []) {
            $out['familie'] = $mitglieder;
        }

        return $out;
    }

    /**
     * Vorbelegung aus einer Kundenakte - NUR fuer Nutzer, die diese Akte
     * sehen duerfen (der Aufrufer prueft das).
     *
     * @return array<string, mixed>
     */
    public static function ausKunde(Customer $k): array
    {
        [$vor, $nach] = GkvFeldWerte::teileName((string) ($k->user->name ?? ''));
        $email = (string) ($k->user->email ?? '');
        $person = [
            'vorname' => $vor, 'nachname' => $nach,
            'geburtsdatum' => $k->birth_date ? substr((string) $k->birth_date, 0, 10) : null,
            'geschlecht' => $k->gender, 'geburtsort' => $k->birth_place, 'staatsangehoerigkeit' => $k->nationality,
            'familienstand' => $k->marital_status, 'strasse' => $k->address_street,
            'hausnummer' => trim(($k->address_house_number ?? '').' '.($k->address_house_suffix ?? '')),
            'plz' => $k->address_zip, 'ort' => $k->address_city, 'telefon' => $k->mobile ?: $k->phone,
            'email' => str_ends_with(mb_strtolower($email), '@dienstly24.internal') ? null : $email,
            'versichertennummer' => $k->health_insurance_number, 'rentenversicherungsnummer' => $k->pension_insurance_number,
            'beruf' => $k->occupation, 'arbeitgeber' => $k->employer_name, 'arbeitgeber_anschrift' => $k->employer_address,
            'iban' => $k->iban, 'bic' => $k->bic, 'kontoinhaber' => $k->account_holder,
        ];
        $familie = [];
        foreach (CustomerFamily::where('customer_id', $k->id)->orderBy('birth_date')->get() as $m) {
            $gruppe = GkvFeldWerte::gruppe((string) $m->relation);
            if ($gruppe === null) {
                continue;
            }
            [$fv, $fn] = GkvFeldWerte::teileName((string) $m->name);
            $familie[] = [
                'rolle' => $gruppe, 'vorname' => $fv, 'nachname' => $fn,
                'geburtsdatum' => $m->birth_date ? substr((string) $m->birth_date, 0, 10) : null,
                'geschlecht' => $m->gender, 'versichertennummer' => $m->health_insurance_number,
                'geburtsort' => $m->birth_place, 'staatsangehoerigkeit' => $m->nationality,
            ];
        }

        return self::normalisiere(array_map(fn ($v) => $v === null ? '' : (string) $v, $person), $familie);
    }

    /**
     * Fehlende Pflichtangaben (Grundangaben + was das Formular als Pflicht
     * markiert).
     *
     * @param  list<string>  $formularPflicht  Quellen aus dem Mapping mit "pflicht"
     * @return list<string> lesbare Bezeichnungen
     */
    public static function fehlend(array $erfassung, array $formularPflicht = [], ?string $beginn = null): array
    {
        $fehlt = [];
        foreach (self::PFLICHT as $f) {
            if (trim((string) ($erfassung[$f] ?? '')) === '') {
                $fehlt[] = self::PERSON[$f];
            }
        }
        foreach ($formularPflicht as $quelle) {
            $t = explode('.', $quelle);
            if ($t[0] === 'kunde' && isset(self::PERSON[$t[1] ?? '']) && trim((string) ($erfassung[$t[1]] ?? '')) === '') {
                $fehlt[] = self::PERSON[$t[1]];
            }
            if ($t[0] === 'antrag' && ($t[1] ?? '') === 'beginn' && ! $beginn) {
                $fehlt[] = 'Versicherungsbeginn';
            }
        }
        foreach ((array) ($erfassung['familie'] ?? []) as $i => $m) {
            foreach (['vorname', 'nachname', 'geburtsdatum'] as $f) {
                if (trim((string) ($m[$f] ?? '')) === '') {
                    $fehlt[] = (self::ROLLEN[$m['rolle'] ?? 'kind'] ?? 'Angehörige/r').' '.($i + 1).': '.self::PERSON[$f];
                }
            }
        }

        return array_values(array_unique($fehlt));
    }
}
