<?php

namespace App\Services\Gkv;

use App\Models\Customer;
use App\Models\Gkv\GkvKundenzuordnung;
use App\Models\KundenZugriff;
use App\Models\User;
use App\Services\Matching\CustomerMergeService;
use App\Services\Matching\MergeBlockedException;
use Illuminate\Support\Facades\DB;

/**
 * Interne Pruefung unsicherer Kundenzuordnungen (Abschnitt 29 C/E/G).
 * Nur Personal mit "alle Kunden sehen" UND gkv.manage_kundenzuordnung.
 *
 * - gleiche Person: der vorlaeufige Kunde wird mit dem bestehenden
 *   zusammengefuehrt (vorhandener Zusammenfuehrungs-Weg, inkl. Antrag und
 *   Unterlagen). Die Stammdaten des Bestandskunden bleiben Hauptdaten.
 * - andere Person: der vorlaeufige Kunde bleibt ein eigener Kunde.
 * In beiden Faellen kann die Zustaendigkeit ausdruecklich festgelegt werden;
 * automatisch bekommt der Erfasser NIE Zugriff auf eine Akte.
 */
class GkvKundenzuordnungService
{
    public function __construct(private CustomerMergeService $merge)
    {
    }

    public function entscheiden(GkvKundenzuordnung $z, User $user, string $entscheidung, ?string $zielKundeId, ?string $notiz, bool $zustaendigErfasser = false, ?string $sperrBegruendung = null): GkvKundenzuordnung
    {
        if (! GkvKundenerfassungService::darfZuordnungSehen($user)) {
            throw new GkvFehler('Keine Berechtigung für die interne Kundenzuordnung.');
        }
        if ($z->status !== 'offen' || $z->entscheidung !== null) {
            throw new GkvFehler('Diese Zuordnung ist bereits entschieden.');
        }
        if (! isset(GkvKundenzuordnung::ENTSCHEIDUNGEN[$entscheidung])) {
            throw new GkvFehler('Unbekannte Entscheidung.');
        }
        $notiz = trim((string) $notiz);
        if ($notiz === '') {
            throw new GkvFehler('Bitte die Entscheidung kurz begründen.');
        }
        $antrag = $z->antrag()->firstOrFail();
        $vorlaeufig = Customer::find($antrag->customer_id);
        if (! $vorlaeufig) {
            throw new GkvFehler('Der Kunde des Antrags existiert nicht mehr.');
        }

        $ziel = $vorlaeufig;
        if ($entscheidung === 'gleiche_person') {
            $erlaubt = array_column((array) ($z->kandidaten ?? []), 'kunde_id');
            if (! $zielKundeId || ! in_array($zielKundeId, $erlaubt, true)) {
                throw new GkvFehler('Bitte einen der gefundenen Kandidaten wählen.');
            }
            $ziel = Customer::find($zielKundeId);
            if (! $ziel) {
                throw new GkvFehler('Der gewählte Kunde existiert nicht mehr.');
            }
            try {
                $this->merge->merge($ziel, $vorlaeufig, $user->id, $sperrBegruendung ?: null);
            } catch (MergeBlockedException $e) {
                throw new GkvFehler('Zusammenführung gesperrt: '.implode(' · ', array_map('strval', $e->gruende)).' - mit Begründung übersteuern oder in der Kundenakte zusammenführen.');
            }
        }

        return DB::transaction(function () use ($z, $user, $entscheidung, $notiz, $ziel, $antrag, $zustaendigErfasser) {
            $z->status = 'erledigt';
            $z->entscheidung = $entscheidung;
            $z->entschieden_kunde_id = $ziel->id;
            $z->entschieden_von = $user->id;
            $z->entschieden_at = now();
            $z->entscheidung_notiz = mb_substr($notiz, 0, 2000);
            $z->save();

            $antrag->refresh();
            $antrag->forceFill(['kunden_zuordnung' => $entscheidung === 'gleiche_person' ? 'bestand' : 'neu'])->speichereDurchService();

            if ($zustaendigErfasser) {
                $this->zustaendigkeit($z, $ziel);
            }
            // Bewusst KEIN Eintrag im Antragsverlauf: den sieht auch der
            // Erfasser, und schon "es gab eine Pruefung" verriete ihm einen
            // bestehenden Kunden. Nachweis ist diese Zeile selbst.
            KundenZugriff::protokolliere($user, (string) $ziel->id, 'view', $antrag->id);

            return $z;
        });
    }

    /**
     * Zustaendigkeit AUSDRUECKLICH festlegen: Mitarbeiter als Betreuer bzw.
     * Kunde dem Partner zuordnen - nur auf Entscheidung eines Berechtigten.
     */
    private function zustaendigkeit(GkvKundenzuordnung $z, Customer $kunde): void
    {
        if ($z->partner_id) {
            if ($kunde->partner_id && (string) $kunde->partner_id !== (string) $z->partner_id) {
                throw new GkvFehler('Der Kunde ist bereits einem anderen Partner zugeordnet - bitte in der Kundenakte entscheiden.');
            }
            $kunde->partner_id = $z->partner_id;
            $kunde->save();

            return;
        }
        if ($z->erfasst_von && ! $kunde->betreuer()->where('users.id', $z->erfasst_von)->exists()) {
            $kunde->betreuer()->attach($z->erfasst_von, ['is_primary' => false]);
        }
    }
}
