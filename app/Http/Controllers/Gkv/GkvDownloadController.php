<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragDokument;
use App\Models\KundenZugriff;
use App\Services\Gkv\GkvWasserzeichen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Auslieferung eines GKV-Dokuments: nur ueber einen signierten Link
 * (5 Minuten), nur fuer den Nutzer, fuer den er ausgestellt wurde, nur
 * wenn er den Antrag (noch) sehen darf - und immer mit Wasserzeichen.
 */
class GkvDownloadController extends Controller
{
    public function datei(Request $request, string $dokument)
    {
        $user = $request->user();
        abort_unless($user && ($user->is_active ?? true) && (int) $request->query('u') === (int) $user->id, 403);
        $doc = Document::find($dokument);
        abort_if(! $doc, 404);
        $antrag = GkvAntrag::sichtbarFuer($user)->where('pdf_dokument_id', $doc->id)->first();
        if (! $antrag) {
            KundenZugriff::protokolliere($user, $doc->customer_id, 'fremdzugriff');
            abort(404);
        }
        $pdf = Storage::disk($doc->disk ?: 'local')->get($doc->file_path);
        abort_if($pdf === null, 404);

        KundenZugriff::protokolliere($user, $doc->customer_id, 'download', $antrag->id);

        return response(GkvWasserzeichen::stempeln($pdf, $user), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace('"', '', (string) $doc->file_name).'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Anhang eines Antrags (Nachweis aus der Kundenakte): signierter Link,
     * an Nutzer gebunden, nur bei sichtbarem Antrag. Ohne Akteneinsicht nur
     * die eigenen Uploads. PDF mit Wasserzeichen; Bilder unveraendert.
     */
    public function anhang(Request $request, int $anhang)
    {
        $user = $request->user();
        abort_unless($user && ($user->is_active ?? true) && (int) $request->query('u') === (int) $user->id, 403);
        $a = GkvAntragDokument::with(['dokument', 'antrag'])->find($anhang);
        $antrag = $a ? GkvAntrag::sichtbarFuer($user)->whereKey($a->antrag_id)->first() : null;
        if (! $a || ! $antrag || ! $a->dokument || $a->entfernt_at !== null
            || (! $antrag->kundenakteSichtbarFuer($user) && (int) $a->hinzugefuegt_von !== (int) $user->id)) {
            KundenZugriff::protokolliere($user, null, 'fremdzugriff', $antrag?->id);
            abort(404);
        }
        $doc = $a->dokument;
        $inhalt = Storage::disk($doc->disk ?: 'local')->get($doc->file_path);
        abort_if($inhalt === null, 404);
        $ansicht = (bool) $request->query('ansicht');
        KundenZugriff::protokolliere($user, $doc->customer_id, $ansicht ? 'view_dokument' : 'download', $antrag->id);

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($inhalt) ?: 'application/octet-stream';
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            abort(415);
        }
        if ($mime === 'application/pdf') {
            try {
                $inhalt = GkvWasserzeichen::stempeln($inhalt, $user);
            } catch (\Throwable $e) {
                // Fremd-PDF, das der eigene Parser nicht lesen kann: lieber
                // ohne Stempel ausliefern (der Abruf steht im Protokoll) als
                // den Nachweis unzugaenglich machen.
                report($e);
            }
        }

        return response($inhalt, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($ansicht ? 'inline' : 'attachment').'; filename="'.str_replace(['"', "\r", "\n"], '', (string) $doc->file_name).'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
