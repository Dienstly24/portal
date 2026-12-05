<?php

namespace App\Services\Gkv;

use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Models\Gkv\GkvTarif;
use App\Models\KundenZugriff;
use App\Models\Partner;
use App\Models\User;
use App\Services\CustomerNumberGenerator;
use App\Services\Matching\CustomerMatchingService;
use App\Services\Matching\MatchResult;
use App\Support\Anschrift;
use App\Support\GermanPhone;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kundenerfassung im GKV-Modul (Abschnitte 28 und 29) - der EINE Weg, auf dem
 * aus einer Erfassung ein Antrag wird.
 *
 * Grundsatz: interne ERKENNUNG und SICHTBARKEIT sind zwei Dinge.
 * - Das System prueft jede Erfassung gegen den GESAMTEN Kundenstamm.
 * - Der Erfasser erfaehrt davon nur, was er ohnehin sehen darf: Treffer in
 *   seinem Portfolio (Partner: bei seinen Kunden) werden ihm als moeglicher
 *   Doppel-Eintrag gezeigt - alles andere bleibt verdeckt. Fuer ihn sieht
 *   jede verdeckte Erfassung aus wie eine normale Neuanlage: gleiche
 *   Rueckmeldung, keine Kundennummer, kein Hinweis auf fremde Vorgaenge.
 *
 * Verdeckter Treffer:
 * - eindeutig (Geburtsdatum + Name, kein zweiter Kandidat) -> der Antrag
 *   laeuft intern unter dem bestehenden Kunden; der Erfasser bekommt KEINEN
 *   Zugriff auf dessen Akte, die Stammdaten werden nicht ueberschrieben.
 * - unsicher -> vorlaeufiger Kunde + interne Pruefung (gkv_kundenzuordnungen,
 *   offen); erst ein berechtigter Mitarbeiter entscheidet "gleiche Person"
 *   (Zusammenfuehrung) oder "andere Person". Es wird keine Identitaet geraten.
 *
 * Bewusst NICHT: eine eigene GKV-Kundentabelle. Kunden entstehen im
 * zentralen Kundenstamm (customers/users) ueber denselben Nummernkreis.
 *
 * Anti-Enumeration (Folgeauftrag zu PR 456):
 * - GLEICHLAUF: jede Erfassung dauert mindestens
 *   `dienstly24.gkv_erfassung.mindestdauer_ms` - auch bei Fehlern. Ohne das
 *   waere "neu" (Konto + Passwort-Hash + Kundennummer) messbar langsamer als
 *   "verdeckt erkannt". Der verdeckte Weg rechnet zusaetzlich einen
 *   Passwort-Hash, damit auch die CPU-Last gleich bleibt.
 * - SPERRE je Geburtsdatum (Cache::lock): zwei gleichzeitige Erfassungen
 *   derselben Person laufen nacheinander - die zweite findet die erste
 *   und legt keinen zweiten Kunden an.
 * - ALARM, wenn ein Konto auffaellig oft verdeckte Treffer erzeugt
 *   (systematisches Abtasten des Kundenstamms).
 */
class GkvKundenerfassungService
{
    /** Ab hier zeigt das System einem berechtigten Erfasser einen moeglichen Doppel-Eintrag. */
    public const SCHWELLE_HINWEIS = 50;

    /** Ab hier geht ein verdeckter Treffer in die interne Pruefung. */
    public const SCHWELLE_PRUEFUNG = 70;

    /** Ab hier (mit Geburtsdatum + Name, ohne zweiten Kandidaten) gilt ein Treffer als eindeutig. */
    public const SCHWELLE_EINDEUTIG = 90;

    public function __construct(
        private CustomerMatchingService $matcher,
        private GkvAntragService $antraege,
        private CustomerNumberGenerator $nummern,
    ) {
    }

    /**
     * Neue Person erfassen und den Antrag anlegen.
     *
     * @param  array<string, mixed>  $erfassung  GkvErfassung::normalisiere(...)
     * @param  array<string, mixed>  $daten  Antragsangaben (antrag_daten)
     *
     * @throws GkvMoeglichesDuplikat nur mit Treffern, die der Erfasser sehen darf
     */
    public function erfassen(User $user, array $erfassung, GkvKrankenkasse $kasse, array $daten = [], ?GkvTarif $tarif = null, bool $anderePerson = false, ?string $grund = null): GkvAntrag
    {
        return $this->gleichlauf(fn () => $this->erfassenIntern($user, $erfassung, $kasse, $daten, $tarif, $anderePerson, $grund));
    }

    /**
     * @param  array<string, mixed>  $erfassung
     * @param  array<string, mixed>  $daten
     */
    private function erfassenIntern(User $user, array $erfassung, GkvKrankenkasse $kasse, array $daten, ?GkvTarif $tarif, bool $anderePerson, ?string $grund): GkvAntrag
    {
        $partner = $this->erfasserPruefen($user);
        // Recht, Kasse und Vermittler-ID ZUERST - die Antwort darf nie davon
        // abhaengen, ob die Person bekannt ist.
        $this->antraege->vorabPruefen($user, $kasse, $tarif);
        foreach (['vorname', 'nachname', 'geburtsdatum'] as $f) {
            if (trim((string) ($erfassung[$f] ?? '')) === '') {
                throw new GkvFehler('Vorname, Nachname und Geburtsdatum sind Pflicht.');
            }
        }

        // Gleichzeitige Erfassungen derselben Person nacheinander: Suche und
        // Anlage geschehen unter EINER Sperre je Geburtsdatum.
        $sperre = Cache::lock('gkv-erfassung:'.sha1((string) $erfassung['geburtsdatum']), 30);
        try {
            $antrag = $sperre->block((int) config('dienstly24.gkv_erfassung.sperre_warten_s', 15),
                fn () => $this->erfassenGesperrt($user, $partner, $erfassung, $kasse, $daten, $tarif, $anderePerson, $grund));
        } catch (LockTimeoutException) {
            throw new GkvFehler('Das System ist gerade ausgelastet - bitte in einem Moment erneut absenden.');
        }
        $this->verdeckteTrefferPruefen($user);

        return $antrag;
    }

    /**
     * @param  array<string, mixed>  $erfassung
     * @param  array<string, mixed>  $daten
     */
    private function erfassenGesperrt(User $user, ?Partner $partner, array $erfassung, GkvKrankenkasse $kasse, array $daten, ?GkvTarif $tarif, bool $anderePerson, ?string $grund): GkvAntrag
    {
        $kandidaten = $this->kandidaten($erfassung);
        $sichtbar = array_values(array_filter($kandidaten, fn ($t) => $t['score'] >= self::SCHWELLE_HINWEIS && $this->darfSehen($user, $partner, $t['kunde'])));
        $verdeckt = array_values(array_filter($kandidaten, fn ($t) => ! $this->darfSehen($user, $partner, $t['kunde'])));

        if ($sichtbar !== [] && ! $anderePerson) {
            throw new GkvMoeglichesDuplikat($sichtbar);
        }
        if ($sichtbar !== [] && trim((string) $grund) === '') {
            throw new GkvFehler('Bitte begründen, warum es eine andere Person ist.');
        }

        $eindeutig = $this->eindeutig($verdeckt);
        $unsicher = $eindeutig === null && collect($verdeckt)->contains(fn ($t) => $t['score'] >= self::SCHWELLE_PRUEFUNG);
        $art = match (true) {
            $eindeutig !== null => 'bestand_automatisch',
            $unsicher => 'pruefung',
            $sichtbar !== [] => 'andere_person_bestaetigt',
            default => 'neu',
        };

        return DB::transaction(function () use ($user, $partner, $erfassung, $kasse, $daten, $tarif, $eindeutig, $art, $kandidaten, $grund) {
            if ($eindeutig !== null) {
                // Gleiche CPU-Last wie die Neuanlage (Passwort-Hash des neuen
                // Kontos) - das Ergebnis wird verworfen.
                Hash::make(Str::random(40));
            }
            $kunde = $eindeutig ?? $this->kundeAnlegen($user, $partner, $erfassung, mitFamilie: $art !== 'pruefung');
            $zuordnung = match ($art) {
                'bestand_automatisch' => 'bestand',
                'pruefung' => 'pruefung',
                default => 'neu',
            };
            $antrag = $this->antraege->anlegenAusErfassung($user, $kunde, $kasse, $daten, $tarif, $partner?->id ? (string) $partner->id : null, $erfassung, $zuordnung);

            GkvKundenzuordnung::create([
                'antrag_id' => $antrag->id, 'art' => $art,
                'status' => $art === 'pruefung' ? 'offen' : 'erledigt',
                'kunde_id' => $kunde->id,
                'kandidaten' => $this->kandidatenProtokoll($kandidaten),
                'erfasst_von' => $user->id,
                'partner_id' => $partner?->id,
                'grund' => $grund !== null && trim($grund) !== '' ? mb_substr(trim($grund), 0, 2000) : null,
            ]);

            return $antrag;
        });
    }

    /**
     * Antrag fuer einen BESTEHENDEN Kunden, den der Nutzer sehen darf
     * (eigenes Portfolio bzw. eigener Partnerkunde).
     *
     * @param  array<string, mixed>  $daten
     * @param  array<string, mixed>|null  $erfassung  bearbeitete Angaben, sonst aus der Akte
     */
    public function mitBestandskunde(User $user, string $kundeId, GkvKrankenkasse $kasse, array $daten = [], ?GkvTarif $tarif = null, ?array $erfassung = null): GkvAntrag
    {
        return $this->gleichlauf(fn () => $this->mitBestandskundeIntern($user, $kundeId, $kasse, $daten, $tarif, $erfassung));
    }

    /**
     * @param  array<string, mixed>  $daten
     * @param  array<string, mixed>|null  $erfassung
     */
    private function mitBestandskundeIntern(User $user, string $kundeId, GkvKrankenkasse $kasse, array $daten, ?GkvTarif $tarif, ?array $erfassung): GkvAntrag
    {
        $partner = $this->erfasserPruefen($user);
        $this->antraege->vorabPruefen($user, $kasse, $tarif);
        $kunde = Customer::with('user')->find($kundeId);
        if (! $kunde || ! $this->darfSehen($user, $partner, $kunde)) {
            // EINE Meldung fuer "gibt es nicht" und "darf nicht" - sonst waere
            // die Antwort ein Orakel fuer fremde Kunden-IDs.
            KundenZugriff::protokolliere($user, $kunde ? (string) $kunde->id : null, 'fremdzugriff');
            throw new GkvFehler('Kunde nicht gefunden.');
        }
        $erfassung = $erfassung ?: GkvErfassung::ausKunde($kunde);

        return DB::transaction(function () use ($user, $partner, $kunde, $kasse, $daten, $tarif, $erfassung) {
            $antrag = $this->antraege->anlegenAusErfassung($user, $kunde, $kasse, $daten, $tarif,
                $partner?->id ? (string) $partner->id : ($kunde->partner_id ? (string) $kunde->partner_id : null), $erfassung, 'bestand');
            GkvKundenzuordnung::create([
                'antrag_id' => $antrag->id, 'art' => 'bestand_ausgewaehlt', 'status' => 'erledigt',
                'kunde_id' => $kunde->id, 'erfasst_von' => $user->id, 'partner_id' => $partner?->id,
            ]);

            return $antrag;
        });
    }

    /**
     * Mindestdauer fuer JEDEN Ausgang (Erfolg, Hinweis, Fehler): die
     * Antwortzeit darf nicht verraten, welcher interne Weg genommen wurde.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function gleichlauf(callable $fn): mixed
    {
        $start = hrtime(true);
        try {
            return $fn();
        } finally {
            $rest = (int) config('dienstly24.gkv_erfassung.mindestdauer_ms', 0) * 1000 - intdiv(hrtime(true) - $start, 1000);
            if ($rest > 0) {
                usleep($rest);
            }
        }
    }

    /**
     * Systematisches Abtasten: erzeugt ein Konto in 24 Stunden auffaellig
     * viele verdeckte Treffer (bekannte Personen ausserhalb seiner Sicht),
     * bekommen die Admins einen Sicherheitsalarm. Der Erfasser merkt davon
     * nichts; ein Fehler hier stoert die Erfassung nie.
     */
    private function verdeckteTrefferPruefen(User $user): void
    {
        try {
            $grenze = (int) config('dienstly24.sicherheit.verdeckte_treffer_anzahl', 5);
            $anzahl = GkvKundenzuordnung::where('erfasst_von', $user->id)
                ->whereIn('art', ['bestand_automatisch', 'pruefung'])
                ->where('created_at', '>=', now()->subDay())->count();
            if ($grenze > 0 && $anzahl >= $grenze) {
                app(SicherheitsMonitor::class)->alarm('verdeckte_treffer', (int) $user->id,
                    'verdeckte_treffer:'.$user->id.':'.now()->format('Y-m-d'), ['anzahl_24h' => $anzahl]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Partner des Erfassers (null bei Personal); alle anderen duerfen nicht erfassen. */
    private function erfasserPruefen(User $user): ?Partner
    {
        if (! ($user->is_active ?? true)) {
            throw new GkvFehler('Keine Berechtigung.');
        }
        if ($user->role === 'partner') {
            $p = Partner::where('user_id', $user->id)->where('is_active', true)->first();
            if (! $p) {
                throw new GkvFehler('Kein aktives Partnerprofil.');
            }

            return $p;
        }
        GkvBerechtigung::pruefe($user, 'gkv.create_application');

        return null;
    }

    /** Darf der Erfasser diesen Kunden SEHEN? (nicht: existiert er) */
    public function darfSehen(User $user, ?Partner $partner, Customer $kunde): bool
    {
        if ($partner !== null) {
            return (string) $kunde->partner_id === (string) $partner->id;
        }

        return $user->isStaff() && $user->canAccessCustomer($kunde->id);
    }

    /**
     * Kandidaten aus dem GESAMTEN Kundenstamm (bewusst ohne Portfolio-Filter).
     *
     * @param  array<string, mixed>  $e
     * @return list<array{kunde: Customer, score: int, gruende: list<string>, geburtsdatum: bool, name: int}>
     */
    private function kandidaten(array $e): array
    {
        $kriterien = [
            'first_name' => $e['vorname'] ?? null, 'last_name' => $e['nachname'] ?? null,
            'full_name' => trim(($e['vorname'] ?? '').' '.($e['nachname'] ?? '')),
            'birth_date' => $e['geburtsdatum'] ?? null, 'email' => $e['email'] ?? null, 'phone' => $e['telefon'] ?? null,
            'street' => trim(($e['strasse'] ?? '').' '.($e['hausnummer'] ?? '')) ?: null,
            'zip' => $e['plz'] ?? null, 'city' => $e['ort'] ?? null,
        ];
        $out = [];
        foreach ($this->matcher->topMatches($kriterien, 8) as $t) {
            /** @var MatchResult $t */
            if (! $t->customer || $t->score < self::SCHWELLE_HINWEIS) {
                continue;
            }
            $out[] = [
                'kunde' => $t->customer, 'score' => $t->score,
                'gruende' => array_values(array_map(fn ($b) => (string) $b['reason'], array_filter($t->breakdown, fn ($b) => $b['points'] > 0))),
                'geburtsdatum' => ($t->breakdown['birth_date']['points'] ?? 0) > 0,
                'name' => (int) ($t->breakdown['name']['points'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Eindeutig = genau EIN verdeckter Kandidat ab der Pruefschwelle, mit
     * exakt gleichem Geburtsdatum, (fast) gleichem Namen und hoher
     * Gesamtpunktzahl. Alles andere ist unsicher - es wird nicht geraten.
     *
     * @param  list<array{kunde: Customer, score: int, gruende: list<string>, geburtsdatum: bool, name: int}>  $verdeckt
     */
    private function eindeutig(array $verdeckt): ?Customer
    {
        $relevant = array_values(array_filter($verdeckt, fn ($t) => $t['score'] >= self::SCHWELLE_PRUEFUNG));
        if (count($relevant) !== 1) {
            return null;
        }
        $t = $relevant[0];

        return $t['score'] >= self::SCHWELLE_EINDEUTIG && $t['geburtsdatum'] && $t['name'] >= 27 ? $t['kunde'] : null;
    }

    /**
     * @param  list<array{kunde: Customer, score: int, gruende: list<string>, geburtsdatum: bool, name: int}>  $kandidaten
     * @return list<array<string, mixed>>
     */
    private function kandidatenProtokoll(array $kandidaten): array
    {
        return array_map(fn ($t) => [
            'kunde_id' => (string) $t['kunde']->id, 'kundennummer' => $t['kunde']->customer_number,
            'score' => $t['score'], 'gruende' => $t['gruende'],
        ], $kandidaten);
    }

    /** @param  array<string, mixed>  $e */
    private function kundeAnlegen(User $erfasser, ?Partner $partner, array $e, bool $mitFamilie): Customer
    {
        $name = trim(($e['vorname'] ?? '').' '.($e['nachname'] ?? ''));
        $email = (string) ($e['email'] ?? '');
        // Eine bereits vergebene Adresse wird NICHT abgelehnt (die Meldung
        // verriete ein bestehendes Konto) - sie bleibt in der Erfassung,
        // das neue Konto bekommt keine.
        $emailFrei = $email !== '' && ! User::where('email', $email)->exists();
        $konto = User::create([
            'name' => $name,
            'email' => $emailFrei ? $email : null,
            'password' => bcrypt(Str::random(40)),
            'role' => 'customer',
        ]);

        [$strasse, $nr] = Anschrift::trenne($e['strasse'] ?? null, $e['hausnummer'] ?? null);
        $strasse = is_string($strasse) && $strasse !== '' ? $strasse : null;
        $nr = is_scalar($nr) && (string) $nr !== '' ? (string) $nr : null;
        $zeile = Anschrift::strassenzeile($strasse, $nr, null)['zeile'];
        $adresse = trim(trim($zeile.', '.($e['plz'] ?? '').' '.($e['ort'] ?? '')), ', ');
        $telefon = $e['telefon'] ?? null;
        $mobil = $telefon !== null && GermanPhone::isMobile((string) $telefon);

        $kunde = new Customer(array_filter([
            'user_id' => $konto->id,
            'customer_number' => $this->nummern->generate(),
            'source' => 'manual',
            'birth_date' => $e['geburtsdatum'] ?? null,
            'gender' => $e['geschlecht'] ?? null,
            'birth_place' => $e['geburtsort'] ?? null,
            'nationality' => $e['staatsangehoerigkeit'] ?? null,
            'marital_status' => $e['familienstand'] ?? null,
            'address' => $adresse !== '' ? $adresse : null,
            'address_street' => $strasse, 'address_house_number' => $nr,
            'address_zip' => $e['plz'] ?? null, 'address_city' => $e['ort'] ?? null,
            'phone' => $telefon, 'mobile' => $mobil ? $telefon : null,
            'occupation' => $e['beruf'] ?? null, 'employer_name' => $e['arbeitgeber'] ?? null,
            'employer_address' => $e['arbeitgeber_anschrift'] ?? null,
            'health_insurance_number' => $e['versichertennummer'] ?? null,
            'pension_insurance_number' => $e['rentenversicherungsnummer'] ?? null,
            'iban' => $e['iban'] ?? null, 'bic' => $e['bic'] ?? null, 'account_holder' => $e['kontoinhaber'] ?? null,
            'preferred_lang' => 'de', 'customer_type' => 'privat',
            // Werber festhalten (Neukunden-Bericht). Die ZUSTAENDIGKEIT
            // (Betreuer, partner_id) vergibt bewusst nicht die Erfassung:
            // sie verraete sonst im Vergleich mit einer verdeckten Zuordnung,
            // dass die Person schon Kunde war (Abschnitt 29 G).
            'acquired_by' => $partner === null ? $erfasser->id : null,
            'acquired_by_partner_id' => $partner?->id,
        ], fn ($v) => $v !== null && $v !== ''));
        $kunde->created_by = $erfasser->isStaff() ? $erfasser->id : null;
        $kunde->save();

        if ($mitFamilie) {
            foreach ((array) ($e['familie'] ?? []) as $m) {
                CustomerFamily::create(array_filter([
                    'customer_id' => $kunde->id,
                    'name' => trim(($m['vorname'] ?? '').' '.($m['nachname'] ?? '')),
                    'relation' => ($m['rolle'] ?? 'kind') === 'ehepartner' ? 'ehepartner' : 'kind',
                    'birth_date' => $m['geburtsdatum'] ?? null,
                    'gender' => in_array($m['geschlecht'] ?? '', ['male', 'female'], true) ? $m['geschlecht'] : null,
                    'health_insurance_number' => $m['versichertennummer'] ?? null,
                    'birth_place' => $m['geburtsort'] ?? null,
                    'nationality' => $m['staatsangehoerigkeit'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''));
            }
        }

        return $kunde;
    }

    /** Fuer die interne Uebersicht: offene Pruefungen. */
    public static function offenePruefungen(): int
    {
        return GkvKundenzuordnung::where('status', 'offen')->count();
    }

    /** Antragsseite: darf dieser Nutzer die interne Zuordnung sehen? */
    public static function darfZuordnungSehen(?User $user): bool
    {
        return $user !== null && $user->canSeeAllCustomers() && GkvBerechtigung::darf($user, 'gkv.manage_kundenzuordnung');
    }
}
