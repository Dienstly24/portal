<?php

namespace App\Services\Gkv;

use App\Jobs\AnalyzeDocumentJob;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Ai\DocumentAnalyzer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Unterlagen eines GKV-Antrags (Abschnitt 28 C-G).
 *
 * - Jede hochgeladene Datei landet SOFORT in der zentralen Kundenakte
 *   (`documents`, privater Speicher) und ist zugleich per Verweis mit dem
 *   Antrag verknuepft (gkv_antrag_dokumente) - eine Ablage, kein Doppel.
 * - Eine bereits vorhandene Datei (gleicher Inhalt in derselben Akte) wird
 *   verknuepft statt ein zweites Mal gespeichert.
 * - Erkannte Inhalte (Texterkennung) sind nur VORSCHLAEGE: in die Angaben
 *   des Antrags kommt ein Wert erst, wenn ein Mensch ihn uebernimmt.
 * - Wer die Kundenakte nicht sehen darf, sieht und verwendet nur die Dateien,
 *   die er selbst hochgeladen hat (Abschnitt 29).
 * - Jeder Upload, jede Zuordnung, Pruefung, Ansicht und jedes Entfernen steht
 *   im Kundenzugriffslog und im Antragsverlauf.
 */
class GkvDokumentService
{
    /** Bis zu diesem Status lassen sich Unterlagen aendern - danach ist der Versand dokumentiert. */
    public const AENDERBAR_IN = ['entwurf', 'bereit', 'in_pruefung', 'genehmigt', 'versand_fehlgeschlagen'];

    public const MAX_BYTES = 15 * 1024 * 1024;

    /** Erkannte Felder (documents.ai_extracted) -> Felder der Erfassung. */
    public const ERKANNT = [
        'person.first_name' => 'vorname', 'person.last_name' => 'nachname', 'person.birth_date' => 'geburtsdatum',
        'person.birth_place' => 'geburtsort', 'person.nationality' => 'staatsangehoerigkeit',
        'person.street' => 'strasse', 'person.house_number' => 'hausnummer', 'person.zip' => 'plz', 'person.city' => 'ort',
        'person.email' => 'email', 'person.phone' => 'telefon', 'person.occupation' => 'beruf',
        'person.employer_name' => 'arbeitgeber', 'person.employer_address' => 'arbeitgeber_anschrift',
        'gesundheit.health_insurance_number' => 'versichertennummer', 'gesundheit.pension_number' => 'rentenversicherungsnummer',
        'bank.iban' => 'iban',
    ];

    public function __construct(private GkvAntragService $antraege)
    {
    }

    /**
     * @param  list<UploadedFile>  $dateien
     * @return list<GkvAntragDokument>
     */
    public function hochladen(GkvAntrag $antrag, User $user, array $dateien, ?string $typ = null): array
    {
        $this->darfAendern($antrag, $user);
        if ($dateien === []) {
            throw new GkvFehler('Bitte mindestens eine Datei auswählen.');
        }
        $typ = $typ !== null && isset(GkvUnterlagen::TYPEN[$typ]) ? $typ : null;
        // Erst ALLE Dateien pruefen, dann speichern - kein halber Upload.
        $geprueft = array_map(fn (UploadedFile $f) => $this->technischPruefen($f), $dateien);

        $ergebnis = [];
        foreach ($geprueft as [$datei, $inhalt, $ext]) {
            $ergebnis[] = DB::transaction(function () use ($antrag, $user, $datei, $inhalt, $ext, $typ) {
                $hash = hash('sha256', $inhalt);
                // Gleicher Inhalt in der Akte -> verknuepfen statt doppelt
                // ablegen. Ohne Akteneinsicht nur gegen die EIGENEN Uploads:
                // sonst verriete Name/Datum der gefundenen Datei, dass die
                // Person schon Unterlagen bei uns hat (Abschnitt 29).
                // Seit dem Folgeauftrag zu PR 456 zusaetzlich nur Dateien, die er
                // an DIESEM Antrag selbst angehaengt hatte: ein Treffer aus einem
                // frueheren Vorgang verriete die interne Zuordnung zum Bestand.
                $doc = Document::where('customer_id', $antrag->customer_id)->where('content_hash', $hash)
                    ->when(! $antrag->kundenakteSichtbarFuer($user), fn ($q) => $q->where('uploaded_by', $user->id)
                        ->whereIn('id', $this->eigeneAnhangDokumente($antrag, $user)))
                    ->first();
                if (! $doc) {
                    $id = (string) Str::uuid();
                    $pfad = 'customers/'.$antrag->customer_id.'/documents/'.$id.'.'.$ext;
                    Storage::disk('local')->put($pfad, $inhalt);
                    $analyse = app(DocumentAnalyzer::class)->isEnabled();
                    $doc = Document::create([
                        'id' => $id,
                        'customer_id' => $antrag->customer_id,
                        'category' => GkvUnterlagen::KATEGORIE[$typ ?? ''] ?? 'other',
                        'file_name' => $this->dateiname($datei->getClientOriginalName(), $ext),
                        'file_path' => $pfad,
                        'disk' => 'local',
                        'visibility' => 'internal',
                        'uploaded_by' => $user->id,
                        'file_size' => strlen($inhalt),
                        'content_hash' => $hash,
                        'nachweis_typ' => $typ,
                        'ai_status' => $analyse ? 'pending' : 'none',
                    ]);
                    if ($analyse) {
                        // Analyse NACH dem Commit: der Job liest die Zeile
                        AnalyzeDocumentJob::dispatch($doc->id)->afterCommit();
                    }
                }
                $anhang = $this->verknuepfen($antrag, $user, $doc, $typ);
                KundenZugriff::protokolliere($user, $antrag->customer_id, 'upload', $antrag->id);

                return $anhang;
            });
        }
        $this->antraege->verlauf($antrag, $user, 'unterlagen', null, null,
            count($ergebnis).' Datei(en) hochgeladen'.($typ ? ' ('.GkvUnterlagen::TYPEN[$typ].')' : ''));

        return $ergebnis;
    }

    /**
     * Vorhandene Dokumente, die der Nutzer fuer DIESEN Antrag verwenden darf.
     * Mit Akteneinsicht: die Kundenakte; ohne: nur die eigenen Uploads.
     *
     * @return Collection<int, Document>
     */
    public function wiederverwendbar(GkvAntrag $antrag, User $user): Collection
    {
        $verknuepft = GkvAntragDokument::where('antrag_id', $antrag->id)->whereNull('entfernt_at')->pluck('document_id')->all();
        $q = Document::where('customer_id', $antrag->customer_id)
            ->whereNotIn('id', $verknuepft)
            ->where(fn ($w) => $w->whereNull('ai_source')->orWhere('ai_source', '!=', 'gkv'))
            ->orderByDesc('created_at')->limit(100);
        if (! $antrag->kundenakteSichtbarFuer($user)) {
            // Ohne Akteneinsicht: nur Dateien, die er an DIESEM Antrag selbst
            // angehaengt (und wieder entfernt) hat - nie Unterlagen aus
            // anderen Vorgaengen derselben (intern erkannten) Person.
            $q->where('uploaded_by', $user->id)->whereIn('id', $this->eigeneAnhangDokumente($antrag, $user));
        }

        return $q->get();
    }

    /** @return list<string> Dokument-IDs, die der Nutzer an diesem Antrag angehaengt hat */
    private function eigeneAnhangDokumente(GkvAntrag $antrag, User $user): array
    {
        return GkvAntragDokument::where('antrag_id', $antrag->id)->where('hinzugefuegt_von', $user->id)
            ->pluck('document_id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Warnungen zu einem vorhandenen Dokument - ein gespeichertes Dokument
     * gilt NIE automatisch als aktuell.
     *
     * @return list<string>
     */
    public static function warnungen(Document $doc, ?string $typ = null): array
    {
        $typ ??= $doc->nachweis_typ;
        $w = [];
        if ($doc->gueltig_bis && $doc->gueltig_bis->isPast()) {
            $w[] = 'abgelaufen seit '.$doc->gueltig_bis->format('d.m.Y');
        }
        $monate = GkvUnterlagen::VERALTET_NACH_MONATEN[$typ ?? ''] ?? null;
        if ($monate && $doc->created_at && $doc->created_at->lt(now()->subMonths($monate))) {
            $w[] = 'älter als '.$monate.' Monate - ggf. veraltet';
        }
        if (! $typ) {
            $w[] = 'Unterlagentyp nicht bestätigt';
        }
        if (in_array($doc->ai_status, ['failed'], true) || $doc->ki_freigabe_offen) {
            $w[] = 'Inhalt nicht (vollständig) lesbar - bitte selbst prüfen';
        }

        return $w;
    }

    public function zuordnen(GkvAntrag $antrag, User $user, string $documentId, ?string $typ): GkvAntragDokument
    {
        $this->darfAendern($antrag, $user);
        $doc = $this->wiederverwendbar($antrag, $user)->firstWhere('id', $documentId);
        if (! $doc) {
            KundenZugriff::protokolliere($user, null, 'fremdzugriff', $antrag->id);
            throw new GkvFehler('Dokument nicht gefunden.');
        }
        $typ = $typ !== null && isset(GkvUnterlagen::TYPEN[$typ]) ? $typ : $doc->nachweis_typ;
        $anhang = $this->verknuepfen($antrag, $user, $doc, $typ);
        KundenZugriff::protokolliere($user, $antrag->customer_id, 'zuordnen', $antrag->id);
        $this->antraege->verlauf($antrag, $user, 'unterlagen', null, null, 'Dokument zugeordnet'.($typ ? ' ('.GkvUnterlagen::TYPEN[$typ].')' : ''));

        return $anhang;
    }

    /**
     * Menschliche Pruefung eines Anhangs (Typ, Gueltigkeit, geprueft/abgelehnt,
     * mitsenden). Typ und Ablauf werden auch am Dokument der Akte vermerkt -
     * so warnt ein spaeterer Antrag vor einem abgelaufenen Ausweis.
     *
     * @param  array{status: string, dokumenttyp?: ?string, gueltig_bis?: ?string, mitsenden?: bool, notiz?: ?string}  $d
     */
    public function pruefen(GkvAntrag $antrag, User $user, int $anhangId, array $d): GkvAntragDokument
    {
        $this->darfAendern($antrag, $user);
        if (! $user->isStaff() || ! GkvBerechtigung::darf($user, 'gkv.edit_application')) {
            throw new GkvFehler('Unterlagen prüfen darf nur ein Mitarbeiter mit dem Recht „Anträge bearbeiten".');
        }
        // Die Pruefung ist ein INTERNER Schritt (sie schreibt Typ und Ablauf an
        // das Dokument der Kundenakte): nur mit Akteneinsicht. Der Erfasser
        // bestaetigt nie seine eigenen Uploads.
        if (! $antrag->kundenakteSichtbarFuer($user)) {
            throw new GkvFehler('Unterlagen prüft der Innendienst.');
        }
        $a = $this->anhang($antrag, $anhangId, $user);
        if (! isset(GkvAntragDokument::STATUS[$d['status']])) {
            throw new GkvFehler('Unbekannter Prüfstatus.');
        }
        $typ = ($d['dokumenttyp'] ?? null) !== null && isset(GkvUnterlagen::TYPEN[$d['dokumenttyp']]) ? $d['dokumenttyp'] : $a->dokumenttyp;
        if ($d['status'] === 'geprueft' && ! $typ) {
            throw new GkvFehler('Vor dem Bestätigen bitte den Unterlagentyp wählen.');
        }
        $bis = ($d['gueltig_bis'] ?? null) ?: null;
        $heute = now()->startOfDay();
        $gespeichert = $a->dokument?->gueltig_bis?->copy()->startOfDay();
        // Die URSPRUENGLICHE Gueltigkeit gilt: ein bereits als abgelaufen
        // vermerktes Dokument wird weder durch ein neues Datum noch durch
        // erneutes Zuordnen wieder gueltig - es braucht ein aktuelles Dokument.
        if ($gespeichert !== null && $heute->gt($gespeichert) && $bis !== null && Carbon::parse($bis)->startOfDay()->gt($gespeichert)) {
            throw new GkvFehler('Ein abgelaufenes Dokument wird durch ein neues Datum nicht wieder gültig - bitte ein aktuelles hochladen.');
        }
        // Ohne neue Angabe gilt das gespeicherte Ablaufdatum - ein
        // wiederverwendeter, abgelaufener Nachweis wird nie "geprueft".
        $wirksam = $bis ?? $gespeichert?->format('Y-m-d');
        if ($d['status'] === 'geprueft' && $wirksam && $heute->gt($wirksam)) {
            throw new GkvFehler('Das Dokument ist abgelaufen - bitte ein aktuelles hochladen.');
        }

        return DB::transaction(function () use ($antrag, $user, $a, $d, $typ, $bis) {
            $a->dokumenttyp = $typ;
            $a->status = $d['status'];
            $a->mitsenden = (bool) ($d['mitsenden'] ?? $a->mitsenden);
            $a->notiz = isset($d['notiz']) && trim((string) $d['notiz']) !== '' ? mb_substr(trim((string) $d['notiz']), 0, 1000) : $a->notiz;
            $a->geprueft_von = $user->id;
            $a->geprueft_at = now();
            $a->save();
            $doc = $a->dokument;
            if ($doc) {
                $doc->nachweis_typ = $typ;
                if ($bis !== null) {
                    $doc->gueltig_bis = Carbon::parse($bis);
                }
                if ($doc->isDirty()) {
                    $doc->save();
                }
            }
            KundenZugriff::protokolliere($user, $antrag->customer_id, 'pruefen', $antrag->id);
            $this->antraege->verlauf($antrag, $user, 'unterlagen', null, null,
                'Anhang #'.$a->id.' '.GkvAntragDokument::STATUS[$a->status].($typ ? ' ('.GkvUnterlagen::TYPEN[$typ].')' : ''));

            return $a;
        });
    }

    public function entfernen(GkvAntrag $antrag, User $user, int $anhangId): void
    {
        $this->darfAendern($antrag, $user);
        $a = $this->anhang($antrag, $anhangId, $user);
        $a->entfernt_at = now();
        $a->entfernt_von = $user->id;
        $a->save();
        // Das Dokument BLEIBT in der Kundenakte - entfernt wird nur der Bezug.
        $this->antraege->verlauf($antrag, $user, 'unterlagen', null, null, 'Anhang #'.$a->id.' vom Antrag entfernt (bleibt in der Kundenakte)');
    }

    /**
     * Erkannte Werte gegen die Angaben des Antrags.
     *
     * @return list<array{feld: string, label: string, erfasst: ?string, erkannt: string, gleich: bool}>
     */
    public static function vergleich(GkvAntrag $antrag, Document $doc): array
    {
        $roh = $doc->getAttribute('ai_extracted');
        $x = is_array($roh) ? $roh : [];
        $e = (array) ($antrag->erfassung ?? []);
        $out = [];
        foreach (self::ERKANNT as $pfad => $feld) {
            [$gruppe, $schluessel] = explode('.', $pfad);
            $v = $x[$gruppe][$schluessel] ?? null;
            if (! is_scalar($v) || trim((string) $v) === '') {
                continue;
            }
            $erkannt = trim((string) $v);
            $erfasst = isset($e[$feld]) ? (string) $e[$feld] : null;
            $out[] = [
                'feld' => $feld, 'label' => GkvErfassung::PERSON[$feld], 'erfasst' => $erfasst, 'erkannt' => $erkannt,
                'gleich' => $erfasst !== null && self::norm($erfasst) === self::norm($erkannt),
            ];
        }

        return $out;
    }

    /**
     * Ausgewaehlte erkannte Werte bewusst in die Angaben des Antrags uebernehmen.
     *
     * @param  list<string>  $felder
     */
    public function uebernehmen(GkvAntrag $antrag, User $user, int $anhangId, array $felder): int
    {
        $this->darfAendern($antrag, $user);
        if ($antrag->status !== 'entwurf') {
            throw new GkvFehler('Angaben sind nur im Entwurf änderbar.');
        }
        $a = $this->anhang($antrag, $anhangId, $user);
        $erfassung = (array) ($antrag->erfassung ?? []);
        $n = 0;
        foreach (self::vergleich($antrag, $a->dokument) as $z) {
            if (in_array($z['feld'], $felder, true) && ! $z['gleich']) {
                $erfassung[$z['feld']] = $z['erkannt'];
                $n++;
            }
        }
        if ($n > 0) {
            $antrag->erfassung = GkvErfassung::normalisiere($erfassung, (array) ($erfassung['familie'] ?? []));
            $antrag->save();
            // Feldnamen, nie Werte
            $this->antraege->verlauf($antrag, $user, 'daten', null, null, $n.' erkannte Angabe(n) aus Anhang #'.$a->id.' übernommen: '.implode(', ', array_intersect($felder, array_keys(GkvErfassung::PERSON))));
        }

        return $n;
    }

    /** Signierter, an Nutzer und Antrag gebundener Link (5 Minuten). */
    public static function link(GkvAntragDokument $a, User $user, bool $ansicht = false): string
    {
        return URL::temporarySignedRoute('gkv.anhang.datei', now()->addMinutes((int) config('dienstly24.download_minuten', 5)),
            ['anhang' => $a->id, 'u' => $user->id, 'ansicht' => $ansicht ? 1 : 0]);
    }

    private function verknuepfen(GkvAntrag $antrag, User $user, Document $doc, ?string $typ): GkvAntragDokument
    {
        $a = GkvAntragDokument::where('antrag_id', $antrag->id)->where('document_id', $doc->id)->first();
        if ($a) {
            if ($a->entfernt_at !== null) {
                $a->entfernt_at = null;
                $a->entfernt_von = null;
                $a->status = 'ungeprueft';
            }
            $a->dokumenttyp = $typ ?? $a->dokumenttyp;
            $a->save();

            return $a;
        }

        return GkvAntragDokument::create([
            'antrag_id' => $antrag->id, 'document_id' => $doc->id, 'dokumenttyp' => $typ,
            'status' => 'ungeprueft', 'mitsenden' => true, 'hinzugefuegt_von' => $user->id,
        ]);
    }

    /**
     * Ein Anhang dieses Antrags. Ohne Akteneinsicht NUR die eigenen: ein vom
     * Innendienst ergaenzter Nachweis aus der Kundenakte darf weder
     * uebernommen (seine erkannten Werte waeren Bestandsdaten), noch
     * geprueft oder entfernt werden - gleiche Meldung wie "gibt es nicht".
     */
    private function anhang(GkvAntrag $antrag, int $id, ?User $user = null): GkvAntragDokument
    {
        $a = GkvAntragDokument::with('dokument')->where('antrag_id', $antrag->id)->whereKey($id)->whereNull('entfernt_at')
            ->when($user !== null && ! $antrag->kundenakteSichtbarFuer($user), fn ($q) => $q->where('hinzugefuegt_von', $user->id))
            ->first();
        if (! $a || ! $a->dokument) {
            if ($user !== null) {
                KundenZugriff::protokolliere($user, null, 'fremdzugriff', $antrag->id);
            }
            throw new GkvFehler('Anhang nicht gefunden.');
        }

        return $a;
    }

    private function darfAendern(GkvAntrag $antrag, User $user): void
    {
        if (! $antrag->istSichtbarFuer($user)) {
            throw new GkvFehler('Keine Berechtigung für diesen Antrag.');
        }
        if ($user->isStaff() && ! GkvBerechtigung::darf($user, 'gkv.edit_application')) {
            throw new GkvFehler('Fehlendes Recht: Anträge bearbeiten.');
        }
        if (! in_array($antrag->status, self::AENDERBAR_IN, true)) {
            throw new GkvFehler('In diesem Status werden die Unterlagen nicht mehr geändert.');
        }
    }

    /**
     * Technische Pruefung: Groesse, echter Dateityp (Inhalt, nicht Endung),
     * PDF-Kopf bzw. lesbares Bild in vernuenftiger Groesse.
     *
     * @return array{0: UploadedFile, 1: string, 2: string}
     */
    private function technischPruefen(UploadedFile $f): array
    {
        $name = $f->getClientOriginalName();
        if (! $f->isValid()) {
            throw new GkvFehler("„{$name}\": Upload fehlgeschlagen.");
        }
        if ($f->getSize() > self::MAX_BYTES) {
            throw new GkvFehler("„{$name}\" ist größer als 15 MB.");
        }
        $inhalt = (string) file_get_contents($f->getRealPath());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($inhalt) ?: '';
        $ext = array_search($mime, GkvUnterlagen::FORMATE, true);
        if ($ext === false) {
            throw new GkvFehler("„{$name}\": nur PDF, JPG oder PNG.");
        }
        if ($ext === 'pdf' && ! str_starts_with($inhalt, '%PDF-')) {
            throw new GkvFehler("„{$name}\" ist keine gültige PDF-Datei.");
        }
        if ($ext !== 'pdf') {
            $info = @getimagesizefromstring($inhalt);
            if ($info === false || $info[0] < 50 || $info[1] < 50 || $info[0] > 12000 || $info[1] > 12000) {
                throw new GkvFehler("„{$name}\" ist kein lesbares Bild.");
            }
        }

        return [$f, $inhalt, (string) $ext];
    }

    private function dateiname(string $original, string $ext): string
    {
        $basis = pathinfo($original, PATHINFO_FILENAME);
        $basis = trim((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $basis), ' ._') ?: 'Dokument';

        return mb_substr($basis, 0, 150).'.'.$ext;
    }

    private static function norm(string $v): string
    {
        return mb_strtolower((string) preg_replace('/[\s.,\-\/]+/u', '', $v));
    }
}
