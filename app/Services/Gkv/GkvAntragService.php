<?php

namespace App\Services\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragVerlauf;
use App\Models\Gkv\GkvAntragZuweisung;
use App\Models\Gkv\GkvFormular;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvTarif;
use App\Models\KundenZugriff;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * EINZIGER Schreibweg fuer Status, Zuweisung und Genehmigung eines
 * GKV-Antrags. Jede Aenderung landet im append-only Verlauf.
 *
 * Kein Automatismus (P4): nichts hier wird von eingehenden Mails oder
 * Jobs ausgeloest - immer von einem angemeldeten Menschen.
 */
class GkvAntragService
{
    public function __construct(private VermittlerIdResolver $vermittlerIds)
    {
    }

    /**
     * @param  array<string, mixed>  $daten
     */
    public function anlegen(User $user, Customer $kunde, GkvKrankenkasse $kasse, array $daten = [], ?GkvTarif $tarif = null): GkvAntrag
    {
        $partnerId = $this->darfFuerKundenAnlegen($user, $kunde);

        return $this->erstelle($user, $kunde, $kasse, $daten, $tarif, $partnerId, null, null);
    }

    /**
     * Anlage aus der Kundenerfassung (Phase 2). Der Kunde wurde INTERN
     * ermittelt (GkvKundenerfassungService) - der Erfasser bekommt dadurch
     * KEINEN Zugriff auf dessen Akte; er arbeitet mit $erfassung.
     *
     * @internal nur fuer App\Services\Gkv\GkvKundenerfassungService
     *
     * @param  array<string, mixed>  $daten
     * @param  array<string, mixed>  $erfassung
     */
    public function anlegenAusErfassung(User $user, Customer $kunde, GkvKrankenkasse $kasse, array $daten, ?GkvTarif $tarif, ?string $partnerId, array $erfassung, string $zuordnung): GkvAntrag
    {
        return $this->erstelle($user, $kunde, $kasse, $daten, $tarif, $partnerId, $erfassung, $zuordnung);
    }

    /**
     * Gemeinsame Pruefung vor jeder Anlage (Recht, Kasse aktiv, Vermittler-ID).
     */
    public function vorabPruefen(User $user, GkvKrankenkasse $kasse, ?GkvTarif $tarif = null): string
    {
        if ($user->role !== 'partner') {
            GkvRechte::pruefe($user, (int) $kasse->id, 'erstellen');
        }
        if (! $kasse->aktiv) {
            throw new GkvFehler("{$kasse->name} ist nicht aktiv.");
        }
        if ($tarif && (int) $tarif->krankenkasse_id !== (int) $kasse->id) {
            throw new GkvFehler('Der Tarif gehoert nicht zu dieser Kasse.');
        }

        return $this->vermittlerIds->fuer($kasse, $user);
    }

    /**
     * @param  array<string, mixed>  $daten
     * @param  array<string, mixed>|null  $erfassung
     */
    private function erstelle(User $user, Customer $kunde, GkvKrankenkasse $kasse, array $daten, ?GkvTarif $tarif, ?string $partnerId, ?array $erfassung, ?string $zuordnung): GkvAntrag
    {
        if ($user->role !== 'partner') {
            GkvRechte::pruefe($user, (int) $kasse->id, 'erstellen');
        }

        if (! $kasse->aktiv) {
            throw new GkvFehler("{$kasse->name} ist nicht aktiv.");
        }
        if ($tarif && (int) $tarif->krankenkasse_id !== (int) $kasse->id) {
            throw new GkvFehler('Der Tarif gehoert nicht zu dieser Kasse.');
        }

        // Vor der Transaktion: ohne Vermittler-ID entsteht gar nichts
        $vermittlerId = $this->vermittlerIds->fuer($kasse, $user);

        return DB::transaction(function () use ($user, $kunde, $kasse, $daten, $tarif, $partnerId, $vermittlerId, $erfassung, $zuordnung) {
            $antrag = new GkvAntrag(['antrag_daten' => $daten, 'tarif_id' => $tarif?->id, 'erfassung' => $erfassung]);
            $antrag->forceFill([
                'kunden_zuordnung' => $zuordnung,
                'vorgangsnummer' => $this->naechsteVorgangsnummer(),
                'customer_id' => $kunde->id,
                'created_by' => $user->id,
                'partner_id' => $partnerId,
                'krankenkasse_id' => $kasse->id,
                'vermittler_id_used' => $vermittlerId,
                'status' => 'entwurf',
                // Formularfassung wird beim Anlegen EINGEFROREN: eine spaeter
                // aktivierte Fassung aendert laufende Antraege nicht.
                'pdf_vorlage_id' => GkvFormular::where('krankenkasse_id', $kasse->id)
                    ->where('form_type', 'mitgliedsantrag')->value('aktive_version_id'),
                // Queue der Kasse; ohne Zustaendigen bearbeitet ein Mitarbeiter
                // seinen eigenen Antrag, ein Partner-Antrag wartet auf den Admin
                'assigned_to' => $kasse->zustaendig_user_id ?? ($user->isStaff() ? $user->id : null),
            ])->save();

            $this->verlauf($antrag, $user, 'angelegt', null, 'entwurf');
            if ($antrag->assigned_to) {
                GkvAntragZuweisung::create([
                    'antrag_id' => $antrag->id, 'von_user_id' => null,
                    'assigned_to' => $antrag->assigned_to, 'assigned_by' => $user->id,
                    'notiz' => 'Automatisch beim Anlegen (Queue der Kasse)',
                ]);
            }
            KundenZugriff::protokolliere($user, $kunde->id, 'anlegen', $antrag->id);

            return $antrag;
        });
    }

    public function statusWechseln(GkvAntrag $antrag, string $neu, User $user, ?string $notiz = null): GkvAntrag
    {
        return DB::transaction(function () use ($antrag, $neu, $user, $notiz) {
            /** @var GkvAntrag $antrag */
            $antrag = GkvAntrag::whereKey($antrag->id)->lockForUpdate()->firstOrFail();
            $alt = $antrag->status;
            $notiz = trim((string) $notiz);

            if (! $user->isStaff() || ! $antrag->istSichtbarFuer($user)) {
                throw new GkvFehler('Keine Berechtigung fuer diesen Antrag.');
            }
            if (! in_array($neu, GkvAntrag::STATUS, true)) {
                throw new GkvFehler('Unbekannter Status.');
            }
            if ($neu === 'zurueckgezogen') {
                if ($user->role !== 'admin') {
                    throw new GkvFehler('Zurueckziehen darf nur der Admin.');
                }
                if (in_array($alt, GkvAntrag::ENDZUSTAENDE, true)) {
                    throw new GkvFehler("Ein Antrag im Status {$alt} kann nicht mehr zurueckgezogen werden.");
                }
            } elseif (! in_array($neu, GkvAntrag::UEBERGAENGE[$alt] ?? [], true)) {
                throw new GkvFehler("Wechsel von {$alt} nach {$neu} ist nicht erlaubt.");
            }
            if ($neu === 'genehmigt' && $alt === 'in_pruefung') {
                GkvRechte::pruefe($user, (int) $antrag->krankenkasse_id, 'genehmigen');
                // Freigegeben wird nur ein vollstaendiger Antrag: Angaben,
                // verlangte Unterlagen geprueft, Anhaenge in den Grenzen der Kasse
                GkvAntragPruefung::verlangeVollstaendig($antrag, 'Freigabe');
            }
            if (in_array($neu, ['versendet', 'versand_fehlgeschlagen', 'bestaetigt', 'abgelehnt'], true)) {
                GkvRechte::pruefe($user, (int) $antrag->krankenkasse_id, 'senden');
            }
            if ($neu === 'versendet') {
                // Auch der Versand ueber Portal/Post wird erst nach vollstaendiger Pruefliste vermerkt
                GkvAntragPruefung::verlangeVollstaendig($antrag, 'Versand');
            }
            if (in_array($neu, GkvAntrag::BEGRUENDUNG_PFLICHT, true) && $notiz === '') {
                throw new GkvFehler('Fuer diesen Status ist eine Begruendung Pflicht.');
            }

            $antrag->status = $neu;
            if ($neu === 'genehmigt' && $alt === 'in_pruefung') {
                $antrag->approved_by = $user->id;
            }
            if ($neu === 'abgelehnt') {
                $antrag->abgelehnt_grund = $notiz;
            }
            if ($neu === 'bestaetigt') {
                $antrag->bestaetigt_at = now();
            }
            $antrag->speichereDurchService();

            $this->verlauf($antrag, $user, 'status', $alt, $neu, $notiz !== '' ? $notiz : null);

            return $antrag;
        });
    }

    /**
     * Neu zuweisen: admin und manager. created_by bleibt unberuehrt.
     */
    public function zuweisen(GkvAntrag $antrag, User $an, User $durch, ?string $notiz = null): GkvAntrag
    {
        if (! in_array($durch->role, ['admin', 'manager'], true)) {
            throw new GkvFehler('Neu zuweisen duerfen nur Admin und Manager.');
        }
        if (! $an->isStaff() || ! ($an->is_active ?? true)) {
            throw new GkvFehler('Zuweisen nur an aktive Mitarbeiter.');
        }

        return DB::transaction(function () use ($antrag, $an, $durch, $notiz) {
            /** @var GkvAntrag $antrag */
            $antrag = GkvAntrag::whereKey($antrag->id)->lockForUpdate()->firstOrFail();
            $vorher = $antrag->assigned_to;
            if ((int) $vorher === (int) $an->id) {
                return $antrag;
            }
            $antrag->assigned_to = $an->id;
            $antrag->speichereDurchService();

            GkvAntragZuweisung::create([
                'antrag_id' => $antrag->id, 'von_user_id' => $vorher,
                'assigned_to' => $an->id, 'assigned_by' => $durch->id, 'notiz' => $notiz,
            ]);
            $this->verlauf($antrag, $durch, 'zuweisung', null, null, $notiz);

            return $antrag;
        });
    }

    /**
     * Darf der Nutzer fuer diesen Kunden einen Antrag anlegen?
     * Liefert die Partner-ID, unter der der Antrag laeuft.
     */
    private function darfFuerKundenAnlegen(User $user, Customer $kunde): ?string
    {
        if ($user->role === 'partner') {
            $partner = Partner::where('user_id', $user->id)->where('is_active', true)->first();
            if (! $partner || (string) $kunde->partner_id !== (string) $partner->id) {
                KundenZugriff::protokolliere($user, $kunde->id, 'fremdzugriff');
                throw new GkvFehler('Kein Zugriff auf diesen Kunden.');
            }

            return (string) $partner->id;
        }
        if ($user->isStaff() && $user->canAccessCustomer($kunde->id)) {
            return $kunde->partner_id ? (string) $kunde->partner_id : null;
        }
        KundenZugriff::protokolliere($user, $kunde->id, 'fremdzugriff');
        throw new GkvFehler('Kein Zugriff auf diesen Kunden.');
    }

    /** GKV-JJJJ-NNNNN, je Jahr fortlaufend. Laeuft in der Transaktion des Aufrufers. */
    private function naechsteVorgangsnummer(): string
    {
        $praefix = 'GKV-'.now()->format('Y').'-';
        $letzte = GkvAntrag::where('vorgangsnummer', 'like', $praefix.'%')
            ->lockForUpdate()
            ->orderByDesc('vorgangsnummer')
            ->value('vorgangsnummer');
        $nr = $letzte ? ((int) substr($letzte, strlen($praefix))) + 1 : 1;

        return $praefix.str_pad((string) $nr, 5, '0', STR_PAD_LEFT);
    }

    public function verlauf(GkvAntrag $antrag, ?User $user, string $aktion, ?string $von, ?string $zu, ?string $notiz = null, bool $fuerErfasser = false): void
    {
        GkvAntragVerlauf::create([
            'antrag_id' => $antrag->id, 'user_id' => $user?->id, 'aktion' => $aktion,
            'von_status' => $von, 'zu_status' => $zu, 'notiz' => $notiz, 'fuer_erfasser' => $fuerErfasser,
        ]);
    }

    /**
     * Rueckmeldung an den ERFASSER (Vorgangsberechtigung): nur wer die
     * Kundenakte sehen darf, schreibt sie - er entscheidet, was der Erfasser
     * erfaehrt. Der Text erscheint beim Erfasser (Beraterwelt und
     * Partnerportal); interne Notizen bleiben dort unsichtbar.
     */
    public function rueckmeldung(GkvAntrag $antrag, User $user, string $text): void
    {
        if (! $antrag->kundenakteSichtbarFuer($user) || ! GkvBerechtigung::darf($user, 'gkv.edit_application')) {
            throw new GkvFehler('Keine Berechtigung für diesen Antrag.');
        }
        $text = trim($text);
        if ($text === '') {
            throw new GkvFehler('Bitte eine Rückmeldung eingeben.');
        }
        $this->verlauf($antrag, $user, 'rueckmeldung', null, null, mb_substr($text, 0, 2000), true);
    }
}
