<?php

namespace App\Services\Gkv\Pdf;

use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Gkv\GkvAntrag;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PersonenName;

/**
 * Die EINZIGE Quelle fuer Werte im Kassenformular: logische Feldnamen
 * (Whitelist) statt Spaltennamen. Ein Mapping kann damit nie eine Spalte
 * lesen, die niemand freigegeben hat (z.B. Steuer-ID, Passwort-Hash).
 *
 * IBAN ist ein eigenes Feld und wird nur aufgeloest, wenn das Mapping sie
 * anfordert - dann steht der Zugriff im Kundenzugriffslog (view_iban).
 */
class GkvFeldWerte
{
    public const KUNDE = [
        'vorname', 'nachname', 'geburtsdatum', 'geburtsort', 'staatsangehoerigkeit', 'geschlecht',
        'strasse', 'hausnummer', 'plz', 'ort', 'telefon', 'email', 'versichertennummer',
        'rentenversicherungsnummer', 'arbeitgeber', 'arbeitgeber_anschrift', 'beruf', 'familienstand', 'iban', 'bic', 'kontoinhaber',
    ];

    public const FAMILIE_FELDER = ['vorname', 'nachname', 'geburtsdatum', 'geschlecht', 'versichertennummer', 'geburtsort', 'staatsangehoerigkeit'];

    /** Rollen-Gruppen: die Akte fuehrt die Beziehung als Freitext. */
    public const FAMILIE_GRUPPEN = [
        'ehepartner' => ['ehepartner', 'ehefrau', 'ehemann', 'lebenspartner', 'lebenspartnerin', 'partner', 'partnerin'],
        'kind' => ['kind', 'sohn', 'tochter'],
    ];

    public const ANTRAG = ['vorgangsnummer', 'beginn', 'vermittler_id', 'kasse', 'tarif', 'heute', 'mitgliedsnummer'];

    /** Frei waehlbare Antragsangaben (antrag_daten), die das Formular kennt. */
    public const ANTRAG_DATEN = [
        'versicherungsstatus', 'bisherige_kasse', 'bisherige_versicherungsart', 'familienversicherung',
        'beschaeftigt_seit', 'bruttoeinkommen', 'bemerkung', 'wechselgrund', 'studium_hochschule', 'rentenbeginn',
    ];

    public static function istErlaubt(string $quelle): bool
    {
        $quelle = str_replace('{n}', '1', $quelle);
        $t = explode('.', $quelle);
        if ($t[0] === 'kunde') {
            return count($t) === 2 && in_array($t[1], self::KUNDE, true);
        }
        if ($t[0] === 'antrag') {
            return count($t) === 2 && (in_array($t[1], self::ANTRAG, true) || in_array($t[1], self::ANTRAG_DATEN, true));
        }
        if ($t[0] === 'familie') {
            return count($t) === 4 && isset(self::FAMILIE_GRUPPEN[$t[1]]) && ctype_digit($t[2]) && in_array($t[3], self::FAMILIE_FELDER, true);
        }

        return false;
    }

    /**
     * @param  list<string>  $benoetigt  Quellen aus dem Mapping (fuer IBAN)
     * @return array<string, string|null>
     */
    public static function fuer(GkvAntrag $antrag, ?User $leser = null, array $benoetigt = []): array
    {
        // Phase 2: hat der Antrag eine Erfassung, ist SIE die einzige Quelle
        // fuer Person und Familie - kein Rueckgriff auf den Kundenstamm. Sonst
        // stuenden bei einer internen Zuordnung die gespeicherten Daten eines
        // Bestandskunden im Formular, das der Erfasser herunterlaedt.
        $erfassung = (array) ($antrag->erfassung ?? []);
        if ($erfassung !== []) {
            return self::ausErfassung($erfassung, $benoetigt) + self::antragWerte($antrag);
        }

        /** @var Customer $k */
        $k = $antrag->customer()->with('user')->firstOrFail();
        [$vor, $nach] = self::teileName((string) ($k->user->name ?? ''));
        $email = (string) ($k->user->email ?? '');
        if (str_ends_with(mb_strtolower($email), '@dienstly24.internal')) {
            $email = '';
        }

        $w = [
            'kunde.vorname' => $vor,
            'kunde.nachname' => $nach,
            'kunde.geburtsdatum' => $k->birth_date ? substr((string) $k->birth_date, 0, 10) : null,
            'kunde.geburtsort' => $k->birth_place,
            'kunde.staatsangehoerigkeit' => $k->nationality,
            'kunde.geschlecht' => $k->gender,
            'kunde.strasse' => $k->address_street,
            'kunde.hausnummer' => trim(($k->address_house_number ?? '').' '.($k->address_house_suffix ?? '')) ?: null,
            'kunde.plz' => $k->address_zip,
            'kunde.ort' => $k->address_city,
            'kunde.telefon' => $k->mobile ?: $k->phone,
            'kunde.email' => $email ?: null,
            'kunde.versichertennummer' => $k->health_insurance_number,
            'kunde.rentenversicherungsnummer' => $k->pension_insurance_number,
            'kunde.arbeitgeber' => $k->employer_name,
            'kunde.arbeitgeber_anschrift' => $k->employer_address,
            'kunde.beruf' => $k->occupation,
            'kunde.familienstand' => $k->marital_status,
            'kunde.iban' => null,
            'kunde.bic' => null,
            'kunde.kontoinhaber' => null,
        ];
        $brauchtBank = array_intersect($benoetigt, ['kunde.iban', 'kunde.bic', 'kunde.kontoinhaber']) !== [];
        if ($brauchtBank) {
            $w['kunde.iban'] = $k->iban;
            $w['kunde.bic'] = $k->bic;
            $w['kunde.kontoinhaber'] = $k->account_holder ?: trim($vor.' '.$nach);
            KundenZugriff::protokolliere($leser, $k->id, 'view_iban', $antrag->id);
        }

        $w += self::antragWerte($antrag);

        $zaehler = [];
        foreach (CustomerFamily::where('customer_id', $k->id)->orderBy('birth_date')->get() as $m) {
            $gruppe = self::gruppe((string) $m->relation);
            if ($gruppe === null) {
                continue;
            }
            $n = $zaehler[$gruppe] = ($zaehler[$gruppe] ?? 0) + 1;
            [$fv, $fn] = self::teileName((string) $m->name);
            $p = "familie.{$gruppe}.{$n}.";
            $w[$p.'vorname'] = $fv;
            $w[$p.'nachname'] = $fn;
            $w[$p.'geburtsdatum'] = $m->birth_date ? substr((string) $m->birth_date, 0, 10) : null;
            $w[$p.'geschlecht'] = $m->gender;
            $w[$p.'versichertennummer'] = $m->health_insurance_number;
            $w[$p.'geburtsort'] = $m->birth_place;
            $w[$p.'staatsangehoerigkeit'] = $m->nationality;
        }

        return $w;
    }

    /**
     * Werte aus der Erfassung des Antrags (Phase 2).
     *
     * @param  array<string, mixed>  $e
     * @param  list<string>  $benoetigt
     * @return array<string, string|null>
     */
    private static function ausErfassung(array $e, array $benoetigt): array
    {
        $w = [];
        foreach (self::KUNDE as $f) {
            $v = $e[$f] ?? null;
            $w['kunde.'.$f] = is_scalar($v) && (string) $v !== '' ? (string) $v : null;
        }
        // Bankdaten nur, wenn das Formular sie wirklich anfordert
        if (array_intersect($benoetigt, ['kunde.iban', 'kunde.bic', 'kunde.kontoinhaber']) === []) {
            $w['kunde.iban'] = $w['kunde.bic'] = $w['kunde.kontoinhaber'] = null;
        } elseif ($w['kunde.iban'] !== null && $w['kunde.kontoinhaber'] === null) {
            $w['kunde.kontoinhaber'] = trim(($w['kunde.vorname'] ?? '').' '.($w['kunde.nachname'] ?? ''));
        }
        $zaehler = [];
        foreach ((array) ($e['familie'] ?? []) as $m) {
            $gruppe = isset(self::FAMILIE_GRUPPEN[$m['rolle'] ?? '']) ? (string) $m['rolle'] : null;
            if ($gruppe === null) {
                continue;
            }
            $n = $zaehler[$gruppe] = ($zaehler[$gruppe] ?? 0) + 1;
            foreach (self::FAMILIE_FELDER as $f) {
                $v = $m[$f] ?? null;
                $w["familie.{$gruppe}.{$n}.{$f}"] = is_scalar($v) && (string) $v !== '' ? (string) $v : null;
            }
        }

        return $w;
    }

    /** @return array<string, string|null> */
    private static function antragWerte(GkvAntrag $antrag): array
    {
        $w = [];
        $w['antrag.vorgangsnummer'] = $antrag->vorgangsnummer;
        $w['antrag.beginn'] = $antrag->beginn_datum?->format('Y-m-d');
        $w['antrag.vermittler_id'] = $antrag->vermittler_id_used;
        $w['antrag.kasse'] = $antrag->krankenkasse?->name;
        $w['antrag.tarif'] = $antrag->tarif?->name;
        $w['antrag.heute'] = (LocalTime::for(now()) ?? now())->format('Y-m-d');
        $w['antrag.mitgliedsnummer'] = $antrag->mitgliedsnummer;
        $daten = (array) ($antrag->antrag_daten ?? []);
        foreach (self::ANTRAG_DATEN as $key) {
            $v = $daten[$key] ?? null;
            $w['antrag.'.$key] = is_bool($v) ? ($v ? 'ja' : 'nein') : (is_scalar($v) ? (string) $v : null);
        }

        return $w;
    }

    /** Musterdaten fuer den Probelauf einer Formularfassung (keine echten Personen). */
    public static function muster(): array
    {
        $w = [
            'kunde.vorname' => 'Erika', 'kunde.nachname' => 'Mustermann', 'kunde.geburtsdatum' => '1985-04-12',
            'kunde.geburtsort' => 'Musterstadt', 'kunde.staatsangehoerigkeit' => 'deutsch', 'kunde.geschlecht' => 'female',
            'kunde.strasse' => 'Musterweg', 'kunde.hausnummer' => '1a', 'kunde.plz' => '12345', 'kunde.ort' => 'Musterstadt',
            'kunde.telefon' => '0170 0000000', 'kunde.email' => 'erika@example.org', 'kunde.versichertennummer' => 'A123456789',
            'kunde.rentenversicherungsnummer' => '12120485M001', 'kunde.arbeitgeber' => 'Muster GmbH',
            'kunde.arbeitgeber_anschrift' => 'Industriestr. 5, 12345 Musterstadt', 'kunde.beruf' => 'Kauffrau',
            'kunde.familienstand' => 'verheiratet', 'kunde.iban' => 'DE02120300000000202051', 'kunde.bic' => 'BYLADEM1001',
            'kunde.kontoinhaber' => 'Erika Mustermann',
            'antrag.vorgangsnummer' => 'GKV-0000-00000', 'antrag.beginn' => now()->addMonth()->startOfMonth()->format('Y-m-d'),
            'antrag.vermittler_id' => 'MUSTER-ID', 'antrag.kasse' => 'Musterkasse', 'antrag.tarif' => 'Grundtarif',
            'antrag.heute' => now()->format('Y-m-d'), 'antrag.mitgliedsnummer' => 'M000000',
        ];
        foreach (self::ANTRAG_DATEN as $key) {
            $w['antrag.'.$key] = $key === 'familienversicherung' ? 'ja' : 'Muster';
        }
        foreach (['ehepartner' => 1, 'kind' => 3] as $g => $anzahl) {
            for ($n = 1; $n <= $anzahl; $n++) {
                $p = "familie.{$g}.{$n}.";
                $w[$p.'vorname'] = $g === 'kind' ? 'Kind'.$n : 'Max';
                $w[$p.'nachname'] = 'Mustermann';
                $w[$p.'geburtsdatum'] = $g === 'kind' ? '201'.$n.'-01-01' : '1983-02-02';
                $w[$p.'geschlecht'] = $n % 2 ? 'male' : 'female';
                $w[$p.'versichertennummer'] = 'B00000000'.$n;
                $w[$p.'geburtsort'] = 'Musterstadt';
                $w[$p.'staatsangehoerigkeit'] = 'deutsch';
            }
        }

        return $w;
    }

    public static function gruppe(string $relation): ?string
    {
        $r = mb_strtolower(trim($relation));
        foreach (self::FAMILIE_GRUPPEN as $g => $liste) {
            if (in_array($r, $liste, true)) {
                return $g;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} */
    public static function teileName(string $voll): array
    {
        $teile = preg_split('/\s+/u', trim($voll)) ?: [];
        $teile = array_values(array_filter($teile, fn ($t) => $t !== ''));
        if ($teile === []) {
            return ['', ''];
        }
        if (count($teile) === 1) {
            return ['', $teile[0]];
        }
        $nach = (string) array_pop($teile);
        [$v, $n] = PersonenName::teile(implode(' ', $teile), $nach);

        return [(string) $v, (string) $n];
    }
}
