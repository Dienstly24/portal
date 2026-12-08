<?php

namespace App\Services\DocumentIntake;

use App\Exceptions\VertragsnummerVergebenException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\ContractEnergyDetail;
use App\Models\ContractHistory;
use App\Models\ContractInternetDetail;
use App\Models\ContractVehicleDetail;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Document;
use App\Models\User;
use App\Services\Ai\TemplateParsers\FahrzeugscheinParser;
use App\Services\ContractHistoryService;
use App\Services\ContractSwitchService;
use App\Services\Energy\MeterReadingService;
use App\Services\Family\FamilyRelationService;
use App\Services\Kundendaten\BeschaeftigungService;
use App\Services\Kundendaten\FeldHerkunft;
use App\Services\Matching\CustomerMatchingService;
use App\Services\Matching\MatchResult;
use App\Services\Notifications\NotificationService;
use App\Services\Relationships\CustomerRelationshipService;
use App\Services\VehicleOverlapGuard;
use App\Support\Anschrift;
use App\Support\Facades\Notify;
use App\Support\FamilienName;
use App\Support\FieldRecognition;
use App\Support\FinVerlesen;
use App\Support\GermanPhone;
use App\Support\Laendercode;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Gemeinsame Logik des Smart Document Upload nach der KI-Analyse:
 * Kunden-Matching, Zuordnung eines Eingangs-Dokuments zu einem Kunden,
 * Uebernahme extrahierter Daten in die Kundenakte und Vertragsanlage/-
 * verknuepfung. Wird vom Analyse-Job (automatische Stufe) und von der
 * Mitarbeiter-Review-UI (Freigabe-Stufe) gleichermassen genutzt.
 *
 * Grundregeln:
 * - Extrahierte Daten fuellen nur LEERE Kundenfelder, nie bestehende.
 * - Automatisch zugeordnet wird nur bei eindeutigem Match (tier 'auto',
 *   Score > 90) - analog zur HITL-Logik des E-Mail-Postfachs.
 */
class DocumentIntakeService
{
    public function __construct(private readonly CustomerMatchingService $matcher)
    {
    }

    /**
     * Glocken-Hinweis, wenn die Analyse eines Dokuments endgueltig
     * fehlgeschlagen ist (Betreiber-Vorgabe Audit 10.08.2026): ein Fehler war
     * bisher nur sichtbar, wenn jemand zufaellig in den Eingang schaute -
     * zugeordnete Dokumente fielen sogar aus der 30er-Liste. Jetzt bekommt der
     * zustaendige Mitarbeiter aktiv einen Hinweis mit direktem Link.
     *
     * Empfaenger: bei einem Eingangs-Dokument der (interne) Hochlader, sonst
     * der Betreuer des Kunden - ersatzweise Admin/Manager. Fehler beim
     * Benachrichtigen duerfen den Fehlerpfad nie weiter eskalieren.
     */
    public function notifyAnalysisFailed(Document $document): void
    {
        try {
            $recipients = collect();
            $link = route('admin.documents.inbox');

            if ($document->customer_id) {
                $customer = Customer::with('user')->find($document->customer_id);
                if ($customer) {
                    $recipients = $customer->betreuer()->get();
                    $link = route('admin.customer', $customer->id).'#tab-dokumente';
                }
            } elseif ($document->uploaded_by) {
                $uploader = User::find($document->uploaded_by);
                if ($uploader && $uploader->isStaff() && $uploader->is_active) {
                    $recipients = collect([$uploader]);
                }
            }

            if ($recipients->isEmpty()) {
                $recipients = User::whereIn('role', ['admin', 'manager'])
                    ->where('is_active', true)->get();
            }

            Notify::pushMany($recipients->pluck('id'), [
                'type' => NotificationService::TYPE_DOCUMENT,
                'title' => 'Dokument-Analyse fehlgeschlagen',
                'body' => 'Die KI-Analyse von „'.$document->file_name.'" ist fehlgeschlagen. '
                    .'Bitte im Dokumenten-Eingang erneut versuchen oder das Dokument manuell zuordnen.',
                'link' => $link,
                // Genau EIN Hinweis je Dokument (Retry/Scheduler doppeln nicht).
                'dedup_key' => 'doc-failed-'.$document->id,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Match-Kriterien aus dem validierten Analyse-Ergebnis ableiten. */
    public function matchCriteria(array $extracted): array
    {
        $person = $extracted['person'] ?? [];
        return array_filter([
            'first_name' => $person['first_name'] ?? null,
            'last_name' => $person['last_name'] ?? null,
            'full_name' => trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')) ?: null,
            // Firmenname (Gewerbekunde) - wird bei der Neuanlage uebernommen.
            'company_name' => $person['company_name'] ?? null,
            'birth_date' => $person['birth_date'] ?? null,
            'email' => $person['email'] ?? null,
            'phone' => $person['phone'] ?? null,
            'street' => $person['street'] ?? null,
            'house_number' => $person['house_number'] ?? null,
            'zip' => $person['zip'] ?? null,
            'city' => $person['city'] ?? null,
        ]);
    }

    /**
     * Alle Personen eines Dokuments - die Hauptperson und die zusaetzlich
     * erkannten (z.B. je eine Gesundheitskarte einer Familie auf einer
     * Aufnahme). Dubletten (gleicher Name) fallen heraus.
     *
     * @param array<string,mixed> $extracted
     * @return list<array<string,mixed>>
     */
    public function personsFromExtraction(array $extracted): array
    {
        $all = [];
        $person = $extracted['person'] ?? [];
        if (is_array($person) && $person !== []) {
            // Die Kassen-Daten der Hauptperson stehen in "gesundheit".
            $health = $extracted['gesundheit'] ?? [];
            $all[] = $person + array_filter([
                'health_insurance_number' => is_array($health) ? ($health['health_insurance_number'] ?? null) : null,
                'health_insurance_company' => is_array($health) ? ($health['health_insurance_company'] ?? null) : null,
                'health_insurance_type' => is_array($health) ? ($health['health_insurance_type'] ?? null) : null,
            ]);
        }
        foreach (($extracted['personen'] ?? []) as $entry) {
            if (is_array($entry) && $entry !== []) {
                // Kasse/Art gelten fuer alle Karten derselben Aufnahme.
                $health = $extracted['gesundheit'] ?? [];
                $all[] = $entry + array_filter([
                    'health_insurance_company' => is_array($health) ? ($health['health_insurance_company'] ?? null) : null,
                    'health_insurance_type' => is_array($health) ? ($health['health_insurance_type'] ?? null) : null,
                ]);
            }
        }

        $seen = [];
        $out = [];
        foreach ($all as $p) {
            $key = $this->normalizeName(trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $p;
        }

        return $out;
    }

    /**
     * Personendaten einer erkannten Karte/Person auf einen (neu angelegten)
     * Kunden schreiben - nur LEERE Felder, nie Bestand ueberschreiben.
     *
     * @param array<string,mixed> $person
     * @return list<string> uebernommene Felder
     */
    public function applyPersonToCustomer(Customer $customer, array $person, ?int $byUserId): array
    {
        $map = [
            'birth_date' => 'birth_date',
            'gender' => 'gender',
            'health_insurance_number' => 'health_insurance_number',
            'health_insurance_company' => 'health_insurance_company',
            'health_insurance_type' => 'health_insurance_type',
        ];

        $update = [];
        foreach ($map as $from => $column) {
            $value = $person[$from] ?? null;
            if ($value !== null && $value !== '' && blank($customer->{$column})) {
                $update[$column] = $value;
            }
        }
        if ($update === []) {
            return [];
        }

        $customer->fill($update);
        $customer->save();

        return array_keys($update);
    }

    /**
     * Angehoerige eines Familienversicherungs-Antrags unter dem MITGLIED
     * verknuepfen (Betreiber-Auftrag 02.10.2026).
     *
     * WARUM NICHT linkSameFamilyName: dieser Vordruck rechnet ausdruecklich
     * mit abweichenden Familiennamen (er verlangt dafuer eine Urkunde). Im
     * gemessenen Fall heissen Mitglied, Partnerin und Kinder dreimal
     * verschieden - der Namensabgleich haette NICHTS verknuepft, obwohl das
     * Formular die Verwandtschaft ausdruecklich benennt. Gelesen wird deshalb
     * die ROLLE aus dem Formular ("Ehe-/Lebenspartner" bzw. "Kind" mit
     * angekreuztem "leibl. Kind"), nicht der Nachname.
     *
     * Die Rolle des Kindes (Sohn/Tochter) folgt dem angekreuzten Geschlecht;
     * ohne eindeutiges Kreuz bleibt es die neutrale Rolle "Kind". Ein
     * Stiefkind, Enkel oder Pflegekind ist KEIN Kind des Mitglieds: dort
     * entsteht nur die Beziehung "verwandt" OHNE Rolle, die ein Mensch
     * nachtraegt (nie raten).
     *
     * @param  list<array{person:array<string,mixed>,customer:Customer}>  $paare
     *         Erstes Paar ist das Mitglied (Hauptperson der Extraktion).
     * @return list<string> Namen der tatsaechlich verknuepften Angehoerigen
     */
    public function linkFamilienversicherungAngehoerige(Document $document, array $paare, ?int $byUserId): array
    {
        // Der Dokumenttyp steht in der SPALTE ai_type - ai_extracted ist der
        // reine Datenteil des Analyse-Ergebnisses und traegt ihn nicht.
        if ($document->ai_type !== 'familienversicherung' || count($paare) < 2) {
            return [];
        }

        // Das erste Paar MUSS das Mitglied sein (Hauptperson der Extraktion,
        // deshalb ohne Rolle). Steht dort eine Rolle, fehlt das Mitglied in
        // der Liste - dann wuerde ein KIND zur Bezugsperson und alle
        // Beziehungen haetten die falsche Richtung. Lieber nichts verknuepfen.
        if (($paare[0]['person']['relation'] ?? null) !== null) {
            return [];
        }

        $mitglied = $paare[0]['customer'];
        $linked = [];
        foreach (array_slice($paare, 1) as $paar) {
            $person = $paar['person'];
            $kunde = $paar['customer'];
            if ((string) $kunde->id === (string) $mitglied->id) {
                continue;
            }
            $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));

            $rolle = match ($person['relation'] ?? null) {
                'ehepartner' => 'ehepartner',
                'kind' => match ($person['gender'] ?? null) {
                    'male' => 'sohn',
                    'female' => 'tochter',
                    default => 'kind',
                },
                default => null,
            };

            try {
                if ($rolle === null) {
                    // Belegt ist nur, dass die Person im Antrag steht - die
                    // Rolle vergibt der Mitarbeiter.
                    app(CustomerRelationshipService::class)->markRelatedUnconfirmed(
                        (string) $mitglied->id,
                        (string) $kunde->id,
                        'Aus dem Antrag auf Familienversicherung: mitzuversichernder Angehoeriger',
                        $byUserId
                    );
                } else {
                    app(FamilyRelationService::class)->link(
                        $mitglied,
                        $kunde,
                        $rolle,
                        $byUserId,
                        'Aus dem Antrag auf Familienversicherung'
                    );
                }
            } catch (\Throwable $e) {
                // Eine fehlgeschlagene Verknuepfung darf die Kundenanlage nie
                // zurueckdrehen - die Akten sind das Wichtigere.
                report($e);

                continue;
            }

            $linked[] = $name !== '' ? $name : (string) $kunde->customer_number;
            ActivityLog::record('family_relation_linked', 'customer', (string) $mitglied->id, [
                'related_customer_id' => (string) $kunde->id,
                'role' => $rolle,
                'source' => 'familienversicherung',
                'document_id' => (string) $document->id,
            ], $byUserId);
        }

        return $linked;
    }

    /**
     * Kunden mit gleichem Familiennamen untereinander als Familie verknuepfen
     * (transkriptions-tolerant, siehe familyNameSkeleton). Abweichende Namen
     * bleiben bewusst unverknuepft - das entscheidet der Mitarbeiter.
     *
     * @param list<Customer> $customers
     * @return int Anzahl angelegter/aktualisierter Beziehungen
     */
    public function linkSameFamilyName(array $customers, string $note, ?int $byUserId): int
    {
        $count = 0;
        foreach ($customers as $i => $a) {
            foreach (array_slice($customers, $i + 1) as $b) {
                if ((string) $a->id === (string) $b->id) {
                    continue;
                }
                $nameA = (string) preg_replace('/.*\s/u', '', trim((string) ($a->user?->name ?? '')));
                $nameB = (string) preg_replace('/.*\s/u', '', trim((string) ($b->user?->name ?? '')));
                $skeleton = $this->familyNameSkeleton($nameA);
                if ($skeleton === '' || $skeleton !== $this->familyNameSkeleton($nameB)) {
                    continue;
                }

                // Vermutete Verwandtschaft OHNE Familienrolle - die Rolle
                // vergibt ein Mensch (CustomerRelationshipService).
                app(CustomerRelationshipService::class)->markRelatedUnconfirmed(
                    (string) $a->id, (string) $b->id, $note.' (gleicher Familienname)', $byUserId
                );
                $count++;
            }
        }

        return $count;
    }

    /** Ausweis-Dokumente liefern die verlaesslichsten Personendaten. */
    private const IDENTITY_TYPES = ['personalausweis', 'reisepass', 'aufenthaltstitel'];
    private const LICENSE_TYPES = ['fuehrerschein'];

    /**
     * Analyse-Ergebnisse MEHRERER Dokumente eines Kunden zu einem Ergebnis
     * verschmelzen (Betreiber-Vorgabe: Hoheit je Feld nach Dokumenttyp):
     * - Person (Name/Geburtsdatum/Adresse): Ausweis-Dokumente zuerst.
     * - Bank/IBAN, Fahrzeug/Tarif, Gesundheit: jeweils erster nicht-leerer Wert.
     * Bewusst NICHT aus einem Beratungsprotokoll uebernommen: Fuehrerschein-
     * datum, weitere Fahrer (dort oft ungenau).
     *
     * Stimmen Name auf Ausweis und Fuehrerschein nicht ueberein, wird ein
     * Konflikt gemeldet (_conflicts) -> keine automatische Anlage.
     *
     * @param iterable<Document> $documents
     * @return array<string,mixed>
     */
    public function mergeExtractions(iterable $documents): array
    {
        $docs = collect($documents);
        $merged = ['person' => [], 'versicherung' => [], 'kfz' => [], 'gesundheit' => [], 'bank' => [], 'energie' => [], 'internet' => []];

        // Fuer Personendaten Ausweis-Dokumente zuerst; sonst Reihenfolge egal.
        $personFirst = $docs->sortByDesc(fn ($d) => $this->personPriority($d->ai_type));

        // ZWEI VERTRAEGE IN EINEM VORGANG (Betreiber-Auftrag 23.11.2026):
        // Kfz-Antrag + ADAC-Mitgliedschaft (Schutzbrief) wurden frueher zu
        // EINEM Vertrag verschmolzen - der Kfz-Vertrag bekam die
        // Mitgliedsnummer als Vertragsnummer. Versicherungs- und Fahrzeugdaten
        // kommen jetzt nur aus den Dokumenten der HAUPT-Sparte; jede andere
        // Sparte wird ein eigener Eintrag in `weitere_vertraege`.
        [$hauptDocs, $weitere] = $this->vertragsGruppen($docs);

        foreach (array_keys($merged) as $group) {
            $source = match ($group) {
                'person' => $personFirst,
                'versicherung', 'kfz' => $hauptDocs,
                default => $docs,
            };
            foreach ($source as $doc) {
                // getAttribute() statt Property: der encrypted:array-Cast wird
                // von der statischen Analyse als string|null gelesen.
                $daten = $doc->getAttribute('ai_extracted');
                $values = is_array($daten) ? ($daten[$group] ?? []) : [];
                if (! is_array($values)) {
                    continue;
                }
                foreach ($values as $field => $value) {
                    if ($value === null || $value === '' || $value === []) {
                        continue;
                    }
                    // Leere Werte werden nie gespeichert - der erste echte
                    // Wert gewinnt.
                    if (! isset($merged[$group][$field])) {
                        $merged[$group][$field] = $value;
                    }
                }
            }
        }

        // Die Anschrift ist ein BLOCK: Strasse, Hausnummer, PLZ und Ort kommen
        // aus demselben Dokument. Feldweise gemischt konnte die Strasse aus dem
        // einen und die Hausnummer aus einem anderen Dokument stammen - eine
        // Anschrift, die es nicht gibt. Ergaenzt wird nur aus Dokumenten mit
        // DERSELBEN Strasse (z.B. Ausweis ohne Nummer + Antrag mit Nummer).
        $merged['person'] = $this->anschriftAlsBlock($merged['person'], $personFirst);

        // Beschaeftigung (Phase 3d) ist ein BLOCK je Dokument - feldweise
        // gemischt stuende der Eintritt des einen Arbeitgebers am anderen.
        // Es gilt die Abrechnung mit dem JUENGSTEN Monat.
        $beschaeftigung = [];
        foreach ($docs as $doc) {
            $daten = $doc->getAttribute('ai_extracted');
            $block = is_array($daten) && is_array($daten['beschaeftigung'] ?? null) ? $daten['beschaeftigung'] : [];
            if ($block !== [] && ($beschaeftigung === [] || (string) ($block['monat'] ?? '') > (string) ($beschaeftigung['monat'] ?? ''))) {
                $beschaeftigung = $block;
            }
        }
        if ($beschaeftigung !== []) {
            $merged['beschaeftigung'] = $beschaeftigung;
        }

        // Kunden-Hinweise aus dem Dokumenttext (KI-122) aller Dokumente
        // zusammenfuehren - je Kunde der hoechste Score.
        /** @var array<string, array<string, mixed>> $imText */
        $imText = [];
        foreach ($docs as $doc) {
            // getAttribute() statt Property: der encrypted:array-Cast wird von
            // der statischen Analyse als string|null gelesen.
            $daten = $doc->getAttribute('ai_extracted');
            $hinweise = is_array($daten) && is_array($daten['kunden_im_text'] ?? null) ? $daten['kunden_im_text'] : [];
            foreach ($hinweise as $hinweis) {
                if (! is_array($hinweis)) {
                    continue;
                }
                $id = (string) ($hinweis['customer_id'] ?? '');
                $score = (int) ($hinweis['score'] ?? 0);
                if ($id !== '' && (! isset($imText[$id]) || (int) ($imText[$id]['score'] ?? 0) < $score)) {
                    $imText[$id] = $hinweis;
                }
            }
        }
        if (count($imText) > 0) {
            $merged['kunden_im_text'] = array_values($imText);
        }

        $merged['_conflicts'] = $this->nameConflicts($docs);

        // Weitere Vertraege: andere Sparten des Vorgangs UND die Eintraege,
        // die ein einzelnes Dokument selbst mitbringt (z.B. ADAC-Mitgliedschaft
        // im Kfz-Antrag). Doppelte (gleiche Sparte + Vertragsnummer bzw. die
        // des Hauptvertrags) zaehlen einmal.
        foreach ($docs as $doc) {
            $daten = $doc->getAttribute('ai_extracted');
            foreach ((is_array($daten) ? ($daten['weitere_vertraege'] ?? []) : []) as $eintrag) {
                if (is_array($eintrag) && is_array($eintrag['versicherung'] ?? null)) {
                    $weitere[] = $eintrag + ['_document_id' => (string) $doc->id, '_aus_demselben_dokument' => true];
                }
            }
        }
        $merged['weitere_vertraege'] = $this->ohneDoppelteVertraege($merged['versicherung'], $weitere);
        if ($merged['weitere_vertraege'] === []) {
            unset($merged['weitere_vertraege']);
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $person  feldweise zusammengefuehrt
     * @return array<string, mixed>
     */
    private function anschriftAlsBlock(array $person, Collection $docs): array
    {
        $felder = ['street', 'house_number', 'zip', 'city'];
        $block = null;
        foreach ($docs as $doc) {
            $daten = $doc->getAttribute('ai_extracted');
            $p = is_array($daten) && is_array($daten['person'] ?? null) ? $daten['person'] : [];
            if (trim((string) ($p['street'] ?? '')) === '') {
                continue;
            }
            if ($block === null) {
                $block = array_intersect_key($p, array_flip($felder));
                continue;
            }
            if (Anschrift::schluessel((string) $p['street']) !== Anschrift::schluessel((string) $block['street'])) {
                continue;
            }
            foreach ($felder as $f) {
                if (blank($block[$f] ?? null) && filled($p[$f] ?? null)) {
                    $block[$f] = $p[$f];
                }
            }
        }
        if ($block === null) {
            return $person; // kein Dokument mit Strasse - feldweise wie bisher
        }
        foreach ($felder as $f) {
            unset($person[$f]);
            if (filled($block[$f] ?? null)) {
                $person[$f] = $block[$f];
            }
        }

        return $person;
    }

    /**
     * Teilt die Dokumente eines Vorgangs nach Sparte auf. Haupt-Sparte ist die
     * mit den meisten Dokumenten (Gleichstand: die zuerst hochgeladene).
     * Dokumente ohne Sparte gehoeren zur Haupt-Sparte (bisheriges Verhalten).
     *
     * @return array{0: Collection<int, mixed>, 1: list<array<string, mixed>>}
     */
    private function vertragsGruppen(Collection $docs): array
    {
        $sparteVon = function ($doc): ?string {
            $daten = $doc->getAttribute('ai_extracted');
            $ins = is_array($daten) && is_array($daten['versicherung'] ?? null) ? $daten['versicherung'] : [];
            if (blank($ins['insurer'] ?? null) && blank($ins['contract_number'] ?? null)) {
                return null; // kein Vertrag im Dokument (Ausweis, Kontaktdaten ...)
            }
            $sparte = $ins['sparte'] ?? null;

            return is_string($sparte) && $sparte !== '' ? $sparte : null;
        };

        $gruppen = [];
        foreach ($docs as $doc) {
            if (($s = $sparteVon($doc)) !== null) {
                $gruppen[$s][] = $doc;
            }
        }
        if (count($gruppen) < 2) {
            return [$docs, []];
        }

        $haupt = null;
        foreach ($gruppen as $sparte => $liste) {
            if ($haupt === null || count($liste) > count($gruppen[$haupt])) {
                $haupt = $sparte;
            }
        }

        $hauptDocs = $docs->filter(fn ($d) => in_array($sparteVon($d), [null, $haupt], true))->values();
        $weitere = [];
        foreach ($gruppen as $sparte => $liste) {
            if ($sparte === $haupt) {
                continue;
            }
            $eintrag = ['versicherung' => [], 'kfz' => []];
            foreach (['versicherung', 'kfz'] as $teil) {
                foreach ($liste as $doc) {
                    $werte = $doc->getAttribute('ai_extracted')[$teil] ?? [];
                    foreach (is_array($werte) ? $werte : [] as $feld => $wert) {
                        if ($wert !== null && $wert !== '' && $wert !== [] && ! isset($eintrag[$teil][$feld])) {
                            $eintrag[$teil][$feld] = $wert;
                        }
                    }
                }
            }
            $eintrag['_document_id'] = (string) $liste[0]->id;
            $weitere[] = $eintrag;
        }

        return [$hauptDocs, $weitere];
    }

    /**
     * @param  array<string, mixed>  $haupt
     * @param  list<array<string, mixed>>  $weitere
     * @return list<array<string, mixed>>
     */
    private function ohneDoppelteVertraege(array $haupt, array $weitere): array
    {
        $schluessel = fn (array $ins) => mb_strtolower(($ins['sparte'] ?? '').'|'.preg_replace('/\s+/', '', (string) ($ins['contract_number'] ?? $ins['insurer'] ?? '')));
        $gesehen = [$schluessel($haupt) => true];
        $ergebnis = [];
        foreach ($weitere as $eintrag) {
            $k = $schluessel($eintrag['versicherung']);
            if (isset($gesehen[$k])) {
                continue;
            }
            $gesehen[$k] = true;
            $ergebnis[] = $eintrag;
        }

        return $ergebnis;
    }

    /**
     * Legt die WEITEREN Vertraege eines Dokuments bzw. Vorgangs an (oder
     * ergaenzt vorhandene - dieselbe Identitaets-Suche wie beim Hauptvertrag,
     * eine bekannte Mitgliedsnummer erzeugt also kein Duplikat). Das Dokument,
     * aus dem ein Eintrag stammt, haengt danach an SEINEM Vertrag; stammt er
     * aus demselben Dokument wie der Hauptvertrag, bleibt dieses am
     * Hauptvertrag.
     *
     * @param  array<string, mixed>|null  $extracted  zusammengefuehrtes Ergebnis (Vorgang)
     * @return list<Contract>
     */
    public function createWeitereVertraege(Document $primary, Customer $customer, ?int $byUserId, ?array $extracted = null): array
    {
        $data = $extracted ?? ($primary->getAttribute('ai_extracted') ?? []);
        $eintraege = is_array($data['weitere_vertraege'] ?? null) ? $data['weitere_vertraege'] : [];
        if ($eintraege === []) {
            return [];
        }

        $vertraege = [];
        foreach ($eintraege as $eintrag) {
            if (! is_array($eintrag) || ! is_array($eintrag['versicherung'] ?? null)) {
                continue;
            }
            $quelle = isset($eintrag['_document_id'])
                ? (Document::find($eintrag['_document_id']) ?? $primary)
                : $primary;
            $vorher = $quelle->contract_id;
            $teil = [
                'person' => [], 'versicherung' => $eintrag['versicherung'],
                'kfz' => is_array($eintrag['kfz'] ?? null) ? $eintrag['kfz'] : [],
                'gesundheit' => [], 'bank' => [], 'energie' => [], 'internet' => [],
            ];
            $vertrag = $this->createContractFromExtraction($quelle, $customer, $byUserId, $teil);
            if ($vertrag === null) {
                continue;
            }
            // Das Dokument des Hauptvertrags bleibt am Hauptvertrag.
            $ausDemselben = ! isset($eintrag['_document_id']) || ! empty($eintrag['_aus_demselben_dokument']);
            if ($vorher !== null && $ausDemselben) {
                $quelle->contract_id = $vorher;
                $quelle->save();
            }
            $vertraege[] = $vertrag;
        }

        return $vertraege;
    }

    private function personPriority(?string $aiType): int
    {
        if (in_array($aiType, self::IDENTITY_TYPES, true)) {
            return 3;
        }
        if (in_array($aiType, self::LICENSE_TYPES, true)) {
            return 2;
        }
        return 1;
    }

    /**
     * Namens-Abgleich Ausweis vs. Fuehrerschein. Weichen die Namen ab, ist
     * die Zuordnung unsicher -> Mitarbeiter muss manuell pruefen.
     *
     * @return array<string,string>
     */
    private function nameConflicts(Collection $docs): array
    {
        $idName = null;
        $licenseName = null;
        foreach ($docs as $doc) {
            $person = $doc->ai_extracted['person'] ?? [];
            $name = $this->normalizeName(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (in_array($doc->ai_type, self::IDENTITY_TYPES, true)) {
                $idName ??= $name;
            } elseif (in_array($doc->ai_type, self::LICENSE_TYPES, true)) {
                $licenseName ??= $name;
            }
        }

        if ($idName !== null && $licenseName !== null && $idName !== $licenseName) {
            return ['name' => 'Name auf Ausweis und Fuehrerschein stimmen nicht ueberein - bitte manuell pruefen.'];
        }
        return [];
    }

    private function normalizeName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/[^a-zäöüß ]/u', '', $name) ?? $name;
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Kunden zum Analyse-Ergebnis suchen.
     *
     * @return array{customer_id: string, name: ?string, customer_number: ?string, score: int, tier: string}|null
     */
    public function findMatch(array $extracted): ?array
    {
        $criteria = $this->matchCriteria($extracted);
        if ($criteria === []) {
            return null;
        }

        $result = $this->matcher->match($criteria);
        if (! $result->hasMatch() || $result->score < 40) {
            return null; // zu schwach, gar nicht erst anzeigen
        }

        return [
            'customer_id' => (string) $result->customer->id,
            'name' => $result->customer->user?->name,
            'customer_number' => $result->customer->customer_number,
            'score' => $result->score,
            'tier' => $result->tier(),
        ];
    }

    /**
     * Treffer aus dem Kundenabgleich im Dokumenttext (KundenImTextFinder)
     * als Match - nur wenn er EINDEUTIG ist (genau ein Kunde). Bleibt immer
     * unter der Auto-Schwelle: ein Name im Text belegt keine Identitaet, er
     * ist ein Vorschlag, den ein Mensch bestaetigt.
     *
     * @param  list<array{customer_id: string, art: string, score: int, grund: string}>  $hinweise
     * @return array<string,mixed>|null
     */
    public function matchAusTextHinweisen(array $hinweise): ?array
    {
        if (count($hinweise) !== 1) {
            return null;
        }
        $customer = Customer::with('user')->find($hinweise[0]['customer_id']);
        if (! $customer) {
            return null;
        }
        $score = min(90, (int) $hinweise[0]['score']);

        return [
            'customer_id' => (string) $customer->id,
            'name' => $customer->user?->name,
            'customer_number' => $customer->customer_number,
            'score' => $score,
            'tier' => (new MatchResult($customer, $score))->tier(),
            'via' => 'text',
        ];
    }

    /**
     * Kunde ueber die ZAEHLERNUMMER eines Zaehlerfotos finden. Auf einem
     * Zaehler steht kein Name - die Nummer ist die einzige Bruecke zum
     * bereits erfassten Energievertrag und damit zum Kunden. Sie ist ein
     * hartes Identitaetsmerkmal (wie eine Vertragsnummer), daher Tier 'auto';
     * treffen mehrere Kunden zu, liefert der Service bewusst nichts.
     */
    public function findMeterMatch(array $extracted): ?array
    {
        $number = ($extracted['energie'] ?? [])['meter_number'] ?? null;
        if (blank($number)) {
            return null;
        }

        $located = app(MeterReadingService::class)->locate($number);
        if ($located === null) {
            return null;
        }

        $customer = $located['customer'];
        return [
            'customer_id' => (string) $customer->id,
            'name' => $customer->user?->name,
            'customer_number' => $customer->customer_number,
            'score' => 95,
            'tier' => 'auto',
            // Fuer die Review-UI: der Treffer kommt vom Zaehler, nicht vom Namen.
            'via' => 'meter_number',
        ];
    }

    /**
     * Kunde ueber das FAHRZEUG finden (FIN bzw. Kennzeichen), Betreiber-Wunsch
     * 23.11.2026 (KI-130): ein Fahrzeugschein, eine Police oder ein Schreiben
     * zum Auto soll beim richtigen Kunden landen, auch wenn der Name auf dem
     * Foto unlesbar ist. Gesucht wird in den erfassten Fahrzeugen der
     * Vertraege (`vehicleIdentityHits`).
     *
     * - FIN: identifiziert das Fahrzeug weltweit -> genau EIN Kunde = 'auto'.
     * - Kennzeichen: wird nach einer Abmeldung neu vergeben. Allein ist es nur
     *   ein Vorschlag ('confirm'); 'auto' nur, wenn zusaetzlich der
     *   Familienname des Dokuments zum Kunden passt.
     * - Mehrere Kunden zum selben Merkmal -> nichts (nie raten). Eine FIN, die
     *   zu mehreren Kunden gehoert, sperrt auch den Kennzeichen-Weg.
     * - FIN in EINEM verwechselbaren Zeichen verlesen (KI-132, `FinVerlesen`):
     *   genau ein Kunde mit so einer erfassten FIN = Vorschlag; 'auto' nur,
     *   wenn das Kennzeichen auf DENSELBEN Kunden zeigt. Zeigt es auf einen
     *   anderen, wird nichts zugeordnet.
     *
     * @param  array<string,mixed>  $extracted
     * @return array<string,mixed>|null
     */
    public function findVehicleMatch(array $extracted): ?array
    {
        $kfz = $extracted['kfz'] ?? null;
        if (! is_array($kfz) || (blank($kfz['vin'] ?? null) && blank($kfz['license_plate'] ?? null))) {
            return null;
        }

        $kunden = ['FIN' => [], 'Kennzeichen' => []];
        foreach ($this->vehicleIdentityHits($kfz) as [$customer, $grund]) {
            $art = str_starts_with($grund, 'FIN') ? 'FIN' : 'Kennzeichen';
            $kunden[$art][(string) $customer->id] = $customer;
        }

        if (count($kunden['FIN']) > 1) {
            return null;
        }
        if (count($kunden['FIN']) === 1) {
            $customer = array_values($kunden['FIN'])[0];
            $score = 96;
            $via = 'fin';
        } elseif (($aehnlich = $this->finAehnlicheKunden((string) ($kfz['vin'] ?? ''))) !== []) {
            if (count($aehnlich) > 1 || count($kunden['Kennzeichen']) > 1
                || ($kunden['Kennzeichen'] !== [] && ! isset($kunden['Kennzeichen'][array_key_first($aehnlich)]))) {
                return null;
            }
            $customer = array_values($aehnlich)[0];
            $score = $kunden['Kennzeichen'] !== [] ? 96 : 85;
            $via = 'fin_aehnlich';
        } elseif (count($kunden['Kennzeichen']) === 1) {
            $customer = array_values($kunden['Kennzeichen'])[0];
            $person = $extracted['person'] ?? [];
            $nachname = is_array($person) ? trim((string) ($person['last_name'] ?? '')) : '';
            $score = $nachname !== '' && FamilienName::gleich($nachname, (string) $customer->user?->name) ? 95 : 85;
            $via = 'kennzeichen';
        } else {
            return null;
        }

        return [
            'customer_id' => (string) $customer->id,
            'name' => $customer->user?->name,
            'customer_number' => $customer->customer_number,
            'score' => $score,
            'tier' => (new MatchResult($customer, $score))->tier(),
            'via' => $via,
        ];
    }

    /**
     * Zuordnungs-Vorschlaege fuer den Dokumenten-Eingang: die naechstliegenden
     * Kunden zu einem Analyse-Ergebnis. Damit sieht der Mitarbeiter beim Klick
     * auf "Kunden zuordnen" sofort Namen, statt selbst suchen zu muessen.
     *
     * Zwei Quellen, bewusst in dieser Reihenfolge:
     * 1. HARTE Identitaetsmerkmale aus dem Dokument (Vertragsnummer, FIN,
     *    Kennzeichen, MaLo-ID, Zaehlernummer): ist das
     *    Merkmal bereits an einem Vertrag/Fahrzeug eines Kunden erfasst, ist
     *    die Zuordnung so gut wie sicher.
     * 2. WEICHE Personendaten (Name, Geburtsdatum, E-Mail, Adresse, Telefon)
     *    ueber die gewichtete Kundenerkennung - mit breiterem Kandidatenpool
     *    als beim automatischen Match, damit auch abweichende Schreibweisen
     *    auftauchen.
     *
     * Es wird nichts geraten: jeder Vorschlag nennt seinen GRUND, die Auswahl
     * bleibt eine bewusste Mitarbeiter-Aktion.
     *
     * @param  array<string,mixed>  $extracted
     * @return list<array{customer_id:string,name:?string,customer_number:?string,email:?string,score:int,tier:string,reasons:list<string>}>
     */
    public function findSuggestions(array $extracted, int $limit = 5, ?Document $document = null): array
    {
        /** @var array<string,array{customer: Customer, score: int, reasons: list<string>}> $found */
        $found = [];

        foreach ($this->identityHits($extracted) as [$customer, $reason]) {
            $this->collectSuggestion($found, $customer, 100, [$reason]);
        }

        // Vorhandene Kunden, deren voller Name/IBAN im gelesenen Text steht
        // (KI-122) - gespeichert ohne Namen, nur ID + Grund.
        foreach (($extracted['kunden_im_text'] ?? []) as $hinweis) {
            $customer = Customer::with('user')->find($hinweis['customer_id'] ?? null);
            if ($customer) {
                $this->collectSuggestion($found, $customer, min(90, (int) ($hinweis['score'] ?? 70)), [(string) ($hinweis['grund'] ?? 'Im Dokumenttext gefunden')]);
            }
        }

        // Gemeinsam hochgeladen = ein Vorgang: ist ein anderes Dokument
        // desselben Vorgangs schon einem Kunden zugeordnet, ist er der
        // naheliegende Kandidat (KI-122). Eine Familie bringt ihre
        // Unterlagen zusammen - der Vorschlag spart die Suche, entscheiden
        // tut weiterhin der Mitarbeiter.
        if ($document?->intake_batch) {
            $ids = Document::where('intake_batch', $document->intake_batch)
                ->whereKeyNot($document->id)
                ->whereNotNull('customer_id')
                ->distinct()->limit(5)->pluck('customer_id');
            foreach (Customer::with('user')->whereIn('id', $ids)->get() as $customer) {
                $this->collectSuggestion($found, $customer, 70, ['Ein anderes Dokument desselben Vorgangs ist diesem Kunden zugeordnet']);
            }
        }

        $criteria = $this->matchCriteria($extracted);
        if ($criteria !== []) {
            foreach ($this->matcher->topMatches($criteria, $limit + 3) as $result) {
                if ($result->hasMatch()) {
                    $this->collectSuggestion($found, $result->customer, $result->score, $this->suggestionReasons($result));
                }
            }
        }

        $suggestions = array_values($found);
        usort($suggestions, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($s) => [
            'customer_id' => (string) $s['customer']->id,
            'name' => $s['customer']->user?->name ?: $s['customer']->company_name,
            'customer_number' => $s['customer']->customer_number,
            'email' => $s['customer']->user?->email,
            'score' => $s['score'],
            'tier' => (new MatchResult($s['customer'], $s['score']))->tier(),
            'reasons' => array_values(array_unique($s['reasons'])),
        ], array_slice($suggestions, 0, $limit));
    }

    /**
     * Kunden, bei denen ein hartes Identitaetsmerkmal des Dokuments bereits
     * erfasst ist. Kennzeichen/FIN werden zusaetzlich NORMALISIERT verglichen
     * ("LUEN-G 1110" = "LUENG1110"), weil die Schreibweise je Dokument
     * abweicht.
     *
     * @param  array<string,mixed>  $extracted
     * @return list<array{0: Customer, 1: string}>
     */
    private function identityHits(array $extracted): array
    {
        $ins = $extracted['versicherung'] ?? [];
        $kfz = $extracted['kfz'] ?? [];
        $energie = $extracted['energie'] ?? [];

        $hits = [];

        // Merkmale, die als Freitext eindeutig genug sind (Kundensuche deckt
        // Vertrag, Fahrzeug, Energie-Zaehler und Kundenstamm gemeinsam ab).
        $tokens = [
            // Die ADAC-Mitgliedsnummer landet bewusst in contract_number.
            'Vertragsnummer' => $ins['contract_number'] ?? null,
            'MaLo-ID' => $energie['malo_id'] ?? null,
            'Zaehlernummer' => $energie['meter_number'] ?? null,
        ];

        // Referenz-/Vorgangsnummer: nennt ein spaeteres Dokument (Bestaetigung,
        // Abrechnung der Gesellschaft) diese Nummer, ist der Vertrag - und
        // damit der Kunde - eindeutig gefunden.
        $referenz = trim((string) ($ins['reference_number'] ?? ''));
        if (mb_strlen($referenz) >= 5) {
            $treffer = Contract::with('customer.user')
                ->where(function ($q) use ($referenz) {
                    $q->where('reference_number', $referenz)->orWhere('contract_number', $referenz);
                })->limit(3)->get();
            foreach ($treffer as $contract) {
                if ($contract->customer) {
                    $hits[] = [$contract->customer, 'Referenznummer '.$referenz.' gehoert zu einem Vertrag dieses Kunden'];
                }
            }
        }
        foreach ($tokens as $label => $value) {
            $value = trim((string) ($value ?? ''));
            // Kurze Nummern (z.B. "12") wuerden halbe Bestaende treffen.
            if (mb_strlen($value) < 5) {
                continue;
            }
            foreach (Customer::with('user')->search($value)->limit(3)->get() as $customer) {
                $hits[] = [$customer, $label.' '.$value.' ist bei diesem Kunden erfasst'];
            }
        }

        foreach ($this->vehicleIdentityHits($kfz) as $hit) {
            $hits[] = $hit;
        }

        return $hits;
    }

    /**
     * Fahrzeug-Identitaet (FIN/Kennzeichen) normalisiert gegen die erfassten
     * Fahrzeuge pruefen. Vorgefiltert wird ueber die laengste Ziffernfolge,
     * damit kein Volltabellen-Scan noetig ist.
     *
     * @param  array<string,mixed>  $kfz
     * @return list<array{0: Customer, 1: string}>
     */
    private function vehicleIdentityHits(array $kfz): array
    {
        $hits = [];
        $wanted = [
            'FIN' => ContractVehicleDetail::normalizeVin($kfz['vin'] ?? null),
            'Kennzeichen' => ContractVehicleDetail::normalizePlate($kfz['license_plate'] ?? null),
        ];

        foreach ($wanted as $label => $normalized) {
            if ($normalized === null || mb_strlen($normalized) < 4) {
                continue;
            }
            $column = $label === 'FIN' ? 'vin' : 'license_plate';
            $needle = $this->longestDigitRun($normalized);
            $details = ContractVehicleDetail::query()
                ->when($needle !== null, fn ($q) => $q->where($column, 'like', '%'.$needle.'%'))
                ->whereNotNull($column)
                ->with('contract.customer.user')
                ->limit(50)->get();

            foreach ($details as $detail) {
                $value = $label === 'FIN'
                    ? ContractVehicleDetail::normalizeVin($detail->vin)
                    : ContractVehicleDetail::normalizePlate($detail->license_plate);
                $customer = $detail->contract?->customer;
                if ($value === $normalized && $customer) {
                    $hits[] = [$customer, $label.' '.($detail->{$column}).' ist bei diesem Kunden erfasst'];
                }
            }
        }

        return $hits;
    }

    /**
     * Kunden mit einer erfassten FIN, die von der gelesenen in genau EINEM
     * verwechselbaren Zeichen abweicht (KI-132). Vorfilter: eine Abweichung
     * liegt entweder in der vorderen oder in der hinteren Haelfte - die
     * andere stimmt.
     *
     * @return array<string,Customer>
     */
    private function finAehnlicheKunden(string $vin): array
    {
        $vin = (string) ContractVehicleDetail::normalizeVin($vin);
        if (strlen($vin) !== 17) {
            return [];
        }
        $kunden = [];
        $details = ContractVehicleDetail::query()
            ->where(fn ($q) => $q->where('vin', 'like', substr($vin, 0, 8).'%')->orWhere('vin', 'like', '%'.substr($vin, 9)))
            ->with('contract.customer.user')
            ->limit(50)->get();
        foreach ($details as $detail) {
            $customer = $detail->contract?->customer;
            if ($customer && FinVerlesen::einZeichen($vin, (string) ContractVehicleDetail::normalizeVin($detail->vin))) {
                $kunden[(string) $customer->id] = $customer;
            }
        }

        return $kunden;
    }

    /** Laengste zusammenhaengende Ziffernfolge als Vorfilter fuer LIKE. */
    private function longestDigitRun(string $value): ?string
    {
        preg_match_all('/\d+/', $value, $matches);
        $runs = array_filter($matches[0] ?? [], fn ($r) => strlen($r) >= 3);
        if ($runs === []) {
            return null;
        }
        usort($runs, fn ($a, $b) => strlen($b) <=> strlen($a));
        return $runs[0];
    }

    /**
     * Bestwert je Kunde behalten und die Gruende zusammenfuehren - derselbe
     * Kunde kann ueber mehrere Merkmale gefunden werden.
     *
     * @param  array<string,array{customer: Customer, score: int, reasons: list<string>}>  $found
     * @param  list<string>  $reasons
     */
    private function collectSuggestion(array &$found, Customer $customer, int $score, array $reasons): void
    {
        $key = (string) $customer->id;
        if (! isset($found[$key])) {
            $found[$key] = ['customer' => $customer, 'score' => $score, 'reasons' => $reasons];
            return;
        }
        $found[$key]['score'] = max($found[$key]['score'], $score);
        $found[$key]['reasons'] = array_merge($found[$key]['reasons'], $reasons);
    }

    /**
     * Die aussagekraeftigsten Treffergruende eines Matchings (nur Punkte > 0,
     * hoechste zuerst, maximal drei) - der Mitarbeiter soll auf einen Blick
     * sehen, WARUM ein Kunde vorgeschlagen wird.
     *
     * @return list<string>
     */
    private function suggestionReasons(MatchResult $result): array
    {
        $parts = array_filter($result->breakdown, fn ($b) => ($b['points'] ?? 0) > 0);
        uasort($parts, fn ($a, $b) => $b['points'] <=> $a['points']);

        return array_slice(array_values(array_map(fn ($b) => (string) $b['reason'], $parts)), 0, 3);
    }

    /**
     * Eingangs-Dokument einem Kunden zuordnen: Datei in den Kundenordner
     * verschieben, Zuordnung speichern, protokollieren. $auto = durch die
     * Analyse (eindeutiger Match), sonst durch einen Mitarbeiter.
     *
     * Die Uebernahme ist atomisch (UPDATE ... WHERE customer_id IS NULL):
     * pruefen zwei Mitarbeiter dasselbe Eingangs-Dokument gleichzeitig,
     * gewinnt genau einer - sonst koennte ein Dokument von Kunde B im
     * Dateiordner von Kunde A landen (und dessen DSGVO-Purge zum Opfer
     * fallen).
     *
     * @return bool false, wenn das Dokument inzwischen einem ANDEREN Kunden gehoert
     */
    public function assignToCustomer(Document $document, Customer $customer, ?int $byUserId, bool $auto = false): bool
    {
        $claimed = Document::whereKey($document->id)
            ->whereNull('customer_id')
            ->update(['customer_id' => $customer->id]);
        if (! $claimed) {
            $document->refresh();
            // Idempotent: derselbe Kunde ist ok, ein anderer nicht.
            return (string) $document->customer_id === (string) $customer->id;
        }
        $document->customer_id = $customer->id;

        $disk = $document->disk ?: 'local';
        $target = 'customers/'.$customer->id.'/documents/'.basename($document->file_path);
        if ($document->file_path !== $target && Storage::disk($disk)->exists($document->file_path)) {
            if (Storage::disk($disk)->exists($target)) {
                $target = 'customers/'.$customer->id.'/documents/'.uniqid().'_'.basename($document->file_path);
            }
            Storage::disk($disk)->move($document->file_path, $target);
            $document->file_path = $target;
        }

        $document->save();

        ActivityLog::create([
            'user_id' => $byUserId,
            'action' => $auto ? 'document_auto_assigned' : 'document_assigned',
            'entity_type' => 'document',
            'entity_id' => $document->id,
            'meta' => json_encode([
                'customer_id' => (string) $customer->id,
                'file' => $document->file_name,
                'ai_type' => $document->ai_type,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        if ($auto) {
            // Betreuer informieren, dass die KI ein Dokument zugeordnet hat.
            $recipients = $customer->betreuer()->get();
            if ($recipients->isEmpty()) {
                $recipients = User::whereIn('role', ['admin', 'manager'])->where('is_active', true)->get();
            }
            Notify::pushMany($recipients->pluck('id'), [
                'type' => NotificationService::TYPE_DOCUMENT,
                'title' => 'Dokument automatisch zugeordnet: '.($document->aiTypeLabel() ?? $document->file_name),
                'body' => 'Die KI-Analyse hat ein Dokument dem Kunden '.($customer->user?->name ?? $customer->customer_number).' zugeordnet.',
                'link' => route('admin.customer', $customer->id).'#tab-dokumente',
                'dedup_key' => 'doc-auto-'.$document->id,
            ]);
        }

        // Geburtsurkunde: das Kind automatisch mit den bereits erfassten
        // Eltern-Kunden verknuepfen. Fehler duerfen die Zuordnung nie blockieren.
        if ($document->ai_type === 'geburtsurkunde') {
            try {
                $this->linkBirthCertificateParents($document, $customer, $byUserId);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Meldebestaetigung eines KINDES: mit den Erwachsenen desselben
        // Haushalts verknuepfen (Betreiber-Vorgabe 04.08.2026).
        if ($document->ai_type === 'meldebescheinigung') {
            try {
                $this->linkMeldebestaetigungHousehold($document, $customer, $byUserId);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return true;
    }

    /**
     * Kind <-> Eltern verknuepfen (Geburtsurkunde): fuer jeden im Dokument
     * erkannten Elternteil (relation mutter/vater) den bestehenden Eltern-Kunden
     * suchen und - nur bei belastbarem Namens-Treffer (Score >= 70) - eine
     * Beziehung (sonstige_verwandte, OHNE Familienrolle) zwischen Kind und
     * Elternteil anlegen. Idempotent (Paar in fester Reihenfolge). So ist das
     * neugeborene Kind sofort mit seinen Eltern verknuepft, ohne dass der
     * Mitarbeiter die Beziehung von Hand pflegen muss.
     *
     * @return list<string> Namen der tatsaechlich verknuepften Eltern
     */
    /**
     * Meldebestaetigung eines KINDES mit dem Haushalt verknuepfen
     * (Betreiber-Vorgabe 04.08.2026): Die Bestaetigungen einer Familie kommen
     * als Stapel - je ein Blatt fuer Vater, Mutter und Kind, alle mit
     * derselben Anschrift. Ist die Person minderjaehrig, sucht das System die
     * bereits erfassten ERWACHSENEN an genau dieser Anschrift und legt die
     * Familien-Beziehung an - der Mitarbeiter muss sie nicht von Hand pflegen.
     *
     * Belastbar wird das durch die Kombination: gleiche Anschrift (Strasse +
     * Hausnummer + PLZ) UND passender Familienname. Der Name wird tolerant
     * verglichen, weil arabische Namen unterschiedlich transkribiert werden
     * ("Najm" / "Al-Najm" / "Najim" sind dieselbe Familie).
     *
     * Bewusst NICHT behauptet wird, WER Vater und wer Mutter ist: die
     * Meldebestaetigung belegt nur den gemeinsamen Haushalt. Die Beziehung
     * traegt daher den neutralen Typ "family" samt Begruendung; die
     * Elternrolle pflegt der Mitarbeiter (oder die Geburtsurkunde liefert sie).
     *
     * @return list<string> Namen der verknuepften Haushalts-Mitglieder
     */
    public function linkMeldebestaetigungHousehold(Document $document, Customer $child, ?int $byUserId): array
    {
        $person = $document->ai_extracted['person'] ?? [];
        if (! is_array($person)) {
            return [];
        }

        $birth = $person['birth_date'] ?? null;
        $street = $person['street'] ?? null;
        $houseNo = $person['house_number'] ?? null;
        $zip = $person['zip'] ?? null;
        $lastName = $person['last_name'] ?? null;
        if (! is_string($birth) || ! is_string($street) || ! is_string($zip) || ! is_string($lastName)) {
            return [];
        }

        // Nur fuer Kinder - fuer Erwachsene waere eine automatische
        // Familien-Beziehung reine Spekulation.
        $issued = $document->created_at ?? now();
        try {
            $birthDate = new \DateTimeImmutable($birth);
        } catch (\Throwable) {
            return [];
        }
        if ($birthDate->diff(new \DateTimeImmutable($issued->toDateString()))->y >= 18) {
            return [];
        }

        $skeleton = $this->familyNameSkeleton($lastName);
        if ($skeleton === '') {
            return [];
        }

        $linked = [];
        $candidates = Customer::with('user')
            ->where('id', '!=', $child->id)
            ->where('address_zip', $zip)
            ->where('address_street', $street)
            ->when($houseNo !== null && $houseNo !== '', fn ($q) => $q->where('address_house_number', $houseNo))
            ->whereNotNull('birth_date')
            ->limit(50)
            ->get();

        foreach ($candidates as $adult) {
            // Nur Erwachsene: ein Geschwisterkind ist kein Elternteil, und
            // ohne Geburtsdatum laesst sich das nicht sagen.
            try {
                $adultBirth = new \DateTimeImmutable((string) $adult->birth_date);
            } catch (\Throwable) {
                continue;
            }
            if ($adultBirth->diff(new \DateTimeImmutable($issued->toDateString()))->y < 18) {
                continue;
            }
            // Familienname muss passen (transkriptions-tolerant).
            $adultName = (string) ($adult->user?->name ?? '');
            $adultLast = (string) preg_replace('/.*\s/u', '', trim($adultName));
            if ($this->familyNameSkeleton($adultLast) !== $skeleton) {
                continue;
            }

            app(CustomerRelationshipService::class)->markRelatedUnconfirmed(
                (string) $child->id, (string) $adult->id,
                'Aus Meldebestätigung: gleicher Haushalt ('.$street
                    .($houseNo !== null && $houseNo !== '' ? ' '.$houseNo : '')
                    .', '.$zip.') und Familienname - Kind',
                $byUserId
            );
            $linked[] = $adultName;

            ActivityLog::create([
                'user_id' => $byUserId,
                'action' => 'customer_relationship_linked',
                'entity_type' => 'customer',
                'entity_id' => (string) $child->id,
                'meta' => json_encode([
                    'household_customer_id' => (string) $adult->id,
                    'source' => 'meldebescheinigung',
                    'document_id' => (string) $document->id,
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return $linked;
    }

    /**
     * Vergleichsform eines Familiennamens. Arabische Namen werden
     * unterschiedlich transkribiert - "Najm", "Al-Najm" und "Najim" sind
     * dieselbe Familie. Daher: Kleinschreibung, arabischer Artikel (al-/el-)
     * entfernt, Umlaute aufgeloest und die Vokale nach dem ersten Buchstaben
     * gestrichen (Konsonanten-Skelett). Zusammen mit der identischen Anschrift
     * ist das belastbar genug fuer eine Haushalts-Beziehung.
     */
    private function familyNameSkeleton(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = strtr($n, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $n = (string) preg_replace('/^(al|el|ad|as|ar|abu|abd)[\s\-]+/u', '', $n);
        $n = (string) preg_replace('/[^a-z]/u', '', $n);
        if ($n === '') {
            return '';
        }

        return mb_substr($n, 0, 1).preg_replace('/[aeiouy]/', '', mb_substr($n, 1));
    }

    public function linkBirthCertificateParents(Document $document, Customer $child, ?int $byUserId): array
    {
        $personen = $document->ai_extracted['personen'] ?? [];
        if (! is_array($personen) || $personen === []) {
            return [];
        }

        $linked = [];
        foreach ($personen as $parent) {
            if (! is_array($parent)) {
                continue;
            }
            $relation = $parent['relation'] ?? null;
            if (! in_array($relation, ['mutter', 'vater'], true)) {
                continue;
            }
            $first = $parent['first_name'] ?? null;
            $last = $parent['last_name'] ?? null;
            $full = trim(($first ?? '').' '.($last ?? ''));
            if ($full === '') {
                continue;
            }

            // Bestehenden Eltern-Kunden ueber einen EXAKTEN und EINDEUTIGEN
            // Namens-Treffer suchen (die Geburtsurkunde liefert nur Namen, kein
            // Geburtsdatum/Adresse - ein Fuzzy-Score waere zu unsicher). Ueber
            // den Nachnamen grob vorfiltern, dann in PHP exakt normalisiert
            // vergleichen. Nur bei GENAU EINEM Treffer wird verknuepft; bei
            // Namensgleichheit mehrerer Kunden bleibt es dem Mitarbeiter
            // ueberlassen (kein Raten).
            $lastToken = $last !== null && $last !== ''
                ? (string) preg_replace('/.*\s/u', '', trim($last))
                : (string) preg_replace('/.*\s/u', '', $full);
            $target = $this->normalizeName($full);
            $candidates = Customer::with('user')
                ->where('id', '!=', $child->id)
                ->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.$lastToken.'%'))
                ->limit(50)
                ->get()
                ->filter(fn ($c) => $this->normalizeName((string) ($c->user?->name ?? '')) === $target)
                ->values();
            if ($candidates->count() !== 1) {
                continue;
            }
            $parentCustomer = $candidates->first();
            if ($parentCustomer === null || (string) $parentCustomer->id === (string) $child->id) {
                continue;
            }

            app(CustomerRelationshipService::class)->markRelatedUnconfirmed(
                (string) $child->id, (string) $parentCustomer->id,
                'Aus Geburtsurkunde: '.($relation === 'mutter' ? 'Mutter' : 'Vater').' des Kindes',
                $byUserId
            );
            $linked[] = $full;

            ActivityLog::create([
                'user_id' => $byUserId,
                'action' => 'customer_relationship_linked',
                'entity_type' => 'customer',
                'entity_id' => (string) $child->id,
                'meta' => json_encode([
                    'parent_customer_id' => (string) $parentCustomer->id,
                    'relation' => $relation,
                    'source' => 'geburtsurkunde',
                    'document_id' => (string) $document->id,
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return $linked;
    }

    /**
     * Extrahierte Daten in LEERE Felder der Kundenakte uebernehmen.
     * $keys sind Gruppen-Schluessel aus der Review-UI; ohne Angabe wird
     * nichts uebernommen (Mitarbeiter entscheidet explizit).
     *
     * @param list<string> $keys z.B. ['birth_date','address','phone','health_insurance','iban','email2','nationality','birth_place']
     * @return list<string> tatsaechlich befuellte Kundenfelder
     */
    public function applyExtractedToCustomer(Document $document, Customer $customer, array $keys, ?int $byUserId, ?array $extracted = null): array
    {
        // $extracted erlaubt das Anwenden EINES aus mehreren Dokumenten
        // zusammengefuehrten Ergebnisses (mergeExtractions); ohne Angabe wird
        // das Analyse-Ergebnis des Dokuments selbst genutzt.
        $data = $extracted ?? ($document->ai_extracted ?? []);
        $person = $data['person'] ?? [];
        $health = $data['gesundheit'] ?? [];
        $bank = $data['bank'] ?? [];

        $updates = [];
        $beschaeftigungDaten = null;
        // Phase 3c: ein ABWEICHENDER Dokumentwert wird nie still verworfen
        // und nie still ueberschrieben - er wird als Widerspruch am Feld
        // festgehalten (FeldHerkunft), die Akte bleibt unveraendert.
        $konflikte = [];
        $set = function (string $attribute, $value) use ($customer, &$updates, &$konflikte): void {
            if ($value === null || $value === '') {
                return;
            }
            if (blank($customer->{$attribute})) {
                $updates[$attribute] = $value;
            } elseif (! in_array($attribute, ['phone', 'mobile'], true)
                && ! FeldHerkunft::gleich($attribute, $customer->{$attribute}, $value)) {
                // Telefon: mehrere Nummern sind normal, kein Widerspruch.
                $konflikte[$attribute] = (string) $value;
            }
        };

        // Die aus dem Dokument gelesene E-Mail ist die Kontaktadresse des
        // Kunden und soll - wenn moeglich - die HAUPT-Login-Adresse
        // (users.email) werden: erst damit laesst sich der Portal-Zugang
        // aktivieren und die Willkommens-/Portal-Mail versenden. Nur wenn der
        // Kunde bereits eine echte Haupt-Adresse hat ODER die Adresse schon
        // einem ANDEREN Nutzer gehoert (users.email ist unique), wandert sie
        // in die Zweitadresse (email2).
        $userEmail = null;
        $applyEmail = function (?string $email) use ($customer, &$updates, &$userEmail): void {
            $email = $email !== null ? trim($email) : null;
            if ($email === null || $email === '') {
                return;
            }
            $user = $customer->user;
            // Gehoert die Adresse bereits diesem Kunden (Haupt- oder Zweit-
            // adresse), ist nichts zu tun - keine Dopplung.
            if ($user !== null && strcasecmp((string) $user->email, $email) === 0) {
                return;
            }
            if (strcasecmp((string) $customer->email2, $email) === 0) {
                return;
            }
            $takenByOther = User::where('email', $email)
                ->when($customer->user_id, fn ($q) => $q->where('id', '!=', $customer->user_id))
                ->exists();
            if ($user !== null && ! $user->hasRealEmail() && ! $takenByOther) {
                // Haupt-Login-Adresse setzen -> aktiviert den Portal-Zugang.
                $userEmail = $email;
            } elseif (blank($customer->email2)) {
                // Fallback: als Zweitadresse hinterlegen (nur wenn noch leer).
                $updates['email2'] = $email;
            }
        };

        foreach (array_unique($keys) as $key) {
            match ($key) {
                'birth_date' => $set('birth_date', $person['birth_date'] ?? null),
                // Eindeutige Mobilnummer gehoert ins Feld "Handy", nicht ins
                // Festnetz-Feld "Telefon" (z.B. die Handynummer aus dem
                // CHECK24-Beratungsprotokoll).
                'phone' => (function () use ($set, $person): void {
                    $phone = $person['phone'] ?? null;
                    if ($phone !== null && GermanPhone::isMobile($phone)) {
                        $set('mobile', $phone);
                    } else {
                        $set('phone', $phone);
                    }
                })(),
                'birth_place' => (function () use ($set, $person): void {
                    $set('birth_place', $person['birth_place'] ?? null);
                    // Geburtsland nur, wenn das Dokument es NENNT (nie aus
                    // der Staatsangehoerigkeit abgeleitet).
                    $set('birth_country', $person['birth_country'] ?? null);
                })(),
                'nationality' => (function () use ($set, $person): void {
                    $wert = $person['nationality'] ?? null;
                    $set('nationality', $wert);
                    // Code (ISO alpha-3) nur bei eindeutigem Treffer.
                    $set('nationality_code', $person['nationality_code'] ?? Laendercode::code(is_string($wert) ? $wert : null));
                })(),
                'marital_status' => $set('marital_status', $person['marital_status'] ?? null),
                // Beruf + Arbeitgeber (Name und Anschrift) - z.B. aus dem
                // Arbeitsvertrag oder der Gehaltsabrechnung.
                'occupation' => $set('occupation', $person['occupation'] ?? null),
                'employer' => (function () use ($set, $person): void {
                    $set('employer_name', $person['employer_name'] ?? null);
                    $set('employer_address', $person['employer_address'] ?? null);
                })(),
                'gender' => $set('gender', $person['gender'] ?? null),
                // Steuer-ID (Phase 3d) - eigenes Feld, nie mit SV- oder
                // KV-Nummer vermischt; nur mit gueltiger Pruefziffer.
                'tax_id' => $set('tax_id', $person['tax_id'] ?? null),
                // Beschaeftigung + Arbeitgeber als eigene Einheit (Phase 3d)
                // - laeuft nach dem Speichern der Akte (braucht ihre ID).
                'beschaeftigung' => (function () use ($data, &$beschaeftigungDaten): void {
                    $block = $data['beschaeftigung'] ?? null;
                    $beschaeftigungDaten = is_array($block) && $block !== [] ? $block : null;
                })(),
                // Bewusst KEIN reines email2: die gelesene Adresse soll primaer
                // die Haupt-Login-Adresse werden (Portal-Zugang), sonst email2.
                'email2' => $applyEmail($person['email'] ?? null),
                'address' => (function () use ($set, $person, $customer, &$updates, &$konflikte): void {
                    // Die Anschrift ist ein BLOCK. Felder einzeln zu fuellen
                    // haengte frueher die Hausnummer des Dokuments an eine
                    // ANDERE, schon erfasste Strasse - eine Anschrift, die es
                    // nicht gibt. Ergaenzt wird nur, wenn die Akte noch keine
                    // Strasse hat oder es DIESELBE Strasse ist; vorhandene
                    // Werte werden nie ueberschrieben.
                    $neu = trim((string) ($person['street'] ?? ''));
                    $alt = trim((string) $customer->address_street);
                    if ($alt !== '' && $neu !== '' && Anschrift::schluessel($alt) !== Anschrift::schluessel($neu)) {
                        // Andere Anschrift im Dokument: als Widerspruch
                        // sichtbar machen (Umzug?), nicht still verwerfen.
                        $zeile = trim(Anschrift::strassenzeile($neu, $person['house_number'] ?? null, null)['zeile']
                            .', '.trim(($person['zip'] ?? '').' '.($person['city'] ?? '')), ', ');
                        $konflikte['address'] = $zeile;

                        return;
                    }
                    $set('address_street', $person['street'] ?? null);
                    $set('address_house_number', $person['house_number'] ?? null);
                    $set('address_zip', $person['zip'] ?? null);
                    $set('address_city', $person['city'] ?? null);
                    // Alt-Spalte `address` nur ergaenzen, wenn sie leer ist.
                    if (blank($customer->address)) {
                        $strasse = Anschrift::strassenzeile(
                            $updates['address_street'] ?? $customer->address_street,
                            $updates['address_house_number'] ?? $customer->address_house_number,
                            $customer->address_house_suffix
                        )['zeile'];
                        $ort = trim(($updates['address_zip'] ?? $customer->address_zip ?? '').' '.($updates['address_city'] ?? $customer->address_city ?? ''));
                        $zeile = implode(', ', array_filter([$strasse, $ort], fn ($p) => $p !== ''));
                        if ($zeile !== '') {
                            $updates['address'] = $zeile;
                        }
                    }
                })(),
                'health_insurance' => (function () use ($set, $health, $data): void {
                    $set('health_insurance_company', $health['health_insurance_company'] ?? null);
                    $set('health_insurance_number', $health['health_insurance_number'] ?? null);
                    $set('health_insurance_type', $health['health_insurance_type'] ?? null);
                    // Renten-/Sozialversicherungsnummer (aus der Beitrittserklaerung).
                    $set('pension_insurance_number', $health['pension_number'] ?? null);
                    // KV-Status nur, wenn das Dokument ihn ausdruecklich nennt.
                    $status = $health['health_insurance_status'] ?? null;
                    $set('health_insurance_status', in_array($status, array_keys(CustomerFamily::HEALTH_STATUS), true) ? $status : null);
                    // Versicherungsbeginn: nur der Beginn einer KRANKEN-
                    // versicherung (Mitgliedsbescheinigung), nie der einer
                    // Kfz-Police.
                    $vers = (array) ($data['versicherung'] ?? []);
                    if (($vers['sparte'] ?? null) === 'krankenversicherung') {
                        $set('health_insurance_start', $vers['start_date'] ?? null);
                    }
                })(),
                'iban' => (function () use ($set, $bank): void {
                    $set('iban', $bank['iban'] ?? null);
                    $set('account_holder', $bank['account_holder'] ?? null);
                    // BIC gehoert zur Bankverbindung und reist mit ihr (aus dem
                    // SEPA-Mandat gelesen) - fuellt nur ein leeres Feld.
                    $set('bic', $bank['bic'] ?? null);
                })(),
                default => null,
            };
        }

        $this->feldherkunftErfassen($document, $customer, $data, $updates, $konflikte, $byUserId);

        if ($updates === [] && $userEmail === null) {
            return $this->beschaeftigungUebernehmen($customer, $beschaeftigungDaten, $document, $byUserId) ? ['beschaeftigung'] : [];
        }

        $applied = [];
        if ($userEmail !== null && $customer->user !== null) {
            // Haupt-Login-Adresse am User setzen (aktiviert den Portal-Zugang).
            $customer->user->forceFill(['email' => $userEmail])->save();
            $applied[] = 'email';
        }
        if ($updates !== []) {
            $customer->fill($updates)->save();
            $applied = array_merge($applied, array_keys($updates));
        }
        if ($this->beschaeftigungUebernehmen($customer, $beschaeftigungDaten, $document, $byUserId)) {
            $applied[] = 'beschaeftigung';
        }

        ActivityLog::create([
            'user_id' => $byUserId,
            'action' => 'document_data_applied',
            'entity_type' => 'customer',
            'entity_id' => $customer->id,
            'meta' => json_encode([
                'document_id' => (string) $document->id,
                'fields' => $applied,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return $applied;
    }

    /**
     * Phase 3d: Beschaeftigung + Arbeitgeber in den Verlauf der Akte.
     *
     * @param array<string, mixed>|null $daten
     */
    private function beschaeftigungUebernehmen(Customer $customer, ?array $daten, Document $document, ?int $byUserId): bool
    {
        if ($daten === null || ! $customer->exists) {
            return false;
        }

        return app(BeschaeftigungService::class)->ausDokument($customer, $daten, $document, $byUserId) !== null;
    }

    /**
     * Phase 3c: Herkunft je uebernommenem Feld (automatisch, oder unklar wenn
     * die Erkennung das Feld als "pruefen" markiert hat) und je Widerspruch.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $updates
     * @param array<string, string> $konflikte
     */
    private function feldherkunftErfassen(Document $document, Customer $customer, array $data, array $updates, array $konflikte, ?int $byUserId): void
    {
        // Ein nicht gespeichertes Dokument (Vorschau) hinterlaesst keine Spur.
        if (! $document->exists || ! $customer->exists) {
            return;
        }
        $herkunft = app(FeldHerkunft::class);
        $quelleFeld = [
            'birth_date' => 'person.birth_date', 'birth_place' => 'person.birth_place', 'birth_country' => 'person.birth_country',
            'nationality' => 'person.nationality', 'nationality_code' => 'person.nationality', 'marital_status' => 'person.marital_status',
            'occupation' => 'person.occupation', 'employer_name' => 'person.employer_name', 'employer_address' => 'person.employer_address',
            'gender' => 'person.gender', 'phone' => 'person.phone', 'mobile' => 'person.phone', 'address' => 'person.street',
            'health_insurance_company' => 'gesundheit.health_insurance_company', 'health_insurance_number' => 'gesundheit.health_insurance_number',
            'health_insurance_type' => 'gesundheit.health_insurance_type', 'health_insurance_status' => 'gesundheit.health_insurance_status',
            'pension_insurance_number' => 'gesundheit.pension_number', 'tax_id' => 'person.tax_id', 'iban' => 'bank.iban', 'account_holder' => 'bank.account_holder', 'bic' => 'bank.bic',
        ];
        $felderStatus = (array) ($data['erkennung']['felder'] ?? $data[FieldRecognition::KEY] ?? []);
        $sicher = function (string $feld) use ($quelleFeld, $felderStatus): bool {
            $status = $felderStatus[$quelleFeld[$feld] ?? '']['status'] ?? null;

            // Ohne Feldstatus (aeltere Ergebnisse): wie bisher automatisch.
            return $status === null || $status === FieldRecognition::SICHER;
        };

        // Die Anschrift ist EIN Block - eine Herkunft fuer alle Teile.
        $felder = array_keys($updates);
        if (array_intersect($felder, ['address', 'address_street', 'address_house_number', 'address_zip', 'address_city']) !== []) {
            $felder = [...array_diff($felder, ['address', 'address_street', 'address_house_number', 'address_zip', 'address_city']), 'address'];
        }
        foreach ($felder as $feld) {
            $herkunft->uebernommen($customer, null, $feld, $document, $sicher($feld), $byUserId);
        }
        foreach ($konflikte as $feld => $wert) {
            $herkunft->widerspruch($customer, null, $feld, $document, $wert, $byUserId);
        }
    }

    /**
     * Vertrag aus dem Analyse-Ergebnis anlegen ODER - wenn bereits ein
     * passender Vertrag existiert - diesen aktualisieren (Mitarbeiter-Freigabe).
     *
     * Betreiber-Vorgabe (23.07.2026): Ein neu importiertes Dokument fuer ein
     * bereits erfasstes Fahrzeug/eine bereits erfasste Police erzeugt KEIN
     * Duplikat mehr. Zuerst wird anhand der Vertrags-Identitaet
     * (Vertragsnummer, FIN/VIN, Kennzeichen, Energie-Zaehler/MaLo) ein
     * bestehender Vertrag gesucht. Trifft einer zu, wird nur er aktualisiert
     * und jede geaenderte Angabe in der Version History (ContractRevision)
     * festgehalten. Nur wenn kein passender Vertrag existiert, wird ein neuer
     * angelegt. So sieht der Kunde genau EINEN Vertrag je Fahrzeug (Single
     * Source of Truth) mit vollstaendigem Aenderungsverlauf.
     */
    public function createContractFromExtraction(Document $document, Customer $customer, ?int $byUserId, ?array $extracted = null): ?Contract
    {
        $data = $extracted ?? ($document->ai_extracted ?? []);
        $ins = $data['versicherung'] ?? [];
        $kfz = $data['kfz'] ?? [];
        $energie = $data['energie'] ?? [];

        if (blank($ins['insurer'] ?? null) && blank($ins['contract_number'] ?? null)) {
            return null;
        }

        // KI-096: an die Akte eines abhaengigen Kindes kommt kein Vertrag -
        // das Dokument bleibt zugeordnet, der Vertrag gehoert zum Elternteil.
        if ($customer->eigenstaendigkeitsSperre() !== null) {
            return null;
        }

        // Stufe des Dokuments: Auftrag/Antrag oder Vertragsbestaetigung/Police.
        $stage = Document::contractStageFor($document->ai_type, $data);

        // Duplikat-Schutz: passenden Bestandsvertrag anhand der Identitaet
        // suchen und stattdessen aktualisieren (mit Audit-Log).
        $existing = $this->findExistingContractByIdentity($customer, $data)
            // Kein hartes Merkmal getroffen: ist dies die BESTAETIGUNG zu einem
            // frueher hochgeladenen Auftrag, wird dieser vervollstaendigt statt
            // ein zweiter Vertrag angelegt (Betreiber-Vorgabe 29.07.2026).
            ?? $this->findApplicationContractForConfirmation($customer, $data, $stage)
            // Beide Dokumente sind noch ANTRAEGE desselben Vorgangs
            // (Beratungsprotokoll + Antrags-Bestaetigung mit Referenznummer):
            // die Referenz gehoert an den vorhandenen Vertrag, sie ist kein
            // zweiter Vertrag (Betreiber-Vorgabe 21.08.2026).
            ?? $this->findApplicationContractForSameProcess($customer, $data, $stage);
        if ($existing) {
            return $this->updateContractFromExtraction($existing, $document, $customer, $byUserId, $data);
        }

        $type = $ins['sparte']
            ?? ($document->ai_type === 'kfz_vertrag' ? 'kfz' : 'andere');

        // Bei der gesetzlichen Krankenversicherung den Subtyp 'gkv' setzen -
        // erst damit greift die 12-Monats-Wechsel-Erinnerung (§175 SGB V) im
        // ContractSwitchReminderService (Bindungsfrist ab Mitgliedsbeginn).
        $healthType = ($data['gesundheit'] ?? [])['health_insurance_type'] ?? null;
        $subtype = $type === 'krankenversicherung'
            ? match ($healthType) {
                'gesetzlich' => 'gkv',
                'privat' => 'pkv',
                default => null,
            }
            : null;
        // Von der Extraktion gelieferte Untergruppe (z.B. Mitgliedschafts-
        // Stufe basis/plus/premium der ADAC-Mitgliedschaft) - bereits gegen
        // Contract::SUBTYPES validiert (validatedInsurance).
        if ($subtype === null && isset($ins['subtype'])
            && isset(Contract::SUBTYPES[$type][$ins['subtype']])) {
            $subtype = $ins['subtype'];
        }

        // E-Scooter: Einmalbeitrag als Standard-Zahlweise (kein laufender
        // Beitrag). Contract::saving erzwingt zudem den Saison-Ablauf.
        $defaultInterval = $type === 'escooter' ? 'einmalig' : 'monthly';

        // Schutzbrief/Mobilclub (z.B. ADAC-Mitgliedschaft) beginnt SOFORT
        // (Betreiber-Vorgabe 28.07.2026): ab 0 Uhr des Tages, an dem das
        // Dokument hochgeladen wurde. Laufzeit 1 Jahr mit automatischer
        // jaehrlicher Verlaengerung - das Ablaufdatum ist der Verlaengerungs-
        // Stichtag (fuer die Erinnerung 3 Monate vorher), KEIN Vertragsende
        // (stillschweigende Verlaengerung).
        $startDate = $ins['start_date'] ?? null;
        $endDate = $ins['end_date'] ?? null;
        if ($type === 'schutzbrief' && $startDate === null) {
            $startDate = ($document->created_at ?? now())->toDateString();
            $endDate = $endDate ?? Carbon::parse($startDate)->addYear()->toDateString();
        }

        // Versorgerwechsel ohne genanntes Beginndatum (z.B. LichtBlick-Auftrag,
        // Wechsel von den Stadtwerken): der Parser meldet den SPAETESTEN
        // erwarteten Beginn in Tagen nach dem Upload (14 Tage Kuendigungsfrist
        // + Bearbeitung = 20, Betreiber-Regel 29.07.2026). Der voraussichtliche
        // Beginn wird relativ zum Upload-Tag gesetzt; die spaetere
        // Vertragsbestaetigung ersetzt ihn durch das endgueltige Datum
        // (feldgenau in der Version History).
        if ($startDate === null && isset($ins['expected_start_within_days'])) {
            $startDate = ($document->created_at ?? now())
                ->copy()->addDays((int) $ins['expected_start_within_days'])->toDateString();
        }

        // KI-135: die Vertragsnummer ist systemweit eindeutig. Die
        // Identitaets-Suche oben schaut nur in DIESE Akte - steht die Nummer
        // an einem anderen Kunden, endete das Anlegen frueher mit einem
        // 500er. Jetzt eine verstaendliche Meldung, und es wird nichts
        // angelegt (nie raten, welcher der beiden Kunden der richtige ist).
        $nummer = trim((string) ($ins['contract_number'] ?? ''));
        if ($nummer !== '' && Contract::where('contract_number', $nummer)->exists()) {
            throw VertragsnummerVergebenException::fuer($nummer);
        }

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => $ins['contract_number'] ?? null,
            // Referenz-/Vorgangsnummer der Antragsstrecke: die Bruecke zu
            // spaeterer Post (Bestaetigung, Abrechnung der Gesellschaft).
            'reference_number' => $ins['reference_number'] ?? null,
            'type' => $type,
            'subtype' => $subtype,
            'insurer' => $ins['insurer'] ?? null,
            'status' => 'active',
            // Stufe festhalten: 'antrag' = wartet auf die Vertragsbestaetigung
            // (nur dieser Vertrag darf spaeter automatisch ergaenzt werden),
            // 'vertrag' = Police/Bestaetigung liegt bereits vor.
            'stage' => $stage,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'premium_amount' => $ins['premium_amount'] ?? null,
            'premium_interval' => $ins['premium_interval'] ?? $defaultInterval,
        ]);

        // Fahrzeug-Detaildaten fuer KFZ und E-Scooter (beide nutzen die
        // Fahrzeugtabelle). Beim E-Scooter wird der Fahrzeugtyp gesetzt, damit
        // Anzeige und Bearbeitung ihn als E-Scooter erkennen.
        if (in_array($type, ['kfz', 'escooter'], true) && $kfz !== []) {
            ContractVehicleDetail::create(array_filter([
                'contract_id' => $contract->id,
                'vehicle_type' => $type === 'escooter' ? 'escooter' : ($kfz['vehicle_type'] ?? null),
                'license_plate' => $kfz['license_plate'] ?? null,
                'vin' => $kfz['vin'] ?? null,
                'hsn' => $kfz['hsn'] ?? null,
                'tsn' => $kfz['tsn'] ?? null,
                'manufacturer' => $kfz['manufacturer'] ?? null,
                'model' => $kfz['model'] ?? null,
                'first_registration' => $kfz['first_registration'] ?? null,
                'acquisition_date' => $kfz['acquisition_date'] ?? null,
                'power_kw' => $kfz['power_kw'] ?? null,
                'fuel_type' => $kfz['fuel_type'] ?? null,
                'initial_mileage' => $kfz['initial_mileage'] ?? null,
                // Zusaetzliche Tarif-/Fahrzeugfakten (validiert in
                // ValidatesExtractedFields::validatedVehicle).
                'has_teilkasko' => $kfz['has_teilkasko'] ?? null,
                'teilkasko_deductible' => $kfz['teilkasko_deductible'] ?? null,
                'has_vollkasko' => $kfz['has_vollkasko'] ?? null,
                'vollkasko_deductible' => $kfz['vollkasko_deductible'] ?? null,
                'holder_type' => $kfz['holder_type'] ?? null,
                'annual_mileage' => $kfz['annual_mileage'] ?? null,
                // Zusatzleistungen (z.B. Werkstattbindung/Schutzbrief) aus dem
                // Beratungsprotokoll - Schluessel bereits gegen den Katalog
                // validiert (ValidatesExtractedFields::validatedVehicle).
                'extras' => ! empty($kfz['extras']) ? $kfz['extras'] : null,
                // Vorversicherung (bisheriger Kfz-Versicherer beim Wechsel).
                'previous_insurer' => $ins['previous_insurer'] ?? null,
                'previous_contract_number' => $ins['previous_contract_number'] ?? null,
                'previous_insurance_since' => $ins['previous_insurance_since'] ?? null,
                'previous_insurance_terminated_by_insurer' => $ins['previous_insurance_terminated'] ?? null,
                // Schadenfreiheitsklassen (z.B. aus der ADAC-Beitragsinformation
                // oder dem CHECK24-Protokoll) - inkl. Sondereinstufung: die
                // gewaehrte Klasse ist dann NICHT uebertragbar, die echte
                // (uebertragbare) Klasse steht in sf_liability_real_class.
                'sf_liability_class' => $kfz['sf_liability_class'] ?? null,
                'sf_liability_type' => $kfz['sf_liability_type'] ?? null,
                'sf_liability_special_reason' => $kfz['sf_liability_special_reason'] ?? null,
                'sf_liability_real_class' => $kfz['sf_liability_real_class'] ?? null,
                'sf_comprehensive_class' => $kfz['sf_comprehensive_class'] ?? null,
            ], fn ($v) => $v !== null));

            // Wechsel-Automatik (Betreiber-Vorgabe 26.07.2026): laeuft fuer
            // dasselbe Fahrzeug noch ein Vertrag eines ANDEREN Versicherers,
            // wird dort automatisch die Kuendigung erfasst - der Altvertrag
            // endet zum Beginn des neuen (nahtlose Kette in der Akte).
            if ($type === 'kfz') {
                $this->recordSwitchIfAny($contract, $kfz, $byUserId);
            }
        }

        // Energie-Vertrag (Strom/Gas): Zaehler-/Tarifdaten aus dem Auftrag
        // bzw. Zaehlerfoto in die Energie-Detailtabelle uebernehmen.
        if (in_array($type, Contract::ENERGY_TYPES, true) && $energie !== []) {
            ContractEnergyDetail::create(array_filter([
                'contract_id' => $contract->id,
                'meter_number' => $energie['meter_number'] ?? null,
                'malo_id' => $energie['malo_id'] ?? null,
                'meter_reading' => $energie['meter_reading'] ?? null,
                'consumption_kwh' => $energie['consumption_kwh'] ?? null,
                'tariff' => $energie['tariff'] ?? null,
                'customer_number' => $energie['customer_number'] ?? null,
                'grid_operator' => $energie['grid_operator'] ?? null,
                // Tarifpreise (Arbeitspreis ct/kWh, Grundpreis EUR/Monat) -
                // stehen im Auftrag UND in der Vertragsbestaetigung.
                'working_price' => $energie['working_price'] ?? null,
                'base_price' => $energie['base_price'] ?? null,
                'payment_amount' => $ins['premium_amount'] ?? null,
                'payment_interval' => $ins['premium_interval'] ?? null,
                // Vorversorger (bisheriger Lieferant beim Wechsel) + dessen
                // Kundennummer - aus dem Strom-/Gas-Auftrag.
                'previous_provider' => $energie['previous_provider'] ?? null,
                'previous_customer_number' => $energie['previous_customer_number'] ?? null,
            ], fn ($v) => $v !== null));
        }

        // Internet-/DSL-Vertrag: Tarif, Geschwindigkeit, preisvariabler Tarif,
        // Router, Bonus/Gutschein, einmalige Kosten (Bereitstellung/Versand)
        // und Mindestlaufzeit aus dem Auftrag in die Internet-Detailtabelle.
        $internet = $data['internet'] ?? [];
        if ($type === 'internet' && $internet !== []) {
            ContractInternetDetail::create(array_filter([
                'contract_id' => $contract->id,
                'tariff' => $internet['tariff'] ?? null,
                'speed' => $internet['speed'] ?? null,
                'upload_speed' => $internet['upload_speed'] ?? null,
                'price_initial' => $internet['price_initial'] ?? null,
                'price_initial_months' => $internet['price_initial_months'] ?? null,
                'price_regular' => $internet['price_regular'] ?? null,
                'has_router' => $internet['has_router'] ?? null,
                'router_name' => $internet['router_name'] ?? null,
                'router_price' => $internet['router_price'] ?? null,
                'bonus_amount' => $internet['bonus_amount'] ?? null,
                'voucher_amount' => $internet['voucher_amount'] ?? null,
                'setup_fee' => $internet['setup_fee'] ?? null,
                'shipping_fee' => $internet['shipping_fee'] ?? null,
                'min_duration_months' => $internet['min_duration_months'] ?? null,
            ], fn ($v) => $v !== null));
        }

        $document->contract_id = $contract->id;
        $document->save();

        // Vertragsverlauf starten (Betreiber-Vorgabe: fuer alle Sparten).
        app(ContractHistoryService::class)->record([
            'customer_id' => (string) $customer->id,
            'contract_id' => (string) $contract->id,
            'branch' => $type,
            'provider' => $ins['insurer'] ?? null,
            'effective_from' => $ins['start_date'] ?? null,
            'reason' => 'initial',
            'source_document_id' => (string) $document->id,
            'created_by' => $byUserId,
        ]);

        ActivityLog::create([
            'user_id' => $byUserId,
            'action' => 'contract_created_from_document',
            'entity_type' => 'contract',
            'entity_id' => $contract->id,
            'meta' => json_encode([
                'document_id' => (string) $document->id,
                'customer_id' => (string) $customer->id,
                'type' => $type,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return $contract;
    }

    /**
     * Bestehenden Vertrag des Kunden anhand der Vertrags-Identitaet
     * verknuepfen (rein additive Automatik: nur contract_id des Dokuments
     * wird gesetzt, KEINE Feldaenderung - das bleibt der Freigabe-Stufe
     * vorbehalten). Nutzt dieselbe Identitaets-Suche wie der Duplikat-Schutz
     * beim Anlegen.
     */
    public function linkMatchingContract(Document $document, Customer $customer): ?Contract
    {
        // Zaehlerfoto: den abgelesenen Stand in die Verbrauchshistorie des
        // Energievertrags schreiben. Laeuft VOR dem Abbruch weiter unten,
        // damit auch ein bereits mit dem Vertrag verknuepftes Foto
        // (Portal-Upload aus der Vertragsansicht) erfasst wird.
        if ($document->ai_type === 'zaehlerfoto') {
            try {
                app(MeterReadingService::class)->recordFromDocument($document, $customer);
            } catch (\Throwable $e) {
                report($e); // darf die Zuordnung nie blockieren
            }
        }

        // Spaeteres Dokument mit DERSELBEN FIN (Police, Fahrzeugbrief ...):
        // Kennzeichen und Zulassung auf den Halter in die LEEREN Felder des
        // Fahrzeugs (KI-149). Ein vorhandenes Kennzeichen wird nie
        // ueberschrieben - das bleibt eine Mitarbeiter-Aktion.
        $finFahrzeug = $this->halterdatenUeberFinErgaenzen($document, $customer);

        if ($document->contract_id) {
            return null;
        }

        $data = $document->ai_extracted ?? [];
        $stage = Document::contractStageFor($document->ai_type, $data);
        $contract = $this->findExistingContractByIdentity($customer, $data)
            // Vertragsbestaetigung zu einem frueher erfassten Auftrag.
            ?? $this->findApplicationContractForConfirmation($customer, $data, $stage);
        if ($contract) {
            $document->contract_id = $contract->id;
            $document->save();

            // Fahrzeugschein/-brief (Zulassungsbescheinigung Teil I/II): die
            // AMTLICHEN Fahrzeugdaten (FIN, HSN/TSN, Marke, Modell, Erst-
            // zulassung, Kennzeichen) mit dem passenden Vertrag abgleichen und
            // dessen LEERE Fahrzeugfelder ergaenzen - Bestand wird nie
            // ueberschrieben, jede Ergaenzung steht in der Version History.
            // So fuellt die amtliche Zulassung fehlende Fahrzeugdaten des
            // Kundenvertrags automatisch nach.
            $istZulassung = in_array($document->ai_type, ['fahrzeugschein', 'fahrzeugbrief'], true)
                && in_array($contract->type, ['kfz', 'escooter'], true)
                && ! empty($data['kfz']);
            // Vertragsbestaetigung/Police zu einem noch offenen ANTRAG: die
            // endgueltigen Angaben (Vertragsnummer, Kundennummer, MaLo-ID,
            // Beginn, Abschlag) werden in den vorhandenen Vertrag uebernommen
            // (Betreiber-Vorgabe 29.07.2026) - jede Aenderung feldgenau in der
            // Version History.
            $istBestaetigung = $stage === Contract::STAGE_VERTRAG && $contract->isApplication();
            // Zaehlerfoto zu einem Energievertrag: Zaehlerstand/-nummer
            // nachtragen (leere Felder), damit das Foto nicht nur "irgendwo"
            // in der Akte liegt.
            $istZaehlerfoto = $document->ai_type === 'zaehlerfoto'
                && $contract->isEnergy() && ! empty($data['energie']);

            if ($istZulassung || $istBestaetigung || $istZaehlerfoto) {
                $this->updateContractFromExtraction($contract, $document, $customer, null, $data);
            }
        } elseif ($finFahrzeug !== null && ! $document->impliesNewContract()) {
            // Kein Vertrag ueber die Identitaet (z.B. ohne Versicherer) - die
            // FIN belegt das Fahrzeug trotzdem eindeutig.
            $contract = $finFahrzeug->contract;
            $document->contract_id = $contract?->id;
            $document->save();
        }

        return $contract;
    }

    /**
     * Die Fahrzeuge eines Kunden mit genau dieser FIN (normalisiert), aktive
     * Vertraege zuerst.
     *
     * @return Collection<int, ContractVehicleDetail>
     */
    public function fahrzeugeMitFin(Customer $customer, ?string $vin): Collection
    {
        $fin = ContractVehicleDetail::normalizeVin($vin);
        if ($fin === null) {
            return collect();
        }

        return ContractVehicleDetail::with('contract')
            ->whereHas('contract', fn ($q) => $q->where('customer_id', $customer->id))
            ->whereNotNull('vin')
            ->get()
            ->filter(fn (ContractVehicleDetail $v) => ContractVehicleDetail::normalizeVin($v->vin) === $fin)
            ->sortBy(fn (ContractVehicleDetail $v) => $v->contract?->status === 'active' ? 0 : 1)
            ->values();
    }

    /**
     * Fahrzeugschein nach BESTAETIGUNG des Mitarbeiters uebernehmen (KI-149):
     * alle Fahrzeugfelder des Scheins (FahrzeugscheinParser::FELDER) in JEDES
     * Fahrzeug des Kunden mit derselben FIN. Weil ein Mensch bestaetigt hat,
     * darf ein abweichender Wert ersetzt werden - jede Aenderung steht in der
     * Version History. Kennzeichen und Halterdaten fasst dieser Weg NIE an
     * (der Schein liefert sie gar nicht).
     *
     * @return array{fahrzeuge: int, felder: list<string>, contract_id: ?string}
     */
    public function fahrzeugscheinUebernehmen(Document $document, Customer $customer, ?int $byUserId): array
    {
        $kfz = $this->kfzAusDokument($document);
        $proposed = array_intersect_key($kfz, array_flip(FahrzeugscheinParser::FELDER));
        unset($proposed['vin']); // gleich per Definition

        $fahrzeuge = $this->fahrzeugeMitFin($customer, $kfz['vin'] ?? null);
        $recorder = app(ContractRevisionRecorder::class);
        $batch = $recorder->newBatchId();
        $felder = [];
        foreach ($fahrzeuge as $fahrzeug) {
            if (! $fahrzeug->contract) {
                continue;
            }
            $ctx = ['source' => 'document', 'source_document_id' => (string) $document->id,
                'changed_by' => $byUserId, 'batch_id' => $batch];
            $felder = array_merge($felder, $recorder->apply($fahrzeug->contract, $fahrzeug, $proposed, $this->vehicleRevisionSpec(), $ctx));
        }

        $erster = $fahrzeuge->first()?->contract;
        if ($erster !== null && ! $document->contract_id) {
            $document->contract_id = $erster->id;
            $document->save();
        }

        return [
            'fahrzeuge' => $fahrzeuge->count(),
            'felder' => array_values(array_unique($felder)),
            'contract_id' => $document->contract_id ? (string) $document->contract_id : null,
        ];
    }

    /**
     * Fahrzeugdaten eines analysierten Dokuments (leer, wenn keine).
     *
     * @return array<string, mixed>
     */
    public function kfzAusDokument(Document $document): array
    {
        $data = $document->getAttribute('ai_extracted');

        return is_array($data) && is_array($data['kfz'] ?? null) ? $data['kfz'] : [];
    }

    /**
     * Kennzeichen + Zulassung auf den Halter aus einem SPAETEREN Dokument
     * mit derselben FIN - nur in LEERE Felder (KI-149). Der Fahrzeugschein
     * selbst liefert beides nie.
     */
    private function halterdatenUeberFinErgaenzen(Document $document, Customer $customer): ?ContractVehicleDetail
    {
        try {
            $kfz = $this->kfzAusDokument($document);
            if ($document->ai_type === 'fahrzeugschein' || blank($kfz['vin'] ?? null)) {
                return null;
            }
            $fahrzeuge = $this->fahrzeugeMitFin($customer, $kfz['vin']);
            if ($fahrzeuge->isEmpty()) {
                return null;
            }
            $recorder = app(ContractRevisionRecorder::class);
            $batch = $recorder->newBatchId();
            foreach ($fahrzeuge as $fahrzeug) {
                $proposed = [];
                foreach (['license_plate', 'acquisition_date'] as $feld) {
                    if (blank($fahrzeug->{$feld}) && filled($kfz[$feld] ?? null)) {
                        $proposed[$feld] = $kfz[$feld];
                    }
                }
                if ($proposed !== [] && $fahrzeug->contract) {
                    $recorder->apply($fahrzeug->contract, $fahrzeug, $proposed, $this->vehicleRevisionSpec(), [
                        'source' => 'document', 'source_document_id' => (string) $document->id,
                        'changed_by' => null, 'batch_id' => $batch,
                    ]);
                }
            }

            return $fahrzeuge->count() === 1 ? $fahrzeuge->first() : null;
        } catch (\Throwable $e) {
            report($e); // darf die Zuordnung nie blockieren

            return null;
        }
    }

    /**
     * Bestehenden Vertrag des Kunden anhand der Vertrags-Identitaet suchen -
     * Grundlage des Duplikat-Schutzes. Geprueft wird (in dieser Reihenfolge,
     * jeweils streng):
     *   1. Vertragsnummer (versichererunabhaengig - gleiche Nummer = gleiche Police)
     *   2. Fahrzeug-Identnummer (FIN/VIN) - nur beim selben Versicherer
     *   3. Kennzeichen (normalisiert, umlaut-tolerant) - nur beim selben Versicherer
     *   4. Energie: MaLo-ID bzw. Zaehlernummer
     * Der erste Treffer gewinnt. Bewusst nur harte Identitaetsmerkmale, damit
     * nicht faelschlich zwei verschiedene Vertraege verschmolzen werden.
     * Fahrzeug-Treffer bei ANDEREM Versicherer sind ein Wechsel und werden
     * absichtlich NICHT zugeordnet -> eigener Vertrag (26.07.2026).
     */
    public function findExistingContractByIdentity(Customer $customer, array $data): ?Contract
    {
        $ins = $data['versicherung'] ?? [];
        $kfz = $data['kfz'] ?? [];
        $energie = $data['energie'] ?? [];

        // 1. Vertragsnummer
        if (! blank($ins['contract_number'] ?? null)) {
            $byNumber = Contract::where('customer_id', $customer->id)
                ->where('contract_number', $ins['contract_number'])->first();
            if ($byNumber) {
                return $byNumber;
            }
        }

        // 1b. Referenz-/Vorgangsnummer der Antragsstrecke: die Nummer, die
        // Portal, Gesellschaft und spaetere Post gemeinsam nennen. Sie
        // identifiziert den Vorgang genauso eindeutig wie eine
        // Vertragsnummer - und ist beim Antrag oft das EINZIGE harte
        // Merkmal (Betreiber-Vorgabe 17.08.2026).
        $referenz = trim((string) ($ins['reference_number'] ?? ''));
        if (mb_strlen($referenz) >= 5) {
            $byReference = Contract::where('customer_id', $customer->id)
                ->where(function ($q) use ($referenz) {
                    $q->where('reference_number', $referenz)
                        ->orWhere('contract_number', $referenz);
                })->first();
            if ($byReference) {
                return $byReference;
            }
        }

        // 2./3. Fahrzeug-Identitaet: erst FIN/VIN, dann Kennzeichen - in PHP
        // verglichen, damit Umlaut-Schreibweisen dasselbe Fahrzeug treffen
        // ("LÜN-G 1110" = "LUN-G1110"; SQL-upper() kann keine Umlaute falten).
        // WICHTIG (Betreiber-Vorgabe 26.07.2026): die Fahrzeug-Identitaet
        // greift nur beim SELBEN Versicherer. Ein Dokument eines ANDEREN
        // Versicherers fuer dasselbe Fahrzeug ist ein WECHSEL und muss ein
        // eigener Vertrag werden (alter gekuendigt zum X, neuer aktiv ab X) -
        // kein Update des Altvertrags. Ohne Versicherer-Angabe im Dokument
        // bleibt es beim bisherigen Verhalten (Zuordnung zum Bestand).
        $vin = ContractVehicleDetail::normalizeVin($kfz['vin'] ?? null);
        $plate = ContractVehicleDetail::normalizePlate($kfz['license_plate'] ?? null);
        if ($vin || $plate) {
            $vehicleContracts = Contract::where('customer_id', $customer->id)
                ->whereHas('vehicleDetail')->with('vehicleDetail')->get();
            foreach (['vin', 'plate'] as $merkmal) {
                foreach ($vehicleContracts as $vehicleContract) {
                    $veh = $vehicleContract->vehicleDetail;
                    $hit = $merkmal === 'vin'
                        ? ($vin && $vin === ContractVehicleDetail::normalizeVin($veh->vin))
                        : ($plate && $plate === ContractVehicleDetail::normalizePlate($veh->license_plate));
                    if ($hit && $this->insurersLookAlike($vehicleContract->insurer, $ins['insurer'] ?? null)) {
                        return $vehicleContract;
                    }
                }
            }
        }

        // 4. Energie: MaLo-ID (11-stellig, eindeutig), Zaehlernummer und
        // Kundennummer beim Versorger. Verglichen wird NORMALISIERT (in PHP),
        // weil dieselbe Zaehlernummer je Quelle anders geschrieben ist:
        // auf dem Zaehler "1 LOG00 9228 3078", im Auftrag "1LOG0092283078".
        $malo = ContractEnergyDetail::normalizeMalo($energie['malo_id'] ?? null);
        $meter = ContractEnergyDetail::normalizeMeter($energie['meter_number'] ?? null);
        // Die Kundennummer gilt nur BEIM SELBEN Versorger - sie ist nicht
        // global eindeutig, deshalb zusaetzlich der Versicherer-/Versorger-
        // Abgleich (fehlt die Angabe im Dokument, bleibt es beim Bestand).
        $energyCustomerNumber = trim((string) ($energie['customer_number'] ?? ''));
        if (mb_strlen($energyCustomerNumber) < 4) {
            $energyCustomerNumber = '';
        }

        if ($malo !== null || $meter !== null || $energyCustomerNumber !== '') {
            $energyContracts = Contract::where('customer_id', $customer->id)
                ->whereHas('energyDetail')->with('energyDetail')->get();
            foreach (['malo', 'meter', 'customer_number'] as $merkmal) {
                foreach ($energyContracts as $energyContract) {
                    $en = $energyContract->energyDetail;
                    // MaLo-ID/Zaehlernummer bezeichnen die MARKTLOKATION (den
                    // physischen Zaehler), nicht den Versorger - beim
                    // Anbieterwechsel bleiben sie gleich. Ohne Versorger-Abgleich
                    // wuerde die Bestaetigung eines ANDEREN Versorgers (z.B. E.ON
                    // statt LichtBlick, gleiche MaLo) den Bestandsvertrag
                    // ueberschreiben statt einen Wechsel als eigenen Vertrag
                    // anzulegen - Bestand + Neugeschaefts-Provision gingen
                    // verloren (Audit INTAKE-2). Gleiche Regel wie beim Fahrzeug
                    // (FIN/Kennzeichen nur beim selben Versicherer) und wie bei
                    // der Kundennummer. Der Auftrag->Vertrag-Abgleich desselben
                    // Versorgers laeuft ueber findApplicationContractForConfirmation
                    // (ebenfalls versorger-gebunden) und bleibt unberuehrt.
                    $sameInsurer = $this->insurersLookAlike($energyContract->insurer, $ins['insurer'] ?? null);
                    $hit = match ($merkmal) {
                        'malo' => $malo !== null && $malo === ContractEnergyDetail::normalizeMalo($en->malo_id) && $sameInsurer,
                        'meter' => $meter !== null && $meter === ContractEnergyDetail::normalizeMeter($en->meter_number) && $sameInsurer,
                        default => $energyCustomerNumber !== ''
                            && strcasecmp(trim((string) $en->customer_number), $energyCustomerNumber) === 0
                            && $sameInsurer,
                    };
                    if ($hit) {
                        return $energyContract;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Wie lange ein Antrags-Vertrag auf seine Bestaetigung "warten" darf.
     * Zwischen Auftrag und Vertragsbestaetigung liegen in der Praxis Wochen
     * bis wenige Monate; ein uralter Antrag soll von einem neuen Dokument
     * nicht mehr eingesammelt werden.
     */
    private const APPLICATION_MAX_AGE_MONTHS = 12;

    /**
     * Betreiber-Vorgabe 29.07.2026 - AUFTRAG zuerst, VERTRAG spaeter:
     * Ueblicherweise wird zuerst der AUFTRAG/ANTRAG hochgeladen (viele Daten,
     * aber noch keine Bestaetigung). Wochen spaeter kommt die
     * VERTRAGSBESTAETIGUNG/POLICE mit Vertragsnummer, Kundennummer, MaLo-ID,
     * endgueltigem Beginn und Abschlag. Beide Dokumente teilen oft KEIN
     * einziges hartes Identitaetsmerkmal (der EWE-Auftrag nennt nur die
     * Zaehlernummer, die Bestaetigung nur die MaLo-ID) - die reine
     * Identitaets-Suche wuerde also einen ZWEITEN Vertrag anlegen.
     *
     * Deshalb sucht diese Methode den passenden ANTRAGS-Vertrag. Sie ist
     * bewusst streng:
     *  - nur Vertraege der Stufe 'antrag' (aus einem Auftrag/Antrag entstanden;
     *    Altbestand und manuell angelegte Vertraege bleiben unberuehrt),
     *  - gleiche Sparte (Strom und Gas vermischen sich nie),
     *  - gleiche Gesellschaft (ein ANDERER Versorger waere ein Wechsel),
     *  - kein WIDERSPRUCH in den harten Merkmalen (andere Vertragsnummer,
     *    andere MaLo-ID/Zaehlernummer, anderes Fahrzeug),
     *  - hoechstens 12 Monate alt.
     * Bleiben danach MEHRERE Antraege uebrig, entscheidet ein zusaetzliches
     * Indiz (gleicher Tarif/gleiches Fahrzeug); bleibt es mehrdeutig, wird
     * NICHT geraten - dann entsteht ein eigener Vertrag und der Mitarbeiter
     * sieht beide.
     *
     * @param array<string,mixed> $data validiertes Analyse-Ergebnis
     * @param ?string $stage Stufe des neuen Dokuments (Contract::STAGE_*)
     */
    public function findApplicationContractForConfirmation(Customer $customer, array $data, ?string $stage): ?Contract
    {
        // Nur eine BESTAETIGUNG darf einen Antrag vervollstaendigen.
        if ($stage !== Contract::STAGE_VERTRAG) {
            return null;
        }

        $ins = $data['versicherung'] ?? [];
        $type = $ins['sparte'] ?? null;
        if ($type === null || ! isset(Contract::TYPES[$type])) {
            return null;
        }
        // Strom und Gas sind getrennte Sparten und duerfen sich nie
        // vermischen; nur die Alt-Sammelsparte 'strom_gas' gilt zusaetzlich
        // als passend (Bestandsdaten vor der Aufteilung).
        $types = [$type];
        if (in_array($type, Contract::ENERGY_TYPES, true)) {
            $types[] = 'strom_gas';
        }

        $candidates = Contract::where('customer_id', $customer->id)
            ->where('stage', Contract::STAGE_ANTRAG)
            ->whereIn('type', $types)
            ->whereIn('status', ['active', 'pending'])
            ->where('created_at', '>=', now()->subMonths(self::APPLICATION_MAX_AGE_MONTHS))
            ->with(['energyDetail', 'vehicleDetail'])
            ->get()
            ->filter(fn (Contract $c) => $this->insurersLookAlike($c->insurer, $ins['insurer'] ?? null)
                && ! $this->identityContradicts($c, $data))
            ->values();

        if ($candidates->count() === 1) {
            return $candidates->first();
        }
        if ($candidates->isEmpty()) {
            return null;
        }

        // Mehrere offene Antraege bei derselben Gesellschaft: nur mit einem
        // klaren Indiz zuordnen (sonst lieber ein eigener Vertrag).
        // ARCH-7: die Detailtabellen EINMAL fuer alle Kandidaten laden. Der
        // Filter unten greift je Vertrag auf Energie-, Internet- und
        // Fahrzeugdetails zu - ohne diese Zeile sind das drei Abfragen je
        // Kandidat (N+1).
        $candidates->loadMissing(['energyDetail', 'internetDetail', 'vehicleDetail']);

        $confirmed = $candidates->filter(fn (Contract $c) => $this->sharesDistinctiveDetail($c, $data))->values();

        return $confirmed->count() === 1 ? $confirmed->first() : null;
    }

    /**
     * Wie lange zwei Dokumente DESSELBEN Antrags-Vorgangs auseinanderliegen
     * duerfen. Beratungsprotokoll und Antrags-Bestaetigung entstehen in
     * derselben Antragsstrecke, hochgeladen werden sie oft am selben Tag,
     * spaetestens wenige Wochen spaeter. Bewusst enger als die 12 Monate der
     * Bestaetigungs-Suche: dort belegt eine POLICE den Zusammenhang, hier
     * stehen sich zwei gleichrangige Antraege gegenueber.
     */
    private const PROCESS_MATCH_MAX_AGE_DAYS = 60;

    /**
     * Betreiber-Meldung 21.08.2026: Zu EINEM Antrag laedt der Betrieb ZWEI
     * Dokumente hoch - das Beratungsprotokoll des Vergleichsportals (Tarif,
     * Beitrag, Beginn, aber keine Kennung) und den Screenshot der
     * Abschluss-Seite ("Ihr Antrag ist bei uns eingegangen") mit der
     * REFERENZNUMMER. Beide sind Stufe 'antrag', keines nennt eine
     * Vertragsnummer, und sie teilen kein hartes Merkmal - also legte der
     * Eingang zwei Vertraege fuer denselben Vorgang an.
     *
     * Gewollt ist: die Referenznummer wandert an den vorhandenen Vertrag.
     * Genau ein Vertrag, eine Kennung - die Bruecke zur spaeteren Post.
     *
     * Zusammengefuehrt wird nur, wenn EINE der beiden Seiten nichts als die
     * Referenz mitbringt (Regel "nie raten"):
     *  - das neue Dokument traegt nur die Referenz (Bestaetigungs-Seite) und
     *    trifft einen vorhandenen Antrag, oder
     *  - das neue Dokument bringt die Sachdaten (Protokoll, keine Referenz)
     *    und trifft eine vorhandene Referenz-Huelle.
     * Dazu immer: gleiche Sparte, gleiche - und BEIDSEITS GENANNTE -
     * Gesellschaft, kein Widerspruch in den harten Merkmalen, hoechstens
     * 60 Tage alt. Zwei Vertraege mit jeweils eigenen Sachdaten werden nie
     * verschmolzen, mehrdeutige Faelle nie geraten - dann bleibt es beim
     * eigenen Vertrag und der Mitarbeiter sieht beide.
     *
     * @param array<string,mixed> $data validiertes Analyse-Ergebnis
     * @param ?string $stage Stufe des neuen Dokuments (Contract::STAGE_*)
     */
    public function findApplicationContractForSameProcess(Customer $customer, array $data, ?string $stage): ?Contract
    {
        // Nur zwei ANTRAEGE desselben Vorgangs. Eine Bestaetigung/Police
        // laeuft ueber findApplicationContractForConfirmation.
        if ($stage !== Contract::STAGE_ANTRAG) {
            return null;
        }

        $ins = $data['versicherung'] ?? [];
        $type = $ins['sparte'] ?? null;
        if ($type === null || ! isset(Contract::TYPES[$type])) {
            return null;
        }
        // Ohne genannte Gesellschaft waere die Zuordnung geraten - der
        // Abgleich ist hier bewusst strenger als sonst (dort gilt eine
        // fehlende Angabe als "passt").
        if (blank($ins['insurer'] ?? null)) {
            return null;
        }

        $types = [$type];
        if (in_array($type, Contract::ENERGY_TYPES, true)) {
            $types[] = 'strom_gas';
        }

        $referenz = trim((string) ($ins['reference_number'] ?? ''));
        $nurReferenz = $this->bringsOnlyProcessReference($data);
        // Weder Referenz-Dokument noch Sachdaten-Dokument ohne Referenz:
        // dann stehen sich zwei eigenstaendige Antraege gegenueber.
        if (! $nurReferenz && $referenz !== '') {
            return null;
        }

        $candidates = Contract::where('customer_id', $customer->id)
            ->where('stage', Contract::STAGE_ANTRAG)
            ->whereIn('type', $types)
            ->whereIn('status', ['active', 'pending'])
            ->where('created_at', '>=', now()->subDays(self::PROCESS_MATCH_MAX_AGE_DAYS))
            ->whereNotNull('insurer')
            ->with(['energyDetail', 'vehicleDetail'])
            ->get()
            ->filter(function (Contract $c) use ($data, $ins, $nurReferenz) {
                if (blank($c->insurer)
                    || ! $this->insurersLookAlike($c->insurer, $ins['insurer'] ?? null)
                    || $this->identityContradicts($c, $data)) {
                    return false;
                }

                // Das neue Dokument bringt nur die Referenz - der Bestand
                // darf seine Sachdaten behalten und bekommt die Kennung.
                // Traegt er bereits eine ANDERE Referenz, ist er ein eigener
                // Vorgang (hier, wo sonst nichts die beiden verbindet, zaehlt
                // das als Ausschluss).
                if ($nurReferenz) {
                    return blank($c->reference_number)
                        || strcasecmp(trim((string) $c->reference_number), trim((string) ($ins['reference_number'] ?? ''))) === 0;
                }

                // Umgekehrter Weg: zuerst die Bestaetigungs-Seite, danach das
                // Protokoll. Ergaenzt wird nur die reine Referenz-Huelle.
                return $this->isProcessReferenceShell($c);
            })
            ->values();

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    /**
     * Bringt das Dokument NICHTS ausser der Vorgangs-Referenz? Genau das ist
     * die Abschluss-Seite einer Antragsstrecke: Referenznummer, Gesellschaft,
     * E-Mail - aber weder Vertragsnummer noch Beitrag noch Beginn.
     *
     * @param array<string,mixed> $data
     */
    private function bringsOnlyProcessReference(array $data): bool
    {
        $ins = $data['versicherung'] ?? [];

        if (mb_strlen(trim((string) ($ins['reference_number'] ?? ''))) < 5) {
            return false;
        }

        foreach (['contract_number', 'start_date', 'end_date', 'premium_amount'] as $feld) {
            if (! blank($ins[$feld] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ist der Vertrag eine reine Referenz-Huelle - aus einer Bestaetigungs-
     * Seite entstanden, ohne eigene Sachdaten? Nur so eine Huelle darf ein
     * spaeter hochgeladenes Protokoll aufnehmen; ein Vertrag mit Beitrag
     * oder Beginn ist ein eigener Vorgang.
     */
    private function isProcessReferenceShell(Contract $contract): bool
    {
        if (blank($contract->reference_number) || filled($contract->contract_number)) {
            return false;
        }

        return blank($contract->start_date)
            && blank($contract->end_date)
            && blank($contract->premium_amount);
    }

    /**
     * Widersprechen sich Vertrag und Dokument in einem HARTEN Merkmal? Dann
     * gehoeren sie sicher nicht zusammen (z.B. zwei Stromvertraege desselben
     * Kunden an unterschiedlichen Lieferstellen).
     *
     * @param array<string,mixed> $data
     */
    private function identityContradicts(Contract $contract, array $data): bool
    {
        $ins = $data['versicherung'] ?? [];
        $kfz = $data['kfz'] ?? [];
        $energie = $data['energie'] ?? [];

        $differs = function (?string $a, ?string $b): bool {
            $a = trim((string) $a);
            $b = trim((string) $b);
            return $a !== '' && $b !== '' && strcasecmp($a, $b) !== 0;
        };

        // Die Nummer eines ANTRAGS ist nur vorlaeufig (Auftrags-/Antragsnummer,
        // z.B. beim DSL-Auftrag) - eine abweichende Vertragsnummer in der
        // Bestaetigung ist also KEIN Widerspruch, sondern genau die erwartete
        // endgueltige Nummer. Bei einem bereits bestaetigten Vertrag zaehlt sie
        // dagegen als hartes Merkmal.
        if (! $contract->isApplication()
            && $differs($contract->contract_number, $ins['contract_number'] ?? null)) {
            return true;
        }

        $en = $contract->energyDetail;
        if ($en) {
            if ($differs(
                ContractEnergyDetail::normalizeMalo($en->malo_id),
                ContractEnergyDetail::normalizeMalo($energie['malo_id'] ?? null)
            )) {
                return true;
            }
            if ($differs(
                ContractEnergyDetail::normalizeMeter($en->meter_number),
                ContractEnergyDetail::normalizeMeter($energie['meter_number'] ?? null)
            )) {
                return true;
            }
        }

        $veh = $contract->vehicleDetail;
        if ($veh) {
            if ($differs(
                ContractVehicleDetail::normalizeVin($veh->vin),
                ContractVehicleDetail::normalizeVin($kfz['vin'] ?? null)
            )) {
                return true;
            }
            if ($differs(
                ContractVehicleDetail::normalizePlate($veh->license_plate),
                ContractVehicleDetail::normalizePlate($kfz['license_plate'] ?? null)
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zusaetzliches Indiz, dass Vertrag und Dokument dieselbe Sache meinen:
     * gleiche Tarif-/Produktbezeichnung oder gleiches Fahrzeug. Wird nur
     * gebraucht, wenn mehrere offene Antraege in Frage kommen.
     *
     * @param array<string,mixed> $data
     */
    private function sharesDistinctiveDetail(Contract $contract, array $data): bool
    {
        $ins = $data['versicherung'] ?? [];
        $energie = $data['energie'] ?? [];
        $kfz = $data['kfz'] ?? [];

        // Staerkstes Indiz: dieselbe Referenz-/Vorgangsnummer - die
        // Bestaetigung nennt genau den Vorgang, aus dem der Antrag stammt.
        $referenz = trim((string) ($ins['reference_number'] ?? ''));
        if (mb_strlen($referenz) >= 5
            && ($referenz === trim((string) $contract->reference_number)
                || $referenz === trim((string) $contract->contract_number))) {
            return true;
        }

        $tariff = $this->normalizeTariff($energie['tariff'] ?? ($ins['tariff'] ?? null));
        if ($tariff !== null) {
            foreach ([$contract->energyDetail?->tariff, $contract->internetDetail?->tariff] as $known) {
                if ($tariff === $this->normalizeTariff($known)) {
                    return true;
                }
            }
        }

        $veh = $contract->vehicleDetail;
        if ($veh) {
            $vin = ContractVehicleDetail::normalizeVin($kfz['vin'] ?? null);
            $plate = ContractVehicleDetail::normalizePlate($kfz['license_plate'] ?? null);
            if ($vin !== null && $vin === ContractVehicleDetail::normalizeVin($veh->vin)) {
                return true;
            }
            if ($plate !== null && $plate === ContractVehicleDetail::normalizePlate($veh->license_plate)) {
                return true;
            }
        }

        return false;
    }

    /** Tarifname auf seinen Kern reduzieren (Gross/Klein, Sonderzeichen egal). */
    private function normalizeTariff(?string $value): ?string
    {
        $n = mb_strtolower(trim((string) $value));
        $n = strtr($n, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $n = (string) preg_replace('/[^a-z0-9]+/', '', $n);
        return $n !== '' ? $n : null;
    }

    /**
     * Zwei Versicherer-Angaben grob vergleichen - zentral im Contract-Modell
     * (auch die Wechsel-Automatik im Admin-Formular nutzt dieselbe Logik).
     */
    private function insurersLookAlike(?string $a, ?string $b): bool
    {
        return Contract::insurersLookAlike($a, $b);
    }

    /**
     * Wechsel-Automatik nach dem Anlegen eines neuen KFZ-Vertrags aus einem
     * Dokument: laeuft fuer dasselbe Fahrzeug (FIN/Kennzeichen) noch ein
     * Vertrag eines ANDEREN Versicherers in den Zeitraum hinein, wird dort
     * die Kuendigung erfasst (eingereicht heute, Ablauf = Beginn des neuen).
     * Ohne Beginn im Dokument passiert bewusst nichts (keine erfundenen
     * Daten); gleicher Versicherer ist kein Wechsel (Duplikat-Schutz hat
     * vorher schon zugeordnet).
     */
    private function recordSwitchIfAny(Contract $neu, array $kfz, ?int $byUserId): void
    {
        if (empty($neu->start_date)) {
            return;
        }
        $conflict = app(VehicleOverlapGuard::class)->findConflict($neu, [
            'vin' => $kfz['vin'] ?? null,
            'license_plate' => $kfz['license_plate'] ?? null,
            'hsn' => $kfz['hsn'] ?? null,
            'tsn' => $kfz['tsn'] ?? null,
        ], (string) $neu->id);
        if (! $conflict || Contract::insurersLookAlike($conflict->insurer, $neu->insurer)) {
            return;
        }
        app(ContractSwitchService::class)->recordCancellationForSwitch(
            $conflict,
            \Illuminate\Support\Carbon::parse($neu->start_date),
            'document',
            $byUserId,
        );
    }

    /**
     * Bestehenden Vertrag aus einem neu importierten Dokument aktualisieren:
     * geaenderte Sachfelder (Beitrag, Beginn/Ende, Deckung, Zusatzleistungen
     * ...) werden uebernommen und jede Aenderung in der Version History
     * (ContractRevision) mit altem und neuem Wert protokolliert. Leere neue
     * Werte ueberschreiben nie einen bestehenden (kein Datenverlust);
     * Zusatzleistungen werden ergaenzt, nie entfernt.
     */
    private function updateContractFromExtraction(Contract $contract, Document $document, Customer $customer, ?int $byUserId, array $data): Contract
    {
        $ins = $data['versicherung'] ?? [];
        $kfz = $data['kfz'] ?? [];
        $energie = $data['energie'] ?? [];

        $recorder = app(ContractRevisionRecorder::class);
        $ctx = [
            'source' => 'document',
            'source_document_id' => (string) $document->id,
            'changed_by' => $byUserId,
            'batch_id' => $recorder->newBatchId(),
        ];

        // ---- Vertragsstammdaten -------------------------------------------
        $contractProposed = [
            'insurer' => $ins['insurer'] ?? null,
            'start_date' => $ins['start_date'] ?? null,
            'end_date' => $ins['end_date'] ?? null,
            'premium_amount' => $ins['premium_amount'] ?? null,
            'premium_interval' => $ins['premium_interval'] ?? null,
        ];
        // Antrag -> bestaetigter Vertrag: die Stufe wandert nur VORWAERTS.
        // Eine Police kann einen Antrag bestaetigen, ein spaeter nachgereichter
        // Auftrag macht aus einem bestaetigten Vertrag nie wieder einen Antrag.
        $stage = Document::contractStageFor($document->ai_type, $data);
        $bestaetigt = $stage === Contract::STAGE_VERTRAG && $contract->isApplication();
        if ($bestaetigt) {
            $contractProposed['stage'] = Contract::STAGE_VERTRAG;
        }

        // Vertragsnummer: normalerweise nur ERGAENZEN, wenn bislang leer (nie
        // eine bestehende ueberschreiben). Bestaetigt eine Police/Vertrags-
        // bestaetigung einen ANTRAG, ersetzt ihre endgueltige Nummer aber die
        // vorlaeufige Auftrags-/Antragsnummer - der alte Wert bleibt in der
        // Version History nachvollziehbar. Immer nur, wenn die Nummer nicht
        // schon an einem anderen Vertrag haengt (unique).
        $newNumber = $ins['contract_number'] ?? null;
        if ((blank($contract->contract_number) || $bestaetigt) && ! blank($newNumber)
            && ! Contract::where('contract_number', $newNumber)->where('id', '!=', $contract->id)->exists()) {
            $contractProposed['contract_number'] = $newNumber;
        }
        // Referenz-/Vorgangsnummer: nur ERGAENZEN, nie ueberschreiben - sie
        // gehoert zum urspruenglichen Vorgang und bleibt die Bruecke zu
        // spaeterer Post.
        if (blank($contract->reference_number) && ! blank($ins['reference_number'] ?? null)) {
            $contractProposed['reference_number'] = $ins['reference_number'];
        }
        $changed = $recorder->apply($contract, $contract, $contractProposed, $this->contractRevisionSpec(), $ctx);

        // ---- Fahrzeug-Detaildaten (KFZ / E-Scooter) -----------------------
        if (in_array($contract->type, ['kfz', 'escooter'], true) && $kfz !== []) {
            $veh = $contract->vehicleDetail
                ?: ContractVehicleDetail::create(['contract_id' => $contract->id]);

            $vehProposed = [
                'license_plate' => $kfz['license_plate'] ?? null,
                'vin' => $kfz['vin'] ?? null,
                'hsn' => $kfz['hsn'] ?? null,
                'tsn' => $kfz['tsn'] ?? null,
                'manufacturer' => $kfz['manufacturer'] ?? null,
                'model' => $kfz['model'] ?? null,
                'first_registration' => $kfz['first_registration'] ?? null,
                'acquisition_date' => $kfz['acquisition_date'] ?? null,
                'power_kw' => $kfz['power_kw'] ?? null,
                'fuel_type' => $kfz['fuel_type'] ?? null,
                'transmission' => $kfz['transmission'] ?? null,
                'color' => $kfz['color'] ?? null,
                'initial_mileage' => $kfz['initial_mileage'] ?? null,
                'has_teilkasko' => $kfz['has_teilkasko'] ?? null,
                'teilkasko_deductible' => $kfz['teilkasko_deductible'] ?? null,
                'has_vollkasko' => $kfz['has_vollkasko'] ?? null,
                'vollkasko_deductible' => $kfz['vollkasko_deductible'] ?? null,
                'holder_type' => $kfz['holder_type'] ?? null,
                'annual_mileage' => $kfz['annual_mileage'] ?? null,
                'sf_liability_class' => $kfz['sf_liability_class'] ?? null,
                'sf_comprehensive_class' => $kfz['sf_comprehensive_class'] ?? null,
                'previous_insurer' => $ins['previous_insurer'] ?? null,
                'previous_contract_number' => $ins['previous_contract_number'] ?? null,
            ];
            // Zusatzleistungen ERGAENZEN (nie entfernen): so geht z.B. ein
            // bereits erfasster Schutzbrief nicht verloren, wenn ihn ein
            // spaeteres Dokument nicht erneut auffuehrt.
            if (! empty($kfz['extras'])) {
                $vehProposed['extras'] = array_values(array_unique(
                    array_merge($veh->extras ?? [], $kfz['extras'])
                ));
            }
            // Feste Fahrzeug-Identitaets-/Stammfelder nur ERGAENZEN, wenn leer -
            // eine abweichende Schreibweise (z.B. "S-AB 1234" vs "S-AB1234")
            // ist keine echte Aenderung und darf den Bestand nicht ueberschreiben.
            foreach (['license_plate', 'vin', 'hsn', 'tsn', 'manufacturer', 'model', 'first_registration', 'acquisition_date', 'power_kw', 'fuel_type', 'transmission', 'color', 'initial_mileage'] as $static) {
                if (filled($veh->{$static})) {
                    unset($vehProposed[$static]);
                }
            }
            $changed = array_merge($changed, $recorder->apply($contract, $veh, $vehProposed, $this->vehicleRevisionSpec(), $ctx));
        }

        // ---- Energie-Detaildaten (Strom / Gas) ----------------------------
        if (in_array($contract->type, Contract::ENERGY_TYPES, true) && $energie !== []) {
            $en = $contract->energyDetail
                ?: ContractEnergyDetail::create(['contract_id' => $contract->id]);

            $enProposed = [
                'tariff' => $energie['tariff'] ?? null,
                'consumption_kwh' => $energie['consumption_kwh'] ?? null,
                'meter_number' => $energie['meter_number'] ?? null,
                'malo_id' => $energie['malo_id'] ?? null,
                'meter_reading' => $energie['meter_reading'] ?? null,
                'customer_number' => $energie['customer_number'] ?? null,
                'grid_operator' => $energie['grid_operator'] ?? null,
                'working_price' => $energie['working_price'] ?? null,
                'base_price' => $energie['base_price'] ?? null,
                'payment_amount' => $ins['premium_amount'] ?? null,
                'payment_interval' => $ins['premium_interval'] ?? null,
                'previous_provider' => $energie['previous_provider'] ?? null,
                'previous_customer_number' => $energie['previous_customer_number'] ?? null,
            ];
            // Physische Zaehler-Identitaet nur ergaenzen, wenn leer (nie eine
            // bestehende MaLo-ID/Zaehlernummer durch eine Schreibvariante ersetzen).
            foreach (['malo_id', 'meter_number'] as $static) {
                if (filled($en->{$static})) {
                    unset($enProposed[$static]);
                }
            }
            $changed = array_merge($changed, $recorder->apply($contract, $en, $enProposed, $this->energyRevisionSpec(), $ctx));
        }

        // ---- Internet-Detaildaten (DSL / Internet) ------------------------
        $internet = $data['internet'] ?? [];
        if ($contract->type === 'internet' && $internet !== []) {
            $net = $contract->internetDetail
                ?: ContractInternetDetail::create(['contract_id' => $contract->id]);

            $netProposed = [
                'tariff' => $internet['tariff'] ?? null,
                'speed' => $internet['speed'] ?? null,
                'upload_speed' => $internet['upload_speed'] ?? null,
                'price_initial' => $internet['price_initial'] ?? null,
                'price_initial_months' => $internet['price_initial_months'] ?? null,
                'price_regular' => $internet['price_regular'] ?? null,
                'router_name' => $internet['router_name'] ?? null,
                'router_price' => $internet['router_price'] ?? null,
                'bonus_amount' => $internet['bonus_amount'] ?? null,
                'voucher_amount' => $internet['voucher_amount'] ?? null,
                'setup_fee' => $internet['setup_fee'] ?? null,
                'shipping_fee' => $internet['shipping_fee'] ?? null,
                'min_duration_months' => $internet['min_duration_months'] ?? null,
            ];
            // has_router nur ergaenzen, wenn im Dokument gesetzt (true) - ein
            // fehlender Router-Block soll ein bereits erfasstes "mit Router"
            // nicht auf false zuruecksetzen.
            if (! empty($internet['has_router'])) {
                $netProposed['has_router'] = true;
            }
            $changed = array_merge($changed, $recorder->apply($contract, $net, $netProposed, $this->internetRevisionSpec(), $ctx));
        }

        // Dokument mit dem (aktualisierten) Vertrag verknuepfen.
        if (! $document->contract_id) {
            $document->contract_id = $contract->id;
            $document->save();
        }

        ActivityLog::create([
            'user_id' => $byUserId,
            'action' => $bestaetigt ? 'contract_confirmed_from_document' : 'contract_updated_from_document',
            'entity_type' => 'contract',
            'entity_id' => $contract->id,
            'meta' => json_encode([
                'document_id' => (string) $document->id,
                'customer_id' => (string) $customer->id,
                'changed_fields' => $changed,
                'batch_id' => $ctx['batch_id'],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        // Aus einem Antrag ist ein bestaetigter Vertrag geworden: Betreuer
        // informieren (der Vorgang laeuft automatisch, soll aber sichtbar
        // sein) und den Vertragsverlauf fortschreiben.
        if ($bestaetigt) {
            $this->notifyContractConfirmed($contract, $customer, $document, $changed);
        }

        return $contract;
    }

    /**
     * Glocken-Hinweis + Verlaufseintrag, wenn eine Vertragsbestaetigung einen
     * offenen Auftrag vervollstaendigt hat. Fehler duerfen die Uebernahme nie
     * blockieren - die Daten sind zu dem Zeitpunkt bereits gespeichert.
     *
     * @param list<string> $changed
     */
    private function notifyContractConfirmed(Contract $contract, Customer $customer, Document $document, array $changed): void
    {
        try {
            // Vertragsverlauf: KEIN zweiter Eintrag fuer denselben Vertrag
            // (das waere nur Rauschen). Stattdessen bekommt der vorhandene
            // Eintrag den jetzt bestaetigten Beginn, falls er beim Auftrag noch
            // offen war ("schnellstmoeglich").
            if (filled($contract->start_date)) {
                ContractHistory::where('contract_id', $contract->id)
                    ->whereNull('effective_from')
                    ->update(['effective_from' => $contract->start_date]);
            }

            $recipients = $customer->betreuer()->get();
            if ($recipients->isEmpty()) {
                $recipients = User::whereIn('role', ['admin', 'manager'])->where('is_active', true)->get();
            }
            $name = $customer->user?->name ?? $customer->customer_number;
            Notify::pushMany($recipients->pluck('id'), [
                'type' => NotificationService::TYPE_DOCUMENT,
                'title' => 'Vertragsbestätigung übernommen: '.$contract->typeLabel()
                    .($contract->insurer ? ' ('.$contract->insurer.')' : ''),
                'body' => 'Der Auftrag von '.$name.' wurde durch die Vertragsbestätigung ergänzt'
                    .($contract->contract_number ? ' - Vertragsnummer '.$contract->contract_number : '')
                    .'. Ergänzte/aktualisierte Angaben: '.count(array_diff($changed, ['stage'])).'.',
                'link' => route('admin.contract.edit', $contract->id),
                'dedup_key' => 'contract-confirmed-'.$contract->id.'-'.$document->id,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Anzeige-Spezifikation (Label + Formatter) der Vertragsstammfelder. */
    private function contractRevisionSpec(): array
    {
        return [
            'insurer' => ['label' => 'Versicherer'],
            'contract_number' => ['label' => 'Vertragsnummer'],
            'reference_number' => ['label' => 'Referenz-/Vorgangsnummer'],
            'start_date' => ['label' => 'Vertragsbeginn', 'format' => [$this, 'fmtDate']],
            'end_date' => ['label' => 'Vertragsende', 'format' => [$this, 'fmtDate']],
            'premium_amount' => ['label' => 'Beitrag', 'format' => [$this, 'fmtEuro']],
            'premium_interval' => ['label' => 'Zahlweise', 'format' => [$this, 'fmtInterval']],
            'stage' => ['label' => 'Vertragsstufe', 'format' => [$this, 'fmtStage']],
        ];
    }

    /** Anzeige-Spezifikation der Fahrzeug-Detailfelder. */
    private function vehicleRevisionSpec(): array
    {
        return [
            'license_plate' => ['label' => 'Kennzeichen'],
            'vin' => ['label' => 'FIN'],
            'hsn' => ['label' => 'HSN'],
            'tsn' => ['label' => 'TSN'],
            'manufacturer' => ['label' => 'Hersteller'],
            'model' => ['label' => 'Modell'],
            'first_registration' => ['label' => 'Erstzulassung', 'format' => [$this, 'fmtDate']],
            'acquisition_date' => ['label' => 'Zulassung auf Halter', 'format' => [$this, 'fmtDate']],
            'power_kw' => ['label' => 'Leistung (kW)'],
            'fuel_type' => ['label' => 'Kraftstoff'],
            'transmission' => ['label' => 'Getriebe'],
            'color' => ['label' => 'Farbe'],
            'initial_mileage' => ['label' => 'Kilometerstand bei Beginn', 'format' => [$this, 'fmtKm']],
            'has_teilkasko' => ['label' => 'Teilkasko'],
            'teilkasko_deductible' => ['label' => 'SB Teilkasko', 'format' => [$this, 'fmtDeductible']],
            'has_vollkasko' => ['label' => 'Vollkasko'],
            'vollkasko_deductible' => ['label' => 'SB Vollkasko', 'format' => [$this, 'fmtDeductible']],
            'holder_type' => ['label' => 'Halter'],
            'annual_mileage' => ['label' => 'Jahresfahrleistung', 'format' => [$this, 'fmtKm']],
            'sf_liability_class' => ['label' => 'SF-Klasse Haftpflicht'],
            'sf_comprehensive_class' => ['label' => 'SF-Klasse Vollkasko'],
            'previous_insurer' => ['label' => 'Vorversicherer'],
            'previous_contract_number' => ['label' => 'Vertragsnummer Vorversicherer'],
            'extras' => ['label' => 'Zusatzleistungen', 'format' => [$this, 'fmtExtras']],
        ];
    }

    /** Anzeige-Spezifikation der Energie-Detailfelder. */
    private function energyRevisionSpec(): array
    {
        return [
            'tariff' => ['label' => 'Tarif'],
            'consumption_kwh' => ['label' => 'Verbrauch', 'format' => [$this, 'fmtKwh']],
            'meter_number' => ['label' => 'Zaehlernummer'],
            'malo_id' => ['label' => 'MaLo-ID'],
            'meter_reading' => ['label' => 'Zaehlerstand'],
            'customer_number' => ['label' => 'Kundennummer (Anbieter)'],
            'grid_operator' => ['label' => 'Netzbetreiber'],
            'working_price' => ['label' => 'Arbeitspreis', 'format' => [$this, 'fmtCent']],
            'base_price' => ['label' => 'Grundpreis', 'format' => [$this, 'fmtEuroMonth']],
            'payment_amount' => ['label' => 'Abschlag', 'format' => [$this, 'fmtEuro']],
            'payment_interval' => ['label' => 'Zahlweise Abschlag', 'format' => [$this, 'fmtInterval']],
            'previous_provider' => ['label' => 'Vorversorger'],
            'previous_customer_number' => ['label' => 'Kundennummer Vorversorger'],
        ];
    }

    /** Anzeige-Spezifikation der Internet-/DSL-Detailfelder. */
    private function internetRevisionSpec(): array
    {
        return [
            'tariff' => ['label' => 'Tarif'],
            'speed' => ['label' => 'Geschwindigkeit'],
            'upload_speed' => ['label' => 'Upload'],
            'price_initial' => ['label' => 'Aktionspreis', 'format' => [$this, 'fmtEuro']],
            'price_initial_months' => ['label' => 'Aktion (Monate)'],
            'price_regular' => ['label' => 'Preis danach', 'format' => [$this, 'fmtEuro']],
            'has_router' => ['label' => 'Router'],
            'router_name' => ['label' => 'Router-Modell'],
            'router_price' => ['label' => 'Router-Aufpreis', 'format' => [$this, 'fmtEuro']],
            'bonus_amount' => ['label' => 'Bonus/Cashback', 'format' => [$this, 'fmtEuro']],
            'voucher_amount' => ['label' => 'Gutschein', 'format' => [$this, 'fmtEuro']],
            'setup_fee' => ['label' => 'Bereitstellungsgebuehr (einmalig)', 'format' => [$this, 'fmtEuro']],
            'shipping_fee' => ['label' => 'Versandkosten (einmalig)', 'format' => [$this, 'fmtEuro']],
            'min_duration_months' => ['label' => 'Mindestlaufzeit (Monate)'],
        ];
    }

    public function fmtEuro($v): string
    {
        return number_format((float) $v, 2, ',', '.').' €';
    }

    public function fmtDate($v): string
    {
        try {
            return Carbon::parse($v)->format('d.m.Y');
        } catch (\Throwable) {
            return (string) $v;
        }
    }

    public function fmtInterval($v): string
    {
        return Contract::PREMIUM_INTERVALS[$v]['label'] ?? (string) $v;
    }

    /** Vertragsstufe fuer die Version History ("Antrag" -> "Vertrag bestätigt"). */
    public function fmtStage($v): string
    {
        return Contract::STAGE_LABELS[$v] ?? (string) $v;
    }

    public function fmtCent($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',').' ct/kWh';
    }

    public function fmtEuroMonth($v): string
    {
        return number_format((float) $v, 2, ',', '.').' €/Monat';
    }

    public function fmtDeductible($v): string
    {
        return ContractVehicleDetail::deductibleLabel((int) $v);
    }

    public function fmtKm($v): string
    {
        return number_format((int) $v, 0, ',', '.').' km';
    }

    public function fmtKwh($v): string
    {
        return number_format((int) $v, 0, ',', '.').' kWh';
    }

    public function fmtExtras($v): string
    {
        $keys = (array) $v;
        $labels = array_values(array_intersect_key(ContractVehicleDetail::EXTRAS, array_flip($keys)));
        return implode(', ', $labels ?: $keys);
    }
}
