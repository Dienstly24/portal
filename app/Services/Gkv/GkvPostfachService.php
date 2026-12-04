<?php

namespace App\Services\Gkv;

use App\Mail\GkvAntwortMail;
use App\Models\EmailMessage;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragNachricht;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Workflow\SystemUserResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Das Kassen-Postfach (kv@). Eingehende Mails werden ueber die
 * Vorgangsnummer (GKV-JJJJ-NNNNN) einem Antrag ZUGEORDNET und der
 * Bearbeiter (assigned_to) bekommt eine Aufgabe.
 *
 * P4 - NIE automatisch: kein Statuswechsel aus einer Mail (auch nicht bei
 * "Antrag bestaetigt" im Betreff), keine automatische Antwort. Die Mail
 * ist eine Information fuer den Menschen, keine Anweisung an das System.
 */
class GkvPostfachService
{
    public const MUSTER = '/\bGKV-(\d{4})-(\d{5})\b/i';

    public function __construct(private NotificationService $glocke, private SystemUserResolver $system, private GkvAntragService $antraege)
    {
    }

    public static function adresse(): string
    {
        return mb_strtolower(trim((string) config('dienstly24.gkv_postfach')));
    }

    /** @param  Builder<EmailMessage>  $q */
    public static function nurKassenPostfach(Builder $q): Builder
    {
        $adresse = self::adresse();

        return $q->where(function ($w) use ($adresse) {
            $w->whereHas('account', fn ($a) => $a->whereRaw('LOWER(email_address) = ?', [$adresse]))
                ->orWhereRaw('LOWER(to_address) LIKE ?', ['%'.$adresse.'%']);
        });
    }

    public static function istKassenPostfach(EmailMessage $m): bool
    {
        $adresse = self::adresse();
        if ($adresse === '') {
            return false;
        }

        return mb_strtolower((string) $m->account?->email_address) === $adresse
            || str_contains(mb_strtolower((string) $m->to_address), $adresse);
    }

    /** Automatische Zuordnung ueber die Vorgangsnummer. Liefert null, wenn nichts eindeutig passt. */
    public function verarbeite(EmailMessage $m): ?GkvAntragNachricht
    {
        if (! self::istKassenPostfach($m) || GkvAntragNachricht::where('email_message_id', $m->id)->exists()) {
            return null;
        }
        preg_match_all(self::MUSTER, ($m->subject ?? '')."\n".($m->body_text ?? ''), $treffer);
        $nummern = array_values(array_unique(array_map(fn ($t) => 'GKV-'.$t, array_map(fn ($a, $b) => $a.'-'.$b, $treffer[1], $treffer[2]))));
        if (count($nummern) !== 1) {
            return null; // keine oder mehrere Nummern: nie raten, Mensch ordnet zu
        }
        $antrag = GkvAntrag::where('vorgangsnummer', $nummern[0])->first();
        if (! $antrag) {
            return null;
        }

        return $this->verknuepfen($m, $antrag, null, 'automatisch');
    }

    public function manuellZuordnen(EmailMessage $m, GkvAntrag $antrag, User $user): GkvAntragNachricht
    {
        if (! $user->isStaff() || ! $antrag->istSichtbarFuer($user)) {
            throw new GkvFehler('Keine Berechtigung fuer diesen Antrag.');
        }
        if (! self::istKassenPostfach($m)) {
            throw new GkvFehler('Diese Mail gehoert nicht zum Kassen-Postfach.');
        }
        if (GkvAntragNachricht::where('email_message_id', $m->id)->exists()) {
            throw new GkvFehler('Diese Mail ist bereits zugeordnet.');
        }

        return $this->verknuepfen($m, $antrag, $user, 'manuell');
    }

    /** Antwort an die Kasse: geschrieben und abgeschickt von einem Menschen. */
    public function antworten(GkvAntrag $antrag, User $user, string $an, string $betreff, string $text): GkvAntragNachricht
    {
        if (! $user->isStaff() || ! $antrag->istSichtbarFuer($user)) {
            throw new GkvFehler('Keine Berechtigung fuer diesen Antrag.');
        }
        GkvRechte::pruefe($user, (int) $antrag->krankenkasse_id, 'senden');
        if (! filter_var($an, FILTER_VALIDATE_EMAIL) || trim($text) === '') {
            throw new GkvFehler('Empfaenger und Text sind Pflicht.');
        }
        if (! str_contains($betreff, $antrag->vorgangsnummer)) {
            $betreff = trim($betreff).' ['.$antrag->vorgangsnummer.']';
        }
        Mail::to($an)->send(new GkvAntwortMail($betreff, $text));

        $n = GkvAntragNachricht::create([
            'antrag_id' => $antrag->id, 'richtung' => 'ausgehend', 'an_email' => $an, 'betreff' => $betreff,
            'inhalt' => $text, 'zuordnung' => 'manuell', 'bearbeitet_von' => $user->id, 'status' => 'gesendet',
        ]);
        $this->antraege->verlauf($antrag, $user, 'nachricht_gesendet', null, null, 'An '.$an);

        return $n;
    }

    private function verknuepfen(EmailMessage $m, GkvAntrag $antrag, ?User $user, string $art): GkvAntragNachricht
    {
        return DB::transaction(function () use ($m, $antrag, $user, $art) {
            $n = GkvAntragNachricht::create([
                'antrag_id' => $antrag->id, 'richtung' => 'eingehend', 'email_message_id' => $m->id,
                'betreff' => mb_substr((string) $m->subject, 0, 255), 'zuordnung' => $art,
                'bearbeitet_von' => $user?->id, 'status' => 'zugeordnet',
            ]);
            $this->antraege->verlauf($antrag, $user, 'nachricht_eingang', null, null, ($art === 'automatisch' ? 'Automatisch' : 'Manuell').' zugeordnet: '.mb_substr((string) $m->subject, 0, 120));

            $empfaenger = $antrag->assigned_to
                ?: User::where('role', 'admin')->where('is_active', true)->orderBy('id')->value('id');
            if ($empfaenger) {
                Task::create([
                    'assigned_to' => $empfaenger,
                    'created_by' => $user?->id ?? $this->system->resolveId(),
                    'customer_id' => $antrag->customer_id,
                    'email_message_id' => $m->id,
                    'title' => 'Kassen-Rueckmeldung '.$antrag->vorgangsnummer,
                    'description' => 'Neue Mail im Kassen-Postfach: '.mb_substr((string) $m->subject, 0, 200)
                        ."\nStatus bitte von Hand pruefen und setzen - die Mail aendert nichts automatisch.",
                    'type' => 'email', 'status' => 'open', 'priority' => 'medium', 'due_date' => now()->addWeekday()->toDateString(),
                ]);
                $this->glocke->push((int) $empfaenger, [
                    'title' => 'Kassen-Rueckmeldung zu '.$antrag->vorgangsnummer,
                    'body' => mb_substr((string) $m->subject, 0, 140),
                    'link' => route('admin.gkv.show', $antrag->uuid, false),
                    'type' => NotificationService::TYPE_SYSTEM,
                    'dedup_key' => 'gkv-mail-'.$m->id,
                ]);
            }

            return $n;
        });
    }
}
