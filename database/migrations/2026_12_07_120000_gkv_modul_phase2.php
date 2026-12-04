<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GKV-Modul Phase 2 (Spec Abschnitte 4, 6, 7, 8, 10). Rein additiv.
 *
 * - gkv_kassen_kontakte       Ansprechpartner je Kasse und Rolle
 * - gkv_kasse_rechte          darf_erstellen / darf_senden / darf_genehmigen je Nutzer+Kasse
 * - gkv_formulare             Formular je Kasse und Art
 * - gkv_formular_versionen    jede Fassung mit PDF + field_mapping; alte bleiben
 * - gkv_formular_tests        Testlauf je Fassung (Pflicht vor der Freigabe)
 * - gkv_antrag_nachrichten    Verknuepfung Mail <-> Antrag (eingehend aus
 *                             email_messages, ausgehend mit eigenem Text)
 * - gkv_provision_importe     Monatsliste einer Kasse
 * - gkv_provision_abgleich    je Zeile: Vorschlag + Konfidenz + Entscheidung
 * - gkv_provisionen           bestaetigte Provision je Antrag und Monat
 * - sicherheits_alarme        automatische Warnungen an den Admin
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('gkv_kassen_kontakte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->cascadeOnDelete();
            $table->string('name', 150)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('telefon', 50)->nullable();
            // antragseingang | rueckfragen | kundenservice
            $table->string('rolle', 20);
            $table->string('region', 100)->nullable();
            $table->boolean('aktiv')->default(true);
            $table->text('notiz')->nullable();
            $table->timestamps();
            $table->index(['krankenkasse_id', 'rolle', 'aktiv']);
        });

        Schema::create('gkv_kasse_rechte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->cascadeOnDelete();
            $table->boolean('darf_erstellen')->default(false);
            $table->boolean('darf_senden')->default(false);
            $table->boolean('darf_genehmigen')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'krankenkasse_id']);
        });

        Schema::create('gkv_formulare', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            $table->string('form_type', 40)->default('mitgliedsantrag');
            $table->string('bezeichnung', 150);
            // die freigegebene Fassung, die NEUE Antraege bekommen
            $table->unsignedBigInteger('aktive_version_id')->nullable();
            $table->timestamps();
            $table->unique(['krankenkasse_id', 'form_type']);
        });

        Schema::create('gkv_formular_versionen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('formular_id')->constrained('gkv_formulare')->restrictOnDelete();
            $table->unsignedInteger('version_nr');
            $table->string('pdf_pfad', 255);
            $table->string('pdf_hash', 64);
            // acroform | flach | scan
            $table->string('pdf_typ', 10)->default('acroform');
            $table->json('field_mapping');
            $table->date('version_date')->nullable();
            $table->foreignId('erstellt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notiz')->nullable();
            $table->timestamp('freigegeben_at')->nullable();
            $table->foreignId('freigegeben_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['formular_id', 'version_nr']);
        });

        Schema::create('gkv_formular_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('gkv_formular_versionen')->cascadeOnDelete();
            $table->foreignId('getestet_von')->nullable()->constrained('users')->nullOnDelete();
            // ok | fehler
            $table->string('ergebnis', 10);
            $table->text('notiz')->nullable();
            $table->json('leere_felder')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('gkv_antraege', function (Blueprint $table) {
            // von der Kasse nach Bestaetigung vergeben - Grundlage des 95%-Abgleichs
            $table->string('mitgliedsnummer', 30)->nullable()->after('vermittler_id_used');
            $table->foreign('pdf_vorlage_id')->references('id')->on('gkv_formular_versionen')->nullOnDelete();
        });

        Schema::create('gkv_antrag_nachrichten', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->nullable()->constrained('gkv_antraege')->cascadeOnDelete();
            // eingehend | ausgehend
            $table->string('richtung', 10);
            $table->uuid('email_message_id')->nullable()->unique();
            $table->foreign('email_message_id')->references('id')->on('email_messages')->cascadeOnDelete();
            $table->string('an_email', 190)->nullable();
            $table->string('betreff', 500)->nullable();
            // nur ausgehend (eingehender Text steht in email_messages), verschluesselt
            $table->text('inhalt')->nullable();
            // automatisch (Vorgangsnummer gefunden) | manuell
            $table->string('zuordnung', 12)->nullable();
            $table->foreignId('bearbeitet_von')->nullable()->constrained('users')->nullOnDelete();
            // neu | zugeordnet | bearbeitet | archiviert
            $table->string('status', 12)->default('zugeordnet');
            $table->timestamps();
            $table->index(['antrag_id', 'created_at']);
        });

        Schema::create('gkv_provision_importe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            $table->string('monat', 7); // JJJJ-MM
            $table->string('datei_pfad', 255);
            $table->string('datei_hash', 64);
            $table->foreignId('importiert_von')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('anzahl_zeilen')->default(0);
            // neu | in_bearbeitung | abgeschlossen
            $table->string('status', 15)->default('neu');
            $table->timestamps();
            $table->unique(['krankenkasse_id', 'datei_hash']);
        });

        Schema::create('gkv_provision_abgleich', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('gkv_provision_importe')->cascadeOnDelete();
            $table->unsignedInteger('zeile');
            // Rohzeile + gelesene Werte, verschluesselt (Personendaten)
            $table->text('zeile_inhalt');
            $table->decimal('betrag', 10, 2)->nullable();
            $table->foreignId('matched_antrag_id')->nullable()->constrained('gkv_antraege')->nullOnDelete();
            $table->decimal('match_konfidenz', 5, 2)->default(0);
            $table->string('match_grund', 120)->nullable();
            // kein_match | niedrig | mittel | hoch | bestaetigt | abgelehnt
            $table->string('status', 12)->default('kein_match');
            $table->foreignId('bearbeitet_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('bearbeitet_at')->nullable();
            $table->timestamps();
            $table->index(['import_id', 'status']);
        });

        Schema::create('gkv_provisionen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->constrained('gkv_antraege')->restrictOnDelete();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            $table->foreignId('abgleich_id')->nullable()->unique()->constrained('gkv_provision_abgleich')->nullOnDelete();
            $table->string('monat', 7);
            $table->decimal('betrag', 10, 2);
            $table->string('mitgliedsnummer', 30)->nullable();
            // vorschlag (Abgleich bestaetigt) | manuell (von Hand gewaehlt)
            $table->string('match_typ', 10);
            $table->foreignId('match_bestaetigt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('bestaetigt_am');
            $table->timestamps();
            $table->index(['antrag_id', 'monat']);
        });

        Schema::create('sicherheits_alarme', function (Blueprint $table) {
            $table->id();
            // massenzugriff | fremdzugriffe | neue_ip | bulk_api | export_versuch
            $table->string('typ', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // nur Zaehler/IP - nie Kundendaten
            $table->json('details')->nullable();
            $table->string('dedupe_key', 120)->unique();
            $table->timestamp('erledigt_at')->nullable();
            $table->foreignId('erledigt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['erledigt_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sicherheits_alarme');
        Schema::dropIfExists('gkv_provisionen');
        Schema::dropIfExists('gkv_provision_abgleich');
        Schema::dropIfExists('gkv_provision_importe');
        Schema::dropIfExists('gkv_antrag_nachrichten');
        Schema::table('gkv_antraege', function (Blueprint $table) {
            $table->dropForeign(['pdf_vorlage_id']);
            $table->dropColumn('mitgliedsnummer');
        });
        Schema::dropIfExists('gkv_formular_tests');
        Schema::dropIfExists('gkv_formular_versionen');
        Schema::dropIfExists('gkv_formulare');
        Schema::dropIfExists('gkv_kasse_rechte');
        Schema::dropIfExists('gkv_kassen_kontakte');
    }
};
