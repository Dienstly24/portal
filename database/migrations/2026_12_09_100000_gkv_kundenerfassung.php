<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GKV Phase 2 - Kundenerfassung, Unterlagen, verdeckte Kundenerkennung
 * (Betreiber-Auftrag 05.12.2026, Abschnitte 28 und 29). Rein additiv.
 *
 * - gkv_antraege.erfassung          die fuer DIESEN Antrag erfassten Personen-
 *                                   und Familiendaten (verschluesselt). Quelle
 *                                   des Formulars - der Kundenstamm wird nie
 *                                   ungeprueft ueberschrieben.
 * - gkv_antraege.kunden_zuordnung   intern: neu | bestand | pruefung
 * - gkv_kundenzuordnungen           revisionssicheres Protokoll JEDER
 *                                   Erfassung: welcher Kunde, warum, wer hat
 *                                   entschieden (auch die interne Pruefung).
 * - gkv_antrag_dokumente            Anhaenge eines Antrags = VERWEIS auf
 *                                   `documents` (die zentrale Kundenakte),
 *                                   keine zweite Ablage.
 * - documents.nachweis_typ/gueltig_bis  bestaetigter Unterlagentyp und Ablauf -
 *                                   Grundlage fuer die Wiederverwendung.
 *
 * Bewusst NICHT angelegt: eine eigene GKV-Kundentabelle oder ein eigener
 * Dateispeicher.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gkv_antraege', function (Blueprint $table) {
            $table->longText('erfassung')->nullable()->after('antrag_daten');
            $table->string('kunden_zuordnung', 20)->nullable()->after('erfassung');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->string('nachweis_typ', 40)->nullable();
            $table->date('gueltig_bis')->nullable();
        });

        Schema::create('gkv_kundenzuordnungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->constrained('gkv_antraege')->cascadeOnDelete();
            // neu | bestand_ausgewaehlt | bestand_automatisch | pruefung | andere_person_bestaetigt
            $table->string('art', 30);
            // offen (nur bei pruefung) | erledigt
            $table->string('status', 20)->default('erledigt');
            // Kunde, unter dem der Antrag beim Anlegen lief (bei pruefung: der vorlaeufige)
            $table->uuid('kunde_id')->nullable();
            $table->foreign('kunde_id')->references('id')->on('customers')->nullOnDelete();
            // Kandidaten der Erkennung (IDs, Punkte, Gruende) - verschluesselt, nur intern
            $table->text('kandidaten')->nullable();
            $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('partner_id')->nullable();
            $table->foreign('partner_id')->references('id')->on('partners')->nullOnDelete();
            $table->text('grund')->nullable();
            // Entscheidung der internen Pruefung
            // gleiche_person | andere_person
            $table->string('entscheidung', 20)->nullable();
            $table->uuid('entschieden_kunde_id')->nullable();
            $table->foreign('entschieden_kunde_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreignId('entschieden_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entschieden_at')->nullable();
            $table->text('entscheidung_notiz')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('gkv_antrag_dokumente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->constrained('gkv_antraege')->cascadeOnDelete();
            $table->uuid('document_id');
            $table->foreign('document_id')->references('id')->on('documents')->cascadeOnDelete();
            $table->string('dokumenttyp', 40)->nullable();
            // ungeprueft | geprueft | abgelehnt
            $table->string('status', 20)->default('ungeprueft');
            $table->boolean('mitsenden')->default(true);
            $table->foreignId('hinzugefuegt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('geprueft_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('geprueft_at')->nullable();
            $table->text('notiz')->nullable();
            // Entfernen ist ein Vermerk, kein Loeschen (Historie)
            $table->timestamp('entfernt_at')->nullable();
            $table->foreignId('entfernt_von')->nullable()->constrained('users')->nullOnDelete();
            // Zeitpunkt der Uebermittlung an die Kasse (Nachweis, was rausging)
            $table->timestamp('versendet_at')->nullable();
            $table->timestamps();
            $table->unique(['antrag_id', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gkv_antrag_dokumente');
        Schema::dropIfExists('gkv_kundenzuordnungen');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['nachweis_typ', 'gueltig_bis']);
        });
        Schema::table('gkv_antraege', function (Blueprint $table) {
            $table->dropColumn(['erfassung', 'kunden_zuordnung']);
        });
    }
};
