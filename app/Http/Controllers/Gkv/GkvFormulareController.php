<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gkv\FormularUploadRequest;
use App\Models\Gkv\GkvDokumentFund;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvFormularVersion;
use App\Models\Gkv\GkvKrankenkasse;
use App\Services\Gkv\GkvDokumentSuche;
use App\Services\Gkv\GkvFehler;
use App\Services\Gkv\GkvFormularService;
use App\Services\Gkv\GkvKassenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Formulare & Dokumente: Gesamtuebersicht ueber alle Kassen plus die
 * Fassungs-Aktionen (Upload, Mapping, Original, Vorschau, Probelauf, Test,
 * Freigabe). Eine hochgeladene PDF ist NICHT einsatzbereit - freigegeben
 * wird nur eine Fassung mit bestandenem Test.
 */
class GkvFormulareController extends Controller
{
    public function __construct(private GkvFormularService $service)
    {
    }

    public function index(Request $request)
    {
        $kassen = GkvKrankenkasse::orderByDesc('aktiv')->orderBy('name')->get(['id', 'name', 'kurzname', 'aktiv', 'logo_pfad']);
        $formulare = GkvFormular::with(['versionen.tests'])->get()->groupBy('krankenkasse_id');

        return view('admin.gkv.formulare', compact('kassen', 'formulare'));
    }

    public function hochladen(FormularUploadRequest $request, int $id)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $mapping = $request->mapping();
        if ($mapping === null) {
            return back()->withInput()->with('error', 'Das Feld-Mapping ist kein gültiges JSON.');
        }
        $data = $request->validated();
        // Uebernahme eines auf der offiziellen Website gefundenen PDF: derselbe
        // Weg wie ein Upload - danach Test und Freigabe wie immer.
        $fund = null;
        if (! empty($data['fund_id'])) {
            $fund = GkvDokumentFund::where('krankenkasse_id', $kasse->id)->whereKey((int) $data['fund_id'])->first();
            if (! $fund || ! $fund->offen()) {
                return back()->withInput()->with('error', 'Dieser Fund ist nicht mehr offen.');
            }
            if (! in_array($data['form_type'], GkvDokumentFund::ARTEN, true)) {
                return back()->withInput()->with('error', 'Ein Fund kann nur als Mitgliedsantrag, Familienantrag oder Bonusantrag übernommen werden.');
            }
        } elseif (! $request->hasFile('pdf')) {
            return back()->withInput()->with('error', 'Bitte eine PDF-Datei wählen.');
        }
        try {
            $formular = $this->service->formular($kasse, $data['form_type'], $data['bezeichnung'], $request->user());
            $inhalt = $fund ? (string) Storage::disk(GkvDokumentSuche::DISK)->get($fund->datei_pfad) : (string) file_get_contents($request->file('pdf')->getRealPath());
            $v = DB::transaction(function () use ($formular, $inhalt, $mapping, $data, $request, $fund, $kasse) {
                $v = $this->service->neueVersion($formular, $inhalt, $mapping,
                    $data['pdf_typ'], $request->user(), $data['notiz'] ?? ($fund ? 'Von der offiziellen Website: '.$fund->quelle_url : null), null, [
                        'dateiname' => $fund ? $fund->dateiname : $request->file('pdf')->getClientOriginalName(),
                        'gueltig_ab' => $data['gueltig_ab'] ?? null, 'gueltig_bis' => $data['gueltig_bis'] ?? null,
                    ]);
                if ($fund) {
                    $fund->update(['status' => 'uebernommen', 'art' => $data['form_type'], 'formular_version_id' => $v->id,
                        'geprueft_von' => $request->user()->id, 'geprueft_at' => now()]);
                    app(GkvKassenService::class)->log($kasse, $request->user(), 'dokumentsuche', 'fund_uebernommen', null,
                        ['fund' => $fund->id, 'art' => $data['form_type'], 'version' => $v->version_nr, 'quelle' => $fund->quelle_url], null, $fund->id);
                }

                return $v;
            });
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Fassung v'.$v->version_nr.' gespeichert. Vor der Freigabe: Probelauf herunterladen und Test erfassen.');
    }

    /** Gefundenes PDF ansehen (Pruefung vor der Uebernahme). */
    public function fundDatei(int $id, int $fund)
    {
        $f = GkvDokumentFund::where('krankenkasse_id', $id)->findOrFail($fund);
        abort_unless(Storage::disk(GkvDokumentSuche::DISK)->exists($f->datei_pfad), 404);

        return response((string) Storage::disk(GkvDokumentSuche::DISK)->get($f->datei_pfad), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($f->dateiname ?: 'dokument.pdf')).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Fund verwerfen (falsche Kasse, falsche Art, nicht verwendbar). Datei bleibt erhalten. */
    public function fundVerwerfen(Request $request, int $id, int $fund, GkvKassenService $kassen)
    {
        $kasse = GkvKrankenkasse::findOrFail($id);
        $f = GkvDokumentFund::where('krankenkasse_id', $id)->findOrFail($fund);
        $data = $request->validate(['grund' => 'required|string|max:1000']);
        if (! $f->offen()) {
            return back()->with('error', 'Dieser Fund ist nicht mehr offen.');
        }
        $f->update(['status' => 'verworfen', 'geprueft_von' => $request->user()->id, 'geprueft_at' => now(), 'pruef_notiz' => $data['grund']]);
        $kassen->log($kasse, $request->user(), 'dokumentsuche', 'fund_verworfen', null, ['fund' => $f->id, 'quelle' => $f->quelle_url], $data['grund'], $f->id);

        return back()->with('success', 'Fund verworfen.');
    }

    public function mapping(Request $request, int $id, int $version)
    {
        $v = $this->version($id, $version);
        abort_unless($request->user()->can('gkv.manage_forms'), 403);
        $data = $request->validate(['field_mapping' => 'required|string|max:100000', 'notiz' => 'nullable|string|max:1000']);
        $mapping = json_decode($data['field_mapping'], true);
        if (! is_array($mapping)) {
            return back()->withInput()->with('error', 'Das Feld-Mapping ist kein gültiges JSON.');
        }
        try {
            $neu = $this->service->mappingAendern($v, $mapping, $request->user(), $data['notiz'] ?? null);
        } catch (GkvFehler $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Neue Fassung v'.$neu->version_nr.' mit geändertem Mapping angelegt - v'.$v->version_nr.' bleibt unverändert. Bitte erneut testen.');
    }

    /** Original-PDF herunterladen (Hash geprueft). */
    public function original(int $id, int $version)
    {
        return $this->pdfAntwort($this->version($id, $version), 'attachment');
    }

    /** Original-PDF im Browser ansehen. */
    public function vorschau(int $id, int $version)
    {
        return $this->pdfAntwort($this->version($id, $version), 'inline');
    }

    public function probelauf(Request $request, int $id, int $version)
    {
        $v = $this->version($id, $version);
        abort_unless($request->user()->can('gkv.manage_forms'), 403);
        try {
            $r = $this->service->probelauf($v);
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }
        Cache::put('gkv-probelauf-leer:'.$v->id.':'.$request->user()->id, $r['leere_felder'], now()->addHour());

        return response($r['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Probelauf-v'.$v->version_nr.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function test(Request $request, int $id, int $version)
    {
        $v = $this->version($id, $version);
        $data = $request->validate(['ergebnis' => 'required|in:ok,fehler', 'notiz' => 'nullable|string|max:2000']);
        try {
            $this->service->testErfassen($v, $request->user(), $data['ergebnis'], $data['notiz'] ?? null,
                (array) Cache::get('gkv-probelauf-leer:'.$v->id.':'.$request->user()->id, []));
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Testergebnis erfasst.');
    }

    public function freigeben(Request $request, int $id, int $version)
    {
        $v = $this->version($id, $version);
        try {
            $this->service->aktivieren($v, $request->user());
        } catch (GkvFehler $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Fassung v'.$v->version_nr.' ist freigegeben - gilt für NEUE Anträge.');
    }

    private function pdfAntwort(GkvFormularVersion $v, string $art)
    {
        try {
            $pdf = $this->service->pdf($v);
        } catch (GkvFehler $e) {
            abort(404, $e->getMessage());
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $v->dateiname ?: 'Formular-v'.$v->version_nr.'.pdf');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $art.'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function version(int $kasseId, int $versionId): GkvFormularVersion
    {
        $v = GkvFormularVersion::with('formular.krankenkasse')->findOrFail($versionId);
        abort_unless((int) $v->formular->krankenkasse_id === $kasseId, 404);

        return $v;
    }
}
