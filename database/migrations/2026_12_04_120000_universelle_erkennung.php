<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Universelle Dokumentenerkennung (Phase 3, Betreiber-Auftrag 04.12.2026).
 *
 * 1. documents.customer_family_id: zu WELCHEM Familienmitglied ein Dokument
 *    gehoert (Ausweis des Kindes, Karte der Ehefrau). Vorher hing nach der
 *    Anlage jedes Dokument nur am Hauptkunden - niemand wusste mehr, wessen
 *    Ausweis es war. Leer = es gehoert dem Kunden selbst. Wird das Mitglied
 *    entfernt, bleibt das Dokument (nullOnDelete).
 *
 * 2. erkennung_korrekturen: jede Korrektur eines Mitarbeiters (Typ, Feld,
 *    Person, Zuordnung) - als geprueftes Wissen fuer spaetere VORSCHLAEGE,
 *    nie als automatische globale Regel. Werte verschluesselt; `layout` ist
 *    eine Kennung OHNE Personendaten (welche Fachwoerter im Dokument stehen).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->uuid('customer_family_id')->nullable()->after('customer_id');
            $table->foreign('customer_family_id')->references('id')->on('customer_family')->nullOnDelete();
        });

        Schema::create('erkennung_korrekturen', function (Blueprint $table) {
            $table->id();
            $table->uuid('document_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // typ | feld | person | zuordnung
            $table->string('art', 20);
            $table->string('feld', 60)->nullable();
            // vorlage | universell | ki - woher der korrigierte Wert kam
            $table->string('quelle', 20)->nullable();
            // Typ, den die Erkennung geliefert hatte
            $table->string('erkannter_typ', 60)->nullable();
            $table->string('layout', 40)->nullable()->index();
            $table->text('alter_wert')->nullable();   // verschluesselt
            $table->text('neuer_wert')->nullable();   // verschluesselt
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erkennung_korrekturen');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['customer_family_id']);
            $table->dropColumn('customer_family_id');
        });
    }
};
