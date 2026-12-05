<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Gkv\GkvAntrag;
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
}
