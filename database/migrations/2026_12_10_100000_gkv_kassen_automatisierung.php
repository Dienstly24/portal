<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GKV: selektive, automatisierte Krankenkassen-Verwaltung
 * (Betreiber-Spezifikation 05.12.2026). Nur additiv, bewusst KEINE
 * Parallelstruktur:
 *
 * - gkv_krankenkassen bekommt die Steuerung der automatischen Beschaffung
 *   (auto_abgleich), den Pruefstand der offiziellen Angaben je Feld
 *   (stammdaten_quelle: Quelle, Abrufdatum, Status, nicht bestaetigter
 *   Vorschlag), den Stand der Dokumentensuche (abgleich), die allgemeine
 *   Faxnummer und den Schluessel in der gepflegten Kassenliste
 *   (database/data/gkv_kassen_katalog.php). Die offiziellen Werte selbst
 *   stehen in den VORHANDENEN Spalten (name, ik_nummer, anschrift, ...).
 * - gkv_kassen_kontakte (unsere Ansprechpartner, getrennt von den
 *   allgemeinen Kassendaten) bekommt Vorname, Nachname, Mobil und Fax.
 * - gkv_dokument_funde: auf der offiziellen Website gefundene PDFs der drei
 *   benoetigten Arten. Ein Fund ist NIE eine Formularfassung - er ist die
 *   Ablage VOR der menschlichen Pruefung (die Art wird nie ungeprueft aus
 *   einem Dateinamen abgeleitet). Produktiv wird er nur ueber den
 *   bestehenden Weg: Fassung -> Test -> Freigabe.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gkv_krankenkassen', function (Blueprint $table) {
            $table->string('katalog_schluessel', 60)->nullable()->unique()->after('uuid');
            $table->string('fax', 60)->nullable()->after('telefon');
            $table->boolean('auto_abgleich')->default(false)->after('aktiv');
            $table->json('stammdaten_quelle')->nullable()->after('config');
            $table->json('abgleich')->nullable()->after('stammdaten_quelle');
        });

        Schema::table('gkv_kassen_kontakte', function (Blueprint $table) {
            $table->string('vorname', 100)->nullable()->after('name');
            $table->string('nachname', 100)->nullable()->after('vorname');
            $table->string('mobil', 50)->nullable()->after('telefon');
            $table->string('fax', 50)->nullable()->after('mobil');
        });

        Schema::create('gkv_dokument_funde', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->cascadeOnDelete();
            $table->text('quelle_url');
            $table->string('quelle_hash', 64); // sha256 der Adresse (Index statt TEXT-Spalte)
            $table->text('gefunden_auf')->nullable();
            $table->string('linktext', 255)->nullable();
            $table->string('dateiname', 255)->nullable();
            $table->string('sha256', 64);
            $table->unsignedInteger('bytes')->default(0);
            $table->string('etag', 190)->nullable();
            $table->string('last_modified', 64)->nullable();
            $table->string('datei_pfad', 255);
            // neu | geaendert | uebernommen | verworfen | nicht_mehr_verfuegbar
            $table->string('status', 30)->default('neu');
            $table->string('vorschlag_art', 40)->nullable(); // nur Vorschlag aus Linktext/Adresse
            $table->string('art', 40)->nullable();           // setzt erst ein Mensch
            $table->foreignId('vorgaenger_id')->nullable()->constrained('gkv_dokument_funde')->nullOnDelete();
            $table->foreignId('formular_version_id')->nullable()->constrained('gkv_formular_versionen')->nullOnDelete();
            $table->foreignId('geprueft_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('geprueft_at')->nullable();
            $table->string('pruef_notiz', 1000)->nullable();
            $table->timestamp('abgerufen_at')->nullable();
            $table->timestamps();
            $table->unique(['krankenkasse_id', 'quelle_hash', 'sha256']);
            $table->index(['krankenkasse_id', 'status']);
            $table->index(['krankenkasse_id', 'quelle_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gkv_dokument_funde');
        Schema::table('gkv_kassen_kontakte', function (Blueprint $table) {
            $table->dropColumn(['vorname', 'nachname', 'mobil', 'fax']);
        });
        Schema::table('gkv_krankenkassen', function (Blueprint $table) {
            $table->dropUnique(['katalog_schluessel']);
            $table->dropColumn(['katalog_schluessel', 'fax', 'auto_abgleich', 'stammdaten_quelle', 'abgleich']);
        });
    }
};
