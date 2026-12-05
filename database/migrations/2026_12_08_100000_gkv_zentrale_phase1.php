<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GKV-Zentrale, Phase 1 (Betreiber-Auftrag 05.12.2026) - nur ADDITIV.
 *
 * - gkv_krankenkassen: Stammdaten (Logo, Anschrift, Website, Telefon,
 *   allgemeine E-Mail, interne Notiz)
 * - gkv_kassen_kontakte: Abteilung + Funktion
 * - gkv_formular_versionen: Gueltigkeit (ab/bis) und Original-Dateiname
 * - gkv_aenderungen: append-only Aenderungsverlauf der Kassen-Einstellungen
 *   (Stammdaten, Kontakte, Vermittler-ID, Formulare, Rechte, Versand).
 *   Bewusst NICHT activity_logs: dort fehlen alt/neu/Grund als Spalten,
 *   und der Verlauf muss je Kasse abfragbar und unveraenderlich sein.
 * - gkv_benutzer_rechte: globale GKV-Rechte je Nutzer (gkv.*), ergaenzt die
 *   bestehenden Kassen-Rechte (gkv_kasse_rechte)
 * - users.beschaeftigungsart: angestellt | frei (freie Mitarbeiter)
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gkv_krankenkassen', function (Blueprint $table) {
            $table->string('logo_pfad', 255)->nullable()->after('kurzname');
            $table->string('anschrift', 255)->nullable()->after('logo_pfad');
            $table->string('website', 255)->nullable()->after('anschrift');
            $table->string('telefon', 50)->nullable()->after('website');
            $table->string('email_allgemein', 190)->nullable()->after('telefon');
            $table->text('notiz_intern')->nullable()->after('config');
        });

        Schema::table('gkv_kassen_kontakte', function (Blueprint $table) {
            $table->string('abteilung', 100)->nullable()->after('name');
            $table->string('funktion', 100)->nullable()->after('abteilung');
        });

        Schema::table('gkv_formular_versionen', function (Blueprint $table) {
            $table->string('dateiname', 190)->nullable()->after('pdf_pfad');
            $table->date('gueltig_ab')->nullable()->after('version_date');
            $table->date('gueltig_bis')->nullable()->after('gueltig_ab');
        });

        Schema::create('gkv_aenderungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->nullable()->constrained('gkv_krankenkassen')->nullOnDelete();
            // stammdaten | status | kontakt | vermittler_id | formular | rechte | versand | logo
            $table->string('bereich', 30);
            $table->string('aktion', 40);
            $table->unsignedBigInteger('objekt_id')->nullable();
            $table->json('alt')->nullable();
            $table->json('neu')->nullable();
            $table->text('grund')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['krankenkasse_id', 'created_at']);
            $table->index(['bereich', 'created_at']);
        });

        Schema::create('gkv_benutzer_rechte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recht', 40);
            $table->foreignId('erteilt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'recht']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('beschaeftigungsart', 20)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('beschaeftigungsart'));
        Schema::dropIfExists('gkv_benutzer_rechte');
        Schema::dropIfExists('gkv_aenderungen');
        Schema::table('gkv_formular_versionen', fn (Blueprint $t) => $t->dropColumn(['dateiname', 'gueltig_ab', 'gueltig_bis']));
        Schema::table('gkv_kassen_kontakte', fn (Blueprint $t) => $t->dropColumn(['abteilung', 'funktion']));
        Schema::table('gkv_krankenkassen', fn (Blueprint $t) => $t->dropColumn(['logo_pfad', 'anschrift', 'website', 'telefon', 'email_allgemein', 'notiz_intern']));
    }
};
