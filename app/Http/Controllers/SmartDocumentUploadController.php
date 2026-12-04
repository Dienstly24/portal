<?php

namespace App\Http\Controllers;

use App\Exceptions\AbhaengigerKundeException;
use App\Exceptions\VertragsnummerVergebenException;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Document;
use App\Models\ErkennungKorrektur;
use App\Models\User;
use App\Services\Ai\DocumentAnalyzer;
use App\Services\Ai\Universal\KorrekturWissen;
use App\Services\Ai\Universal\UniversalDocumentRecognizer;
use App\Services\CustomerCreation\CustomerAutoCreationService;
use App\Services\CustomerCreation\DuplicateCustomerException;
use App\Services\DocumentIntake\DocumentIntakeService;
use App\Services\Energy\MeterReadingService;
use App\Services\Health\FamilyBundleService;
use App\Services\Health\HealthFamilySetupService;
use App\Services\Notifications\NotificationService;
use App\Services\Ocr\PdfTextLayerExtractor;
use App\Services\Ocr\TesseractTextExtractor;
use App\Services\Pdf\ImagesToPdfService;
use App\Services\Portal\PortalAccessService;
use App\Support\Facades\Notify;
use App\Support\UploadRules;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Smart Document Upload: Mehrseiten-Scanner im Kundenportal und
 * Drag&Drop-Eingang im CRM. Hochgeladene Seiten werden zu EINEM PDF
 * gebuendelt, privat gespeichert und (falls konfiguriert) von der
 * KI analysiert: Typ erkennen, Daten extrahieren, Kunde/Vertrag
 * zuordnen. Uebernahme in die Kundenakte nur per Mitarbeiter-Freigabe.
 */
class SmartDocumentUploadController extends Controller
{
    public function __construct(
        private readonly ImagesToPdfService $pdfBuilder,
        private readonly DocumentAnalyzer $analyzer,
        private readonly DocumentIntakeService $intake,
        private readonly PortalAccessService $portal,
    ) {
    }

    /* ---------------------------------------------------------------
     | Kundenportal
     * -------------------------------------------------------------- */

    /** Mehrseiten-Scan oder PDF aus dem Kundenportal entgegennehmen. */
    public function portalStore(Request $request)
    {
        $customer = $this->portalCustomer();

        $this->validateJson($request, [
            'pages' => 'required_without:pdf|array|min:1|max:20',
            'pages.*' => 'file|mimes:jpg,jpeg,png,webp|max:10240',
            'pdf' => 'required_without:pages|file|mimes:pdf|max:10240',
            'contract_id' => 'nullable|uuid',
        ]);

        // Entweder Seiten ODER eine fertige PDF - beides zusammen waere
        // mehrdeutig (welche Datei ist das Dokument?).
        if ($request->hasFile('pages') && $request->hasFile('pdf')) {
            $this->failJson('Bitte entweder Seiten oder eine PDF-Datei senden, nicht beides.');
        }

        if ($request->hasFile('pages')) {
            $this->guardTotalImageSize($request->file('pages'));
        }

        $contractId = $request->filled('contract_id')
            ? Contract::where('customer_id', $customer->id)->where('id', $request->contract_id)->value('id')
            : null;

        try {
            $document = $this->storeAsDocument(
                $request,
                directory: 'customers/'.$customer->id.'/documents',
                customerId: (string) $customer->id,
                contractId: $contractId,
                visibility: 'customer',
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        Notify::pushMany(
            User::whereIn('role', ['admin', 'manager', 'support'])->where('is_active', true)->pluck('id'),
            [
                'type' => NotificationService::TYPE_DOCUMENT,
                'title' => 'Neues Kundendokument (Scan)',
                'body' => ($customer->user?->name ?? 'Ein Kunde').' hat „'.$document->file_name.'" hochgeladen.',
                'link' => route('admin.customer', $customer->id).'#tab-dokumente',
                'dedup_key' => 'doc-scan-'.$document->id,
            ]
        );

        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => 'document_uploaded_by_customer',
            'entity_type' => 'document',
            'entity_id' => $document->id,
            'meta' => json_encode([
                'customer_id' => (string) $customer->id,
                'file' => $document->file_name,
                'pages' => $document->page_count,
                'smart_upload' => true,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return response()->json([
            'id' => $document->id,
            'ai_enabled' => $this->analyzer->isEnabled(),
        ]);
    }

    /** Analyse-Status fuer die Portal-Anzeige ("Dokument wird analysiert..."). */
    public function portalStatus($id)
    {
        $customer = $this->portalCustomer();
        $document = Document::where('customer_id', $customer->id)->customerVisible()->findOrFail($id);

        return response()->json($this->statusPayload($document));
    }

    /* ---------------------------------------------------------------
     | CRM (Mitarbeiter)
     * -------------------------------------------------------------- */

    /** Dokumenten-Eingang: unzugeordnete Uploads + zuletzt analysierte Dokumente. */
    public function inbox()
    {
        $user = auth()->user();

        $recent = Document::whereNotNull('customer_id')
            ->where('ai_status', '!=', 'none')
            ->when(! $user->canSeeAllCustomers(), fn ($q) => $q->whereIn('customer_id', $user->visibleCustomerIdsWithSubstitution()))
            ->with(['customer.user', 'contract'])
            ->latest()->limit(30)->get();

        // Datenminimierung: Mitarbeiter mit eingeschraenktem Portfolio sehen
        // im Eingang nur ihre eigenen Uploads (extrahierte Daten koennen
        // sensibel sein); Admin/Manager sehen alles.
        $inbox = Document::inbox()->with(['uploader', 'duplicateOriginal.customer.user'])
            // Bereits eingelesene Vermittler-Vorgangslisten sind ERLEDIGT -
            // sie gehoeren nur zu keinem Kunden. Blieben sie unter "Nicht
            // zugeordnet" stehen, saehe der Mitarbeiter eine Daueraufgabe,
            // die keine ist. Sie stehen weiter unten in ihrem eigenen
            // Abschnitt (und werden nie automatisch geloescht).
            ->whereNull('vermittler_import_id')
            ->when(! $user->canSeeAllCustomers(), fn ($q) => $q->where('uploaded_by', $user->id))
            ->latest()->get();

        $vorgangslisten = Document::whereNotNull('vermittler_import_id')
            ->when(! $user->canSeeAllCustomers(), fn ($q) => $q->where('uploaded_by', $user->id))
            ->with(['uploader', 'vermittlerImport'])
            ->latest()->limit(10)->get();

        // Match-Vorschlaege ausserhalb des eigenen Portfolios bereinigen,
        // BEVOR die View (inkl. des JSON-Blobs fuers Review-Modal) sie
        // sieht - sonst laesst sich Name/Kundennummer per View-Source lesen.
        foreach ($inbox as $doc) {
            $extracted = $doc->ai_extracted;
            if (is_array($extracted) && array_key_exists('match', $extracted)) {
                $extracted['match'] = $this->scrubMatch($extracted['match']);
                $doc->ai_extracted = $extracted;
            }
        }

        // Gemeinsam hochgeladene Dateien (intake_batch) als EINEN Vorgang
        // gruppieren. Die zusammengefuehrte Extraktion (Feld-Hoheit nach
        // Dokumenttyp) wird hier serverseitig berechnet - dieselbe Logik wie
        // beim Anlegen (create-customer-batch), keine Duplikation im JS.
        $batchGroups = $inbox->filter(fn ($d) => $d->intake_batch !== null)
            ->groupBy('intake_batch')
            ->filter(fn ($group) => $group->count() > 1);
        $batchData = [];
        foreach ($batchGroups as $batchId => $group) {
            $batchData[$batchId] = $this->buildBatchMeta($group);
        }

        return view('admin.documents_inbox', [
            'inboxDocuments' => $inbox,
            'batchGroups' => $batchGroups,
            'batchData' => $batchData,
            'recentDocuments' => $recent,
            'vorgangslisten' => $vorgangslisten,
            'aiEnabled' => $this->analyzer->isEnabled(),
            'providerEnabled' => $this->analyzer->providerEnabled(),
        ]);
    }

    /**
     * Smart-Upload durch Mitarbeiter (Drag&Drop): Bilder werden zu EINEM
     * mehrseitigen Dokument gebuendelt, jede PDF wird ein eigenes
     * Dokument. Ohne customer_id landet alles im Dokumenten-Eingang.
     */
    public function adminStore(Request $request)
    {
        $this->validateJson($request, [
            'files' => 'required|array|min:1|max:20',
            'files.*' => UploadRules::each(UploadRules::ATTACHMENT_MIMES),
            'customer_id' => 'nullable|uuid',
            'visibility' => 'nullable|in:customer,internal',
            // 1 = Bilder zu EINEM mehrseitigen Dokument buendeln (Standard),
            // 0 = jedes Bild wird ein eigenes Dokument.
            'bundle_images' => 'nullable|boolean',
        ]);

        $customer = null;
        if ($request->filled('customer_id')) {
            $customer = Customer::find($request->customer_id);
            if (! $customer) {
                return response()->json(['message' => 'Dieser Kunde existiert nicht (mehr).'], 404);
            }
            abort_unless(auth()->user()->canAccessCustomer($customer->id), 403);
        }

        $directory = $customer
            ? 'customers/'.$customer->id.'/documents'
            : 'documents/eingang';
        // Ohne bewusste Wahl bleibt ein Smart-Upload intern, bis ein
        // Mitarbeiter ihn freigibt (DSGVO-schonender Standard).
        $visibility = $request->input('visibility', 'internal');

        // Gesamtgroesse ALLER Dateien begrenzen (Bilder + PDFs), nicht nur
        // der Bilder - sonst waeren pro Request bis zu ~200 MB moeglich
        // (20 Dateien x 10 MB Einzel-Limit).
        $totalBytes = array_sum(array_map(fn ($f) => (int) $f->getSize(), $request->file('files')));
        if ($totalBytes > 60 * 1024 * 1024) {
            $this->failJson('Die Dateien sind zusammen zu gross (max. 60 MB pro Upload).');
        }

        // Aufteilung nach ECHTEM Inhalt (finfo), nicht nach dem vom Client
        // gelieferten Dateinamen - "foto.pdf" mit JPEG-Inhalt ist ein Bild.
        // Nur wenn der Inhalt keinen eindeutigen Typ liefert, entscheidet
        // die Dateiendung.
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $images = [];
        $pdfs = [];
        foreach ($request->file('files') as $file) {
            $mime = (string) $finfo->file($file->getRealPath());
            $isPdf = $mime === 'application/pdf'
                || (! str_starts_with($mime, 'image/') && strtolower($file->getClientOriginalExtension()) === 'pdf');
            if ($isPdf) {
                $pdfs[] = $file;
            } else {
                $images[] = $file;
            }
        }

        $created = [];
        try {
            if ($images !== []) {
                $this->guardTotalImageSize($images);
                $imageGroups = $request->boolean('bundle_images', true)
                    ? [$images]
                    : array_map(fn ($f) => [$f], $images);
                foreach ($imageGroups as $group) {
                    $created[] = $this->createScanDocument(
                        array_map(fn ($f) => (string) file_get_contents($f->getRealPath()), $group),
                        directory: $directory,
                        customerId: $customer?->id,
                        visibility: $visibility,
                    );
                }
            }
            foreach ($pdfs as $pdf) {
                $created[] = $this->createPdfDocument($pdf, $directory, $customer?->id, $visibility);
            }
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Mehrere Dateien in EINEM Eingangs-Upload gehoeren i.d.R. zu EINEM
        // (neuen) Kunden -> gemeinsame Hochlade-Kennung, damit der Eingang sie
        // als einen Vorgang gruppiert ("Neuen Kunden aus allen anlegen").
        if ($customer === null && count($created) > 1) {
            $batch = (string) Str::uuid();
            Document::whereIn('id', array_map(fn ($d) => $d->id, $created))->update(['intake_batch' => $batch]);
            foreach ($created as $document) {
                $document->intake_batch = $batch;
            }
        }

        foreach ($created as $document) {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => 'document_uploaded',
                'entity_type' => 'document',
                'entity_id' => $document->id,
                'meta' => json_encode([
                    'customer_id' => $customer?->id ? (string) $customer->id : null,
                    'file' => $document->file_name,
                    'smart_upload' => true,
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return response()->json([
            'ids' => array_map(fn ($d) => $d->id, $created),
            'ai_enabled' => $this->analyzer->isEnabled(),
            // Sofortige Rueckmeldung: welche der hochgeladenen Dateien sind
            // bereits im System vorhanden (identischer Inhalt)?
            'duplicates' => array_values(array_filter(array_map(
                fn ($d) => $this->duplicateInfo($d),
                $created
            ))),
        ]);
    }

    /**
     * Info fuer ein als Duplikat erkanntes Dokument (identischer Inhalts-Hash
     * zu einem frueher hochgeladenen). Der Kundenname wird nur gezeigt, wenn
     * der Mitarbeiter den betreffenden Kunden ohnehin sehen darf.
     *
     * @return array<string,mixed>|null
     */
    private function duplicateInfo(Document $document): ?array
    {
        if (! $document->duplicate_of) {
            return null;
        }
        $original = Document::with('customer.user')->find($document->duplicate_of);
        if ($original === null) {
            return null;
        }
        $customerName = null;
        if ($original->customer_id && auth()->user()->canAccessCustomer($original->customer_id)) {
            $customerName = $original->customer?->user?->name ?? $original->customer?->customer_number;
        }

        return [
            'file_name' => $document->file_name,
            'uploaded_at' => $original->created_at->lokal()->format('d.m.Y'),
            'customer_name' => $customerName,
            'in_inbox' => $original->customer_id === null,
        ];
    }

    /** Analyse-Status fuer CRM-Ansichten (Eingang, Kundenakte). */
    public function adminStatus($id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        return response()->json($this->statusPayload($document, internal: true));
    }

    /**
     * Eingangs-Dokument einem Kunden zuordnen (Mitarbeiter-Freigabe).
     * Optional: extrahierte Daten in leere Kundenfelder uebernehmen und
     * einen Vertrag anlegen/verknuepfen.
     */
    public function assign(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        $this->validateJson($request, [
            'customer_id' => 'required|uuid',
            'apply_fields' => 'nullable|array',
            'apply_fields.*' => 'string|in:birth_date,birth_place,address,phone,nationality,marital_status,gender,email2,health_insurance,iban,occupation,employer,tax_id,beschaeftigung',
            'create_contract' => 'nullable|boolean',
            'visibility' => 'nullable|in:customer,internal',
        ]);

        $customer = Customer::find($request->customer_id);
        if (! $customer) {
            return response()->json(['message' => 'Dieser Kunde existiert nicht (mehr).'], 404);
        }
        abort_unless(auth()->user()->canAccessCustomer($customer->id), 403);

        if ($document->customer_id && (string) $document->customer_id !== (string) $customer->id) {
            return response()->json(['message' => 'Dokument ist bereits einem anderen Kunden zugeordnet.'], 422);
        }

        if (! $document->customer_id && ! $this->intake->assignToCustomer($document, $customer, auth()->id())) {
            // Zwei Mitarbeiter gleichzeitig: der andere hat gewonnen.
            return response()->json(['message' => 'Dokument wurde soeben einem anderen Kunden zugeordnet.'], 422);
        }
        if ($request->filled('visibility')) {
            $document->update(['visibility' => $request->visibility, 'updated_by' => auth()->id()]);
        }

        $applied = $this->intake->applyExtractedToCustomer($document, $customer, $request->input('apply_fields', []), auth()->id());

        $contract = null;
        $weitere = [];
        $vertragHinweis = null;
        if ($request->boolean('create_contract')) {
            // Weitere Vertraege im selben Dokument (z.B. ADAC-Mitgliedschaft
            // im Kfz-Antrag) gleich mit anlegen.
            [$contract, $weitere, $vertragHinweis] = $this->vertraegeAnlegen($document, $customer);
            // Zaehlerfoto: der abgelesene Stand gehoert IMMER in die
            // Verbrauchshistorie - auch wenn der Mitarbeiter zusaetzlich
            // "Vertrag anlegen" gewaehlt hat (sonst lief die Erfassung nur im
            // linkMatchingContract-Zweig; Erfassung ist idempotent).
            if ($document->ai_type === 'zaehlerfoto') {
                try {
                    app(MeterReadingService::class)->recordFromDocument($document, $customer);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        } else {
            $contract = $this->intake->linkMatchingContract($document, $customer);
        }

        // Sobald durch das Dokument ein Vertrag entstanden/verknuepft ist, den
        // Kunden automatisch zum Portal einladen (Betreiber-Vorgabe: kein
        // separater Klick mehr). Schutz gegen Doppelversand steckt in autoInvite.
        $invited = $contract !== null && $this->portal->autoInvite($customer, auth()->id());

        $this->markDecision($document, 'accepted');

        return response()->json([
            'ok' => true,
            'customer_id' => $customer->id,
            'customer_url' => route('admin.customer', $customer->id).'#tab-dokumente',
            'customer_name' => $customer->user?->name ?? $customer->customer_number,
            'customer_number' => $customer->customer_number,
            'applied_fields' => $applied,
            'contract_id' => $contract?->id,
            'weitere_contract_ids' => array_map(fn ($c) => $c->id, $weitere),
            'contract_hinweis' => $vertragHinweis,
            'invited' => $invited,
        ]);
    }

    /**
     * Neuen Kunden aus den extrahierten Daten anlegen ("Kein Kunde
     * gefunden -> Neuen Kunden erstellen") und das Dokument zuordnen.
     */
    public function createCustomer(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        if ($document->customer_id) {
            return response()->json(['message' => 'Dokument ist bereits einem Kunden zugeordnet.'], 422);
        }

        $this->validateJson($request, [
            'apply_fields' => 'nullable|array',
            'apply_fields.*' => 'string|in:birth_date,birth_place,address,phone,nationality,marital_status,gender,email2,health_insurance,iban,occupation,employer,tax_id,beschaeftigung',
            'create_contract' => 'nullable|boolean',
            'visibility' => 'nullable|in:customer,internal',
            // Konnte der Name nicht sicher gelesen werden, traegt der
            // Mitarbeiter ihn im Modal selbst ein (er sieht das Dokument).
            'first_name' => 'nullable|string|max:80',
            'last_name' => 'nullable|string|max:80',
            // Werber (Neukunden-Bericht/Provision): 'u:{id}' oder 'p:{uuid}'.
            'werber' => 'nullable|string|max:60',
        ]);

        $extracted = $document->ai_extracted ?? [];
        // Manuell eingetragener Name hat Vorrang vor der (evtl. fehlenden)
        // Extraktion - so laesst sich der Kunde auch anlegen, wenn die
        // automatische Namenserkennung nichts geliefert hat.
        $extracted = $this->applyManualName($request, $extracted);

        $person = $extracted['person'] ?? [];
        $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
        if ($name === '') {
            return response()->json(['message' => 'Bitte den Namen des Kunden eintragen (Vorname und/oder Nachname).'], 422);
        }

        $criteria = $this->intake->matchCriteria($extracted);
        // Bereits vergebene E-Mail nicht als Login-Adresse verwenden (unique
        // auf users.email); der neue Kunde bekommt dann eine Platzhalter-
        // Adresse, die extrahierte E-Mail kann als email2 uebernommen werden.
        if (! empty($criteria['email']) && User::where('email', $criteria['email'])->exists()) {
            unset($criteria['email']);
        }

        try {
            $customer = app(CustomerAutoCreationService::class)->createFromUnmatched(
                $criteria,
                'manual',
                auth()->id(),
            );
        } catch (DuplicateCustomerException $e) {
            return $this->duplicateResponse($e);
        }

        $this->applyWerber($request, $customer);

        $this->intake->assignToCustomer($document, $customer, auth()->id());
        if ($request->filled('visibility')) {
            $document->update(['visibility' => $request->visibility, 'updated_by' => auth()->id()]);
        }
        $applied = $this->intake->applyExtractedToCustomer($document, $customer, $request->input('apply_fields', []), auth()->id());

        $contract = null;
        $weitere = [];
        $vertragHinweis = null;
        if ($request->boolean('create_contract')) {
            // Weitere Vertraege im selben Dokument (z.B. ADAC-Mitgliedschaft
            // im Kfz-Antrag) gleich mit anlegen.
            [$contract, $weitere, $vertragHinweis] = $this->vertraegeAnlegen($document, $customer);
        }

        // Vertrag aus dem Dokument angelegt -> neuen Kunden automatisch einladen
        // (nur wenn eine echte E-Mail extrahiert/gesetzt wurde; sonst still).
        $invited = $contract !== null && $this->portal->autoInvite($customer, auth()->id());

        $this->markDecision($document, 'accepted');

        return response()->json([
            'ok' => true,
            'customer_id' => $customer->id,
            'customer_url' => route('admin.customer', $customer->id),
            'customer_name' => $name,
            'customer_number' => $customer->customer_number,
            'applied_fields' => $applied,
            'contract_id' => $contract?->id,
            'weitere_contract_ids' => array_map(fn ($c) => $c->id, $weitere),
            'contract_hinweis' => $vertragHinweis,
            'invited' => $invited,
        ]);
    }

    /**
     * MEHRERE Kunden aus EINEM Dokument anlegen (Betreiber-Vorgabe
     * 05.08.2026): Eine Aufnahme kann mehrere Personen tragen - typisch die
     * Gesundheitskarten einer ganzen Familie, nebeneinander fotografiert. Der
     * Parser liefert je Karte eine Person; hier wird daraus je ein Kunde.
     *
     * Regeln:
     * - Existiert zu einer Person schon ein Kunde (Namens-/Geburtsdatums-
     *   Treffer), wird KEIN zweiter angelegt - er wird gemeldet und
     *   uebersprungen.
     * - Die Krankenkassen-Daten der jeweiligen Karte landen beim jeweiligen
     *   Kunden (Versichertennummer ist personenbezogen, nie geteilt).
     * - Das Dokument wird dem ERSTEN Kunden zugeordnet und bleibt fuer die
     *   uebrigen ueber die Familien-Beziehung auffindbar.
     * - Personen mit gleichem Familiennamen werden untereinander als Familie
     *   verknuepft (transkriptions-tolerant). Abweichende Namen bleiben
     *   unverknuepft - das entscheidet der Mitarbeiter.
     */
    public function createCustomersFromPersons(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        if ($document->customer_id) {
            return response()->json(['message' => 'Dokument ist bereits einem Kunden zugeordnet.'], 422);
        }

        $extracted = $document->ai_extracted ?? [];
        $people = $this->intake->personsFromExtraction($extracted);
        if (count($people) < 2) {
            return response()->json(['message' => 'In diesem Dokument wurde nur eine Person erkannt - bitte "Neuen Kunden erstellen" verwenden.'], 422);
        }

        $created = [];
        $skipped = [];
        $customers = [];
        // Person UND Kunde zusammen fuehren: die Reihenfolge allein genuegt
        // nicht, weil Personen ohne Namen uebersprungen werden - danach waere
        // die Rolle aus dem Formular dem falschen Kunden zugeordnet.
        $paare = [];
        foreach ($people as $person) {
            $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $criteria = array_filter([
                'first_name' => $person['first_name'] ?? null,
                'last_name' => $person['last_name'] ?? null,
                'full_name' => $name,
                'birth_date' => $person['birth_date'] ?? null,
            ]);

            try {
                $customer = app(CustomerAutoCreationService::class)->createFromUnmatched(
                    // KI-096: im Antrag als "Kind" benannt -> keine eigene
                    // Kundennummer, auch wenn das Geburtsdatum fehlt. Nur fuer
                    // die ANLAGE - die Dublettenpruefung sieht das Merkmal nicht.
                    $criteria + (($person['relation'] ?? null) === 'kind' ? ['als_kind' => true] : []),
                    'manual',
                    auth()->id(),
                );
            } catch (DuplicateCustomerException $e) {
                $skipped[] = [
                    'name' => $name,
                    'reason' => 'bereits vorhanden ('.($e->matchResult->customer?->user?->name ?? '?').')',
                    'customer_id' => $e->matchResult->customer?->id,
                ];
                if ($e->matchResult->customer !== null) {
                    $customers[] = $e->matchResult->customer;
                    $paare[] = ['person' => $person, 'customer' => $e->matchResult->customer];
                }
                continue;
            }

            $this->intake->applyPersonToCustomer($customer, $person, auth()->id());
            $customers[] = $customer;
            $paare[] = ['person' => $person, 'customer' => $customer];
            $created[] = [
                'name' => $name,
                'customer_id' => $customer->id,
                'customer_number' => $customer->customer_number,
                'customer_url' => route('admin.customer', $customer->id),
            ];
        }

        if ($created === []) {
            return response()->json([
                'message' => 'Es wurde kein neuer Kunde angelegt - alle erkannten Personen sind bereits erfasst.',
                'skipped' => $skipped,
            ], 422);
        }

        // Dokument dem ersten Kunden zuordnen und die Familie verknuepfen.
        $this->intake->assignToCustomer($document, $customers[0], auth()->id());
        if ($request->filled('visibility')) {
            $document->update(['visibility' => $request->visibility, 'updated_by' => auth()->id()]);
        }
        // Der Antrag auf Familienversicherung BENENNT die Verwandtschaft
        // (Ehe-/Lebenspartner, Kind) - dann wird sie gelesen und nicht aus dem
        // Nachnamen geraten. Der Vordruck rechnet ausdruecklich mit
        // abweichenden Familiennamen, der Namensabgleich fand hier nichts.
        $rollenLinks = $this->intake->linkFamilienversicherungAngehoerige($document, $paare, auth()->id());
        $linked = $rollenLinks !== []
            ? count($rollenLinks)
            : $this->intake->linkSameFamilyName($customers, 'Gemeinsame Gesundheitskarten-Aufnahme', auth()->id());

        $this->markDecision($document, 'accepted');

        return response()->json([
            'ok' => true,
            'created' => $created,
            'skipped' => $skipped,
            'linked' => $linked,
        ]);
    }

    /**
     * Neuen Kunden aus MEHREREN Eingangs-Dokumenten anlegen (Ausweis + Bank-
     * karte + Fuehrerschein + Beratungsprotokoll gehoeren zu EINEM Kunden).
     * Die Extraktionen werden zusammengefuehrt (Feld-Hoheit nach Dokumenttyp),
     * ALLE Dokumente werden dem neuen Kunden zugeordnet. Widersprechen sich
     * Ausweis- und Fuehrerschein-Name, wird abgebrochen (manuelle Pruefung).
     */
    public function createCustomerFromDocuments(Request $request)
    {
        $this->validateJson($request, [
            'document_ids' => 'required|array|min:1|max:10',
            'document_ids.*' => 'uuid',
            'apply_fields' => 'nullable|array',
            'apply_fields.*' => 'string|in:birth_date,birth_place,address,phone,nationality,marital_status,gender,email2,health_insurance,iban,occupation,employer,tax_id,beschaeftigung',
            'create_contract' => 'nullable|boolean',
            'visibility' => 'nullable|in:customer,internal',
            // Optional: Krankenkassen-Fall (Familie + Wechsel). Die UI fragt
            // den Mitarbeiter, wer hauptversichert ist und welcher der drei
            // Wechsel-Faelle vorliegt; der Server rechnet den Stichtag.
            'family' => 'nullable|array',
            'family.haupt_index' => 'required_with:family|integer|min:0',
            'family.members' => 'nullable|array|max:10',
            'family.members.*.index' => 'required|integer|min:0',
            'family.members.*.status' => 'nullable|in:mitglied,familienversichert',
            'family.members.*.relation' => 'nullable|string|max:40',
            'family.switch_reason' => 'required_with:family|in:wechsel,sonder,new_job',
            'family.job_start' => 'nullable|date',
            'family.old_insurer' => 'nullable|string|max:120',
            'family.new_insurer' => 'required_with:family|string|max:120',
            // Manuell eingetragener Name, falls die Extraktion keinen lieferte.
            'first_name' => 'nullable|string|max:80',
            'last_name' => 'nullable|string|max:80',
            // Werber (Neukunden-Bericht/Provision): 'u:{id}' oder 'p:{uuid}'.
            'werber' => 'nullable|string|max:60',
        ]);

        $ids = array_values(array_unique($request->input('document_ids')));
        $documents = Document::whereIn('id', $ids)->get();
        if ($documents->count() !== count($ids)) {
            return response()->json(['message' => 'Mindestens ein Dokument wurde nicht gefunden.'], 404);
        }
        foreach ($documents as $document) {
            $this->authorizeDocument($document);
            if ($document->customer_id) {
                return response()->json(['message' => 'Bereits zugeordnet: '.$document->file_name], 422);
            }
        }

        $merged = $this->intake->mergeExtractions($documents);
        if (! empty($merged['_conflicts'])) {
            return response()->json([
                'message' => implode(' ', $merged['_conflicts']),
                'conflicts' => $merged['_conflicts'],
            ], 422);
        }

        // Krankenkassen-Fall: der vom Mitarbeiter gewaehlte HAUPTVERSICHERTE
        // wird der Kunde - seine Identitaet hat Vorrang vor der Hauptperson
        // der zusammengefuehrten Extraktion.
        $familyInput = $request->input('family');
        $familyPersons = [];
        if ($familyInput !== null) {
            $familyPersons = app(FamilyBundleService::class)->detectPersons($documents);
            $haupt = $familyPersons[(int) $familyInput['haupt_index']] ?? null;
            if ($haupt === null) {
                return response()->json(['message' => 'Hauptversicherte Person nicht gefunden - bitte neu auswaehlen.'], 422);
            }
            // Die Kundenakte bekommt NUR die Angaben der Hauptperson. Die
            // zusammengefuehrte Extraktion mischt alle Personen des Vorgangs
            // (Ausweis des Kindes, Karte der Mutter) - Geburtsort,
            // Ausweisnummer oder Versichertennummer einer ANDEREN Person
            // duerfen nie in die Akte des Hauptversicherten wandern.
            $kontakt = array_intersect_key($merged['person'] ?? [], array_flip(['email', 'email2', 'phone', 'mobile']));
            $merged['person'] = $kontakt + array_filter(
                array_intersect_key($haupt, array_flip(['first_name', 'last_name', 'birth_date', 'gender',
                    'street', 'house_number', 'zip', 'city', 'nationality'])),
                fn ($v) => filled($v)
            );
            if (isset($merged['gesundheit']) && is_array($merged['gesundheit'])) {
                unset($merged['gesundheit']['health_insurance_number']);
                if (filled($haupt['health_insurance_number'] ?? null)) {
                    $merged['gesundheit']['health_insurance_number'] = $haupt['health_insurance_number'];
                }
            }
        }

        // Manuell eingetragener Name hat Vorrang (Familien-Hauptperson wurde
        // oben ggf. schon gesetzt; hier ueberschreibt nur eine explizite
        // Eingabe des Mitarbeiters).
        // Familien-Fall: ein Name, der zu einer ANDEREN erkannten Person
        // gehoert, ist die alte Vorbelegung des Formulars (z.B. aus dem
        // Ausweis des Kindes) - die Akte entsteht fuer die Hauptperson.
        $manuell = mb_strtolower(trim($request->input('first_name', '').' '.$request->input('last_name', '')));
        $fremderName = $familyInput !== null && $manuell !== '' && collect($familyPersons)
            ->reject(fn ($p, $i) => $i === (int) $familyInput['haupt_index'])
            ->contains(fn ($p) => mb_strtolower(trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? ''))) === $manuell);
        if (! $fremderName) {
            $merged = $this->applyManualName($request, $merged);
        }

        $person = $merged['person'] ?? [];
        $name = trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? ''));
        if ($name === '') {
            return response()->json(['message' => 'Bitte den Namen des Kunden eintragen (Vorname und/oder Nachname).'], 422);
        }

        $criteria = $this->intake->matchCriteria($merged);
        if (! empty($criteria['email']) && User::where('email', $criteria['email'])->exists()) {
            unset($criteria['email']);
        }

        // ALLES ODER NICHTS (Betreiber-Vorgabe 04.12.2026): Kunde, Zuordnung,
        // Felder, Vertraege und Familie entstehen in EINER Transaktion. Die
        // Dateien verschiebt assignToCustomer auf der Platte - das macht keine
        // Datenbank rueckgaengig; deshalb merkt sich der Lauf jede
        // Verschiebung und legt die Dateien bei einem Fehler zurueck.
        /** @var array<string, array{0: string, 1: string, 2: string}> $verschoben */
        $verschoben = [];
        try {
            return DB::transaction(function () use ($request, $criteria, $documents, $merged, $familyInput, $familyPersons, $name, &$verschoben) {
                return $this->kundeAusDokumentenAnlegen($request, $criteria, $documents, $merged, $familyInput, $familyPersons, $name, $verschoben);
            });
        } catch (DuplicateCustomerException $e) {
            $this->verschiebungenZuruecklegen($verschoben);

            return $this->duplicateResponse($e);
        } catch (\Throwable $e) {
            $this->verschiebungenZuruecklegen($verschoben);
            throw $e;
        }
    }

    /**
     * Innerer, transaktionsgebundener Teil von createCustomerFromDocuments.
     *
     * @param Collection<int,Document> $documents
     * @param array<string,mixed> $merged
     * @param array<string,mixed>|null $familyInput
     * @param list<array<string,mixed>> $familyPersons
     * @param array<string, array{0: string, 1: string, 2: string}> $verschoben Dokument-ID => [alter Pfad, neuer Pfad, Platte]
     * @param-out array<string, array{0: string, 1: string, 2: string}> $verschoben
     */
    private function kundeAusDokumentenAnlegen(Request $request, array $criteria, Collection $documents, array $merged, ?array $familyInput, array $familyPersons, string $name, array &$verschoben): JsonResponse
    {
        $customer = app(CustomerAutoCreationService::class)->createFromUnmatched($criteria, 'manual', auth()->id());

        $this->applyWerber($request, $customer);

        foreach ($documents as $document) {
            $vorher = (string) $document->file_path;
            $this->intake->assignToCustomer($document, $customer, auth()->id());
            if ((string) $document->file_path !== $vorher) {
                $verschoben[(string) $document->id] = [$vorher, (string) $document->file_path, (string) ($document->disk ?? '')];
            }
        }
        if ($request->filled('visibility')) {
            Document::whereIn('id', $documents->pluck('id'))->update(['visibility' => $request->visibility, 'updated_by' => auth()->id()]);
        }

        // Zusammengefuehrtes Ergebnis auf das erste Dokument beziehen.
        $primary = $documents->first();
        $applied = $this->intake->applyExtractedToCustomer($primary, $customer, $request->input('apply_fields', []), auth()->id(), $merged);
        // Andere Sparten des Vorgangs (z.B. Kfz + ADAC-Mitgliedschaft) als
        // eigene Vertraege - nie in den Hauptvertrag gemischt.
        [$contract, $weitere, $vertragHinweis] = $request->boolean('create_contract')
            ? $this->vertraegeAnlegen($primary, $customer, $merged)
            : [null, [], null];

        // Vertrag aus dem Dokumenten-Buendel angelegt -> Kunden automatisch
        // einladen (still uebersprungen, wenn keine echte E-Mail vorliegt).
        $invited = $contract !== null && $this->portal->autoInvite($customer, auth()->id());

        // Krankenkassen-Fall einrichten (Familie, Wechseldatum, Verlauf).
        $health = null;
        if ($familyInput !== null) {
            $health = app(HealthFamilySetupService::class)->setup($customer, $familyPersons, [
                'haupt_index' => (int) $familyInput['haupt_index'],
                'members' => $familyInput['members'] ?? [],
                'switch_reason' => $familyInput['switch_reason'],
                'job_start' => $familyInput['job_start'] ?? null,
                'old_insurer' => $familyInput['old_insurer'] ?? null,
                'new_insurer' => $familyInput['new_insurer'],
                'source_document_id' => (string) $primary->id,
                'created_by' => auth()->id(),
            ]);
            $this->dokumenteDenMitgliedernZuordnen($documents, $familyPersons, $health['mitglieder']);
            $this->beziehungsKorrekturenErfassen($documents, $familyPersons, $familyInput);
        }

        foreach ($documents as $document) {
            $this->markDecision($document, 'accepted');
        }

        return response()->json([
            'ok' => true,
            'customer_id' => $customer->id,
            'customer_url' => route('admin.customer', $customer->id),
            'customer_name' => $name,
            'customer_number' => $customer->customer_number,
            'applied_fields' => $applied,
            'contract_id' => $contract?->id,
            'weitere_contract_ids' => array_map(fn ($c) => $c->id, $weitere),
            'contract_hinweis' => $vertragHinweis,
            'invited' => $invited,
            'documents' => $documents->count(),
            'health' => $health,
        ]);
    }

    /**
     * Ein Dokument, dessen HAUPTperson ein Familienmitglied ist (Ausweis des
     * Kindes, Karte der Ehefrau), haengt danach an diesem Mitglied
     * (documents.customer_family_id). Dokumente der Hauptperson und solche,
     * die keiner Person eindeutig gehoeren, bleiben an der Akte.
     *
     * @param  Collection<int,Document>  $documents
     * @param  list<array<string,mixed>>  $persons
     * @param  array<int,string>  $mitglieder  Personen-Index => customer_family.id
     */
    private function dokumenteDenMitgliedernZuordnen(Collection $documents, array $persons, array $mitglieder): void
    {
        foreach ($mitglieder as $index => $mitgliedId) {
            $eigene = (array) ($persons[$index]['eigene_dokumente'] ?? []);
            foreach ($documents as $document) {
                if (in_array((string) $document->id, $eigene, true)) {
                    $document->forceFill(['customer_family_id' => $mitgliedId])->save();
                }
            }
        }
    }

    /**
     * Weicht die Beziehung, die der Mitarbeiter gewaehlt hat, vom Vorschlag
     * ab, ist das eine Korrektur - sie wird protokolliert (nur Feldname und
     * Werte, verschluesselt), nie automatisch auf andere Vorgaenge angewandt.
     *
     * @param  Collection<int,Document>  $documents
     * @param  list<array<string,mixed>>  $persons
     * @param  array<string,mixed>  $familyInput
     */
    private function beziehungsKorrekturenErfassen(Collection $documents, array $persons, array $familyInput): void
    {
        $service = app(FamilyBundleService::class);
        $vorschlag = $service->vorschlag($persons, $service->beziehungen($documents, $persons));
        $wissen = app(KorrekturWissen::class);
        $primary = $documents->first();
        if ((int) $familyInput['haupt_index'] !== $vorschlag['haupt_index'] && $vorschlag['haupt_index'] !== null) {
            $wissen->erfasse($primary, ErkennungKorrektur::ART_PERSON, 'hauptperson', $vorschlag['haupt_index'], (int) $familyInput['haupt_index'], auth()->id());
        }
        foreach ((array) ($familyInput['members'] ?? []) as $m) {
            $i = (int) ($m['index'] ?? -1);
            $vorgeschlagen = $vorschlag['beziehung'][$i] ?? null;
            if ($vorgeschlagen !== null && filled($m['relation'] ?? null)) {
                $wissen->erfasse($primary, ErkennungKorrektur::ART_ZUORDNUNG, 'beziehung', $vorgeschlagen, (string) $m['relation'], auth()->id());
            }
        }
    }

    /**
     * Nach einem Fehler: verschobene Dokumentdateien an ihren alten Ort
     * zuruecklegen (die Datenbank zeigt nach dem Rollback wieder dorthin).
     *
     * @param array<string, array{0: string, 1: string, 2: string}> $verschoben
     */
    private function verschiebungenZuruecklegen(array $verschoben): void
    {
        foreach ($verschoben as [$alt, $neu, $disk]) {
            try {
                $platte = Storage::disk($disk !== '' ? $disk : 'local');
                if ($platte->exists($neu) && ! $platte->exists($alt)) {
                    $platte->move($neu, $alt);
                }
            } catch (\Throwable $e) {
                Log::warning('Dokumentdatei nach Abbruch nicht zurueckgelegt: '.$e->getMessage());
            }
        }
    }

    /**
     * Mehrere Eingangs-Dokumente auf einmal einem BESTEHENDEN Kunden zuordnen
     * (Betreiber-Meldung 20.11.2026): Bestandskunde bringt neue Unterlagen /
     * einen neuen Vertrag. Bisher gab es fuer einen Vorgang bzw. eine
     * Mehrfachauswahl nur "Neuen Kunden anlegen" - das scheiterte am
     * Dubletten-Schutz ("Es existiert bereits ein aehnlicher Kunde ...
     * Bitte stattdessen zuordnen"), ohne dass es dort einen Weg zum Zuordnen
     * gab; der Mitarbeiter musste jedes Dokument einzeln zuordnen.
     *
     * Dieselbe Zusammenfuehrung wie bei der Neuanlage
     * (createCustomerFromDocuments), aber ohne Kundenanlage: alle Dokumente
     * gehen an den gewaehlten Kunden, die angekreuzten Felder kommen aus dem
     * zusammengefuehrten Ergebnis, ein Vertrag entsteht nur auf Wunsch.
     * Ist EIN Dokument schon einem anderen Kunden zugeordnet oder zeigen die
     * Dokumente verschiedene Personen, wird nichts zugeordnet.
     */
    public function assignDocumentsToCustomer(Request $request)
    {
        $this->validateJson($request, [
            'document_ids' => 'required|array|min:1|max:10',
            'document_ids.*' => 'uuid',
            'customer_id' => 'required|uuid',
            'apply_fields' => 'nullable|array',
            'apply_fields.*' => 'string|in:birth_date,birth_place,address,phone,nationality,marital_status,gender,email2,health_insurance,iban,occupation,employer,tax_id,beschaeftigung',
            'create_contract' => 'nullable|boolean',
            'visibility' => 'nullable|in:customer,internal',
        ]);

        $customer = Customer::find($request->customer_id);
        if (! $customer) {
            return response()->json(['message' => 'Dieser Kunde existiert nicht (mehr).'], 404);
        }
        abort_unless(auth()->user()->canAccessCustomer($customer->id), 403);

        $ids = array_values(array_unique($request->input('document_ids')));
        $documents = Document::whereIn('id', $ids)->get();
        if ($documents->count() !== count($ids)) {
            return response()->json(['message' => 'Mindestens ein Dokument wurde nicht gefunden.'], 404);
        }
        foreach ($documents as $document) {
            $this->authorizeDocument($document);
            if ($document->customer_id && (string) $document->customer_id !== (string) $customer->id) {
                return response()->json(['message' => 'Bereits einem anderen Kunden zugeordnet: '.$document->file_name], 422);
            }
        }

        // Verschiedene Personen in der Auswahl -> nicht blind an EINEN Kunden.
        $merged = $this->intake->mergeExtractions($documents);
        if (! empty($merged['_conflicts'])) {
            return response()->json([
                'message' => implode(' ', $merged['_conflicts']).' Bitte die Dokumente einzeln zuordnen.',
                'conflicts' => $merged['_conflicts'],
            ], 422);
        }

        foreach ($documents as $document) {
            if (! $document->customer_id && ! $this->intake->assignToCustomer($document, $customer, auth()->id())) {
                return response()->json(['message' => 'Dokument wurde soeben einem anderen Kunden zugeordnet: '.$document->file_name], 422);
            }
        }
        if ($request->filled('visibility')) {
            Document::whereIn('id', $documents->pluck('id'))->update(['visibility' => $request->visibility, 'updated_by' => auth()->id()]);
        }

        $primary = $documents->first();
        $applied = $this->intake->applyExtractedToCustomer($primary, $customer, $request->input('apply_fields', []), auth()->id(), $merged);

        $contract = null;
        $weitere = [];
        $vertragHinweis = null;
        if ($request->boolean('create_contract')) {
            [$contract, $weitere, $vertragHinweis] = $this->vertraegeAnlegen($primary, $customer, $merged);
        }
        // Jedes Dokument an einen vorhandenen Vertrag des Kunden haengen
        // (Identitaet: Vertrags-Nr./FIN/MaLo ...), Zaehlerfotos in die
        // Verbrauchshistorie - wie bei der Einzel-Zuordnung.
        foreach ($documents as $document) {
            $linked = $this->intake->linkMatchingContract($document->fresh(), $customer);
            $contract ??= $linked;
        }

        $invited = $contract !== null && $this->portal->autoInvite($customer, auth()->id());

        foreach ($documents as $document) {
            $this->markDecision($document, 'accepted');
        }

        return response()->json([
            'ok' => true,
            'customer_id' => $customer->id,
            'customer_url' => route('admin.customer', $customer->id).'#tab-dokumente',
            'customer_name' => $customer->user?->name ?? $customer->customer_number,
            'customer_number' => $customer->customer_number,
            'applied_fields' => $applied,
            'contract_id' => $contract?->id,
            'weitere_contract_ids' => array_map(fn ($c) => $c->id, $weitere),
            'contract_hinweis' => $vertragHinweis,
            'invited' => $invited,
            'documents' => $documents->count(),
        ]);
    }

    /**
     * Antwort, wenn die Neuanlage am Dubletten-Schutz scheitert. Statt nur
     * "Bitte stattdessen zuordnen" zu sagen, liefert sie den gefundenen
     * Kunden mit - die Oberflaeche bietet damit sofort "Diesem Kunden
     * zuordnen" an. Liegt der Kunde ausserhalb des Portfolios des
     * Mitarbeiters, werden weder Name noch ID genannt (wie bei den
     * Zuordnungs-Vorschlaegen; vorher stand der Name in der Meldung).
     */
    private function duplicateResponse(DuplicateCustomerException $e): JsonResponse
    {
        $found = $e->matchResult->customer;
        $score = $e->matchResult->score;
        if ($found === null || ! auth()->user()->canAccessCustomer($found->id)) {
            return response()->json([
                'message' => 'Es existiert bereits ein aehnlicher Kunde ('.$score.' Punkte) ausserhalb Ihres Portfolios. Bitte an Admin/Manager uebergeben.',
            ], 422);
        }
        $name = $found->user?->name ?? $found->customer_number;

        return response()->json([
            'message' => 'Es existiert bereits ein aehnlicher Kunde ('.$name.', '.$score.' Punkte). Bitte stattdessen zuordnen.',
            'duplicate' => [
                'customer_id' => $found->id,
                'name' => $name,
                'customer_number' => $found->customer_number,
                'score' => $score,
            ],
        ], 422);
    }

    /**
     * Mehrere Dokumente auf einmal loeschen (Select-All / Bulk-Delete im
     * Eingang). Jedes Dokument wird einzeln berechtigt geprueft; Datei +
     * Datensatz werden entfernt und protokolliert. Hart auf 100 begrenzt.
     *
     * Bewusst nur EINGANGS-Dokumente (noch keinem Kunden zugeordnet): der
     * Bulk-Loeschknopf ist Teil der Eingangs-Triage. Bereits zugeordnete
     * Dokumente (Vertraege, Policen, Ausweise in einer Kundenakte) duerfen
     * hier NICHT mit weggeloescht werden - sie werden einzeln in der
     * Kundenakte entfernt (mit der dortigen Berechtigung). Der ganze Vorgang
     * laeuft in einer Transaktion: bricht ein Dokument die Berechtigung, wird
     * NICHTS geloescht (kein Teil-Loeschen mit anschliessendem 403).
     */
    public function bulkDelete(Request $request)
    {
        $this->validateJson($request, [
            'document_ids' => 'required|array|min:1|max:100',
            'document_ids.*' => 'uuid',
        ]);

        $ids = array_values(array_unique($request->input('document_ids')));
        // Nur unzugeordnete Eingangs-Dokumente - zugeordnete bleiben unberuehrt.
        $documents = Document::whereIn('id', $ids)->whereNull('customer_id')->get();
        foreach ($documents as $document) {
            $this->authorizeDocument($document);
        }

        $deleted = DB::transaction(function () use ($documents) {
            $count = 0;
            foreach ($documents as $document) {
                ActivityLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'document_deleted',
                    'entity_type' => 'document',
                    'entity_id' => $document->id,
                    'meta' => json_encode([
                        'customer_id' => null,
                        'file' => $document->file_name,
                        'bulk' => true,
                    ], JSON_UNESCAPED_UNICODE),
                ]);
                $document->delete();
                $count++;
            }
            return $count;
        });

        // Dateien erst NACH erfolgreichem Commit loeschen (ein Rollback darf
        // keine bereits entfernte Datei hinterlassen). Fehlt eine Datei schon,
        // ist der Datensatz trotzdem weg - kein harter Fehler.
        foreach ($documents as $document) {
            try {
                Storage::disk($document->disk ?: 'local')->delete($document->file_path);
            } catch (\Throwable $e) {
                // Datei evtl. schon weg - ignorieren.
            }
        }

        // Wurde ein ausgewaehltes Dokument uebersprungen (weil bereits
        // zugeordnet), ehrlich zurueckmelden statt stillschweigend weniger zu
        // loeschen als angeklickt.
        $skipped = count($ids) - $deleted;

        return response()->json([
            'ok' => true,
            'deleted' => $deleted,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Vorschau fuer eine MANUELLE Mehrfachauswahl im Eingang: liefert dieselbe
     * zusammengefuehrte Extraktion + Familien-Erkennung wie ein automatisch
     * gruppierter Vorgang, damit der Mitarbeiter beliebige Dokumente (z.B.
     * Ausweis-Vorderseite + Rueckseite, die getrennt hochgeladen wurden) selbst
     * zu EINEM Kunden buendeln kann. Reine Anzeige - angelegt wird erst ueber
     * create-customer-batch (das serverseitig erneut zusammenfuehrt und prueft).
     */
    public function batchPreview(Request $request)
    {
        $this->validateJson($request, [
            'document_ids' => 'required|array|min:1|max:10',
            'document_ids.*' => 'uuid',
        ]);

        $ids = array_values(array_unique($request->input('document_ids')));
        $documents = Document::whereIn('id', $ids)->get();
        if ($documents->count() !== count($ids)) {
            return response()->json(['message' => 'Mindestens ein Dokument wurde nicht gefunden.'], 404);
        }
        foreach ($documents as $document) {
            $this->authorizeDocument($document);
            if ($document->customer_id) {
                return response()->json(['message' => 'Bereits zugeordnet: '.$document->file_name], 422);
            }
        }

        return response()->json($this->buildBatchMeta($documents));
    }

    /**
     * Baut die Vorschau-/Vorgang-Metadaten fuer eine Gruppe Eingangs-Dokumente
     * (zusammengefuehrte Extraktion, Konflikte, Familien-Erkennung). Wird sowohl
     * fuer automatisch gruppierte Vorgaenge (inbox) als auch fuer manuelle
     * Mehrfachauswahl (batchPreview) genutzt - eine einzige Wahrheit.
     *
     * @param  Collection<int,Document>  $group
     * @return array<string,mixed>
     */
    private function buildBatchMeta($group): array
    {
        $familyService = app(FamilyBundleService::class);
        $merged = $this->intake->mergeExtractions($group);
        $conflicts = $merged['_conflicts'] ?? [];
        unset($merged['_conflicts']);
        $person = $merged['person'] ?? [];
        // Familien-Erkennung: >= 2 Personen im Vorgang -> die UI bietet den
        // Krankenkassen-Fall an (Haupt-Frage, Wechsel, Stichtag).
        $persons = $familyService->detectPersons($group);
        // Urkunden (Heirat, Geburt) belegen Beziehungen - auch bei
        // verschiedenen Familiennamen (Phase 3, data.erkennung).
        $beziehungen = count($persons) >= 2 ? $familyService->beziehungen($group, $persons) : [];
        $vorschlag = count($persons) >= 2 ? $familyService->vorschlag($persons, $beziehungen) : null;

        return [
            'ids' => $group->pluck('id')->values()->all(),
            'file_names' => $group->pluck('file_name')->values()->all(),
            'merged' => $merged,
            'conflicts' => array_values($conflicts),
            'ready' => $group->every(fn ($d) => ! $d->aiInProgress()),
            'has_name' => trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')) !== '',
            'persons' => $persons,
            // Hauptversicherte Person nur mit BELEG (Arbeitsvertrag,
            // Gehaltsabrechnung, Mitgliedsbescheinigung) - sonst null und
            // der Mitarbeiter waehlt. Beziehung und Status sind getrennte
            // Vorschlaege, Warnungen und moegliche Dubletten im Bestand
            // stehen in der Pruefmaske.
            'haupt_suggest' => $vorschlag['haupt_index'] ?? (count($persons) === 1 ? 0 : null),
            'family_vorschlag' => $vorschlag,
            'family_bestand' => count($persons) >= 2 && auth()->user() !== null
                ? (object) $familyService->bestandPruefen($persons, auth()->user()) : (object) [],
            'has_health_cards' => $group->contains(fn ($d) => $d->ai_type === 'gesundheitskarte'),
            // Ist ein Zaehlerfoto im Vorgang, kann das Review-Modal den
            // abgelesenen Stand anzeigen (sonst blieb der Hinweisblock im
            // Batch-Modus immer aus - dem merged-Objekt fehlt ein ai_type).
            'has_meter_photo' => $group->contains(fn ($d) => $d->ai_type === 'zaehlerfoto'),
            'beziehungen' => $beziehungen,
            // Je Dokument: erkannter Typ mit Sicherheit, Seiten und die
            // Person, der es gehoert - die Pruefmaske zeigt das als Liste
            // und erlaubt die Korrektur des Typs.
            'dokumente' => $group->map(fn ($d) => $this->dokumentUebersicht($d, $persons))->values()->all(),
            'typen' => collect(Document::AI_TYPES)->map(fn ($t) => $t['label'])->all(),
        ];
    }

    /**
     * Erkennungs-Uebersicht EINES Dokuments fuer die Pruefmaske (aus dem
     * Umschlag data.erkennung; aeltere Analysen ohne Umschlag liefern nur
     * den Typ).
     *
     * @param  list<array<string,mixed>>  $persons
     * @return array<string,mixed>
     */
    private function dokumentUebersicht(Document $d, array $persons): array
    {
        $daten = $d->getAttribute('ai_extracted');
        $e = is_array($daten) && is_array($daten[UniversalDocumentRecognizer::SCHLUESSEL] ?? null)
            ? $daten[UniversalDocumentRecognizer::SCHLUESSEL] : [];
        $typ = (string) ($d->ai_type ?: 'sonstiges');
        $person = null;
        foreach ($persons as $i => $p) {
            if (in_array((string) $d->id, (array) ($p['eigene_dokumente'] ?? []), true)) {
                $person = $i;
                break;
            }
        }
        $felder = is_array($e['felder'] ?? null) ? $e['felder'] : [];

        return [
            'id' => (string) $d->id,
            'file_name' => (string) $d->file_name,
            'typ' => $typ,
            'typ_label' => isset(Document::AI_TYPES[$typ]) ? Document::AI_TYPES[$typ]['label'] : $typ,
            'sicherheit' => (string) ($e['sicherheit'] ?? ($typ === 'sonstiges' ? 'unbekannt' : 'vermutet')),
            'quelle' => $e['quelle'] ?? null,
            'alternativen' => $this->alternativTypen((array) ($e['alternativen'] ?? [])),
            'seiten' => array_values(array_filter((array) ($e['seiten'] ?? []), 'is_array')),
            'hinweise' => array_values(array_filter((array) ($e['hinweise'] ?? []), 'is_string')),
            'vorschlaege' => array_values(array_filter((array) ($e['vorschlaege'] ?? []), 'is_array')),
            'felder_pruefen' => count(array_filter($felder, fn ($f) => is_array($f) && in_array($f['status'] ?? null, ['pruefen', 'widerspruch'], true))),
            'person_index' => $person,
        ];
    }

    /**
     * Nur bekannte Typen, mit Anzeigenamen.
     *
     * @param  array<mixed>  $alternativen
     * @return list<array{typ: string, label: string}>
     */
    private function alternativTypen(array $alternativen): array
    {
        $out = [];
        foreach ($alternativen as $a) {
            $typ = is_array($a) ? (string) ($a['typ'] ?? '') : '';
            if (isset(Document::AI_TYPES[$typ])) {
                $out[] = ['typ' => $typ, 'label' => Document::AI_TYPES[$typ]['label']];
            }
        }

        return $out;
    }

    /**
     * Mitarbeiter korrigiert oder bestaetigt den Dokumenttyp. Die Korrektur
     * wird protokolliert (KorrekturWissen) und spaeter als VORSCHLAG fuer
     * Dokumente derselben Bauform angeboten - nie automatisch angewandt.
     */
    public function dokumenttyp(Request $request, $id)
    {
        $this->validateJson($request, ['typ' => 'required|string|in:'.implode(',', array_keys(Document::AI_TYPES))]);
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        $alt = (string) ($document->ai_type ?: 'sonstiges');
        $neu = (string) $request->input('typ');
        app(KorrekturWissen::class)->erfasse($document, ErkennungKorrektur::ART_TYP, null, $alt, $neu, auth()->id());

        $daten = $document->getAttribute('ai_extracted');
        $daten = is_array($daten) ? $daten : [];
        $e = is_array($daten[UniversalDocumentRecognizer::SCHLUESSEL] ?? null) ? $daten[UniversalDocumentRecognizer::SCHLUESSEL] : [];
        $e['typ'] = $neu;
        $e['sicherheit'] = UniversalDocumentRecognizer::BESTAETIGT;
        $e['bestaetigt_von'] = auth()->id();
        $e['hinweise'] = [];
        if ($alt !== $neu) {
            $e['korrigiert_von_typ'] = $alt;
        }
        $daten[UniversalDocumentRecognizer::SCHLUESSEL] = $e;
        $document->forceFill([
            'ai_type' => $neu,
            'ai_extracted' => $daten,
            'updated_by' => auth()->id(),
        ])->save();

        return response()->json([
            'ok' => true,
            'typ' => $neu,
            'typ_label' => Document::AI_TYPES[$neu]['label'],
            'sicherheit' => UniversalDocumentRecognizer::BESTAETIGT,
        ]);
    }

    /**
     * Kundensuche fuer die Zuordnungs-UI - beschraenkt auf Kunden, die
     * der Mitarbeiter sehen darf (Portfolio + Vertretungen).
     */
    public function customerSearch(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $user = auth()->user();
        // Suche ueber ALLE Kundenfelder (Name, Nummer, Anschrift, Kennzeichen,
        // Zaehlernummer ...), damit ein Dokument dem richtigen Kunden mit jeder
        // vorliegenden Information zugeordnet werden kann.
        $customers = Customer::with('user')
            ->when(! $user->canSeeAllCustomers(), fn ($query) => $query->whereIn('customers.id', $user->visibleCustomerIdsWithSubstitution()))
            ->search($q)
            ->limit(15)->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->user?->name,
                'number' => $c->customer_number,
                'email' => $c->user?->email,
            ]);

        return response()->json($customers);
    }

    /**
     * Zuordnungs-Vorschlaege zu einem Eingangs-Dokument: die naechstliegenden
     * Kunden aus den gelesenen Angaben (Identitaetsmerkmale zuerst, dann
     * Personendaten). Wird beim Oeffnen des Zuordnungs-Dialogs geladen, damit
     * der Mitarbeiter nicht selbst suchen muss.
     *
     * Sichtbarkeit wie ueberall: Kunden ausserhalb des Portfolios werden NICHT
     * genannt - nur als Zahl gemeldet, damit der Mitarbeiter weiss, dass er an
     * Admin/Manager uebergeben muss.
     */
    public function customerSuggestions(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        // Mehrfachauswahl: Vorschlaege aus allen ausgewaehlten Dokumenten
        // gemeinsam (gleiche Zusammenfuehrung wie bei der Batch-Vorschau).
        // Eingabe wie bei den Schwester-Endpunkten validieren (Array aus
        // UUIDs, hart begrenzt) - sonst laeuft eine beliebig lange/kaputte
        // Liste in whereIn (Query-Kosten bzw. 500 bei verschachteltem Wert).
        $this->validateJson($request, [
            'ids' => 'nullable|array|max:10',
            'ids.*' => 'uuid',
        ]);
        $extraIds = array_values(array_unique(array_filter((array) $request->input('ids', []))));
        $extracted = $document->ai_extracted ?: [];
        if ($extraIds !== []) {
            $documents = Document::whereIn('id', array_merge([$document->id], $extraIds))
                ->whereNull('customer_id')->get()
                ->each(fn ($d) => $this->authorizeDocument($d));
            $extracted = $this->intake->mergeExtractions($documents);
            unset($extracted['_conflicts']);
        }

        $suggestions = $this->intake->findSuggestions($extracted, 5, $document);
        $user = auth()->user();
        $visible = array_values(array_filter(
            $suggestions,
            fn ($s) => $user->canAccessCustomer($s['customer_id'])
        ));

        return response()->json([
            'suggestions' => $visible,
            'hidden' => count($suggestions) - count($visible),
        ]);
    }

    /**
     * DIAGNOSE: den TATSAECHLICH erkannten Text eines Dokuments anzeigen.
     *
     * WARUM (Betreiber-Frage 28.08.2026 - "warum wird die E-Mail nicht
     * erkannt, sie steht doch immer an derselben Stelle?"): Wenn ein Feld
     * fehlt, sieht der Betreiber das BILD - dort steht die Angabe klar
     * lesbar. Was der Parser sieht, ist aber der OCR-TEXT, und der kann an
     * einer einzigen Stelle anders aussehen ("Maii" statt "Mail", "©" statt
     * "@"). Ohne diesen Text ist jede Fehlersuche RATEN: man aendert eine
     * Regel, laedt neu hoch, schaut nach - und faengt von vorn an. Diese
     * Ansicht beendet das: sie zeigt in fuenf Sekunden, woran es liegt.
     *
     * KOSTENLOS und OHNE KI - es laeuft dieselbe gratis Vorstufe wie bei der
     * Analyse (PDF-Textebene, sonst Tesseract). Der Text wird NICHT
     * gespeichert (Datenminimierung, wie ueberall sonst): er wird bei jedem
     * Aufruf neu aus der Datei gelesen und nur ausgegeben.
     *
     * Nur admin/manager: der Rohtext enthaelt das GANZE Dokument und damit
     * mehr als die geprueften Felder.
     */
    public function ocrText(string $id, PdfTextLayerExtractor $pdfText, TesseractTextExtractor $ocr)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);
        if (! in_array(auth()->user()?->role, ['admin', 'manager'], true)) {
            return response()->json([
                'message' => 'Der erkannte Rohtext ist der Verwaltung vorbehalten (er enthaelt das ganze Dokument).',
            ], 403);
        }

        $disk = Storage::disk($document->disk ?: 'local');
        if (! $disk->exists($document->file_path)) {
            return response()->json(['message' => 'Die Datei ist nicht mehr vorhanden.'], 404);
        }

        $binary = $disk->get($document->file_path);
        $mime = $document->mimeType();

        // Gleiche Reihenfolge wie die Analyse: erst die (gratis, fehlerfreie)
        // Textebene eines digitalen PDF, sonst OCR. So sieht der Betreiber
        // genau den Text, mit dem der Parser gearbeitet hat.
        $quelle = null;
        $text = '';
        if (str_contains($mime, 'pdf') && $pdfText->isAvailable()) {
            $text = $pdfText->extract($binary);
            $quelle = $text !== '' ? 'PDF-Textebene (digitales PDF, fehlerfrei)' : null;
        }
        if ($text === '' && $ocr->isAvailable()) {
            $text = $ocr->extract($binary, $mime);
            $quelle = $text !== '' ? 'OCR (Tesseract) - Bild/Scan, Lesefehler moeglich' : $quelle;
        }

        if ($text === '') {
            return response()->json([
                'message' => $ocr->isAvailable() || $pdfText->isAvailable()
                    ? 'Aus dieser Datei liess sich kein Text gewinnen.'
                    : 'Weder OCR noch PDF-Textebene sind auf diesem Server verfuegbar.',
            ], 422);
        }

        return response()->json([
            'quelle' => $quelle,
            'zeichen' => mb_strlen($text),
            'hinweis' => 'Dieser Text wird NICHT gespeichert - er wurde soeben aus der Datei gelesen.',
            'text' => $text,
        ]);
    }

    /**
     * Analyse erneut anstossen. Ist ein KI-Anbieter konfiguriert, erzwingt
     * die manuelle Wiederholung die kostenpflichtige KI-Stufe (Mitarbeiter-
     * Eskalation ueber den "Mit KI analysieren"-Button) - die kostenlose
     * OCR-Vorstufe wird uebersprungen. Ohne KI-Anbieter laeuft nur die
     * OCR-Analyse erneut (z.B. Retry nach Fehler).
     */
    public function reanalyze(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->authorizeDocument($document);

        if (! $this->analyzer->isEnabled()) {
            return response()->json(['message' => 'Analyse ist nicht konfiguriert (kein KI-Anbieter und keine OCR-Stufe aktiv).'], 422);
        }
        if ($document->aiInProgress()) {
            return response()->json(['message' => 'Analyse laeuft bereits.'], 422);
        }

        // "Neu analysieren" laeuft standardmaessig die normale kostenlose
        // Kette (Vorlagen-Parser -> OCR -> ggf. KI) - so wirken Parser-
        // Verbesserungen auch auf bereits hochgeladene Dokumente. Die teure
        // KI wird nur auf ausdruecklichen Wunsch erzwungen (force_ai, eigener
        // Button). fresh=true: das Duplikat-Ergebnis wird bewusst NICHT
        // wiederverwendet, die Datei wird wirklich neu gelesen.
        $forceAi = $request->boolean('force_ai') && $this->analyzer->providerEnabled();

        // Kostenbremse fuer die ERZWUNGENE KI-Stufe (jeder Klick = ein
        // bezahlter Claude-Aufruf, der die gratis Vorstufe ueberspringt):
        // 1) nur Verwaltung (admin/manager) darf sie ausloesen - Mitarbeiter/
        //    Support bekommen weiterhin den kostenlosen Re-Run (Parser/OCR);
        // 2) zusaetzlich ein enges Tageslimit je Nutzer, damit auch ein
        //    Verwaltungs-Account nicht versehentlich hunderte Aufrufe erzeugt.
        //    Das grosszuegige Routen-Throttle (300/10min) schuetzt davor nicht.
        if ($forceAi) {
            if (! in_array(auth()->user()->role, ['admin', 'manager'], true)) {
                return response()->json([
                    'message' => 'Die kostenpflichtige KI-Analyse darf nur die Verwaltung (Admin/Manager) ausloesen. '
                        .'Die kostenlose Neuanalyse steht dir weiter zur Verfuegung.',
                ], 403);
            }
            $limit = max(1, (int) config('services.ocr.force_ai_daily_limit', 40));
            $executed = RateLimiter::attempt(
                'force-ai-doc:'.auth()->id(),
                $limit,
                fn () => true,
                86400,
            );
            if (! $executed) {
                return response()->json([
                    'message' => 'Tageslimit fuer die kostenpflichtige KI-Analyse erreicht ('.$limit
                        .'/Tag). Bitte morgen erneut oder die kostenlose Neuanalyse nutzen.',
                ], 429);
            }
        }

        $document->update(['ai_status' => 'pending', 'ai_error' => null]);
        AnalyzeDocumentJob::dispatch($document->id, forceAi: $forceAi, fresh: true);

        return response()->json(['ok' => true]);
    }

    /* ---------------------------------------------------------------
     | Intern
     * -------------------------------------------------------------- */

    private function portalCustomer(): Customer
    {
        return Customer::firstOrCreate(
            ['user_id' => auth()->id()],
            ['customer_number' => 'C-'.strtoupper(Str::random(8))]
        );
    }

    /**
     * Vom Mitarbeiter im Modal eingetragenen Namen in die Extraktion
     * uebernehmen. So laesst sich ein Kunde auch dann anlegen, wenn die
     * automatische Namenserkennung nichts (Sicheres) geliefert hat - der
     * Mitarbeiter sieht das Dokument und traegt Vor-/Nachname selbst ein.
     * Eine explizite Eingabe hat Vorrang vor dem extrahierten Wert.
     *
     * @param array<string,mixed> $extracted
     * @return array<string,mixed>
     */
    private function applyManualName(Request $request, array $extracted): array
    {
        $first = trim((string) $request->input('first_name', ''));
        $last = trim((string) $request->input('last_name', ''));
        if ($first !== '') {
            $extracted['person']['first_name'] = $first;
        }
        if ($last !== '') {
            $extracted['person']['last_name'] = $last;
        }
        return $extracted;
    }

    /**
     * Werber aus dem Review-Modal (Neukunden-Bericht/Provision) auf den neu
     * angelegten Kunden anwenden: 'u:{id}' = Mitarbeiter, 'p:{uuid}' =
     * Partner. Nur Verwaltung darf den Werber setzen; ungueltige Schluessel
     * werden still ignoriert - die Kundenanlage selbst scheitert daran nie.
     */
    private function applyWerber(Request $request, Customer $customer): void
    {
        if (! $request->filled('werber') || ! in_array(auth()->user()->role, ['admin', 'manager'])) {
            return;
        }
        $values = Customer::resolveWerberKey($request->input('werber'));
        if ($values['acquired_by'] !== null || $values['acquired_by_partner_id'] !== null) {
            $customer->update($values);
        }
    }

    /**
     * Kunden-Dokumente nur mit Portfolio-Zugriff. Eingangs-Dokumente (noch
     * kein Kunde) duerfen Admin/Manager immer oeffnen; Mitarbeiter mit
     * eingeschraenktem Portfolio nur ihre EIGENEN Uploads - konsistent mit
     * der Sichtbarkeits-Einschraenkung in inbox() (Datenminimierung: die
     * Listen-Ansicht war schon gescopet, die Aktions-Endpunkte sonst nicht).
     */
    private function authorizeDocument(Document $document): void
    {
        $user = auth()->user();
        if ($document->customer_id) {
            if (! $user->canAccessCustomer($document->customer_id)) {
                abort(403, 'Kein Zugriff auf diesen Kunden.');
            }
            return;
        }
        if (! $user->canSeeAllCustomers() && (int) $document->uploaded_by !== (int) $user->id) {
            abort(403, 'Kein Zugriff auf dieses Dokument.');
        }
    }

    /**
     * Match-Vorschlag fuer die Anzeige bereinigen: Name/Kundennummer eines
     * Kunden ausserhalb des Portfolios des aktuellen Betrachters duerfen
     * nicht offengelegt werden, auch wenn der Zuordnen-Button ohnehin
     * ausgeblendet ist (sonst per View-Source/JSON-Blob sichtbar).
     */
    private function scrubMatch(?array $match): ?array
    {
        if ($match === null) {
            return null;
        }
        if (auth()->user()?->canAccessCustomer($match['customer_id']) === true) {
            return $match;
        }
        return ['out_of_portfolio' => true, 'score' => $match['score'], 'tier' => $match['tier']];
    }

    /** Portal-/CRM-Upload in ein Document verwandeln (Seiten -> PDF oder Original-PDF). */
    private function storeAsDocument(Request $request, string $directory, ?string $customerId, ?string $contractId, string $visibility): Document
    {
        if ($request->hasFile('pdf')) {
            return $this->createPdfDocument($request->file('pdf'), $directory, $customerId, $visibility, $contractId);
        }

        $binaries = array_map(
            fn ($f) => (string) file_get_contents($f->getRealPath()),
            $request->file('pages', [])
        );
        return $this->createScanDocument($binaries, $directory, $customerId, $visibility, $contractId);
    }

    /** @param list<string> $imageBinaries */
    private function createScanDocument(array $imageBinaries, string $directory, ?string $customerId, string $visibility, ?string $contractId = null): Document
    {
        // Fehlt die GD-Erweiterung auf dem Server, laesst sich zwar kein PDF aus
        // mehreren Bildern bauen - ein EINZELNES Bild kann aber direkt
        // gespeichert und analysiert werden (OCR/Vision lesen Bilder ohnehin).
        // So funktioniert der Upload einzelner Foto-/Screenshot-Dateien auch
        // ohne GD; nur das Buendeln mehrerer Seiten braucht sie weiterhin.
        if (count($imageBinaries) === 1 && ! $this->pdfBuilder->canBuild()) {
            return $this->createRawImageDocument($imageBinaries[0], $directory, $customerId, $visibility, $contractId);
        }

        $pdfBytes = $this->pdfBuilder->build($imageBinaries);
        $path = $directory.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $pdfBytes);

        return $this->createDocument(
            customerId: $customerId,
            contractId: $contractId,
            fileName: 'Scan '.now()->format('d.m.Y H.i').'.pdf',
            path: $path,
            size: strlen($pdfBytes),
            pageCount: count($imageBinaries),
            visibility: $visibility,
        );
    }

    /**
     * Speichert ein einzelnes Bild UNVERAENDERT als Dokument (Fallback, wenn
     * die GD-Erweiterung fehlt und keine Bild->PDF-Konvertierung moeglich ist).
     * Die Analyse (OCR/Vision) verarbeitet Bilddateien direkt.
     */
    private function createRawImageDocument(string $binary, string $directory, ?string $customerId, string $visibility, ?string $contractId): Document
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary) ?: 'image/jpeg';
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };
        $path = $directory.'/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($path, $binary);

        return $this->createDocument(
            customerId: $customerId,
            contractId: $contractId,
            fileName: 'Bild '.now()->format('d.m.Y H.i').'.'.$ext,
            path: $path,
            size: strlen($binary),
            pageCount: 1,
            visibility: $visibility,
        );
    }

    private function createPdfDocument(UploadedFile $file, string $directory, ?string $customerId, string $visibility, ?string $contractId = null): Document
    {
        $path = $file->store($directory, 'local');

        // Anzeigename immer mit .pdf-Endung, damit Viewer und Analyse den
        // Inhalt korrekt behandeln (Client-Namen sind nicht verlaesslich).
        $fileName = $file->getClientOriginalName();
        if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'pdf') {
            $fileName = (pathinfo($fileName, PATHINFO_FILENAME) ?: 'Dokument').'.pdf';
        }

        return $this->createDocument(
            customerId: $customerId,
            contractId: $contractId,
            fileName: $fileName,
            path: $path,
            size: (int) $file->getSize(),
            pageCount: null,
            visibility: $visibility,
        );
    }

    /**
     * Obergrenze fuer die Summe der Bilddaten eines Buendels: schuetzt
     * Speicher (alle Seiten werden fuer den PDF-Bau im RAM gehalten) und
     * haelt das Ergebnis unter dem Analyse-Limit von 20 MB.
     *
     * @param list<UploadedFile> $files
     */
    private function guardTotalImageSize(array $files): void
    {
        $total = array_sum(array_map(fn ($f) => (int) $f->getSize(), $files));
        if ($total > 25 * 1024 * 1024) {
            $this->failJson('Die Bilder sind zusammen zu gross (max. 25 MB pro Dokument).');
        }
    }

    /**
     * Validierung mit garantierter JSON-Fehlerantwort: die App rendert
     * Exceptions nur unter api/* als JSON (bootstrap/app.php), diese
     * XHR-Endpunkte brauchen aber immer strukturierte 422-Antworten.
     */
    private function validateJson(Request $request, array $rules): array
    {
        try {
            return $request->validate($rules);
        } catch (ValidationException $e) {
            $this->failJson((string) $e->validator->errors()->first());
        }
    }

    /** Bricht mit einer JSON-422-Antwort ab (fuer die XHR-Frontends). */
    private function failJson(string $message): never
    {
        throw new HttpResponseException(
            response()->json(['message' => $message], 422)
        );
    }

    private function createDocument(?string $customerId, ?string $contractId, string $fileName, string $path, int $size, ?int $pageCount, string $visibility): Document
    {
        $aiEnabled = $this->analyzer->isEnabled();

        $document = Document::create([
            'customer_id' => $customerId,
            'contract_id' => $contractId,
            'category' => 'other',
            'file_name' => $fileName,
            'file_path' => $path,
            'disk' => 'local',
            'visibility' => $visibility,
            'color' => 'green',
            'uploaded_by' => auth()->id(),
            'file_size' => $size,
            'ai_status' => $aiEnabled ? 'pending' : 'none',
            'page_count' => $pageCount,
        ]);

        if ($aiEnabled) {
            AnalyzeDocumentJob::dispatch($document->id);
        }

        return $document;
    }

    /**
     * Status-JSON fuer die Poll-Anzeigen. $internal steuert, ob interne
     * Details (Fehlertext, Match) mitgegeben werden - Kunden im Portal
     * bekommen sie nicht.
     */
    private function statusPayload(Document $document, bool $internal = false): array
    {
        $extracted = $document->ai_extracted ?? [];
        $label = $document->aiTypeLabel();

        return [
            'id' => $document->id,
            'status' => $document->ai_status,
            'type' => $document->ai_type,
            // Typ-Label lokalisiert (Portal kann Arabisch sein; ar.json)
            'type_label' => $label !== null ? __($label) : null,
            'confidence' => $document->ai_confidence,
            'summary' => $document->ai_summary,
            'error' => $internal ? $document->ai_error : null,
            'file_name' => $document->file_name,
            'category_label' => __(Document::CATEGORIES[$document->category] ?? $document->category),
            'customer_id' => $document->customer_id,
            'contract_id' => $document->contract_id,
            'match' => $internal ? $this->scrubMatch($extracted['match'] ?? null) : null,
        ];
    }

    /**
     * Vertrag (und weitere Vertraege) aus dem Dokument anlegen - ohne dass
     * eine FACHLICHE Ablehnung die Zuordnung mit einem 500er abbricht.
     *
     * KI-135: steht die Vertragsnummer schon an einer anderen Akte oder ist
     * der Kunde ein abhaengiges Kind (KI-096), endete der Aufruf frueher als
     * Serverfehler - im Stapel-Weg sogar NACHDEM der Kunde angelegt und die
     * Dokumente zugeordnet waren. Der Mitarbeiter sah "Fehler" und wusste
     * nicht, was schon passiert war. Jetzt bleibt die Zuordnung bestehen,
     * es entsteht kein Vertrag, und der Grund steht in der Erfolgsmeldung.
     *
     * @param  array<string, mixed>|null  $merged
     * @return array{0: ?Contract, 1: list<Contract>, 2: ?string}
     */
    private function vertraegeAnlegen(Document $document, Customer $customer, ?array $merged = null): array
    {
        $hinweise = [];
        $contract = null;
        $weitere = [];
        try {
            $contract = $this->intake->createContractFromExtraction($document, $customer, auth()->id(), $merged);
        } catch (VertragsnummerVergebenException|AbhaengigerKundeException $e) {
            $hinweise[] = $e->getMessage();
        }
        try {
            $weitere = $this->intake->createWeitereVertraege($document, $customer, auth()->id(), $merged);
        } catch (VertragsnummerVergebenException|AbhaengigerKundeException $e) {
            $hinweise[] = $e->getMessage();
        }

        return [$contract, $weitere, $hinweise === [] ? null : implode(' ', array_unique($hinweise))];
    }

    /** Letzten KI-Vorschlag zu diesem Dokument als entschieden markieren. */
    private function markDecision(Document $document, string $status): void
    {
        $document->aiDecisions()->where('status', 'suggested')->latest()->first()?->update([
            'status' => $status,
            'decided_by' => auth()->id(),
            'decided_at' => now(),
        ]);
    }
}
