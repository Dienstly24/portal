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

        $mail = new GkvAntragMail($antrag, $pdf, (string) $doc->file_name);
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
        $antrag = $this->antraege->statusWechseln($antrag, 'versendet', $user, 'Per E-Mail an '.$an);
        $antrag->email_versendet_at = now();
        $antrag->save();

        return $antrag;
    }
}
