<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * KI-001 (Betreiber-Entscheidung 04.12.2026, Blocker fuer das GKV-Modul):
 *
 * 1. `users.can_see_all_customers` bekommt den Standard FALSE. Ein Konto,
 *    das ohne ausdrueckliche Angabe angelegt wird, sieht nur sein Portfolio.
 * 2. Das Flag wird bei allen Konten ausser `admin` auf 0 gesetzt. `manager`
 *    sieht weiterhin alles - das haengt an der ROLLE
 *    (User::canSeeAllCustomers), nicht am Flag. Eine Rolle "supervisor"
 *    gibt es im System nicht.
 *
 * Vorher wird gesichert, welche Konten das Flag hatten
 * (storage/app/private/backups/ki001-sichtbarkeit-*.json), damit der
 * Admin einzelne Konten gezielt wieder freischalten kann. Der Rueckweg
 * stellt NUR den Standard wieder her, nie die Daten.
 */
return new class extends Migration {
    public function up(): void
    {
        $betroffen = DB::table('users')
            ->where('can_see_all_customers', true)
            ->where('role', '!=', 'admin')
            ->get(['id', 'name', 'role'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role])
            ->all();

        if ($betroffen !== []) {
            Storage::disk('local')->put(
                'backups/ki001-sichtbarkeit-'.now()->format('Ymd-His').'.json',
                json_encode($betroffen, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_see_all_customers')->default(false)->change();
        });

        DB::table('users')
            ->where('role', '!=', 'admin')
            ->where('can_see_all_customers', true)
            ->update(['can_see_all_customers' => false]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_see_all_customers')->default(true)->change();
        });
    }
};
