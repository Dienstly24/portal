<?php

namespace App\Services\Gkv;

use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\User;
use App\Services\Gkv\Pdf\GkvFeldWerte;
use App\Services\Gkv\Pdf\GkvPdfEngine;
use App\Services\Pdf\PdfDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Erzeugt das ausgefuellte Kassenformular eines Antrags und legt es als
 * INTERNES Dokument in die Kundenakte (documents, nicht als LONGBLOB am
 * Antrag - so gelten Papierkorb, Loeschung und Zugriffsregeln der Akte).
 */
class GkvAntragPdfService
{
    public const ERLAUBT_IN = ['entwurf', 'bereit', 'in_pruefung', 'genehmigt', 'versand_fehlgeschlagen'];

    public function __construct(private GkvPdfEngine $engine, private GkvFormularService $formulare, private GkvAntragService $antraege)
    {
    }

    /** @return array{dokument: Document, leere_felder: list<string>} */
    public function erzeugen(GkvAntrag $antrag, User $user): array
    {
        if (! $user->isStaff() || ! $antrag->istSichtbarFuer($user)) {
            throw new GkvFehler('Keine Berechtigung fuer diesen Antrag.');
        }
        if (! in_array($antrag->status, self::ERLAUBT_IN, true)) {
            throw new GkvFehler('In diesem Status wird kein neues PDF mehr erzeugt.');
        }
        $version = $antrag->vorlage;
        if (! $version) {
            $aktiv = GkvFormular::where('krankenkasse_id', $antrag->krankenkasse_id)
                ->where('form_type', 'mitgliedsantrag')->value('aktive_version_id');
            $version = $aktiv ? GkvFormularVersion::find($aktiv) : null;
            if (! $version) {
                throw new GkvFehler('Fuer diese Kasse ist noch kein Formular freigegeben.');
            }
            $antrag->pdf_vorlage_id = $version->id; // war leer - Einfrieren erlaubt
            $antrag->save();
        }
        if (! $version->freigegeben_at) {
            throw new GkvFehler('Die Formularfassung dieses Antrags ist nicht freigegeben.');
        }

        $mapping = (array) $version->field_mapping;
        $quellen = array_map(fn ($f) => (string) ($f['quelle'] ?? ''), (array) ($mapping['felder'] ?? []));
        $werte = GkvFeldWerte::fuer($antrag, $user, $quellen);
        $ergebnis = $this->engine->fuellen($this->formulare->pdf($version), $mapping, $werte);

        $kasse = $antrag->krankenkasse;
        $name = 'GKV-Antrag '.$antrag->vorgangsnummer.' '.Str::slug((string) ($kasse->kurzname ?: $kasse->name)).'.pdf';
        $pfad = 'customers/'.$antrag->customer_id.'/gkv/'.$antrag->vorgangsnummer.'-'.now()->format('YmdHis').'.pdf';
        Storage::disk('local')->put($pfad, $ergebnis['pdf']);

        $doc = Document::create([
            'id' => (string) Str::uuid(),
            'customer_id' => $antrag->customer_id,
            'category' => 'contract',
            'file_name' => $name,
            'file_path' => $pfad,
            'disk' => 'local',
            'visibility' => 'internal',
            'uploaded_by' => $user->id,
            'file_size' => strlen($ergebnis['pdf']),
            'content_hash' => hash('sha256', $ergebnis['pdf']),
            'page_count' => PdfDocument::open($ergebnis['pdf'])->pageCount(),
            'ai_status' => 'done',
            'ai_type' => 'beitrittserklaerung',
            'ai_source' => 'gkv',
            'ai_summary' => 'GKV-Mitgliedsantrag '.$antrag->vorgangsnummer.' (Formular v'.$version->version_nr.').',
        ]);
        $antrag->pdf_dokument_id = $doc->id;
        $antrag->save();

        $notiz = 'Formular v'.$version->version_nr.', '.$ergebnis['gesetzt'].' Felder gesetzt'
            .($ergebnis['leere_felder'] !== [] ? '; leer: '.implode(', ', $ergebnis['leere_felder']) : '');
        $this->antraege->verlauf($antrag, $user, 'pdf_erzeugt', null, null, $notiz);

        return ['dokument' => $doc, 'leere_felder' => $ergebnis['leere_felder']];
    }
}
