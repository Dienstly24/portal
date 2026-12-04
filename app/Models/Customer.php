<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use App\Services\CustomerNumberGenerator;
use App\Services\Matching\DuplicateDetectionService;
use App\Support\Anschrift;
use App\Support\FamilienAlter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spalten aus einer BEDINGTEN Migration (sie legt sie nur an, wenn sie
 * fehlen) - die statische Analyse kann sie dort nicht ablesen und haelt
 * sie sonst faelschlich fuer undefiniert. Hier stehen sie deshalb
 * ausdruecklich; die Liste ist keine zweite Wahrheit, sondern die
 * Beschreibung derselben Spalten aus
 * database/migrations/2026_07_07_100001_create_customer_extra_tables.php.
 *
 * @property string|null $last_contact
 * @property string|null $email2
 * @property string|null $address2
 * @property string|null $nationality
 * @property string|null $occupation
 */
class Customer extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;
    public const SOURCES = ['manual', 'website', 'email_import', 'fonds_finanz', 'import', 'lexoffice'];

    protected $fillable = [
        'user_id', 'partner_id', 'customer_number', 'source', 'commission_import_id', 'created_by', 'acquired_by', 'acquired_by_partner_id',
        'birth_date', 'address', 'address2',
        'iban', 'iban2', 'marital_status', 'phone', 'mobile', 'preferred_lang',
        'company_name', 'company_type', 'customer_type', 'email2', 'ai_mode',
        'nationality', 'occupation', 'employer_name', 'employer_address', 'last_contact', 'gender', 'account_holder', 'bic',
        'marketing_consent', 'unsubscribed_at', 'unsubscribe_token',
        'health_insurance_number', 'health_insurance_company', 'health_insurance_type',
        'pension_insurance_number', 'tax_id', 'birth_place',
        'birth_country', 'nationality_code', 'health_insurance_status', 'health_insurance_start',
        'address_street', 'address_house_number', 'address_house_suffix', 'address_zip', 'address_city',
    ];

    /**
     * Sensible Daten (KV-Nummer, RV-Nummer, Steuer-ID) werden
     * verschlüsselt gespeichert (AES via APP_KEY). Zugriff nur über
     * autorisierte Controller; Änderungen laufen durchs Audit-Log.
     */
    protected function casts(): array {
        return [
            'marketing_consent' => 'boolean',
            'unsubscribed_at' => 'datetime',
            'archived_at' => 'datetime',
            'portal_vorbereitung_erinnert_at' => 'datetime',
            // SafeEncrypted: verschluesselt at rest (DSGVO), aber robust gegen
            // Alt-Klartext-Bestaende (sonst HTTP 500 beim Oeffnen/Speichern).
            'health_insurance_number' => SafeEncrypted::class,
            'pension_insurance_number' => SafeEncrypted::class,
            'tax_id' => SafeEncrypted::class,
            // Bankdaten verschlüsselt at rest (DSGVO). Anzeige bleibt maskiert.
            'iban' => SafeEncrypted::class,
            'iban2' => SafeEncrypted::class,
            'bic' => SafeEncrypted::class,
        ];
    }

    /**
     * Formatierte Anschrift für Listen/Übersichten. Nutzt die strukturierten
     * Adressfelder (deutscher Standard) und fällt auf das Alt-Feld `address`
     * zurück, solange ein Datensatz noch nicht migriert ist. Leerstring, wenn
     * gar keine Adresse hinterlegt ist.
     */
    public function fullAddress(): string
    {
        // Hausnummer nur einmal, auch wenn sie zusaetzlich in der Strasse
        // steht (KI-069) - die Regel steht in App\Support\Anschrift.
        $street = Anschrift::strassenzeile(
            $this->address_street, $this->address_house_number, $this->address_house_suffix
        )['zeile'];
        $city = trim(($this->address_zip ?? '').' '.($this->address_city ?? ''));
        $parts = array_values(array_filter([$street, $city], fn ($p) => $p !== ''));

        return $parts !== [] ? implode(', ', $parts) : trim($this->address ?? '');
    }

    /**
     * Normalisierter Adress-Schlüssel für die „Haushalt"-Zuordnung: Kunden mit
     * identischem Schlüssel gelten als derselbe Haushalt (gleiche Anschrift).
     * Leerstring, wenn keine Adresse vorhanden ist (dann kein Haushalt).
     */
    public function householdKey(): string
    {
        // "Straße"/"Str.", Umlaute und doppelte Hausnummern ergeben denselben
        // Schluessel - sonst gilt dieselbe Anschrift als zwei Haushalte.
        return Anschrift::schluessel($this->fullAddress());
    }

    /**
     * Vollständigkeit der Kundenakte (Final Polish Punkt 5).
     * Liefert Prozent + Liste offener Punkte mit direktem Portal-Link.
     * Steuer-ID zählt als optional (nicht prozentmindernd).
     */
    public function completeness(): array
    {
        $checks = [
            ['ok' => ! empty($this->health_insurance_company), 'label' => 'Krankenkasse fehlt', 'route' => 'portal.profile'],
            ['ok' => $this->family()->exists(), 'label' => 'Familienmitglieder fehlen', 'route' => 'portal.family'],
            ['ok' => ! empty($this->iban), 'label' => 'Bankverbindung fehlt', 'route' => 'portal.bank'],
            ['ok' => $this->contracts()->whereHas('vehicleDetail')->exists(), 'label' => 'Fahrzeugdaten fehlen', 'route' => 'portal.contracts'],
            ['ok' => $this->contracts()->whereIn('type', Contract::ENERGY_TYPES)->exists(), 'label' => 'Energievertrag fehlt', 'route' => 'portal.contracts'],
            ['ok' => $this->contracts()->where('type', 'internet')->exists(), 'label' => 'Internetvertrag fehlt', 'route' => 'portal.contracts'],
        ];

        $done = count(array_filter($checks, fn ($c) => $c['ok']));
        $percent = (int) round($done / count($checks) * 100);

        $missing = array_values(array_filter($checks, fn ($c) => ! $c['ok']));
        // Steuer-ID als optionaler Hinweis (zählt nicht in die Prozent)
        if (empty($this->tax_id)) {
            $missing[] = ['ok' => false, 'label' => 'Steuer-ID optional', 'route' => 'portal.profile', 'optional' => true];
        }

        return ['percent' => $percent, 'missing' => $missing];
    }

    /**
     * Echter Portal-Status (Admin-Kundenakte + Kundenliste).
     * Ableitung aus den Tracking-Feldern am User - keine eigene
     * Statusspalte, die aus dem Takt laufen könnte.
     */
    public function portalStatus(): array
    {
        $user = $this->user;

        if ($user === null || ! $user->hasRealEmail()) {
            return ['key' => 'kein_account', 'label' => 'Kein Portal-Account', 'color' => '#A32D2D', 'bg' => '#F9E3E3'];
        }
        if (isset($user->is_active) && ! $user->is_active) {
            return ['key' => 'deaktiviert', 'label' => 'Portal deaktiviert', 'color' => '#5F5E5A', 'bg' => '#EDEBE6'];
        }
        if ($user->first_login_at !== null) {
            return ['key' => 'erster_login', 'label' => 'Aktiv – Login erfolgt', 'color' => '#3B7A57', 'bg' => '#E4F0E7'];
        }
        if ($user->portal_password_set_at !== null) {
            // Bewusst NICHT "Aktiviert": das Startpasswort richtet das SYSTEM
            // beim Einladungsversand ein - aktiv wird der Kunde erst mit dem
            // ersten Login (Betreiber-Missverstaendnis 07.08.2026).
            return ['key' => 'aktiviert', 'label' => 'Zugang eingerichtet – noch kein Login', 'color' => '#185FA5', 'bg' => '#E6F1FB'];
        }
        if ($user->invitation_sent_at !== null) {
            return ['key' => 'einladung_gesendet', 'label' => 'Einladung gesendet', 'color' => '#92400E', 'bg' => '#FEF3C7'];
        }
        return ['key' => 'passwort_nicht_gesetzt', 'label' => 'Passwort nicht gesetzt', 'color' => '#92400E', 'bg' => '#FEF3C7'];
    }

    /**
     * Korrekte Briefanrede für E-Mails und Vorlagen - abgeleitet aus dem
     * Geschlecht (einzige Datenquelle, Review Punkt 1). Firmenkunden
     * (company_name gesetzt) erhalten die neutrale Form.
     */
    public function salutationLine(?string $fallbackName = null): string {
        $name = $this->user?->name ?: ($fallbackName ?? '');
        if (! empty($this->company_name)) {
            return 'Sehr geehrte Damen und Herren';
        }
        return match ($this->gender) {
            'male' => 'Sehr geehrter Herr '.$this->lastNameOr($name),
            'female' => 'Sehr geehrte Frau '.$this->lastNameOr($name),
            default => trim($name) !== '' ? 'Guten Tag '.$name : 'Sehr geehrte Damen und Herren',
        };
    }

    private function lastNameOr(string $fullName): string {
        $parts = preg_split('/\s+/', trim($fullName));
        return $parts ? end($parts) : $fullName;
    }

    public const GENDERS = ['male' => 'Männlich', 'female' => 'Weiblich', 'diverse' => 'Divers'];

    /**
     * Darf dieser Kunde Marketing-Mails (Kampagnen, Wechsel-Erinnerungen)
     * erhalten? Transaktionale Mails sind davon NICHT betroffen.
     */
    public function isMarketingReachable(): bool {
        return $this->user?->hasRealEmail()
            && $this->marketing_consent
            && $this->unsubscribed_at === null;
    }

    /** Query-Scope-Variante von isMarketingReachable() für Massenversand. */
    public function scopeMarketingReachable($query) {
        return $query->where('marketing_consent', true)->whereNull('unsubscribed_at');
    }

    /**
     * Die Kunden, die ein Mitarbeiter sehen darf - als QUERY.
     *
     * Der Spiegel von User::canAccessCustomer() auf der Datenbankseite:
     * dieselbe Regel, nur einmal als PHP-Frage ("darf ich diesen einen?")
     * und einmal als Bedingung ("welche darf ich?"). Beide muessen
     * dieselbe Menge meinen - stehen sie als getrennte Kopien im Code,
     * laufen sie auseinander (genau das ist mit dem Kundenchat passiert,
     * Audit 15.09.2026).
     *
     * whereExists STATT whereIn (Audit 15.09.2026): die frueher benutzte
     * Liste aller Kunden-IDs waechst mit dem Portfolio. Ein Mitarbeiter
     * mit 5.000 Kunden erzeugte damit auf JEDER Seite der Beraterwelt
     * eine IN-Bedingung mit 5.000 UUIDs - erst gelesen, dann als Text in
     * die Abfrage geschrieben. Die EXISTS-Bedingung laesst dieselbe
     * Frage in der Datenbank und trifft dort den vorhandenen Index
     * employee_customers(user_id, customer_id).
     *
     * `null` als Nutzer heisst "niemand" und liefert bewusst NICHTS -
     * eine fehlende Anmeldung darf nie den gesamten Bestand oeffnen.
     */
    public function scopeVisibleTo($query, ?User $user) {
        if (! $user || ! $user->isStaff()) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->canSeeAllCustomers()) {
            return $query;
        }

        $betreuer = $user->visibleOwnerIds();

        return $query->whereExists(function ($sub) use ($betreuer) {
            $sub->selectRaw('1')
                ->from('employee_customers')
                ->whereColumn('employee_customers.customer_id', 'customers.id')
                ->whereIn('employee_customers.user_id', $betreuer);
        });
    }

    /**
     * Volltext-Suche ueber ALLE relevanten Kundenfelder und verknuepften
     * Datensaetze (Vertraege, Fahrzeuge, Energie). EIN Sucheingabefeld findet
     * damit den Kunden unabhaengig davon, welche Information dem Mitarbeiter
     * vorliegt: Name, E-Mail, Telefon, Kundennummer, Vertragsnummer, Anschrift,
     * PLZ/Ort, Kennzeichen, FIN, Zaehlernummer usw.
     *
     * Der Suchbegriff wird in einzelne Woerter zerlegt: jedes Wort MUSS
     * irgendwo passen (UND zwischen den Woertern, ODER ueber die Felder). So
     * grenzt "Ahmad Berlin" auf Ahmad in Berlin ein, waehrend eine einzelne
     * Nummer (PLZ, Kennzeichen, Zaehler, Vertragsnummer ...) jedes Feld trifft,
     * in dem sie vorkommt.
     *
     * Verschluesselte Felder (IBAN, KV-/RV-Nummer, Steuer-ID) sind BEWUSST
     * nicht durchsuchbar - sie liegen als Chiffrat in der Datenbank und lassen
     * sich per LIKE nicht vergleichen (Datenschutz + technisch nicht moeglich).
     */
    public function scopeSearch($query, ?string $term) {
        $term = trim((string) ($term ?? ''));
        if ($term === '') {
            return $query;
        }
        // In einzelne Suchwoerter zerlegen (mehrere Leerzeichen zusammenfassen).
        $tokens = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [$term];
        foreach ($tokens as $token) {
            // %/_ maskieren, damit Nutzereingaben keine LIKE-Platzhalter werden.
            $like = '%'.addcslashes($token, '%_\\').'%';
            // Ein Suchwort, das ein DATUM ist (12.03.2012 / 2012-03-12), trifft
            // zusaetzlich das Geburtsdatum - die Familienzuordnung sucht
            // bestehende Kunden ausdruecklich auch darueber.
            $birthDate = static::parseDateToken($token);
            $query->where(function ($w) use ($like, $birthDate) {
                // Direkte Kundenfelder (inkl. strukturierte Anschrift + PLZ/Ort).
                $w->where('customer_number', 'like', $like)
                  // Alias (KI-064): die Nummer einer zusammengefuehrten,
                  // archivierten Akte findet die Akte, in der sie aufging.
                  // Bewusst als Unterabfrage am globalen Scope vorbei.
                    ->orWhereIn('customers.id', fn ($s) => $s->select('merged_into_id')->from('customers')
                        ->whereNotNull('archived_at')->where('customer_number', 'like', $like))
                  // Archivierte Nummer (KI-096): die einem Kind zu Unrecht
                  // vergebene Nummer findet weiterhin das Kind.
                    ->orWhereIn('customers.id', fn ($s) => $s->select('customer_id')->from('archivierte_kundennummern')
                        ->whereNotNull('customer_id')->where('customer_number', 'like', $like))
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('email2', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('address2', 'like', $like)
                    ->orWhere('address_street', 'like', $like)
                    ->orWhere('address_house_number', 'like', $like)
                    ->orWhere('address_zip', 'like', $like)
                    ->orWhere('address_city', 'like', $like)
                  // Name + Login-E-Mail liegen am User.
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like))
                  // Vertragsnummer, Versicherer/Anbieter, freie Sparte.
                    ->orWhereHas('contracts', fn ($c) => $c->where('contract_number', 'like', $like)
                        ->orWhere('insurer', 'like', $like)
                        ->orWhere('type_other', 'like', $like))
                  // Fahrzeug am Vertrag: Kennzeichen, FIN, HSN/TSN, Marke/Modell.
                    ->orWhereHas('contracts.vehicleDetail', fn ($v) => $v->where('license_plate', 'like', $like)
                        ->orWhere('vin', 'like', $like)
                        ->orWhere('hsn', 'like', $like)
                        ->orWhere('tsn', 'like', $like)
                        ->orWhere('manufacturer', 'like', $like)
                        ->orWhere('model', 'like', $like))
                  // Energie am Vertrag: Zaehlernummer (Strom/Gas), MaLo-ID,
                  // Kundennummer beim Energieanbieter.
                    ->orWhereHas('contracts.energyDetail', fn ($e) => $e->where('meter_number', 'like', $like)
                        ->orWhere('malo_id', 'like', $like)
                        ->orWhere('customer_number', 'like', $like))
                  // Separat gepflegte Kunden-Stammfahrzeuge.
                    ->orWhereHas('vehicles', fn ($cv) => $cv->where('license_plate', 'like', $like)
                        ->orWhere('vin', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('model', 'like', $like));
                // Bewusst ganz am Ende der ODER-Kette: als erste Bedingung
                // wuerde das folgende where() zu einem UND und die uebrigen
                // Felder waeren nicht mehr durchsuchbar.
                if ($birthDate !== null) {
                    $w->orWhereDate('birth_date', $birthDate);
                }
            });
        }
        return $query;
    }

    /**
     * Ein Suchwort als Datum lesen - oder null, wenn es keines ist. Bewusst
     * nur die beiden eindeutigen Schreibweisen (deutsch und ISO): eine
     * grosszuegigere Erkennung wuerde reine Zahlen (PLZ, Kundennummer) zu
     * Datumsangaben machen und die Suche verwaessern.
     */
    public static function parseDateToken(string $token): ?string
    {
        $token = trim($token);
        foreach (['d.m.Y', 'Y-m-d'] as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $token);
            if ($date !== false && $date->format($format) === $token) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** Token für den öffentlichen Abmelde-Link (lazy erzeugt). */
    public function unsubscribeToken(): string {
        if (empty($this->unsubscribe_token)) {
            $this->forceFill(['unsubscribe_token' => Str::random(48)])->save();
        }
        return $this->unsubscribe_token;
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany { return $this->hasMany(CustomerAddress::class, 'customer_id'); }
    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany { return $this->hasMany(CustomerContact::class, 'customer_id'); }
    /** @return HasMany<CustomerChangeRequest, $this> */
    public function changeRequests(): HasMany { return $this->hasMany(CustomerChangeRequest::class, 'customer_id'); }
    /**
     * Kundenfelder, die in den Dubletten-Abgleich einfliessen. Aendert sich
     * eines davon, kann sich die Zahl der Verdachtsfaelle veraendern - der
     * Hinweis-Badge muss dann neu berechnet werden. (Name/E-Mail liegen am
     * User-Modell und werden dort invalidiert.)
     */
    private const DUPLICATE_SIGNAL_FIELDS = [
        'phone', 'mobile', 'email2', 'iban', 'iban2', 'birth_date',
        'address', 'address2', 'address_street', 'address_house_number',
        'address_house_suffix', 'address_zip', 'address_city',
    ];

    /**
     * Archivierte Huellen zusammengefuehrter Akten (KI-064) sind fuer die
     * Anwendung NICHT vorhanden: keine Liste, keine Suche, kein Zaehler, keine
     * Relation liefert sie. Als globaler Scope statt als Bedingung an jeder
     * Abfrage - die naechste neue Abfrage wuerde die Bedingung vergessen, und
     * dieselbe Person stuende wieder zweimal im Bestand. Bewusst daran
     * vorbei: `mitArchiv()` fuer die wenigen Stellen, die genau die Huelle
     * meinen (Alias, Nummernvergabe, Loeschen, Zusammenfuehren).
     */
    public const SCOPE_NICHT_ARCHIVIERT = 'nicht_archiviert';

    protected static function booted(): void
    {
        static::addGlobalScope(self::SCOPE_NICHT_ARCHIVIERT, function (Builder $query) {
            $query->whereNull($query->qualifyColumn('archived_at'));
        });
    }

    /**
     * Abfrage EINSCHLIESSLICH der archivierten Huellen.
     *
     * @return Builder<Customer>
     */
    public static function mitArchiv(): Builder
    {
        return static::withoutGlobalScope(self::SCOPE_NICHT_ARCHIVIERT);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Kennung der Akte, in der diese (archivierte) Kennung heute lebt - oder
     * null, wenn es keine Huelle ist. Ketten (A in B, spaeter B in C) werden
     * beim Zusammenfuehren auf das Ende umgehaengt; die Schleife ist nur das
     * Netz fuer Altbestand und bricht nach wenigen Schritten ab.
     */
    public static function aufgegangenIn(string $id): ?string
    {
        $ziel = null;
        for ($i = 0; $i < 10; $i++) {
            $naechstes = DB::table('customers')->where('id', $id)->whereNotNull('archived_at')->value('merged_into_id');
            if ($naechstes === null) {
                break;
            }
            $ziel = $id = (string) $naechstes;
        }

        return $ziel;
    }

    protected static function boot() {
        parent::boot();
        static::creating(function ($m) {
            $m->id = Str::uuid();
            // Neukunden-Bericht: den Anleger automatisch festhalten, egal ueber
            // welchen Weg der Kunde entsteht (Formular, Import, Dokument-Upload).
            // Nur Mitarbeiter-Konten - Selbstregistrierung/CLI bleibt null (=System).
            if ($m->created_by === null && auth()->check() && auth()->user()->isStaff()) {
                $m->created_by = auth()->id();
            }
            // KI-096 (07.10.2026): ein Kind unter dem Selbststaendigkeitsalter
            // bekommt KEINE eigene Kundennummer - egal ueber welchen Weg es
            // entsteht (Formular, Dokumenten-Eingang, Gesundheitskarten einer
            // Familie, Import). Die Aufrufer ziehen die Nummer vorab; hier ist
            // die EINE Stelle, an der sie fuer ein Kind wieder wegfaellt. Die
            // gezogene Nummer ist dabei nicht verbraucht (der Generator zaehlt
            // nur gespeicherte Nummern).
            if ($m->customer_number !== null && $m->unterSelbststaendigkeitsalter()) {
                $m->customer_number = null;
            }
        });

        // Dubletten-Hinweis-Badge (DuplicateDetectionService::countCached, 5-Min-
        // TTL) zentral invalidieren, sobald sich der Kundenbestand aendert.
        // Bisher wurde der Cache NUR beim Zusammenfuehren/Verwerfen aktualisiert;
        // loeschte ein Mitarbeiter dagegen einen der beiden Duplikat-Datensaetze
        // direkt (oder legte einen neuen Kunden an), blieb die angezeigte Zahl
        // bis zu 5 Minuten stehen - der Verdachtsfall war "erledigt", der Badge
        // aber noch da. Jetzt greift die Invalidierung an EINER Stelle fuer ALLE
        // Pfade (UI, Import-Job, CLI-Purge, Merge).
        static::created(fn () => static::forgetDuplicateBadge());
        static::deleted(fn () => static::forgetDuplicateBadge());
        static::updated(function ($customer) {
            if (array_intersect(array_keys($customer->getChanges()), self::DUPLICATE_SIGNAL_FIELDS) !== []) {
                static::forgetDuplicateBadge();
            }
        });
    }

    /**
     * Faengt die seltene Kollision zweier zeitgleich vergebener Kundennummern
     * ab (Unique-Index auf customer_number): die Nummer wird von den Aufrufern
     * vorab per CustomerNumberGenerator gezogen (check-then-act), sodass zwei
     * gleichzeitige Anlagen dieselbe Nummer erhalten koennen. Statt eines 500ers
     * wird die Nummer EINMAL neu gezogen und erneut gespeichert - Muster wie
     * Ticket::save (Audit CONC-2). Die DB-UNIQUE bleibt die eigentliche
     * Absicherung gegen echte Duplikate.
     */
    public function save(array $options = [])
    {
        try {
            return parent::save($options);
        } catch (UniqueConstraintViolationException $e) {
            if (! $this->exists && $this->customer_number
                && str_contains($e->getMessage(), 'customer_number')) {
                $this->customer_number = app(CustomerNumberGenerator::class)->generate();
                return parent::save($options);
            }
            throw $e;
        }
    }

    /**
     * Zaehler-Cache der Dubletten-Verdachtsfaelle verwerfen. Ueber den Service,
     * damit der Cache-Schluessel (Versionsnummer) nur an EINER Stelle definiert
     * ist.
     */
    private static function forgetDuplicateBadge(): void
    {
        app(DuplicateDetectionService::class)->forgetCount();
    }
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    /** @return BelongsToMany<User, $this> */
    public function betreuer(): BelongsToMany { return $this->belongsToMany(User::class, 'employee_customers', 'customer_id', 'user_id')->withPivot('is_primary'); }

    /**
     * DER Betreuer im Sinne der automatischen Zuweisung - genau einer.
     *
     * `employee_customers` bleibt bewusst N:M (Sichtbarkeit, Vertretung);
     * primaer ist davon genau ein Eintrag. Eine zweite Spalte am Kunden
     * waere eine ZWEITE Wahrheit darueber, wer zustaendig ist - beide
     * koennten auseinanderlaufen, und man saehe einer Zeile nicht an,
     * welche gilt.
     *
     * Ohne markierten Primaereintrag gilt der AELTESTE Eintrag als
     * Betreuer: der Bestand ist nicht markiert, und "kein Betreuer" waere
     * dort schlicht falsch.
     */
    public function betreuerPrimary(): ?User
    {
        return $this->betreuer()
            ->orderByDesc('employee_customers.is_primary')
            ->orderBy('employee_customers.id')
            ->first();
    }

    /** Kanal-Identitaeten dieses Kunden (WhatsApp-Nummer, Instagram-Konto ...). */
    /** @return HasMany<CustomerChannelIdentity, $this> */
    public function channelIdentities(): HasMany { return $this->hasMany(CustomerChannelIdentity::class); }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany { return $this->hasMany(Conversation::class); }
    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany { return $this->hasMany(Contract::class); }
    /** @return HasMany<ContractHistory, $this> */
    public function contractHistories(): HasMany { return $this->hasMany(ContractHistory::class); }
    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany { return $this->hasMany(Ticket::class); }
    /** @return HasMany<Document, $this> */
    public function documents(): HasMany { return $this->hasMany(Document::class); }
    /** @return HasMany<CustomerConsent, $this> */
    public function consents(): HasMany { return $this->hasMany(CustomerConsent::class); }
    /** @return HasMany<CustomerFamily, $this> */
    public function family(): HasMany { return $this->hasMany(CustomerFamily::class); }
    /**
     * Beschaeftigungsverlauf (Phase 3d), juengste zuerst.
     *
     * @return HasMany<Beschaeftigung, $this>
     */
    public function beschaeftigungen(): HasMany
    {
        return $this->hasMany(Beschaeftigung::class)->orderByRaw("CASE WHEN status = 'aktiv' THEN 0 ELSE 1 END")->orderByDesc('eintritt')->orderByDesc('id');
    }

    /**
     * Familienbeziehungen zu ANDEREN Kundenakten, ausgehend von diesem Kunden:
     * "X ist <Rolle> von mir". Die Gegenrichtung steht in familyRelationsOf().
     */
    /** @return HasMany<CustomerFamilyRelation, $this> */
    public function familyRelations(): HasMany { return $this->hasMany(CustomerFamilyRelation::class, 'customer_id'); }

    /** Beziehungen, in denen dieser Kunde das verknuepfte Mitglied ist ("ich bin <Rolle> von X"). */
    /** @return HasMany<CustomerFamilyRelation, $this> */
    public function familyRelationsOf(): HasMany { return $this->hasMany(CustomerFamilyRelation::class, 'related_customer_id'); }
    /** Mitgliedschaften in Haushalten (PR-5b), auch beendete. */
    /** @return HasMany<HaushaltMitglied, $this> */
    public function haushaltMitgliedschaften(): HasMany { return $this->hasMany(HaushaltMitglied::class, 'customer_id'); }
    /** @return HasMany<CustomerVehicle, $this> */
    public function vehicles(): HasMany { return $this->hasMany(CustomerVehicle::class); }
    /** @return HasMany<CustomerMessage, $this> */
    public function messages(): HasMany { return $this->hasMany(CustomerMessage::class); }
    /** @return HasMany<CustomerNote, $this> */
    public function notes(): HasMany { return $this->hasMany(CustomerNote::class)->latest(); }
    /** @return HasMany<CustomerTimeline, $this> */
    public function timeline(): HasMany { return $this->hasMany(CustomerTimeline::class)->latest(); }
    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany { return $this->hasMany(Appointment::class); }
    /** @return MorphMany<ExternalReference, $this> */
    public function externalReferences(): MorphMany { return $this->morphMany(ExternalReference::class, 'referenceable'); }
    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo { return $this->belongsTo(Partner::class); }
    /** Mitarbeiter, der den Datensatz angelegt hat (null = System/Import/Alt-Bestand). */
    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    /** Werber (Mitarbeiter), der den Kunden geworben hat. */
    /** @return BelongsTo<User, $this> */
    public function acquirer(): BelongsTo { return $this->belongsTo(User::class, 'acquired_by'); }
    /** Werber (Vertriebspartner), der den Kunden geworben hat. */
    /** @return BelongsTo<Partner, $this> */
    public function acquirerPartner(): BelongsTo { return $this->belongsTo(Partner::class, 'acquired_by_partner_id'); }

    /**
     * Werber-Schluessel fuer Filter/Formulare: 'u:{id}' (Mitarbeiter),
     * 'p:{uuid}' (Partner) oder null. Mitarbeiter hat Vorrang - die
     * Setter-Logik haelt beide Felder ohnehin exklusiv.
     */
    public function acquirerKey(): ?string
    {
        if ($this->acquired_by) return 'u:'.$this->acquired_by;
        if ($this->acquired_by_partner_id) return 'p:'.$this->acquired_by_partner_id;
        return null;
    }

    /** Anzeigename des Werbers oder null, wenn keiner hinterlegt ist. */
    public function acquirerLabel(): ?string
    {
        if ($this->acquired_by) return $this->acquirer?->name;
        if ($this->acquired_by_partner_id) return $this->acquirerPartner?->name;
        return null;
    }

    /**
     * Werber-Schluessel aus Formularen ('u:{id}' Mitarbeiter, 'p:{uuid}'
     * Partner) validiert aufloesen. Liefert immer beide Spalten (exklusiv,
     * unbekannte Schluessel -> beide null). Rollen-Gate (nur Verwaltung darf
     * Werber setzen) bleibt Sache des Aufrufers.
     */
    public static function resolveWerberKey(?string $key): array
    {
        $values = ['acquired_by' => null, 'acquired_by_partner_id' => null];
        $key = (string) $key;
        if (str_starts_with($key, 'u:')) {
            $values['acquired_by'] = User::whereIn('role', ['admin', 'manager', 'support', 'employee'])
                ->whereKey((int) substr($key, 2))->value('id');
        } elseif (str_starts_with($key, 'p:')) {
            $values['acquired_by_partner_id'] = Partner::whereKey(substr($key, 2))->value('id');
        }
        return $values;
    }

    /**
     * Ab welchem Alter ein Familienmitglied nicht mehr abhaengig ist, steht
     * seit 07.10.2026 als EINSTELLUNG in App\Support\FamilienAlter
     * (Standard 16, Erinnerung 15) - nicht mehr als Konstante hier.
     */

    /**
     * Juenger als das Selbststaendigkeitsalter (Standard 16)? Ohne
     * Geburtsdatum: nein - ein Alter wird nie geraten (KI-096).
     */
    public function unterSelbststaendigkeitsalter(): bool
    {
        $age = $this->age();

        return $age !== null && $age < FamilienAlter::selbststaendig();
    }

    /**
     * Warum fuer diese Akte KEIN Vertrag, keine Rechnung und kein Portal
     * angelegt werden darf - oder null, wenn nichts dagegen spricht.
     *
     * Zwei Gruende, beide fachlich dieselbe Aussage "das ist (noch) kein
     * eigenstaendiger Kunde": das Kind ist juenger als das
     * Selbststaendigkeitsalter, ODER die Akte traegt keine Kundennummer
     * (abhaengiges Kind, dessen Geburtsdatum evtl. fehlt). Alles laeuft
     * dann ueber die Akte des Elternteils.
     */
    public function eigenstaendigkeitsSperre(): ?string
    {
        if ($this->unterSelbststaendigkeitsalter()) {
            return 'Kunde ist jünger als '.FamilienAlter::selbststaendig().' Jahre und wird als abhängiges Familienmitglied geführt – '
                .'Verträge und Vorgänge laufen über die Akte des Elternteils.';
        }
        if ($this->exists && blank($this->customer_number)) {
            return 'Kunde hat (noch) keine eigene Kundennummer (abhängiges Familienmitglied) – '
                .'Verträge und Vorgänge laufen über die Akte des Elternteils.';
        }

        return null;
    }

    /** Darf an diese Akte ein eigener Vertrag / ein eigenes Portal? */
    public function istEigenstaendig(): bool
    {
        return $this->eigenstaendigkeitsSperre() === null;
    }

    /** Stammdaten, die ein abhaengiges Kind von der Bezugsperson erben kann. */
    public const INHERITABLE_FIELDS = ['address', 'email', 'phone', 'mobile'];

    /** Alter in Jahren oder null, wenn kein Geburtsdatum erfasst ist (nie schaetzen). */
    public function age(): ?int
    {
        if (empty($this->birth_date)) {
            return null;
        }

        return Carbon::parse($this->birth_date)->age;
    }

    /**
     * Beziehungen, in denen dieser Kunde als ABHAENGIGES Familienmitglied an
     * einer Bezugsperson haengt. Grundlage fuer Status und Datenvererbung.
     */
    public function dependencyRelations()
    {
        return $this->familyRelationsOf()->where('is_dependent', true);
    }

    /**
     * Bezugspersonen (Eltern/Hauptkunden), von denen dieser Kunde heute
     * abhaengig ist. Reihenfolge = Anlage-Reihenfolge; die erste gilt als
     * Haupt-Bezugsperson.
     *
     * @return Collection<int, Customer>
     */
    public function familyGuardians(): Collection
    {
        // Reihenfolge (Betreiber-Vorgabe 07.10.2026): der VATER fuehrt die
        // Akte, ist keiner erfasst die MUTTER, danach jede weitere
        // Bezugsperson - jeweils in Anlage-Reihenfolge. Erkannt wird der
        // Elternteil an der ROLLE der Gegenrichtung ("vater"/"mutter"),
        // ersatzweise am Geschlecht; geraten wird nichts.
        return $this->dependencyRelations()
            ->with(['customer.user'])
            ->orderBy('created_at')
            ->get()
            // Das abhaengige Familienmitglied ist DIESE Akte - nicht neu laden.
            ->each(fn (CustomerFamilyRelation $r) => $r->setRelation('relatedCustomer', $this))
            ->filter(fn (CustomerFamilyRelation $r) => $r->dependentNow() && $r->customer !== null)
            ->map(fn (CustomerFamilyRelation $r) => $r->customer)
            ->values()
            ->sortBy(fn (Customer $g) => $this->elternRang($g))
            ->values();
    }

    /** 0 = Vater, 1 = Mutter, 2 = sonstige Bezugsperson. */
    private function elternRang(Customer $guardian): int
    {
        $rolle = CustomerFamilyRelation::where('customer_id', $this->id)
            ->where('related_customer_id', $guardian->id)->value('relationship_type');

        return match (true) {
            $rolle === 'vater' => 0,
            $rolle === 'mutter' => 1,
            $guardian->gender === 'male' => 0,
            $guardian->gender === 'female' => 1,
            default => 2,
        };
    }

    /** Haupt-Bezugsperson eines abhaengigen Familienmitglieds (oder null). */
    public function familyGuardian(): ?Customer
    {
        return $this->familyGuardians()->first();
    }

    /**
     * Ist dieser Kunde heute ein abhaengiges Familienmitglied (Kind unter
     * FamilienAlter::selbststaendig() mit
     * hinterlegter Bezugsperson)? Wird IMMER aus Alter + Beziehung abgeleitet,
     * nie aus einer eigenen Statusspalte - eine solche koennte aus dem Takt
     * laufen, und der Uebergang mit 15 wuerde davon abhaengen, dass der
     * Tageslauf gelaufen ist.
     */
    public function isFamilyDependent(): bool
    {
        return $this->familyGuardian() !== null;
    }

    /**
     * KUNDENSTATUS (bewusst getrennt von der Familienrolle):
     * 'familienmitglied' (abhaengig), 'hauptkunde' (fuehrt eine Familie) oder
     * 'eigenstaendig'. Abgeleitet, damit Anzeige und Wirklichkeit nie
     * auseinanderlaufen.
     */
    public function familyStatus(): array
    {
        if ($guardian = $this->familyGuardian()) {
            return [
                'key' => 'familienmitglied',
                'label' => 'Familienmitglied / Kind – abhängig von '.($guardian->user?->name ?: 'Hauptkunde'),
                'short' => 'Familienmitglied',
                'color' => '#92400E', 'bg' => '#FEF3C7',
                'guardian' => $guardian,
            ];
        }

        if ($this->familyRelations()->where('is_dependent', true)->exists()) {
            return [
                'key' => 'hauptkunde', 'label' => 'Hauptkunde der Familie', 'short' => 'Hauptkunde',
                'color' => '#128a4b', 'bg' => '#D9F4E6', 'guardian' => null,
            ];
        }

        return [
            'key' => 'eigenstaendig', 'label' => 'Eigenständiger Kunde', 'short' => 'Eigenständig',
            'color' => '#185FA5', 'bg' => '#E6F1FB', 'guardian' => null,
        ];
    }

    /** Rohwert eines vererbbaren Stammdatums an DIESEM Kunden (ohne Vererbung). */
    private function ownContactValue(string $field): string
    {
        return trim((string) match ($field) {
            'address' => $this->fullAddress(),
            'email' => $this->user?->hasRealEmail() ? $this->user->email : ($this->email2 ?? ''),
            'phone' => $this->phone ?? '',
            'mobile' => $this->mobile ?? '',
            default => '',
        });
    }

    /**
     * Wirksames Stammdatum eines Kunden - eigener Wert schlaegt IMMER den
     * geerbten (Betreiber-Vorgabe 28.08.2026).
     *
     * Bewusst KEINE physische Kopie in die Kindakte: die Kontaktdaten der
     * Familie stehen genau einmal (bei der Bezugsperson) und werden hier
     * gelesen. Eine Kopie waere ab dem ersten Umzug falsch, ohne dass es
     * jemandem auffaellt.
     *
     * @return array{value:string, inherited:bool, source:?Customer}
     */
    public function effectiveContact(string $field): array
    {
        $own = $this->ownContactValue($field);
        if ($own !== '') {
            return ['value' => $own, 'inherited' => false, 'source' => null];
        }

        // Geerbt wird nur, solange das Familienmitglied abhaengig ist.
        foreach ($this->familyGuardians() as $guardian) {
            $value = $guardian->ownContactValue($field);
            if ($value !== '') {
                return ['value' => $value, 'inherited' => true, 'source' => $guardian];
            }
        }

        return ['value' => '', 'inherited' => false, 'source' => null];
    }

    /** Aktive E-Mail-Verarbeitungs-Einwilligung (oder null). */
    public function activeEmailConsent(): ?CustomerConsent
    {
        return $this->consents()
            ->emailProcessing()->active()
            ->latest('granted_at')->first();
    }

    public function hasActiveEmailConsent(): bool
    {
        return $this->activeEmailConsent() !== null;
    }
}
