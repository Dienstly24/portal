<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GKV - Vorgangsberechtigung getrennt von der Kundenakte (Folgeauftrag nach
 * PR 456): eine Verlaufszeile kann ausdruecklich fuer den ERFASSER bestimmt
 * sein ("Rueckmeldung"). Nur solche Zeilen (und seine eigenen) zeigt die
 * Antragsseite einem Erfasser ohne Akteneinsicht mit Text - interne Notizen
 * bleiben intern.
 *
 * Reine Schemaerweiterung: bestehende Zeilen bekommen false (= intern),
 * es werden keine Daten veraendert. Zeitstempel bewusst NACH
 * 2026_12_09_100000_gkv_kundenerfassung (Reihenfolge der GKV-Migrationen).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gkv_antrag_verlauf', function (Blueprint $table) {
            $table->boolean('fuer_erfasser')->default(false)->after('notiz');
        });
    }

    public function down(): void
    {
        Schema::table('gkv_antrag_verlauf', function (Blueprint $table) {
            $table->dropColumn('fuer_erfasser');
        });
    }
};
