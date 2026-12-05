# Database Map

Stand: 23.09.2026. 162 Migrationen, ~110 aktive Tabellen. Produktion MySQL 8,
Tests SQLite (in Produktion durch `ProductionDatabaseGuard` gesperrt); die CI
prueft BEIDE (`test` + `test-mysql`).

Regeln fuer jede Schemaaenderung: siehe Abschnitt "Aenderungsregeln" unten.

## Tabellen nach Fachbereich

### Identitaet & Zugang
| Tabelle | Zweck / Hinweise |
|---|---|
| `users` | alle Konten; `role`, Einzelrechte `can_*`, 2FA-Felder, `must_change_password`, `portal_password_set_at`, `zugangslink_version` (Widerrufsstand aller Zugangslinks, KI-043), Provisionssaetze. `can_see_all_customers` Default `false` seit 07.12.2026 (KI-001) |
| `password_reset_tokens`, `sessions` | Laravel-Standard (Session-Treiber `database`) |
| `pending_registrations` | zweistufige Registrierung (SEC-1), Token als sha256 |
| `substitutions` | Vertretungen (erweitern die Sichtbarkeit) |
| `work_sessions`, `activity_logs` | Aktivitaetserfassung/Protokoll |
| `employee_customers` | Portfolio N:M (User <-> Customer), `is_primary` = Betreuer |
| `favorite_customers` | Stern im Composer |
| `partners` | Partnerfirmen (user_id -> Partnerkonto) |

### Kunde
| Tabelle | Zweck |
|---|---|
| `customers` | Kundenakte (Primaerschluessel UUID), Kundennummer, Stammdaten, `user_id`, `partner_id` (Portal-Zugriff!), `acquired_by`/`acquired_by_partner_id` (Werber), `created_by`, `commission_import_id`, verschluesselte Spalten (Test `CustomerEncryptedColumns`); `merged_into_id`/`archived_at` = archivierte Huelle einer zusammengefuehrten Akte (globaler Scope blendet sie aus, `Customer::mitArchiv()`), ihre Kundennummer bleibt als Alias belegt |
| `customer_merges` | EIN Datensatz je Zusammenfuehrung: Haupt-/Duplikat-Akte, Bearbeiter, alte Nummer, Begruendung, `protokoll` (verschluesselt: umgehaengte Zeilen je Tabelle, verworfene Kollisionszeilen vollstaendig, ergaenzte Felder, Konto) - Grundlage fuers Rueckgaengigmachen |
| `geteilte_kontaktdaten` | Als gemeinsam genutzt markierte Kontaktwerte (Art email/telefon/iban/anschrift, `wert_hash` = HMAC mit APP_KEY, maskierte `anzeige`, Notiz, Ersteller) - bilden kein Dubletten-Signal (PR-4) |
| `customer_addresses`, `customer_contacts`, `customer_vehicles`, `customer_notes`, `customer_timeline`, `customer_views` | Unterlagen der Akte |
| `customer_family` | Familienmitglieder OHNE eigene Akte |
| `customer_family_relations` | gerichtete Beziehung zwischen zwei AKTEN (Paar hin/rueck), `is_dependent` |
| `archivierte_kundennummern` | Kundennummern, die nicht mehr gelten, aber belegt bleiben (KI-096: einem Kind zu Unrecht vergeben) - nie geloescht, nie neu vergeben; `customer_id`/`bezugsperson_customer_id` nullOnDelete. `customers.customer_number` ist seit 07.10.2026 NULLBAR (abhaengiges Kind) |
| `customer_relationships` | Beziehung zweier Akten (kein Duplikat): Art (`ehepartner`, `lebenspartnerschaft`, `lebensgefaehrten`, `elternteil_kind`, `grosseltern_enkel`, `geschwister`, `sonstige_verwandte`, `gleicher_haushalt`, `nachbar`, `sonstiges`, `not_duplicate`), Paar sortiert a<b, UNIQUE (a, b, type); `parent_customer_id` nur bei den gerichteten Arten `elternteil_kind`/`grosseltern_enkel` = die aeltere Generation (= a oder b, Modell-Guard statt CHECK). Familienarten laufen gleich mit `customer_family_relations` |
| `haushalte` | Haushalt (PR-5b): Name, `herkunft` (manuell/uebernahme), Notiz |
| `haushalt_mitglieder` | Mitgliedschaft einer Akte in einem Haushalt: Hauptansprechpartner (hoechstens einer), Beitragszahler, `valid_from`, `valid_until` = Auszugstag (halb-offen, nie geloescht); UNIQUE (haushalt_id, customer_id) |
| `vertrag_beteiligte` | Weitere Personen eines Vertrags (PR-6): `rolle` versicherte_person (mehrere) / beitragszahler (hoechstens einer, nie der VN) / beguenstigter (`anteil_prozent`, Summe <= 100); `customer_id` nullbar + nullOnDelete, `name` als Kopie; UNIQUE (contract_id, customer_id, rolle). Der VN bleibt `contracts.customer_id` |
| `customer_consents` | DSGVO-Einwilligungen |
| `customer_change_requests`, `change_request_documents`, `change_notifications` | Self-Service-Aenderungen, Nachweise, Mitteilungen an Gesellschaften |
| `customer_channel_identities` | Kanal-Kennung -> Kunde, `match_method`, `verified_*` |
| `external_references` | polymorph (Fonds-Finanz-Nummern u.a.) |

### Vertrag
| Tabelle | Zweck |
|---|---|
| `contracts` | Kern: `type` (Sparte, String; Liste `Contract::TYPES`), `status`, `stage` (antrag/vertrag), `contract_number`, `reference_number`, `internal_contract_number`, `vermittler_id`, `vermittler_*`, `pool`, `commission_status`; Herkunft (28.09.2026): `origin` (brokered/external/transferred), `origin_verified`, `previous_broker`, `origin_note`, `transfer_date`, `cancellation_submitted_by_us`, `replaces_contract_id` (Selbstbezug: Nachfolger -> Vorgaenger, "ersetzt durch" wird abgeleitet) |
| `contract_vehicle_details`, `contract_energy_details`, `contract_internet_details` | Sparten-Details (1:1) |
| `contract_revisions` | Version History feldgenau |
| `contract_histories`, `contract_switch_reminders` | Historie, Wechsel-Erinnerungen |
| `vehicle_mileage_readings`, `vehicle_sf_history`, `vehicle_claims` | Kfz |
| `vehicle_sf_references` | Kfz: Begruendung einer SF-Sondereinstufung je Sparte (Bezugsfahrzeug intern -> `contracts` nullOnDelete, oder extern; Halter, Snapshot, Nachweis -> `documents`). Einziger Schreibweg `SfReferenceService` |
| `meter_readings` | Zaehlerstaende (Energie) |
| `tarifrechner_links` | Vergleichsportal-Links |

### Dokumente & Kommunikation
| Tabelle | Zweck |
|---|---|
| `documents` | Dateien + Analyse-Ergebnis (`ai_extracted_data`, Content-Hash, `vermittler_import_id`) - Rohtext wird NIE gespeichert |
| `document_requests` | Unterlagen-Anforderungen |
| `tickets`, `ticket_messages`, `ticket_attachments`, `ticket_events` | Vorgaenge (inkl. Website-Leads, Einwilligungsnachweis); `tickets.absender_status` (`ungeprueft`/`bestaetigt`/NULL) + `absender_geprueft_von/_am`: Formular-Anfrage nur per E-Mail zugeordnet -> fuer den Kunden unsichtbar bis zur Bestaetigung (KI-033) |
| `conversations`, `conversation_channels`, `conversation_assignments`, `conversation_notes` | Unterhaltungen (Omnichannel) |
| `customer_messages`, `customer_message_attachments` | EINE Nachrichtentabelle fuer alle Kanaele (`customer_id` nullable, `channel_id`, `direction`/`from_staff`, `source`) |
| `channels`, `channel_accounts` (Zugangsdaten verschluesselt), `channel_events` (Idempotenz, `dedupe_key`) | Kanaele |
| `email_accounts`, `email_messages`, `email_logs`, `email_campaigns`, `message_templates` | Postfaecher, Versand, Newsletter, Vorlagen |
| `internal_messages`, `internal_conversations(_participants/_messages)`, `internal_notifications` | Team-Chat, Glocke |
| `announcements`, `appointments`, `tasks` | Ankuendigungen, Termine, Aufgaben (`tasks.type` String) |

### GKV-Modul (Phase 1, 07.12.2026)
| Tabelle | Zweck |
|---|---|
| `gkv_krankenkassen` | Kasse (uuid, Versandweg, Antrag-E-Mail, `zustaendig_user_id` = Queue, `config` JSON der Universal-Engine, `aktiv`). Startkassen KKH/VIACTIV/DAK/novitas inaktiv ohne Kontaktdaten |
| `gkv_tarife` | Tarife je Kasse (restrictOnDelete) |
| `gkv_vermittlernummern` | Vermittler-ID je Kasse - seit 05.12.2026 nur noch `inhaber_type` firma (neue persoenliche Zeilen gesperrt, Altzeilen ungenutzt), `inhaber_id` = users.id; UNIQUE ueber `link_key` (NULL-Regel 3) |
| `gkv_antraege` | Antrag (uuid, `vorgangsnummer` GKV-JJJJ-NNNNN, `customer_id` UUID cascade, `created_by`/`assigned_to`/`approved_by`, `partner_id` UUID, `vermittler_id_used` EINGEFROREN, `status` 10 Werte, `antrag_daten` verschluesselt, `pdf_dokument_id` -> documents statt BLOB) |
| `gkv_antrag_verlauf`, `gkv_antrag_zuweisungen` | append-only (Modell-Guard, nur `created_at`); Verlauf seit `2026_12_09_110000` mit `fuer_erfasser` (true = Rueckmeldung an den Erfasser, sonst intern) |
| `kunden_zugriffslog` | append-only Kundenschutz-Protokoll (view, download, fremdzugriff, anlegen ...), customer_id nullOnDelete |
| `gkv_kassen_kontakte` | Kontakte je Kasse, `rolle` antragseingang/rueckfragen/kundenservice |
| `gkv_kasse_rechte` | Recht je Mitarbeiter+Kasse: `darf_erstellen`/`darf_senden`/`darf_genehmigen` (UNIQUE user+kasse) |
| `gkv_formulare`, `gkv_formular_versionen`, `gkv_formular_tests` | Formular je Kasse+Art, unveraenderliche Fassungen (PDF-Pfad, Hash, `field_mapping`, `pdf_typ`), Testlaeufe; `aktive_version_id` nur nach Test `ok` |
| `gkv_antraege` (Phase 2) | + `mitgliedsnummer`, `pdf_vorlage_id` -> Fassung, beim Anlegen eingefroren |
| `gkv_antrag_nachrichten` | Verknuepfung Antrag <-> `email_messages` (uuid, UNIQUE), Richtung, `zuordnung` automatisch/manuell, Inhalt verschluesselt |
| `gkv_provision_importe`, `gkv_provision_abgleich`, `gkv_provisionen` | GKV-Provisionsstrang: Datei (Hash), Zeilen mit Konfidenz/Status (Inhalt verschluesselt), bestaetigte Provision je Antrag+Monat |
| `gkv_krankenkassen` (05.12.2026) | + `logo_pfad` (privat, `local`), `anschrift`, `website`, `telefon`, `email_allgemein`, `notiz_intern`; `config.routing` = Kontakt je Nachrichtenart |
| `gkv_kassen_kontakte` (05.12.2026) | + `abteilung`, `funktion`; Rollen erweitert (8, siehe `GkvKassenKontakt::ROLLEN`) |
| `gkv_formular_versionen` (05.12.2026) | + `dateiname`, `gueltig_ab`, `gueltig_bis` |
| `gkv_krankenkassen` (Spezifikation 05.12.2026) | + `katalog_schluessel` (unique, Eintrag in `database/data/gkv_kassen_katalog.php`), `fax`, `auto_abgleich` (Auswahl fuer die automatische Beschaffung, getrennt von `aktiv`), `stammdaten_quelle` JSON (je Feld status/wert/quelle/stand/auto), `abgleich` JSON (letzte Pruefung, Ergebnis, gefundene Arten) |
| `gkv_kassen_kontakte` (Spezifikation 05.12.2026) | + `vorname`, `nachname`, `mobil`, `fax`; `name` = Anzeige aus Vor-/Nachname |
| `gkv_dokument_funde` | auf der offiziellen Website gefundene PDFs der drei Arten VOR der Pruefung: Quelle (`quelle_url` + `quelle_hash`), `gefunden_auf`, `dateiname`, `sha256`, `etag`, `last_modified`, `datei_pfad` (privat), `status` neu/geaendert/uebernommen/verworfen/nicht_mehr_verfuegbar, `vorschlag_art` (nur Vorschlag), `art` (Mensch), `vorgaenger_id`, `formular_version_id`, Pruefer; UNIQUE kasse+adresse+pruefsumme; nie automatisch geloescht |
| `gkv_aenderungen` | append-only Aenderungsverlauf der Kassen-Einstellungen: `krankenkasse_id` nullOnDelete, `bereich`, `aktion`, `objekt_id`, `alt`/`neu` JSON, `grund`, `user_id` |
| `gkv_benutzer_rechte` | ausdruecklich erteilte GKV-Rechte je Nutzer (`recht` gkv.*, UNIQUE user+recht, `erteilt_von`) |
| `gkv_antraege` (05.12.2026, Abschnitt 28/29) | + `erfassung` (encrypted:array, Momentaufnahme der Erfassung = einzige PDF-Quelle, hidden), `kunden_zuordnung` (neu/bestand/pruefung, nur ueber Dienst) |
| `documents` (05.12.2026) | + `nachweis_typ`, `gueltig_bis` (GKV-Nachweise) |
| `gkv_kundenzuordnungen` | je Erfassung eine Zeile: `art`, `status` offen/erledigt, `kunde_id`, `kandidaten` (verschluesselt), Erfasser, Partner, Grund, einmalige Entscheidung; unveraenderlich, nie geloescht |
| `gkv_antrag_dokumente` | Antrag <-> `documents`: `dokumenttyp`, `status` ungeprueft/geprueft/abgelehnt, `mitsenden`, geprueft/entfernt/versendet; UNIQUE antrag+dokument, nach Versand unveraenderlich |
| `users.beschaeftigungsart` | angestellt / frei (freie Mitarbeiter), nullable |
| `sicherheits_alarme` | Alarme (massenzugriff, fremdzugriffe, neue_ip, bulk_api, export_versuch), `dedupe_key` UNIQUE |

### KI
`ai_conversations` (Zustand/Uebergabe), `ai_conversation_events`, `ai_assistant_logs`
(KEIN Nachrichtentext), `ai_decisions`, `ai_knowledge_entries` (`source_key`),
`ai_knowledge_gaps`, `ai_leads`, `ai_offers`, `ai_provider_accounts`,
`ai_training_examples` (nur geschwaerzt), `training_imports`, `training_import_messages`.

### Provisionen (drei getrennte Straenge - nie vermischen)
| Strang | Tabellen |
|---|---|
| AUSGANG an eigene Vermittler | `provisions`, `provision_rates`, `provision_audit_logs` |
| EINGANG Gutschriften (alt) | `commissions` |
| EINGANG Vermittler TARIFCHECK24 | `vermittler_imports`, `vermittler_settlements`, `vermittler_match_events` |
| EINGANG beliebige Quellen / Provisionsmanagement | `contract_commissions`, `commission_imports`, `commission_import_rows`, `commission_audit_logs` (kein Loeschweg), `commission_pools`, `commission_followups`, `commission_reference_links` |

### E-Signatur
`signature_requests` (customer_id/contract_id NULLBAR; seit 04.10.2026
`feld_bezug` mediabox|cropbox, `upload_original_path/_hash` bei reparierter
Datei, `quality_status/_checked_at/_findings`, `render_ms`), `signature_signers`,
`signature_fields`, `signature_events` (append-only, kein updated_at),
`company_signature_assets`. Seit 07.10.2026 (Teil B, interne Unterschrift):
`signature_requests.zwischenstand_path/_hash/send_after_internal`,
`signature_fields.internal_user_id/user_signature_id/intern_beschriftung`,
`user_signatures` (hinterlegte Unterschrift/Paraphe je Mitarbeiter, Ersetzen
archiviert), `signature_handoffs` (Handy-QR, 10 Min, einmal, sha256-Token),
`signature_internal_signings` (append-only Protokoll: Funktion, IP, Geraet,
2FA-Weg, Bild-Hash, Dokument-Hash davor/danach), `users.can_sign_for_company`,
`users.signatur_funktion`.

### Website / Marketing / Medien
`service_pages`, `media_assets`, `banners`, `banner_daily_stats`, `banner_user_views`,
`banner_social_posts`, `banner_social_channels` (`publish_started_at`).

### Betrieb
`system_settings` (Schluessel/Wert), `error_events` (Fingerabdruck), `scheduled_task_runs`,
`jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`.

### Entfernt (Migration vorhanden, Tabelle gedroppt)
`workflow_definitions`, `workflow_runs`, `workflow_step_runs`, `workflow_prompts`,
`ai_action_logs` (tote Workflow-Engine, 20.08.2026), `family_members`,
`approval_requests` (-> `customer_change_requests`).

## Zentrale Beziehungen

```
User 1-1 Customer (Kundenkonto) ; User N-M Customer via employee_customers (Portfolio)
Partner 1-N Customer (partner_id = Datensicht!) ; Partner 1-N Commission
Customer 1-N Contract 1-1 {Vehicle|Energy|Internet}Detail
Contract 1-N ContractCommission / Provision / VermittlerSettlement / ContractRevision / Document
Customer 1-N Conversation 1-N CustomerMessage ; Conversation 1-N ConversationChannel
Customer 1-N Ticket / Document / DocumentRequest / CustomerChangeRequest
SignatureRequest 1-N SignatureSigner / SignatureField / SignatureEvent ; -> Customer? Contract?
```

Bewusst NICHT vorhanden: Beziehung `Customer -> contract_commissions` (Portal
kann Provisionen nicht versehentlich mitladen). `Contract` hat sie dagegen
(`contractCommissions`, `provisions`, `vermittlerSettlements`) - siehe KI-010.

## Aenderungsregeln

1. Nie eine bereits gelaufene Migration aendern/loeschen - neue Migration.
2. Destruktive Schritte (DROP, Spalte entfernen, Typ aendern, Rename) nur mit
   ausdruecklicher Freigabe des Betreibers, Backup vorher (`scripts/backup.sh`).
3. Beide Datenbanken beachten: SQLite-String-Vergleich vs. MySQL (siehe
   `date(COALESCE(...))`-Lehre), MySQL-Indexgrenze 3072 Byte, NULL in UNIQUE
   ist "immer verschieden" (deshalb `dedupe_key`/`link_key`-Spalten).
4. Indexe nach Messung (ARCH-1, `DatabaseIndexTest`); kein Index auf LIKE-'%x%'.
5. Neue customer_id-Tabelle: `CustomerMergeService` haengt per Schema-Abgleich
   um, `CustomerDeletionService` loescht mit - trotzdem Test ergaenzen.
6. Deploy fuehrt `migrate --force` automatisch aus - jede Migration muss auf
   Produktionsdaten laufen koennen.
