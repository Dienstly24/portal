<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * GKV-Modul Phase 1 (Betreiber-Entscheidungen 04.12.2026,
 * docs/GKV_MODUL_BESTANDSAUFNAHME.md). Rein additiv - kein Bestand wird
 * geaendert.
 *
 * - gkv_krankenkassen      Kasse + Universal-Engine-Konfiguration (JSON)
 * - gkv_tarife             Tarife je Kasse
 * - gkv_vermittlernummern  Vermittler-ID je Kasse (firma/mitarbeiter/vermittler)
 * - gkv_antraege           Antrag mit eigenem 10-Stufen-Lebenszyklus
 * - gkv_antrag_verlauf     append-only: jede Aktion, jeder Statuswechsel
 * - gkv_antrag_zuweisungen append-only: jede Aenderung von assigned_to
 * - kunden_zugriffslog     append-only: sensible Zugriffe auf Kundendaten
 *
 * Bewusst NICHT angelegt: eigene Kunden-, Dokument-, Mail- oder
 * Provisionstabellen - dafuer gibt es customers, documents, email_messages
 * und den Strang Provisionsmanagement.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('gkv_krankenkassen', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 150);
            $table->string('kurzname', 40)->nullable();
            $table->string('ik_nummer', 9)->nullable()->unique();
            // email | portal | post
            $table->string('versandweg', 20)->default('email');
            $table->string('antrag_email', 190)->nullable();
            $table->string('portal_url', 255)->nullable();
            // Hauptverantwortlicher Mitarbeiter: neue Antraege landen in seiner Queue
            $table->foreignId('zustaendig_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Universal-Engine: alles Kassenspezifische steht hier, nicht im Code
            $table->json('config')->nullable();
            $table->boolean('aktiv')->default(false);
            $table->timestamps();
        });

        Schema::create('gkv_tarife', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            $table->string('name', 150);
            $table->decimal('zusatzbeitrag_prozent', 5, 2)->nullable();
            $table->date('gueltig_ab')->nullable();
            $table->date('gueltig_bis')->nullable();
            $table->boolean('aktiv')->default(true);
            $table->timestamps();
            $table->index(['krankenkasse_id', 'aktiv']);
        });

        Schema::create('gkv_vermittlernummern', function (Blueprint $table) {
            $table->id();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            // firma | mitarbeiter | vermittler
            $table->string('inhaber_type', 20);
            // users.id bei mitarbeiter/vermittler, NULL bei firma
            $table->foreignId('inhaber_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('vermittler_id', 100);
            $table->boolean('aktiv')->default(true);
            // UNIQUE(kasse, typ, inhaber) - NULL ist in UNIQUE "immer verschieden",
            // deshalb ein berechneter Schluessel (DATABASE_MAP Regel 3)
            $table->string('link_key', 80)->unique();
            $table->timestamps();
            $table->index(['krankenkasse_id', 'inhaber_type', 'inhaber_id', 'aktiv'], 'gkv_vermittlernr_suche');
        });

        Schema::create('gkv_antraege', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('vorgangsnummer', 20)->unique();
            $table->uuid('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            // created_by ist unveraenderlich (Modell-Guard), bleibt aber bei
            // geloeschtem Konto als Historie ohne Verweis bestehen
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('partner_id')->nullable();
            $table->foreign('partner_id')->references('id')->on('partners')->nullOnDelete();
            $table->foreignId('krankenkasse_id')->constrained('gkv_krankenkassen')->restrictOnDelete();
            $table->foreignId('tarif_id')->nullable()->constrained('gkv_tarife')->nullOnDelete();
            // EINGEFROREN beim Anlegen (Modell-Guard)
            $table->string('vermittler_id_used', 100);
            $table->string('status', 30)->default('entwurf');
            // Gesundheitsdaten -> verschluesselt (Cast encrypted:array)
            $table->longText('antrag_daten')->nullable();
            // Phase 2 (PDF-Engine): Formularversion des Antrags
            $table->unsignedBigInteger('pdf_vorlage_id')->nullable();
            // Ausgefuelltes PDF liegt in `documents` (verschluesselte Ablage,
            // eigene Zugriffskontrolle) - NICHT als BLOB in dieser Zeile
            $table->uuid('pdf_dokument_id')->nullable();
            $table->foreign('pdf_dokument_id')->references('id')->on('documents')->nullOnDelete();
            $table->date('beginn_datum')->nullable();
            $table->timestamp('email_versendet_at')->nullable();
            $table->timestamp('bestaetigt_at')->nullable();
            $table->text('abgelehnt_grund')->nullable();
            $table->timestamps();
            $table->index(['status', 'krankenkasse_id']);
            $table->index('created_by');
            $table->index('assigned_to');
            $table->index('partner_id');
        });

        Schema::create('gkv_antrag_verlauf', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->constrained('gkv_antraege')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('aktion', 40);
            $table->string('von_status', 30)->nullable();
            $table->string('zu_status', 30)->nullable();
            $table->text('notiz')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['antrag_id', 'created_at']);
        });

        Schema::create('gkv_antrag_zuweisungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('antrag_id')->constrained('gkv_antraege')->cascadeOnDelete();
            $table->foreignId('von_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notiz')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['antrag_id', 'created_at']);
        });

        Schema::create('kunden_zugriffslog', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('customer_id')->nullable();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreignId('gkv_antrag_id')->nullable()->constrained('gkv_antraege')->nullOnDelete();
            // view | view_telefon | view_iban | view_dokument | download | print
            // | export_attempt | fremdzugriff | anlegen
            $table->string('aktion', 30);
            $table->string('ip_adresse', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['aktion', 'created_at']);
        });

        // Startkassen (Betreiber 04.12.2026). NUR Namen - Kontaktdaten,
        // Vermittler-IDs und Antrag-E-Mail pflegt der Admin. Inaktiv, bis
        // das geschehen ist (keine erfundenen Daten).
        $jetzt = now();
        foreach ([
            ['Kaufmaennische Krankenkasse - KKH', 'KKH'],
            ['VIACTIV Krankenkasse', 'VIACTIV'],
            ['DAK-Gesundheit', 'DAK'],
            ['novitas bkk', 'novitas'],
        ] as [$name, $kurz]) {
            DB::table('gkv_krankenkassen')->insert([
                'uuid' => (string) Str::uuid(), 'name' => $name, 'kurzname' => $kurz,
                'versandweg' => 'email', 'aktiv' => false,
                'created_at' => $jetzt, 'updated_at' => $jetzt,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kunden_zugriffslog');
        Schema::dropIfExists('gkv_antrag_zuweisungen');
        Schema::dropIfExists('gkv_antrag_verlauf');
        Schema::dropIfExists('gkv_antraege');
        Schema::dropIfExists('gkv_vermittlernummern');
        Schema::dropIfExists('gkv_tarife');
        Schema::dropIfExists('gkv_krankenkassen');
    }
};
