<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Universelle Dokumentenerkennung, Phase 3c (Spec Abschnitte 6, 9, 11, 13).
 *
 * 1. Neue Kundenfelder: Geburtsland, Staatsangehoerigkeits-Code (ISO alpha-3
 *    aus der MRZ), KV-Status (Mitglied/familienversichert) und
 *    Versicherungsbeginn. Die SV-Nummer ist in Deutschland die
 *    Rentenversicherungsnummer - sie bleibt in pension_insurance_number
 *    (verschluesselt), es entsteht kein zweites Feld fuer dieselbe Nummer.
 *
 * 2. Familienmitglieder: Familienstand, Staatsangehoerigkeit (+ Code) und
 *    Geburtsland je Person.
 *
 * 3. kunden_feldherkunft: je Feld EINER Person (Kunde oder Familienmitglied)
 *    die Herkunft des gespeicherten Werts (Dokument/manuell) und sein Status
 *    automatisch | bestaetigt | korrigiert | unklar | widerspruch. Ein
 *    abweichender Dokumentwert wird hier VERSCHLUESSELT festgehalten statt
 *    den gespeicherten Wert still zu ueberschreiben oder still zu verwerfen.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('birth_country', 100)->nullable()->after('birth_place');
            $table->string('nationality_code', 3)->nullable()->after('nationality');
            $table->string('health_insurance_status', 30)->nullable()->after('health_insurance_type');
            $table->date('health_insurance_start')->nullable()->after('health_insurance_status');
        });

        Schema::table('customer_family', function (Blueprint $table) {
            $table->string('marital_status', 30)->nullable();
            $table->string('nationality', 100)->nullable();
            $table->string('nationality_code', 3)->nullable();
            $table->string('birth_country', 100)->nullable();
        });

        Schema::create('kunden_feldherkunft', function (Blueprint $table) {
            $table->id();
            $table->uuid('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            // leer = das Feld gehoert dem Kunden selbst
            $table->uuid('customer_family_id')->nullable();
            $table->foreign('customer_family_id')->references('id')->on('customer_family')->cascadeOnDelete();
            // Schluessel fuer die Eindeutigkeit: MySQL behandelt NULL im
            // Unique-Index als verschieden - daher '' statt NULL fuer den Kunden.
            $table->string('person', 36)->default('');
            $table->string('feld', 60);
            // dokument | manuell | portal
            $table->string('quelle', 20);
            $table->uuid('document_id')->nullable();
            $table->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
            $table->string('dokument_typ', 60)->nullable();
            $table->string('status', 20);
            $table->text('abweichender_wert')->nullable(); // verschluesselt
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'person', 'feld']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kunden_feldherkunft');
        Schema::table('customer_family', function (Blueprint $table) {
            $table->dropColumn(['marital_status', 'nationality', 'nationality_code', 'birth_country']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['birth_country', 'nationality_code', 'health_insurance_status', 'health_insurance_start']);
        });
    }
};
