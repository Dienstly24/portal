<?php

namespace App\Services\Health;

use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use App\Support\FamilienName;
use App\Support\Krankenversichertennummer;
use Carbon\CarbonImmutable;

/**
 * Erkennt in den Analyse-Ergebnissen eines Dokument-Vorgangs (Buendel aus
 * Gesundheitskarten, Ausweisen, Aufenthaltstiteln, Arbeitsvertrag,
 * Gehaltsabrechnung, Mitgliedsbescheinigung) die beteiligten PERSONEN einer
 * Familie - und macht VORSCHLAEGE. Er entscheidet nichts: wer
 * hauptversichert ist, welche Beziehung und welcher Status gilt, legt der
 * Mitarbeiter in der Pruefmaske fest.
 *
 * Quellen je Dokument: data.person (Hauptperson), data.personen (weitere
 * Personen, z.B. mehrere Karten auf einem Foto) und data.weitere_karten
 * (zweite Karte auf derselben Seite, z.B. Aufenthaltstitel + Gesundheits-
 * karte).
 *
 * ZUSAMMENGEFUEHRT wird eine Person ueber (in dieser Reihenfolge) dieselbe
 * Versichertennummer, denselben Namen, denselben Familiennamen mit
 * aehnlichem Vornamen (OCR: "Jako" / "Jakoo") - NIE, wenn
 * Geburtsdatum oder Versichertennummer widersprechen. Ein Wert wird nie von
 * einer Person auf eine andere uebertragen; die Versichertennummer gehoert
 * immer nur der Karte, auf der sie steht.
 *
 * HAUPTVERSICHERT (Betreiber-Vorgabe 04.12.2026): frueher wurde "der
 * aelteste Mann" vorgeschlagen - im gemeldeten Fall war das der VIERJAEHRIGE
 * Sohn, weil der Vater auf seiner Karte nicht als Mann erkannt war. Jetzt
 * gibt es einen Vorschlag NUR mit Beleg: ein Arbeitsvertrag, eine
 * Gehaltsabrechnung oder eine Mitgliedsbescheinigung dieser Person. Eine
 * eigene Versichertennummer ist KEIN Beleg (Familienversicherte haben auch
 * eine), "Erwerbstaetigkeit erlaubt" im Aufenthaltstitel ebenso wenig, und
 * die Reihenfolge der Namen nie. Ohne Beleg - oder mit mehreren Belegten -
 * waehlt der Mitarbeiter.
 */
class FamilyBundleService
{
    /** Ab diesem Alter gilt eine Person nicht mehr als Kind (Vorschlag). */
    public const VOLLJAEHRIG = 18;

    /** Dokumenttypen, die eine eigene Beschaeftigung bzw. Mitgliedschaft belegen. */
    public const BELEGE = [
        'arbeitsvertrag' => 'Arbeitsvertrag',
        'gehaltsabrechnung' => 'Gehaltsabrechnung',
        'mitgliedsbescheinigung' => 'Mitgliedsbescheinigung',
        'arbeitgeberbescheinigung' => 'Arbeitgeberbescheinigung',
    ];

    /** Urkunden, die eine BEZIEHUNG belegen (statt sie aus dem Alter zu raten). */
    public const BEZIEHUNGS_BELEGE = [
        'heiratsurkunde' => 'Heiratsurkunde',
        'geburtsurkunde' => 'Geburtsurkunde',
    ];

    private const FELDER = ['first_name', 'last_name', 'birth_date', 'gender', 'health_insurance_number',
        'street', 'house_number', 'zip', 'city', 'nationality'];

    /**
     * @param iterable<Document> $documents
     * @return list<array<string,mixed>> Personen mit first_name, last_name,
     *         birth_date?, gender?, health_insurance_number?, company?,
     *         alter?, ist_kind, beleg?, quellen, hinweise, anschrift?
     */
    public function detectPersons(iterable $documents): array
    {
        $persons = [];

        foreach ($documents as $doc) {
            $data = $doc->ai_extracted ?? [];
            if (! is_array($data)) {
                continue;
            }
            $typ = (string) ($doc->ai_type ?? '');
            $quelle = $this->quellenName($typ);

            foreach ($this->kandidaten($data, $typ) as [$kandidat, $kasse, $kartenQuelle, $istHaupt]) {
                // Ein Beleg gilt nur fuer die HAUPTPERSON des Belegs (der
                // Arbeitnehmer), nie fuer weitere Personen darin.
                $beleg = $istHaupt ? (self::BELEGE[$typ] ?? null) : null;
                $this->aufnehmen($persons, $kandidat, $kasse, $kartenQuelle ?? $quelle, $beleg, (string) $doc->id, $istHaupt);
            }
        }

        foreach ($persons as &$p) {
            $p = $this->vervollstaendigen($p);
        }
        unset($p);

        // Deterministische Reihenfolge (Vorname, Familienname): UI und
        // Server muessen dieselben Indizes sehen, unabhaengig von der
        // Lade-Reihenfolge der Dokumente.
        usort($persons, fn ($a, $b) => strcmp($this->nameKey($a), $this->nameKey($b)));

        return array_map(fn ($p) => array_filter($p, fn ($v) => $v !== null), $persons);
    }

    /**
     * Vorschlag, wer hauptversichert ist - oder null, wenn es keinen Beleg
     * gibt bzw. mehrere Personen belegt sind (dann waehlt der Mitarbeiter).
     *
     * @param list<array<string,mixed>> $persons
     */
    public function suggestHauptIndex(array $persons): ?int
    {
        return $this->vorschlag($persons)['haupt_index'];
    }

    /**
     * Vorschlag fuer die Pruefmaske: Hauptperson (oder null), Beziehung und
     * Status je Person sowie Warnungen. Alles ist VORAUSWAHL.
     *
     * @param list<array<string,mixed>> $persons
     * @param list<array{von:int,zu:int,art:string,beleg:string}> $beziehungen aus beziehungen()
     * @return array{haupt_index: ?int, warnungen: list<string>, beziehung: array<int,string>, status: array<int,string>, beziehung_beleg: array<int,string>}
     */
    public function vorschlag(array $persons, array $beziehungen = []): array
    {
        $belegt = [];
        foreach ($persons as $i => $p) {
            if (! empty($p['beleg']) && empty($p['ist_kind'])) {
                $belegt[] = $i;
            }
        }

        $warnungen = [];
        $haupt = null;
        if (count($belegt) === 1) {
            $haupt = $belegt[0];
        } elseif (count($belegt) > 1) {
            $warnungen[] = 'Mehrere Personen haben eine eigene Beschaeftigung bzw. Mitgliedschaft ('
                .implode(', ', array_map(fn ($i) => $this->anzeigename($persons[$i]), $belegt))
                .'). Bitte die hauptversicherte Person auswaehlen - jede beschaeftigte Person ist in der Regel selbst Mitglied.';
        } else {
            $warnungen[] = 'Kein Arbeitsvertrag, keine Gehaltsabrechnung und keine Mitgliedsbescheinigung im Vorgang - '
                .'die hauptversicherte Person laesst sich nicht belegen. Bitte auswaehlen.';
        }

        $beziehung = [];
        $status = [];
        $hauptPerson = $haupt !== null ? $persons[$haupt] : null;
        $erwachsene = count(array_filter($persons, fn ($p) => empty($p['ist_kind'])));
        $belegtDurch = [];
        foreach ($persons as $i => $p) {
            if ($i === $haupt) {
                continue;
            }
            // BELEGTE Beziehung (Heirats-/Geburtsurkunde) schlaegt jede
            // Ableitung aus Alter und Anzahl der Erwachsenen.
            $urkunde = $haupt !== null ? $this->belegteBeziehung($beziehungen, $haupt, $i, $p) : null;
            if ($urkunde !== null) {
                [$beziehung[$i], $belegtDurch[$i], $warnung] = $urkunde;
                $status[$i] = ! empty($p['beleg']) && empty($p['ist_kind']) ? 'mitglied' : 'familienversichert';
                if ($warnung !== null) {
                    $warnungen[] = $warnung;
                }
                if (! empty($p['ist_kind']) && ($p['alter'] ?? 0) >= 16) {
                    $warnungen[] = $this->anzeigename($p).' ist '.$p['alter'].' Jahre alt - eigene Beschaeftigung/Ausbildung und Einkommensgrenze pruefen.';
                }
                if (empty($p['birth_date'])) {
                    $warnungen[] = 'Geburtsdatum von '.$this->anzeigename($p).' fehlt - bitte nachtragen.';
                }

                continue;
            }
            if (! empty($p['ist_kind'])) {
                $beziehung[$i] = 'Kind';
                $status[$i] = 'familienversichert';
                if (($p['alter'] ?? 0) >= 16) {
                    $warnungen[] = $this->anzeigename($p).' ist '.$p['alter'].' Jahre alt - eigene Beschaeftigung/Ausbildung und Einkommensgrenze pruefen.';
                }
            } else {
                // Ehepartner nur als Vorschlag fuer den EINZIGEN weiteren
                // Erwachsenen - und nie bei bekannt gleichem Geschlecht
                // (dann waehlt der Mitarbeiter "Lebenspartner" selbst).
                $gleichesGeschlecht = $hauptPerson !== null && ! empty($p['gender']) && ! empty($hauptPerson['gender'])
                    && $p['gender'] === $hauptPerson['gender'];
                $beziehung[$i] = $hauptPerson !== null && $erwachsene === 2 && ! $gleichesGeschlecht ? 'Ehepartner' : 'Sonstig';
                $status[$i] = ! empty($p['beleg']) ? 'mitglied' : 'familienversichert';
            }
            if (! empty($p['beleg']) && ! empty($p['ist_kind'])) {
                $warnungen[] = $this->anzeigename($p).' ist minderjaehrig, hat aber einen '.$p['beleg'].' - eigene Mitgliedschaft pruefen.';
                $status[$i] = 'mitglied';
            }
            if (empty($p['birth_date'])) {
                $warnungen[] = 'Geburtsdatum von '.$this->anzeigename($p).' fehlt - Beziehung bitte pruefen.';
            }
        }

        return ['haupt_index' => $haupt, 'warnungen' => $warnungen, 'beziehung' => $beziehung, 'status' => $status, 'beziehung_beleg' => $belegtDurch];
    }

    /**
     * Beziehungen, die eine URKUNDE im Vorgang belegt: Heiratsurkunde
     * (Ehepartner) und Geburtsurkunde (Mutter/Vater -> Kind). Indizes wie in
     * $persons (Ergebnis von detectPersons fuer dieselben Dokumente).
     *
     * @param iterable<Document> $documents
     * @param list<array<string,mixed>> $persons
     * @return list<array{von:int,zu:int,art:string,beleg:string}>
     */
    public function beziehungen(iterable $documents, array $persons): array
    {
        $out = [];
        foreach ($documents as $doc) {
            $typ = (string) ($doc->ai_type ?? '');
            $data = $doc->getAttribute('ai_extracted');
            if (! isset(self::BEZIEHUNGS_BELEGE[$typ]) || ! is_array($data) || ! is_array($data['person'] ?? null)) {
                continue;
            }
            $haupt = $this->indexVon($persons, $data['person']);
            foreach ((array) ($data['personen'] ?? []) as $weitere) {
                if (! is_array($weitere)) {
                    continue;
                }
                $andere = $this->indexVon($persons, $weitere);
                if ($haupt === null || $andere === null || $haupt === $andere) {
                    continue;
                }
                $rolle = (string) ($weitere['relation'] ?? '');
                if ($typ === 'heiratsurkunde' && $rolle === 'ehepartner') {
                    $out[] = ['von' => $haupt, 'zu' => $andere, 'art' => 'ehe', 'beleg' => self::BEZIEHUNGS_BELEGE[$typ]];
                } elseif ($typ === 'geburtsurkunde' && in_array($rolle, ['mutter', 'vater'], true)) {
                    // Elternteil -> Kind (die Hauptperson der Urkunde).
                    $out[] = ['von' => $andere, 'zu' => $haupt, 'art' => 'eltern', 'beleg' => self::BEZIEHUNGS_BELEGE[$typ]];
                }
            }
        }

        return $out;
    }

    /**
     * Beziehung zwischen Hauptperson und Person $i laut Urkunde.
     *
     * @param list<array{von:int,zu:int,art:string,beleg:string}> $beziehungen
     * @param array<string,mixed> $p
     * @return array{0:string,1:string,2:?string}|null [Beziehung, Beleg, Warnung]
     */
    private function belegteBeziehung(array $beziehungen, int $haupt, int $i, array $p): ?array
    {
        $ehe = fn (int $a, int $b) => collect($beziehungen)->first(fn ($r) => $r['art'] === 'ehe'
            && (($r['von'] === $a && $r['zu'] === $b) || ($r['von'] === $b && $r['zu'] === $a)));
        $elternVon = fn (int $kind) => collect($beziehungen)->where('art', 'eltern')->where('zu', $kind);

        if (($r = $ehe($haupt, $i)) !== null) {
            return ['Ehepartner', 'laut '.$r['beleg'], null];
        }
        $eltern = $elternVon($i);
        if ($eltern->isEmpty()) {
            return null;
        }
        if (($r = $eltern->firstWhere('von', $haupt)) !== null) {
            return ['Kind', 'laut '.$r['beleg'], null];
        }
        // Die Urkunde nennt die Eltern - die Hauptperson ist nicht darunter.
        $partner = collect($beziehungen)->where('art', 'ehe')
            ->map(fn ($r) => $r['von'] === $haupt ? $r['zu'] : ($r['zu'] === $haupt ? $r['von'] : null))
            ->filter(fn ($v) => $v !== null)->all();
        if ($eltern->contains(fn ($r) => in_array($r['von'], $partner, true))) {
            return ['Stiefkind', 'laut Geburts- und Heiratsurkunde',
                'Laut Geburtsurkunde ist '.$this->anzeigename($p).' nicht das Kind der Hauptperson, sondern des Ehepartners - Stiefkind bitte bestaetigen.'];
        }

        return ['Sonstig', 'laut Geburtsurkunde',
            'Laut Geburtsurkunde ist die Hauptperson nicht Elternteil von '.$this->anzeigename($p).' - Beziehung bitte pruefen.'];
    }

    /**
     * @param list<array<string,mixed>> $persons
     * @param array<string,mixed> $kandidat
     */
    private function indexVon(array $persons, array $kandidat): ?int
    {
        if ($this->nameKey($kandidat) === '') {
            return null;
        }
        foreach ($persons as $i => $p) {
            if ($this->dieselbePerson($p, $kandidat)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Bestandsabgleich je Person gegen die Kunden, die der Mitarbeiter sehen
     * darf: Name 40, Geburtsdatum 30, Anschrift 20, E-Mail 10 Punkte. Ab 70
     * Punkten erscheint die Akte als moegliche Dublette - zugeordnet wird
     * nie automatisch.
     *
     * @param list<array<string,mixed>> $persons
     * @return array<int, list<array{id: string, name: string, nummer: ?string, punkte: int, gruende: list<string>}>>
     */
    public function bestandPruefen(array $persons, User $user): array
    {
        $treffer = [];
        foreach ($persons as $i => $p) {
            $nachname = trim((string) ($p['last_name'] ?? ''));
            $kern = FamilienName::kern($nachname);
            if (mb_strlen($kern) < 3) {
                continue;
            }
            // Der Name steht am Benutzerkonto der Akte, nicht am Kunden.
            $kandidaten = Customer::query()
                ->with('user:id,name')
                ->visibleTo($user)
                ->where(function ($q) use ($kern, $p) {
                    $q->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($kern, '%_\\').'%'));
                    if (! empty($p['birth_date'])) {
                        $q->orWhereDate('birth_date', $p['birth_date']);
                    }
                })
                ->limit(50)
                ->get();

            foreach ($kandidaten as $c) {
                $punkte = 0;
                $gruende = [];
                $voller = trim((string) $c->user?->name);
                $vorname = (string) (preg_split('/\s+/u', $voller)[0] ?? '');
                if (FamilienName::gleich($nachname, $voller) && $this->vornameAehnlich((string) ($p['first_name'] ?? ''), $vorname)) {
                    $punkte += 40;
                    $gruende[] = 'Name';
                }
                if (! empty($p['birth_date']) && $c->birth_date !== null
                    && CarbonImmutable::parse((string) $c->birth_date)->toDateString() === $p['birth_date']) {
                    $punkte += 30;
                    $gruende[] = 'Geburtsdatum';
                }
                if (! empty($p['zip']) && (string) $c->address_zip === (string) $p['zip']) {
                    $punkte += ! empty($p['street']) && FamilienName::gleich((string) $p['street'], (string) $c->address_street) ? 20 : 10;
                    $gruende[] = 'Anschrift';
                }
                if ($punkte >= 70) {
                    $treffer[$i][] = [
                        'id' => (string) $c->id,
                        'name' => $voller,
                        'nummer' => $c->customer_number,
                        'punkte' => min(100, $punkte),
                        'gruende' => $gruende,
                    ];
                }
            }
            if (isset($treffer[$i])) {
                usort($treffer[$i], fn ($a, $b) => $b['punkte'] <=> $a['punkte']);
                $treffer[$i] = array_slice($treffer[$i], 0, 3);
            }
        }

        return $treffer;
    }

    /**
     * Kandidaten eines Dokuments: [Personendaten, Kasse, Quelle].
     *
     * @param array<string,mixed> $data
     * @return list<array{0: array<string,mixed>, 1: ?string, 2: ?string, 3: bool}>
     */
    private function kandidaten(array $data, string $typ): array
    {
        $out = [];
        $kasse = $data['gesundheit']['health_insurance_company'] ?? null;
        if (! empty($data['person']) && is_array($data['person'])) {
            $main = $data['person'];
            if (! empty($data['gesundheit']['health_insurance_number'])) {
                $main['health_insurance_number'] = $data['gesundheit']['health_insurance_number'];
            }
            $out[] = [$main, $kasse, null, true];
        }
        foreach (($data['personen'] ?? []) as $extra) {
            if (is_array($extra)) {
                // Weitere Karten auf demselben Foto: die Kasse der Aufnahme
                // gilt nur bei Gesundheitskarten (dort sind es Karten
                // derselben Familie); andere Dokumente nennen keine Kasse.
                $out[] = [$extra, $typ === 'gesundheitskarte' ? ($extra['health_insurance_company'] ?? $kasse) : null, null, false];
            }
        }
        foreach (($data['weitere_karten'] ?? []) as $karte) {
            if (is_array($karte['person'] ?? null)) {
                $person = $karte['person'];
                if (! empty($karte['gesundheit']['health_insurance_number'])) {
                    $person['health_insurance_number'] = $karte['gesundheit']['health_insurance_number'];
                }
                $out[] = [$person, $karte['gesundheit']['health_insurance_company'] ?? null, $this->quellenName((string) ($karte['type'] ?? '')), false];
            }
        }

        return $out;
    }

    /**
     * Kandidat in die Personenliste aufnehmen bzw. mit einer vorhandenen
     * Person zusammenfuehren.
     *
     * @param array<int, array<string,mixed>> $persons
     * @param array<string,mixed> $kandidat
     */
    private function aufnehmen(array &$persons, array $kandidat, ?string $kasse, string $quelle, ?string $beleg, string $dokumentId = '', bool $istHaupt = false): void
    {
        if ($this->nameKey($kandidat) === '') {
            return;
        }
        $ziel = null;
        foreach ($persons as $i => $p) {
            if ($this->dieselbePerson($p, $kandidat)) {
                $ziel = $i;
                break;
            }
        }
        if ($ziel === null) {
            $persons[] = array_fill_keys([...self::FELDER, 'company', 'beleg'], null)
                + ['quellen' => [], 'hinweise' => [], 'dokumente' => [], 'eigene_dokumente' => [], 'widersprueche' => []];
            $ziel = array_key_last($persons);
        }

        $p = &$persons[$ziel];
        foreach (self::FELDER as $feld) {
            $neu = $kandidat[$feld] ?? null;
            if (blank($neu)) {
                continue;
            }
            if (blank($p[$feld])) {
                $p[$feld] = $neu;
            } elseif ($feld === 'first_name' && mb_strlen((string) $neu) > mb_strlen((string) $p[$feld])
                && $this->vornameAehnlich((string) $p[$feld], (string) $neu)) {
                // "Jako" (verlesen) gegen "Jakoo": die vollstaendigere
                // Lesung gewinnt.
                $p[$feld] = $neu;
            } elseif (in_array($feld, ['birth_date', 'gender', 'nationality'], true) && $p[$feld] !== $neu) {
                $p['hinweise'][] = 'Widerspruechliche Angabe '.$feld.': '.$p[$feld].' / '.$neu.' - bitte pruefen.';
                // Strukturiert fuer die Feld-Herkunft (Phase 3c): der
                // abweichende Wert und das Dokument, das ihn nennt.
                $p['widersprueche'][$feld] ??= ['wert' => (string) $neu, 'dokument' => $dokumentId];
            }
        }
        if (blank($p['company']) && filled($kasse)) {
            $p['company'] = $kasse;
        }
        if ($beleg !== null) {
            $p['beleg'] ??= $beleg;
        }
        if (! in_array($quelle, $p['quellen'], true)) {
            $p['quellen'][] = $quelle;
        }
        // Welche Dokumente nennen die Person - und in welchen ist sie die
        // HAUPTperson (ihr Ausweis, ihre Karte, ihre Abrechnung)? Daraus
        // entsteht die Zuordnung Dokument -> Familienmitglied.
        if ($dokumentId !== '' && ! in_array($dokumentId, $p['dokumente'], true)) {
            $p['dokumente'][] = $dokumentId;
        }
        if ($dokumentId !== '' && $istHaupt && ! in_array($dokumentId, $p['eigene_dokumente'], true)) {
            $p['eigene_dokumente'][] = $dokumentId;
        }
        unset($p);
    }

    /**
     * Dieselbe Person? Versichertennummer > Name > Familienname + aehnlicher
     * Vorname. Ein Widerspruch in Geburtsdatum oder Versichertennummer
     * trennt immer.
     *
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b
     */
    private function dieselbePerson(array $a, array $b): bool
    {
        $kvA = $a['health_insurance_number'] ?? null;
        $kvB = $b['health_insurance_number'] ?? null;
        if (filled($kvA) && filled($kvB)) {
            if ($kvA === $kvB) {
                return true;
            }
            if (Krankenversichertennummer::gueltig($kvA) && Krankenversichertennummer::gueltig($kvB)) {
                return false;
            }
        }
        if (filled($a['birth_date'] ?? null) && filled($b['birth_date'] ?? null) && $a['birth_date'] !== $b['birth_date']) {
            return false;
        }
        if ($this->nameKey($a) === $this->nameKey($b)) {
            return true;
        }

        if (! $this->vornameAehnlich((string) ($a['first_name'] ?? ''), (string) ($b['first_name'] ?? ''))) {
            return false;
        }
        if (FamilienName::gleich($a['last_name'] ?? null, $b['last_name'] ?? null)) {
            return true;
        }

        // Familienname auf einer Karte nicht gelesen: nur mit GLEICHEM
        // Geburtsdatum dieselbe Person - nie allein ueber den Vornamen.
        return (blank($a['last_name'] ?? null) || blank($b['last_name'] ?? null))
            && filled($a['birth_date'] ?? null) && ($a['birth_date'] === ($b['birth_date'] ?? null));
    }

    /** "Jako" ~ "Jakoo", "Mohamed" ~ "Mohammed" - hoechstens 2 Zeichen Abstand, Anfang gleich. */
    private function vornameAehnlich(string $a, string $b): bool
    {
        $na = $this->norm($a);
        $nb = $this->norm($b);
        if ($na === '' || $nb === '') {
            return false;
        }
        if ($na === $nb) {
            return true;
        }

        return mb_strlen($na) >= 4 && mb_substr($na, 0, 3) === mb_substr($nb, 0, 3) && levenshtein($na, $nb) <= 2;
    }

    /**
     * Abgeleitete Angaben: Alter, Kind, Anschrift, Pruefung der
     * Versichertennummer.
     *
     * @param array<string,mixed> $p
     * @return array<string,mixed>
     */
    private function vervollstaendigen(array $p): array
    {
        $p['alter'] = null;
        if (! empty($p['birth_date'])) {
            try {
                $p['alter'] = CarbonImmutable::parse($p['birth_date'])->age;
            } catch (\Throwable) {
                $p['alter'] = null;
            }
        }
        $p['ist_kind'] = $p['alter'] !== null && $p['alter'] < self::VOLLJAEHRIG;

        $anschrift = trim(trim(($p['street'] ?? '').' '.($p['house_number'] ?? '')).', '.trim(($p['zip'] ?? '').' '.($p['city'] ?? '')), ', ');
        $p['anschrift'] = $anschrift !== '' ? $anschrift : null;

        if (filled($p['health_insurance_number']) && ! Krankenversichertennummer::gueltig($p['health_insurance_number'])) {
            $p['hinweise'][] = 'Versichertennummer '.$p['health_insurance_number'].': Pruefziffer stimmt nicht - bitte mit der Karte vergleichen.';
        }
        $p['hinweise'] = array_values(array_unique($p['hinweise']));

        return $p;
    }

    private function quellenName(string $typ): string
    {
        return match ($typ) {
            'gesundheitskarte' => 'Gesundheitskarte',
            'aufenthaltstitel' => 'Aufenthaltstitel',
            'personalausweis' => 'Personalausweis',
            'reisepass' => 'Reisepass',
            'geburtsurkunde' => 'Geburtsurkunde',
            'familienversicherung' => 'Antrag Familienversicherung',
            'heiratsurkunde' => 'Heiratsurkunde',
            default => self::BELEGE[$typ] ?? ($typ !== '' ? ucfirst(str_replace('_', ' ', $typ)) : 'Dokument'),
        };
    }

    /** @param array<string,mixed> $p */
    private function anzeigename(array $p): string
    {
        return trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')) ?: 'Unbekannt';
    }

    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z]/', '', $s);
    }

    /** @param array<string,mixed> $person */
    private function nameKey(array $person): string
    {
        $name = mb_strtolower(trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')));
        $name = preg_replace('/[^a-zäöüß ]/u', '', $name) ?? $name;
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }
}
