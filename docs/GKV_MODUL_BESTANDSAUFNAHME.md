# GKV-Modul V2.0 - Bestandsaufnahme der Datenbank (Section 0)

Stand: 04.12.2026. Grundlage: Repository `Dienstly24/portal` (main, 26a5adb),
189 Migrationen, `docs/project-knowledge/DATABASE_MAP.md`, `CLAUDE.md`.

**Einschraenkung:** Gelesen wurde das Schema aus dem Code (Migrationen),
nicht die Produktions-MySQL. Vor der ersten Migration muss auf dem Server
`php artisan db:show` und `php artisan migrate:status` gegengeprueft werden.

Ergebnis vorweg: Von den ~25 Tabellen der Spezifikation existieren rund
die Haelfte bereits unter anderem Namen. Die Spezifikation darf **nicht**
1:1 angelegt werden - sonst entstehen Doppelstrukturen (zweite Kundentabelle,
vierter Provisionsstrang, zweites Postfach) und ein echter Namenskonflikt
(`provisions`).

---

## 0. BLOCKER vor jeder Zeile Code: Rolle Tippgeber

`CLAUDE.md` (Betreiber-Vorgabe 09.11.2026, `TippgeberRolleTest`):
> Dienstly24 haelt KEINE Erlaubnis nach Paragraph 34d GewO und ist KEIN
> Untervermittler. Beratung und Vermittlung erfolgen ausschliesslich durch
> den Partnermakler NESA.

Die Spezifikation baut das Gegenteil: Antraege werden unter einer
**Dienstly24-Vermittler-ID** an die Kasse geschickt, Dienstly24 erhaelt
**Provisionen von der Kasse**, und "die Kasse kennt nur Dienstly24".

Vor dem Bau muss juristisch geklaert sein:
1. Darf Dienstly24 GKV-Mitgliedschaften selbst (unter eigener Kennung)
   einreichen und dafuer verguetet werden - oder laeuft das ueber NESA?
2. Wessen Vermittler-ID steht im Antrag (Dienstly24, NESA, Mitarbeiter)?
3. Krankenzusatz (Sparte `krankenzusatz`) ist PKV -> faellt sicher unter
   Paragraph 34d und gehoert NICHT in dieses Modul.
4. DPIA (Art. 35 DSGVO) fuer Gesundheitsdaten.

Ausserdem: **Kundenportal ist gesperrt** (KI-119, `CUSTOMER_PORTAL_ENABLED`
aus). Phase 3 "Kundenportal" der Spezifikation widerspricht dieser
Betreiber-Entscheidung und bleibt deshalb draussen, bis sie aufgehoben ist.

---

## 1. Abgleich Spezifikation -> Bestand

| Spezifikation | Bestand | Empfehlung |
|---|---|---|
| `users` (role admin/mitarbeiter/vermittler) | `users`, Rollen `admin`, `manager`, `support`, `employee`, `partner`, `customer`; Einzelrechte `can_*` | **Nicht neu anlegen.** Abbildung: mitarbeiter = employee/support/manager, vermittler = partner. Keine neuen Rollenwerte. |
| `user_krankenkassen_permissions` | - | NEU als `gkv_kasse_rechte` (user_id, kasse_id, darf_erstellen/_senden/_genehmigen). |
| `kunden` | `customers` (**UUID-Primaerschluessel**), `created_by`, `source`, `partner_id`, IBAN verschluesselt, `archived_at` | **Nicht neu anlegen.** Alle `kunde_id` der Spezifikation werden `customer_id` **UUID**, nicht INT. |
| `kunden.customer_source` | `customers.source` | vorhanden |
| `kunden.partner_id` | `customers.partner_id` - **steuert bereits die Datensicht des Partnerportals** | vorhanden; Bedeutung beibehalten |
| `kunden.customer_owner_id` | `employee_customers.is_primary` (Betreuer, Portfolio N:M) | vorhanden; keine zweite Spalte |
| `kunden.customer_status` | `archived_at`, `merged_into_id`, Soft-Delete-Logik | nur ergaenzen, falls "gekuendigt" fachlich noetig ist |
| `kunden_familie` | `customer_family` + `customer_family_relations` + abhaengige Kinder ohne Kundennummer (KI-096) | vorhanden |
| `kunden_krankenkassen_history` | Krankenkasse/KV-Nr. als CRM-Felder mit Herkunft (Phase 3c), `Krankenversichertennummer` | NEU als `gkv_kassen_historie` (customer_id UUID); Versichertennummer verschluesselt |
| `krankenkassen`, `krankenkassen_settings`, `kk_contacts` | - (nur Freitext "Gesellschaft" am Vertrag) | NEU: `gkv_kassen`, `gkv_kassen_kontakte`. `krankenkassen_settings` in `gkv_kassen` zusammenlegen (1:1, keine eigene Tabelle) |
| `kk_forms`, `kk_form_versions`, `kk_form_test_results` | - | NEU: `gkv_formulare`, `gkv_formular_versionen`, `gkv_formular_tests`. Antrag zeigt auf die **Version**, nicht auf das Formular. |
| `vermittler_ids` | **Namensnaehe**: TARIFCHECK24-Abgleich hat eigene `vermittler_id`-Spalten (`vermittler_*`-Tabellen), `contracts.vermittler_id` | NEU als `gkv_vermittlernummern` - nie mit den `vermittler_*`-Tabellen mischen |
| `antraege` | `contracts` mit `stage` (antrag/vertrag), `type='krankenversicherung'`, `vermittler_id`, `reference_number` | NEU als `gkv_antraege` (eigener Lebenszyklus mit 10 Zustaenden passt nicht in `contracts.status`). Bei `abgeschlossen` wird ein `contracts`-Datensatz angelegt/verknuepft (`contract_id` nullbar). |
| `antrag_dokumente` | `documents` (Content-Hash, Disk, Papierkorb, KI-Freigabe) | **Nicht neu anlegen.** Spalte `gkv_antrag_id` an `documents` oder Pivot `gkv_antrag_dokumente`. |
| `antrag_log` + `antrag_status_history` | `activity_logs` (allgemein) | NEU: EINE append-only Tabelle `gkv_antrag_verlauf` (Status alt/neu, Aktion, Notiz, user_id). Zwei Tabellen fuer dasselbe fuehren auseinander. |
| `antrag_assignments` | `conversation_assignments` (Muster vorhanden) | NEU `gkv_antrag_zuweisungen` |
| `antrag_nachrichten` | **`email_accounts` kennt kv@ bereits**, `email_messages`, `conversations`, `customer_messages` | **Nicht neu anlegen.** Postfach kv@ laeuft schon ein. Nur Verknuepfung `gkv_antrag_nachrichten` (antrag_id, email_message_id, zugeordnet_von). Kein zweiter IMAP-Abruf. |
| Task fuer `assigned_to` | `tasks` (mit `type`, Quell-Links) | vorhanden, `type='gkv_rueckfrage'` |
| `provisionen` / `provision_imports` / `provision_reconciliation` | **`provisions` EXISTIERT** (= Ausgang an eigene Vermittler). Eingang: `commission_imports`, `commission_import_rows`, `contract_commissions`, `commission_audit_logs` | **KONFLIKT.** Keine neuen Tabellen. GKV-Eingang laeuft ueber den bestehenden Strang "Provisionsmanagement"; Matching-Regeln der Spezifikation (Konfidenz, nie Name allein, Bestaetigung) dort als GKV-Regel einbauen. |
| `kunden_zugriffslog` | `customer_views` (nur EIN Eintrag je User+Kunde, ueberschrieben), `activity_logs` | NEU `kunden_zugriffe` (append-only). `customer_views` taugt nicht als Audit. |
| Security-Alerts | `error_events`, `internal_notifications` (Glocke) | Alerts als Glocke an Admin; Erkennung neu |

**Zusammengefasst:** 11 neue Tabellen (alle mit Praefix `gkv_` bzw.
`kunden_zugriffe`), 0 neue Kunden-/Mail-/Provisionstabellen, 1 Spalte an
`documents`. Keine destruktive Aenderung am Bestand.

---

## 2. Konflikte mit bestehenden Regeln

1. **Sichtbarkeit (P2).** Die Spezifikation will
   `WHERE created_by = ? OR assigned_to = ?`. Der Bestand regelt Kunden
   ueber `Customer::scopeVisibleTo()` (Portfolio `employee_customers`,
   Vertretungen, `can_see_all_customers`). Vorschlag:
   - Kunden: bestehendes Modell bleiben lassen, **KI-001 beheben**
     (`can_see_all_customers` Default `true` -> `false`, Altkonten pruefen).
   - Antraege: eigener Scope `GkvAntrag::sichtbarFuer($user)` =
     admin ODER created_by ODER assigned_to ODER Kassen-Queue des Users.
2. **Partnerportal (P3).** Existiert bereits (Web, `role:partner`, 2FA
   Pflicht, Sicht ueber `customers.partner_id`, 11 Tests). Die Spezifikation
   verlangt eine REST-API `/api/v2/partner/*` mit API-Key + JWT.
   Vorschlag: das bestehende Portal um "Antrag einreichen + Status" erweitern;
   eine externe API erst, wenn ein Partner sie wirklich anbindet.
   Partner sieht NIE Vermittler-ID, Kasse-Kontakte, interne Notizen.
3. **Provisionen.** Betreiber-Regel 23.09.2026: Geld sieht nur, wer
   `provisionen-verwalten` hat. Partner sieht nur eigene Gutschriften.
   Der Endpoint `/partner/provisionen` der Spezifikation muss genau das
   bestehende Verhalten nutzen.
4. **Export (Section 10B).** Es gibt das Recht `can_import_export`.
   Fuer GKV-Daten: Export nur Admin, Art.-15/20-Auskunft als eigener,
   protokollierter Weg.
5. **Statusaenderung durch Mails (P4)** passt zur bestehenden Regel
   "Absender ungeprueft" (KI-033) und `KurzreferenzNotieren` (nur Notiz,
   nie Zuordnung) - gleiches Muster verwenden.

---

## 3. Migrationsplan (Phase 1, nur additiv)

Reihenfolge, jede Migration einzeln, laeuft auf MySQL **und** SQLite:

1. `gkv_kassen` (+ antrag_email, portal_url, send_method, aktiv)
2. `gkv_kassen_kontakte` (rolle antragseingang/rueckfragen/kundenservice)
3. `gkv_vermittlernummern` (UNIQUE kasse+inhaber_type+**link_key**, weil
   NULL in UNIQUE "immer verschieden" ist - bekannte Lehre, DATABASE_MAP Regel 3)
4. `gkv_kasse_rechte`, `gkv_kasse_zustaendige` (Queue je Kasse)
5. `gkv_formulare`, `gkv_formular_versionen`, `gkv_formular_tests`
6. `gkv_antraege` (customer_id UUID, created_by unveraenderlich per
   Modell-Guard, `vermittler_id_used` nur beim Anlegen setzbar,
   `formular_version_id`, `contract_id` nullbar)
7. `gkv_antrag_verlauf`, `gkv_antrag_zuweisungen`
8. `gkv_antrag_nachrichten` (Pivot auf `email_messages`), Spalte
   `documents.gkv_antrag_id`
9. `gkv_kassen_historie`, `kunden_zugriffe`
10. Pflicht laut DATABASE_MAP Regel 5: neue customer_id-Tabellen in
    `CustomerMergeService`/`CustomerDeletionService`-Tests ergaenzen.

Destruktiv: **nichts**. Backup trotzdem vor Deploy (`scripts/backup.sh`).

---

## 4. Offene Entscheidungen des Betreibers

1. Rechtsfrage Tippgeber / Vermittler-ID / Verguetung (Abschnitt 0) - **blockiert alles**.
2. Neue Tabelle `gkv_antraege` (Empfehlung) oder Erweiterung von `contracts`?
3. Partnerportal erweitern (Empfehlung) oder separate API?
4. KI-001 jetzt mitbeheben?
5. Mit welchen Kassen starten (Empfehlung: 2-3, nicht alle 93)?
