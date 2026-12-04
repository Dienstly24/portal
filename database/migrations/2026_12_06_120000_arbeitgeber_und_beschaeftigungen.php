<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Universelle Dokumentenerkennung, Phase 3d (Spec Abschnitte 7, 8, 11).
 *
 * 1. arbeitgeber: der Arbeitgeber als EIGENE Einheit. Mehrere Kunden koennen
 *    beim selben Betrieb arbeiten - je Betrieb genau EIN Datensatz. Der
 *    Abgleich laeuft ueber `schluessel` (normalisierter Name ohne Rechtsform
 *    und Satzzeichen) plus PLZ bzw. Betriebsnummer.
 *
 * 2. beschaeftigungen: der Verlauf je Kunde (Eintritt, Austritt, Status,
 *    Stunden, letzter Abrechnungsmonat, Brutto). Ein Arbeitgeberwechsel
 *    beendet die alte Beschaeftigung nicht still - sie bleibt als Historie
 *    stehen. Personalnummer und Brutto sind Personendaten und werden
 *    verschluesselt gespeichert.
 *
 * Die Alt-Felder customers.employer_name/employer_address bleiben (Anzeige,
 * Kopieren, Bestand) - sie spiegeln die AKTUELLE Beschaeftigung.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('arbeitgeber', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            // normalisierter Name ohne Rechtsform - fuer den Dubletten-Abgleich
            $table->string('schluessel', 150)->index();
            $table->string('rechtsform', 40)->nullable();
            $table->string('strasse', 120)->nullable();
            $table->string('hausnummer', 20)->nullable();
            $table->string('plz', 10)->nullable();
            $table->string('ort', 100)->nullable();
            $table->string('land', 60)->nullable();
            $table->string('betriebsnummer', 8)->nullable()->index();
            $table->string('telefon', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('beschaeftigungen', function (Blueprint $table) {
            $table->id();
            $table->uuid('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreignId('arbeitgeber_id')->constrained('arbeitgeber')->restrictOnDelete();
            $table->date('eintritt')->nullable();
            $table->date('austritt')->nullable();
            // aktiv | beendet | unbekannt
            $table->string('status', 20)->default('unbekannt');
            $table->text('personalnummer')->nullable();   // verschluesselt
            $table->string('steuerklasse', 3)->nullable();
            $table->decimal('wochenstunden', 5, 2)->nullable();
            $table->decimal('monatsstunden', 6, 2)->nullable();
            // vollzeit | teilzeit | minijob | midijob | ausbildung | befristet
            $table->string('vertragsart', 20)->nullable();
            $table->string('taetigkeit', 100)->nullable();
            // JJJJ-MM der juengsten Abrechnung
            $table->string('letzter_abrechnungsmonat', 7)->nullable();
            $table->text('brutto')->nullable();           // verschluesselt
            $table->uuid('document_id')->nullable();
            $table->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beschaeftigungen');
        Schema::dropIfExists('arbeitgeber');
    }
};
