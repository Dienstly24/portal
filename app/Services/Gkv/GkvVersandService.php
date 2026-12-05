<?php

namespace App\Services\Gkv;

use App\Mail\GkvAntragMail;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Versand an die Kasse - IMMER ein bewusster Klick eines Mitarbeiters mit
 * dem Recht "senden". Kein Job, kein Zeitplan, kein Wiederholversuch.
 */
class GkvVersandService
{
    public function __construct(private GkvAntragService $antraege)
    {
    }

    public function empfaenger(GkvAntrag $antrag): ?string
    {
        // Empfaenger je Nachrichtenart aus den Kassen-Einstellungen
        // ("E-Mail & Versand"), sonst Kontakt "Antragseingang", sonst die
        // Rueckfall-Adresse der Kasse.
        $kasse = $antrag->krankenkasse;
        if (! $kasse) {
            return null;
        }

        return $kasse->kontaktFuer('antrag')->email ?? ($kasse->antrag_email ?: null);
    }

    public function senden(GkvAntrag $antrag, User $user): GkvAntrag
    {
        if (! $user->isStaff() || ! $antrag->istSichtbarFuer($user)) {
            throw new GkvFehler('Keine Berechtigung fuer diesen Antrag.');
        }
        GkvRechte::pruefe($user, (int) $antrag->krankenkasse_id, 'senden');
        if ($antrag->status !== 'genehmigt') {
            throw new GkvFehler('Versendet wird nur ein genehmigter Antrag.');
        }
        if (($antrag->krankenkasse->versandweg ?? 'email') !== 'email') {
            throw new GkvFehler('Diese Kasse nimmt Antraege nicht per E-Mail an - Versand im Kassenportal, dann als "versendet" markieren.');
        }
        $an = $this->empfaenger($antrag);
        if (! $an) {
            throw new GkvFehler('Fuer diese Kasse ist keine Antrags-Adresse hinterlegt.');
        }
        $doc = $antrag->pdfDokument;
        $pdf = $doc ? Storage::disk($doc->disk ?: 'local')->get($doc->file_path) : null;
        if (! $pdf) {
            throw new GkvFehler('Erst das Antrags-PDF erzeugen.');
        }
        // Vor JEDEM Versand erneut: fehlt etwas oder sprengen die Anhaenge die
        // Grenzen der Kasse, geht nichts hinaus (kein vorgetaeuschter Versand).
        GkvAntragPruefung::verlangeVollstaendig($antrag, 'Versand');

        // Antragsformular + alle geprueften, zum Mitsenden markierten Anhaenge
        $anhaenge = [['name' => (string) $doc->file_name, 'inhalt' => $pdf, 'mime' => 'application/pdf']];
        $mitgesendet = [];
        foreach ($antrag->dokumente()->with('dokument')->whereNull('entfernt_at')->where('mitsenden', true)->where('status', 'geprueft')->get() as $a) {
            $d = $a->dokument;
            $inhalt = $d ? Storage::disk($d->disk ?: 'local')->get($d->file_path) : null;
            if ($inhalt === null) {
                throw new GkvFehler('Anhang „'.($d->file_name ?? '#'.$a->id).'" ist nicht lesbar - Versand abgebrochen.');
            }
            $anhaenge[] = ['name' => (string) $d->file_name, 'inhalt' => $inhalt, 'mime' => (string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($inhalt) ?: 'application/octet-stream')];
            $mitgesendet[] = $a;
        }

        $mail = new GkvAntragMail($antrag, $anhaenge);
        try {
            Mail::to($an)->send($mail);
        } catch (Throwable $e) {
            report($e);

            return $this->antraege->statusWechseln($antrag, 'versand_fehlgeschlagen', $user, 'E-Mail-Versand an '.$an.' fehlgeschlagen.');
        }

        GkvAntragNachricht::create([
            'antrag_id' => $antrag->id, 'richtung' => 'ausgehend', 'an_email' => $an,
            'betreff' => $mail->betreff(), 'inhalt' => $mail->mailText(), 'zuordnung' => 'manuell',
            'bearbeitet_von' => $user->id, 'status' => 'gesendet',
        ]);
        foreach ($mitgesendet as $a) {
            $a->versendet_at = now();
            $a->save();
        }
        $antrag = $this->antraege->statusWechseln($antrag, 'versendet', $user, 'Per E-Mail an '.$an
            .' mit '.count($anhaenge).' Datei(en): '.implode(', ', array_column($anhaenge, 'name')));
        $antrag->email_versendet_at = now();
        $antrag->save();

        return $antrag;
    }
}
