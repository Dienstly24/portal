<?php

namespace App\Services\Gkv;

use App\Models\Gkv\GkvAntrag;
use App\Models\Gkv\GkvAntragZuweisung;
use App\Models\Gkv\GkvKrankenkasse;
use App\Models\Gkv\GkvVermittlernummer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Wird ein Konto deaktiviert, endet sein Zugang SOFORT und vollstaendig:
 * Sitzungen weg, API-Token weg, signierte Links/Einladungen ungueltig.
 * Offene GKV-Antraege wandern zu einem aktiven Admin. Die KUNDEN bleiben
 * bei Dienstly24 - nichts wird geloescht oder dem Konto mitgegeben (P5).
 */
class OffboardingService
{
    public function __construct(private GkvAntragService $antraege)
    {
    }

    /** @return array{sitzungen: int, token: int, antraege: int} */
    public function ausfuehren(User $user): array
    {
        $ergebnis = ['sitzungen' => 0, 'token' => 0, 'antraege' => 0];

        try {
            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                $ergebnis['sitzungen'] = DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            if (Schema::hasTable('personal_access_tokens')) {
                $ergebnis['token'] = DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();
            }
            // Remember-Token neu: "angemeldet bleiben" ist damit wertlos
            DB::table('users')->where('id', $user->id)->update(['remember_token' => null]);
            // Signierte Zugangslinks tragen die Version - Hochzaehlen entwertet sie
            if (Schema::hasColumn('users', 'zugangslink_version')) {
                DB::table('users')->where('id', $user->id)->increment('zugangslink_version');
            }
        } catch (Throwable $e) {
            report($e);
        }

        GkvVermittlernummer::where('inhaber_id', $user->id)->update(['aktiv' => false]);
        GkvKrankenkasse::where('zustaendig_user_id', $user->id)->update(['zustaendig_user_id' => null]);

        $admin = User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->orderBy('id')->first();
        if ($admin) {
            $offen = GkvAntrag::where('assigned_to', $user->id)->whereNotIn('status', GkvAntrag::ENDZUSTAENDE)->get();
            foreach ($offen as $antrag) {
                DB::transaction(function () use ($antrag, $admin, $user) {
                    $antrag->assigned_to = $admin->id;
                    $antrag->speichereDurchService();
                    GkvAntragZuweisung::create([
                        'antrag_id' => $antrag->id, 'von_user_id' => $user->id, 'assigned_to' => $admin->id,
                        'assigned_by' => null, 'notiz' => 'Offboarding: Konto deaktiviert',
                    ]);
                    $this->antraege->verlauf($antrag, null, 'zuweisung', null, null, 'Offboarding: Konto '.$user->name.' deaktiviert, an Admin uebergeben');
                });
                $ergebnis['antraege']++;
            }
        }

        return $ergebnis;
    }
}
