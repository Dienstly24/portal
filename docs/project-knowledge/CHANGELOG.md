# Changelog

Aenderungsprotokoll ab Anlage der Wissensbasis (23.09.2026). Aeltere
Aenderungen: `git log`, `CLAUDE.md` (datierte Abschnitte) und `docs/*.md`.
Neueste Eintraege oben. Format je Eintrag:
Date · Task · Files Changed · Components Affected · Database Changes ·
API Changes · Potential Side Effects · Tests Performed · Result.

---

## 11.12.2026 - Energieportal-Screenshot: Telefon/E-Mail/IBAN zuverlaessig lesen (KI-152)

- **Task**: Betreiber-Meldung: bei Mainova-Auftraegen fehlt mal die Handynummer, mal die E-Mail.
- **Files Changed**: `app/Services/Ocr/TesseractTextExtractor.php`, `app/Services/Ai/TemplateParsers/EnergiePortalAuftragParser.php`, `tests/Feature/Ai/EnergiePortalOcrNachlesenTest.php`, `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Auftragsseiten (Auftragsnummer + Belieferung/Kontoinhaber) kosten einen bis zwei weitere Tesseract-Laeufe (Sekunden, kein Geld). Andere Dokumente unveraendert.
- **Tests Performed**: beide echten Screenshots durch die Kette aus dem Container (vorher: Telefon+Mail bzw. Mail+IBAN fehlten; nachher vollstaendig); neuer Test scheitert ohne Fix in 3 von 5 Faellen; volle Suite, `pint`, `phpstan`.
- **Result**: erledigt.

## 11.12.2026 - Sicherheitsupdate laravel/framework 13.46.0 + smalot/pdfparser 2.15.0

- **Task**: Der Deploy von PR #463 wurde uebersprungen, weil der CI-Job "Sicherheitspruefung der Abhaengigkeiten" rot war: am 07./09.12.2026 veroeffentlichte Advisories (laravel/framework < 13.46.0: sechs mittlere, u.a. X-Forwarded-Prefix, Operator-Injection in whereRelation, Open Redirect; smalot/pdfparser <= 2.14.0: Endlos-Rekursion in Form::getText()).
- **Files Changed**: `composer.lock` (nur diese zwei Pakete), Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: keine erwartet (Patch-/Minor-Versionen).
- **Tests Performed**: `composer audit --locked` = keine Advisories; volle Suite, `phpstan`.
- **Result**: erledigt. Lehre: ein roter Audit-Job auf `main` haelt JEDEN Deploy an, auch den einer fachfremden Aenderung - nach einem Merge den Deploy-Lauf pruefen.

## 11.12.2026 - NAFI-Kfz-Antrag fuer eine Neuzulassung gratis lesen (KI-151)

- **Task**: Betreiber-Meldung: NAFI-Kfz-Antrag (R+V, Lkw) wird weder als Antrag noch als Vertrag erkannt.
- **Files Changed**: `app/Services/Ai/TemplateParsers/NafiKfzAntragParser.php`, `tests/Feature/Ai/NafiKfzAntragParserTest.php`, `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: NAFI-Antraege ohne Kennzeichen/FIN, aber mit Versicherer und eVB bzw. HSN/TSN, werden jetzt als Kfz-Antrag erkannt (vorher Heuristik/KI). Bereits hochgeladene Dokumente profitieren erst nach "Neu analysieren".
- **Tests Performed**: echtes PDF (pdftotext -layout) durch die Kette aus dem Container; volle Suite, `pint`, `phpstan`.
- **Result**: erledigt.

## 08.12.2026 - FIN aus Dokumenten: O/I als 0/1 korrigieren, Q zur Pruefung

- Task: Betreiber-Hinweis 08.12.2026 (KI-150): "OCR liest Null manchmal als O - automatisch korrigieren; Q zur manuellen Pruefung".
- Files: `App\Support\FinNormierung` (neu); Concern `ValidatesExtractedFields` (`validatedVehicle`); Parser `FahrzeugscheinParser` (Kandidaten mit O/I/Q, Foto-Erkennung); Job `AnalyzeDocumentJob` (Hinweis in die Zusammenfassung); Tests `tests/Unit/FinNormierungTest.php` (neu), `FahrzeugscheinZuordnungTest`; Doku.
- Components: Dokumentanalyse (alle Quellen), Dokumenten-Eingang.
- Database: keine.
- API: keine. `ai_extracted.kfz` speichert keinen Hinweis (nur die Zusammenfassung traegt ihn).
- Side effects: Dokumente, deren FIN bisher wegen O/I verworfen wurde, liefern jetzt eine FIN - und damit einen FIN-VORSCHLAG im Eingang (nie automatische Zuordnung beim Fahrzeugschein). Das Vertragsformular bleibt streng (KI-108).
- Tests: volle Suite SQLite + MySQL 8, phpstan, pint.
- Result: ACTIVE.

## 08.12.2026 - Fahrzeugschein: nur Fahrzeugdaten, Kunde ueber die FIN, Zuordnung nach Bestaetigung

- Task: Betreiber-Auftrag 08.12.2026 (KI-149).
- Files: Parser `FahrzeugscheinParser`; Concern `ValidatesExtractedFields` (`color`, `transmission`); Job `AnalyzeDocumentJob`; S `DocumentIntakeService` (`fahrzeugeMitFin`, `fahrzeugscheinUebernehmen`, `kfzAusDokument`, Kennzeichen-Nachtrag ueber die FIN, Farbe/Getriebe in der Version History); `ClaudeDocumentAiProvider` (Prompt); C `Admin\FahrzeugscheinController` (neu), `Admin\ContractController`; V `admin/partials/inbox_fahrzeugschein` (neu), `inbox_doc_row`, `admin/contract_create`; `routes/web.php`; Tests `FahrzeugscheinZuordnungTest` (neu gefasst), `FahrzeugscheinBestaetigungTest` (neu); Doku.
- Components: Dokumenten-Eingang, Dokumentanalyse (Parser + KI), Vertragsanlage Kfz.
- Database: keine Migration.
- API: neue Routen `admin.documents.fahrzeugschein_zuordnen`, `admin.documents.fahrzeug_anlegen`; `admin.contract.create` akzeptiert `aus_dokument`; `ai_extracted.match` eines Fahrzeugscheins traegt `fin`, Stufe immer `confirm`.
- Side effects: ein Fahrzeugschein wird nie mehr automatisch zugeordnet und nie mehr ueber Kennzeichen/Name gefunden; Kennzeichen und Halterdaten eines Fahrzeugscheins erscheinen nicht mehr in Zusammenfassung oder Titel. Wird ein Schein direkt in einer Kundenakte hochgeladen, ergaenzt er wie bisher nur LEERE Fahrzeugfelder.
- Tests: volle Suite SQLite + MySQL 8 lokal (4093), phpstan/pint; Chromium Desktop + iPhone 13 (Eingang mit Treffer/ohne Treffer, "Ja, zuordnen", Kundensuche, vorbefuelltes Vertragsformular).
- Result: ACTIVE.

## 05.12.2026 - GKV: selektive, automatisierte Krankenkassen-Verwaltung (Stammdaten + drei Antraege)

- Task: Betreiber-Spezifikation "Selektive und automatisierte Krankenkassen-Verwaltung" (ersetzt die Punkte 6/7 vom selben Tag). Details `docs/GKV_KASSEN_AUTOMATISIERUNG.md`.
- Files: Migration `2026_12_10_100000_gkv_kassen_automatisierung`; Daten `database/data/gkv_kassen_katalog.php`; S `Gkv\GkvWebAbruf`, `GkvStammdatenAbgleich`, `GkvDokumentSuche`, `GkvKassenAutomatik` (neu), `GkvKassenService` (fax, Kontakt-Felder, `kontaktLoeschen`); M `Gkv\GkvDokumentFund` (neu), `GkvKrankenkasse`, `GkvKassenKontakt`; Job `GkvKassenAbgleichJob`; Befehle `gkv:kassen-abgleich`, `gkv:kassenliste-einlesen`; C `GkvKassenController` (automatik, jetztPruefen, vorschlagUebernehmen, kontaktLoeschen), `GkvFormulareController` (hochladen mit `fund_id`, fundDatei, fundVerwerfen); Requests `FormularUploadRequest`, `KontaktRequest`, `KasseStammdatenRequest`; Views `admin/gkv/kassen`, `_kasse_automatik_status` (neu), `_stammdaten_felder`, `kasse/stammdaten|formulare|kontakte`; `components.css`; `config/services.php` (`gkv_web`); `routes/web.php`, `routes/console.php`, `scripts/deploy.sh`.
- Components: GKV-Zentrale (Kassen, Formulare, Ansprechpartner), Planer, Warteschlange.
- Database: `gkv_krankenkassen` + `katalog_schluessel` (unique), `fax`, `auto_abgleich`, `stammdaten_quelle`, `abgleich`; `gkv_kassen_kontakte` + `vorname`, `nachname`, `mobil`, `fax`; neue Tabelle `gkv_dokument_funde`. Beim Deploy legt `gkv:kassenliste-einlesen` BIG direkt gesund und Mobil Krankenkasse INAKTIV an und ordnet die vier vorhandenen Kassen ueber den exakten Namen zu.
- API: neue Routen `admin.gkv.kasse.automatik`, `.pruefen`, `.vorschlag`, `.kontakt.loeschen`, `.fund.datei`, `.fund.verwerfen`; `admin.gkv.kasse.formular` versteht `fund_id`.
- Side effects: (1) Ansprechpartner: Pflicht ist jetzt EIN Kontaktweg aus E-Mail/Telefon/Mobil/Fax (vorher E-Mail oder Telefon) - `GkvZentraleTest` mit Begruendung angepasst. (2) Der Upload bietet nur noch die drei benoetigten Arten an; bestehende Fassungen anderer Arten bleiben sichtbar und nutzbar. (3) Ausgehende HTTPS-Abrufe auf die Websites der AUSGEWAEHLTEN Kassen (hoechstens alle 3 Monate bzw. auf Knopfdruck).
- Tests: neu `GkvKassenAutomatisierungTest` (27; u.a. Zeitbudget, weil `QueueTimeoutTest` ein Job-Zeitlimit von 900 s ueber retry_after 360 s meldete). Volle Suite, pint, phpstan.
- Result: ACTIVE nach Merge. Offizielle Websites waren aus der Entwicklungsumgebung nicht erreichbar - erster echter Lauf zuerst mit EINER Kasse.

## 05.12.2026 - GKV UX-Vereinfachung: Navigation, gefuehrte Kassen-Einrichtung, Handlungsbedarf

- Task: Betreiber-Auftrag "UX-Verbesserung: GKV-Modul vereinfachen" (im bestehenden Design-System, ohne Funktionen zu entfernen, ohne Rechte zu aendern). Details `docs/GKV_ZENTRALE.md` Abschnitt "Bedienung".
- Files: S `Gkv\GkvKassenBereitschaft`; M `Gkv\GkvAntrag` (Anzeige-Konstanten); C `Gkv\GkvUebersichtController`, `GkvKassenController`, `GkvAntragController::index`, `GkvVerwaltungController` (neu); Views `admin/gkv/_nav|uebersicht|kasse|kassen|index|show|formulare|versand|verlauf`, `admin/gkv/kasse/kontakte|versand|formulare|unterlagen`; `resources/css/components.css`; `routes/web.php`.
- Components: GKV-Zentrale (Beraterwelt).
- Database: keine.
- API: neue rein lesende Routen `admin.gkv.versand` (GET `/admin/gkv/versand`), `admin.gkv.verlauf` (GET `/admin/gkv/aenderungen`); `admin.gkv.index` versteht `?gruppe=`. Alle bisherigen Adressen bleiben gueltig (`.../krankenkassen/{id}/versand` zeigt die zusammengefasste Seite "Ansprechpartner & Versand").
- Side effects: (1) Status erscheinen als Klartext ("Bereit zur Pruefung" statt `bereit`). (2) Die Uebersicht nennt nur noch Punkte mit offener Arbeit (kein "0"). (3) Unterlagen-Regeln stehen beim Mitgliedsantrag ("Formulare & Unterlagen"). (4) Nach dem Anlegen einer Kasse geht es direkt zum ersten offenen Einrichtungsschritt. (5) Aktivieren ohne Rueckfrage-Dialog (umkehrbar, Seite erklaert die Folge); Deaktivieren behaelt Grund + Rueckfrage.
- Tests: neu `GkvUxVereinfachungTest` (10; der Namens-Test scheitert gegen den alten Code); angepasst `GkvVorgangsberechtigungTest` (lesbare Statusbezeichnung), `GkvZentraleTest` (Alarm-Punkt erscheint nur bei offenem Alarm, Gegenprobe ergaenzt). Volle Suite SQLite + MySQL, pint, phpstan.
- Result: ACTIVE nach Merge.

## 05.12.2026 - GKV Folgeauftrag nach PR 456: Vorgangsberechtigung, Anti-Enumeration, finale Absicherung

- Task: Betreiber-Folgeauftrag "GKV - Sicherheitspruefung, Partnerzugriff und finale Absicherung". Architekturregel: Kundenerkennung, Kundenverantwortung und Vorgangsberechtigung bleiben DREI getrennte Bereiche - der freie Mitarbeiter verfolgt seinen Antrag ohne Akteneinsicht. Details `docs/GKV_KUNDENERFASSUNG.md`.
- Files: Migration `2026_12_09_110000_gkv_rueckmeldung_an_erfasser`; S `Gkv\GkvKundenerfassungService` (Gleichlauf, Sperre, Alarm), `GkvDokumentService` (eigene Anhaenge, Pruefen nur mit Akteneinsicht, abgelaufene Gueltigkeit), `GkvAntragPruefung` (Sicht des Erfassers), `GkvAntragService` (`rueckmeldung`); C `Gkv\GkvAntragController` (show, antworten, rueckmeldung), `GkvPartnerController::show`; M `Gkv\GkvAntragVerlauf`, `SicherheitsAlarm` (Typ `verdeckte_treffer`); `AppServiceProvider` (Limiter `gkv-erfassung`); `config/dienstly24.php`, `.env.example`, `phpunit.xml`; Views `admin/gkv/show`, `partner/gkv_antrag`; `routes/web.php`.
- Components: GKV-Modul (Antragsseite, Unterlagen, Erfassung), Partnerportal GKV, Sicherheitsalarme.
- Database: `gkv_antrag_verlauf.fuer_erfasser` (boolean, Standard false). Nur additiv, keine Datenaenderung.
- API: neue Route `admin.gkv.rueckmeldung`; `throttle:gkv-erfassung` auf `admin.gkv.store`, `partner.gkv.store`, `partner.gkv.erfassen`, `api.partner.gkv.antraege.store`. `admin.gkv.antworten` ohne Akteneinsicht 404.
- Side effects: (1) Unterlagen PRUEFEN nur noch mit Akteneinsicht (vorher auch der Erfasser an eigenen Uploads) - zwei bestehende Tests darauf umgestellt (Begruendung im Test). (2) Erfasser ohne Akteneinsicht sehen keinen Kassen-Schriftverkehr, keine internen Verlaufsschritte und keine intern ergaenzten Unterlagen mehr (auch nicht als Anzahl). (3) Jede Erfassung dauert mindestens 700 ms. (4) Mehr als 6 Erfassungen/Minute bzw. 40/Stunde je Konto ergeben 429.
- Tests: neu `GkvVorgangsberechtigungTest` (13, davon 8 scheitern ohne den Fix), `GkvParallelErfassungMysqlTest` (2 Prozesse, MySQL; Gegenprobe ohne Sperre scheitert); angepasst `GkvKundenerfassungTest` (Pruefen durch Innendienst). Gefunden und behoben: Uebernahme der erkannten Werte eines intern angehaengten Akten-Dokuments durch den Erfasser (Bestandsdaten-Leck), Dateinamen intern ergaenzter Unterlagen in der Versandliste, interne Notizen im Verlauf, Kassen-Postfach sichtbar, abgelaufenes Dokument per neuem Datum wieder "gueltig", Wiederverwendung eigener Uploads aus frueheren Vorgaengen verriet die Zuordnung.
- Result: ACTIVE nach Merge.

## 05.12.2026 - GKV Phase 2: Kundenerfassung, Unterlagen, verdeckte Kundenerkennung (Abschnitte 28/29)

- Task: Betreiber-Abschnitte 28 (Neuanlage + zentrale Dokumentenverwaltung) und 29 (verdeckte Kundenerkennung, kritisch). Details `docs/GKV_KUNDENERFASSUNG.md`.
- Files: Migration `2026_12_09_100000_gkv_kundenerfassung`; S `Gkv\GkvKundenerfassungService`, `GkvKundenzuordnungService`, `GkvDokumentService`, `GkvAntragPruefung`, `GkvErfassung`, `GkvUnterlagen`, `GkvMoeglichesDuplikat` (neu), geaendert `GkvAntragService`, `GkvVersandService`, `GkvKassenService`, `GkvBerechtigung`, `Pdf\GkvFeldWerte`; C `Gkv\GkvZuordnungenController` (neu), `GkvAntragController`, `GkvPartnerController`, `GkvDownloadController`, `GkvKassenController`; M `Gkv\GkvKundenzuordnung`, `GkvAntragDokument` (neu), `GkvAntrag`, `Document`, `KundenZugriff`, `GkvAenderung`; Mail `GkvAntragMail` (Anhaenge); Views `admin/gkv/create|show|zuordnungen|_person_felder|_nav|index|uebersicht|kasse/versand`, `partner/gkv|gkv_antrag`; `routes/web.php`.
- Components: GKV-Modul, Partnerportal, Kundenakte (Dokumente), Kassen-Versand.
- Database: `gkv_antraege` + `erfassung`, `kunden_zuordnung`; `documents` + `nachweis_typ`, `gueltig_bis`; neue Tabellen `gkv_kundenzuordnungen`, `gkv_antrag_dokumente`. Nur additiv.
- API: neue Routen `admin.gkv.unterlagen*`, `admin.gkv.zuordnungen*`, `admin.gkv.kasse.unterlagen`, `gkv.anhang.datei` (signiert), `partner.gkv.erfassen|show|unterlagen`. Partner-API unveraendert.
- Side effects: (1) Freigabe aus "in Pruefung", manuelles "versendet" und E-Mail-Versand verlangen eine vollstaendige Pruefliste - ohne Kassen-Regeln und bei Altantraegen ohne Erfassung aendert sich nichts. (2) Neu erfasste Kunden bekommen KEINEN Betreuer automatisch (Zustaendigkeit durch den Innendienst). (3) `admin.gkv.store` mit `customer_id` laeuft ueber denselben Dienst (gleiche Fehlermeldung fuer fremd/unbekannt). (4) Partnerliste zeigt bei neuen Antraegen den erfassten Namen.
- Tests: neu `GkvKundenerfassungTest` (12 Faelle); dabei gefunden und behoben: ein wiederverwendeter, abgelaufener Nachweis liess sich als "geprueft" markieren. Alle GKV-Tests (91) gruen, volle Suite SQLite, pint, phpstan.
- Result: ACTIVE nach Merge. Offen: Antwortzeit-Unterschied nicht vollstaendig beseitigt (dokumentiert) - erledigt im Folgeauftrag (Eintrag oben).

## 05.12.2026 - GKV-Zentrale Phase 1 (Steuerzentrale)

- Task: Betreiber-Auftrag "Dienstly24 GKV Management System" (Abschnitte 1-27), Phase 1: Menuepunkt, Uebersicht, Kassen-Verwaltung, Kontakte, Vermittler-ID, Formulare, Rechte, Aenderungsverlauf. Phasen 2-5 offen (`docs/GKV_ZENTRALE.md`).
- Files: Migration `2026_12_08_100000_gkv_zentrale_phase1`; C `Gkv\GkvUebersichtController`, `GkvFormulareController`, `GkvEinstellungenController` (neu), `GkvKassenController` (neu geschrieben); Requests `app/Http/Requests/Gkv/*`; S `Gkv\GkvBerechtigung`, `GkvKassenService`, `GkvKassenBereitschaft` (neu), `GkvRechte`, `VermittlerIdResolver`, `GkvFormularService`, `GkvProvisionService`, `GkvVersandService`; M `Gkv\GkvAenderung`, `GkvBenutzerRecht` (neu), `GkvKrankenkasse`, `GkvKassenKontakt`, `GkvFormular`, `GkvFormularVersion`, `GkvFormularTest`, `GkvVermittlernummer`; `AppServiceProvider` (Gates); `AdminNavigation`, `NavIcons`; Views `admin/gkv/*` (uebersicht, kassen, kasse_neu, kasse + 7 Reiter, formulare, einstellungen, _nav); `admin/contracts` (GKV-Link entfernt); `config/dienstly24.php`, `.env.example` (`GKV_VERMITTLER_ID_DEFAULT` entfernt); `routes/web.php`; Doku `docs/GKV_ZENTRALE.md`, `docs/ANLEITUNG_GKV_AR.md`.
- Components: GKV-Modul, Seitenleiste, Provisionen GKV.
- Database: `gkv_krankenkassen`/`gkv_kassen_kontakte`/`gkv_formular_versionen` neue Spalten; neue Tabellen `gkv_aenderungen`, `gkv_benutzer_rechte`; `users.beschaeftigungsart`. Nur additiv.
- API: Routen `admin.gkv.*` neu geordnet (Antragsliste `/admin/gkv/antraege`, Kassen `/admin/gkv/krankenkassen/{id}/{tab?}`); alte Namen `admin.gkv.kasse.update/.nummer/.nummer.umschalten` entfallen, Fassung freigeben heisst `admin.gkv.kasse.fassung.freigeben`. Partner-API unveraendert.
- Side effects: (1) Vermittler-ID nur noch Firmen-ID je Kasse - persoenliche IDs und die Konfiguration werden nicht mehr benutzt; Kassen ohne Firmen-ID nehmen keine Antraege an. (2) Genehmigen/Senden verlangt zusaetzlich `gkv.review_application`/`gkv.send_application` - der Admin muss sie nach dem Deploy vergeben. (3) Provision bestaetigen verlangt `gkv.confirm_provisions` (vorher genuegte `provisionen-verwalten`). (4) Mitarbeiter sehen die Kassen (lesend). (5) Seitenleiste 17 Punkte.
- Tests: neu `GkvZentraleTest` (12), `VermittlerIdTest` neu geschrieben (6); angepasst `GkvOberflaecheTest`, `GkvRechteTest`, `GkvPartnerApiTest`, `AdminNavigationTest`, Trait `GkvTestDaten` (jeweils mit Begruendung im Test). Volle Suite SQLite, pint, phpstan (lokal, KI-018 Umgehung 2).
- Result: ACTIVE nach Merge; Kassen bleiben inaktiv bis zur Einrichtung durch den Admin.

## 07.12.2026 - GKV-Modul Phase 2 (Oberflaeche, PDF, Postfach, Provisionen, Sicherheit, Partner)

- Task: Master-Spezifikation V2.0 Phase 2 + Betreiber-Entscheidungen 04.12.2026; Phase 3 dokumentiert, nicht gebaut (`docs/GKV_MODUL_PHASE2.md`).
- Files: Migration `2026_12_07_120000_gkv_modul_phase2`; C `Gkv\*` (7), MW `GkvApiUeberwachung`; M `Gkv\GkvKassenKontakt`, `GkvKasseRecht`, `GkvFormular`, `GkvFormularVersion`, `GkvFormularTest`, `GkvAntragNachricht`, `GkvProvision*`, `SicherheitsAlarm`; S `Gkv\GkvRechte`, `GkvFormularService`, `GkvAntragPdfService`, `Pdf\*`, `GkvVersandService`, `GkvPostfachService`, `GkvProvisionMatcher`, `GkvProvisionService`, `GkvWasserzeichen`, `SicherheitsMonitor`, `OffboardingService`; Mails `GkvAntragMail`, `GkvAntwortMail`; Views `admin/gkv/*`, `partner/gkv`; Haken in `ScopesCustomerAccess`, `AdminController::customerShow`, `ImportExportController::export`, `MailboxSyncService`, `AppServiceProvider` (Login), `User`, `KundenZugriff`; Navigation (GKV unter "Vertraege").
- Components: GKV-Modul, Kassen-Postfach, Partnerportal, Kundenakte (Menue), Sicherheit.
- Database: neue Tabellen `gkv_kassen_kontakte`, `gkv_kasse_rechte`, `gkv_formulare`, `gkv_formular_versionen`, `gkv_formular_tests`, `gkv_antrag_nachrichten`, `gkv_provision_importe`, `gkv_provision_abgleich`, `gkv_provisionen`, `sicherheits_alarme`; `gkv_antraege` + `mitgliedsnummer`, FK `pdf_vorlage_id`. Nur additiv.
- API: `/api/partner/gkv/*` (6 Endpunkte, Partner-Sitzung), `/gkv/dokumente/{uuid}` (signiert, 5 Min).
- Side effects: Kundenakte-Aufrufe, Fremdzugriffe und Exporte koennen jetzt Admin-Alarme ausloesen; Deaktivieren eines Personal-/Partnerkontos beendet dessen Sitzungen und haengt offene GKV-Antraege um.
- Tests: 8 neue Testklassen (41 Faelle) in `tests/Feature/Gkv/`; volle Suite SQLite (nur die 6 bekannten qpdf-Faelle der Testumgebung rot), pint; phpstan hier nicht installierbar (KI-018).
- Result: ACTIVE (Kassen inaktiv bis zur Pflege durch den Admin).
- Nachtrag 05.12.2026 (CI): phpstan meldete 24 Typfehler im GKV-Code (fehlende `@property` fuer Array-Casts, `->lokal()` im PHP-Code statt `LocalTime::for()`, ueberfluessiges `?->` vor `??`) - behoben, lokal 0 Fehler (KI-018 Umgehung 2). `ImprovementRoundTest::test_website_inquiry_sends_detailed_support_mail` verglich mit dem UTC-Datum, die Mail zeigt deutsches Datum - schlug zwischen 23:00 und 00:00 UTC fehl (genau beim CI-Lauf); vergleicht jetzt mit `now()->lokal()`.

## 07.12.2026 - GKV-Modul Phase 1 + KI-001

- Task: Betreiber-Antworten 04.12.2026 auf die Bestandsaufnahme (`docs/GKV_MODUL_BESTANDSAUFNAHME.md`): KI-001 beheben (Blocker), Kassen/Tarife/Vermittler-IDs/Antraege anlegen.
- Files: Migrationen `2026_12_07_100000_ki001_sichtbarkeit_standard_aus`, `2026_12_07_110000_gkv_modul_phase1`; Config `dienstly24.php`; M `Gkv\*`, `KundenZugriff`; S `Gkv\GkvAntragService`, `VermittlerIdResolver`, `GkvFehler`; Tests `tests/Feature/Gkv/*`, `Security/Ki001SichtbarkeitStandardTest`; Doku.
- Components: Sichtbarkeit der Kunden (KI-001), neues GKV-Modul (noch ohne Oberflaeche).
- Database: `users.can_see_all_customers` Standard false + Daten-Update (ausser admin, Sicherung vorher); neue Tabellen `gkv_krankenkassen`, `gkv_tarife`, `gkv_vermittlernummern`, `gkv_antraege`, `gkv_antrag_verlauf`, `gkv_antrag_zuweisungen`, `kunden_zugriffslog`; vier Startkassen inaktiv.
- API: keine.
- Side effects: Mitarbeiter-/Support-Konten mit gesetztem Flag sehen nach dem Deploy nur noch ihr Portfolio - Liste in der Sicherungsdatei, Freischaltung einzeln durch den Admin.
- Tests: volle Suite SQLite (nur die 6 bekannten qpdf-Faelle der Testumgebung rot, wie vor der Aenderung), pint; phpstan in dieser Umgebung nicht installierbar (KI-018) - laeuft in der CI.
- Result: ACTIVE (Datenmodell), Oberflaeche offen.

## 06.12.2026 - Universelle Dokumentenerkennung, Phase 3d (Arbeitgeber + Beschaeftigung)

- Task: Fahrplan 3d (Master-Spezifikation Abschnitte 7, 8, 11).
- Files: Migration `2026_12_06_120000_arbeitgeber_und_beschaeftigungen`; M `Arbeitgeber`, `Beschaeftigung` (neu), `Customer` (`beschaeftigungen`); S `Kundendaten\BeschaeftigungService` (neu), `DocumentIntakeService`; Parser `GehaltsabrechnungParser`; Concern `ValidatesExtractedFields` (`tax_id`, `validatedBeschaeftigung`); Support `Firmenname` (neu); C `Admin\BeschaeftigungController` (neu), `SmartDocumentUploadController` (apply_fields); V `admin/partials/beschaeftigung`, `beschaeftigung_formular` (neu), `admin/customer_show`, `admin/documents_inbox`; `routes/web.php`; Test `BeschaeftigungArbeitgeberTest`; Doku.
- Components: Entgeltabrechnung, Datenuebernahme aus Dokumenten, Vorgangs-Zusammenfuehrung, Kundenakte (Uebersicht).
- Database: Tabellen `arbeitgeber` (Index `schluessel`, `betriebsnummer`) und `beschaeftigungen` (FK customers cascade, arbeitgeber restrict, documents/users nullOnDelete; `personalnummer`/`brutto` verschluesselt).
- API: neue Routen `admin.customer.beschaeftigung.store`, `admin.customer.beschaeftigung.update`; `apply_fields` akzeptiert `tax_id`, `beschaeftigung`; Analyse-Ergebnis der Abrechnung traegt `data.beschaeftigung`, `person.tax_id`, `gesundheit.pension_number`.
- Side effects: die Uebernahme-Gruppe "Krankenkasse" uebertraegt bei Abrechnungen jetzt auch die SV-Nr. (nur in ein leeres Feld, sonst Widerspruch); `employer_name` wird bei einem belegten Arbeitgeberwechsel aktualisiert.
- Tests: volle Suite SQLite + MySQL 8 lokal, phpstan/pint; Chromium Desktop + iPhone 13 (Pruefmaske, Kundenakte mit Verlauf, Bearbeiten).
- Result: ACTIVE.

## 05.12.2026 - Universelle Dokumentenerkennung, Phase 3c (CRM-Felder mit Herkunft)

- Task: Fahrplan 3c (Master-Spezifikation Abschnitte 6, 9, 11, 13).
- Files: Migration `2026_12_05_120000_kundenfelder_mit_herkunft`; M `KundenFeldherkunft` (neu), `Customer`, `CustomerFamily` (fillable); S `Kundendaten\FeldHerkunft` (neu), `DocumentIntakeService`, `HealthFamilySetupService`, `FamilyBundleService`; C `Admin\KundenFeldherkunftController` (neu), `AdminController`; Support `Kundendatenblatt`, `Laendercode`; V `admin/partials/kundendaten`, `kundendaten_zeile`, `kundendaten_herkunft` (neu), `family_member_card`, `admin/customer_edit`; `routes/web.php`; Test `KundenfelderHerkunftTest`; Doku.
- Components: Datenuebernahme aus Dokumenten, Familien-Anlage, Kundenakte (Kundendaten-Karte, Familienkarte, Bearbeiten-Formular).
- Database: Tabelle `kunden_feldherkunft` (abweichender Wert verschluesselt, FK auf customers/customer_family cascade, documents nullOnDelete); Spalten `customers.birth_country`, `nationality_code`, `health_insurance_status`, `health_insurance_start`; `customer_family.marital_status`, `nationality`, `nationality_code`, `birth_country`.
- API: neue Route `POST admin/customers/{id}/feldherkunft` (`admin.customer.feldherkunft`).
- Side effects: eine Uebernahme mit abweichendem Wert hinterlaesst jetzt einen sichtbaren Widerspruch in der Kundenakte (vorher nichts); die Familienkarte zeigt Steuer-ID/SV-Nr. nur noch verdeckt.
- Tests: volle Suite SQLite + MySQL 8 lokal, phpstan/pint; Chromium Desktop + iPhone 13 (Kundenakte mit Widerspruch, Entscheidung, Familienkarte).
- Result: ACTIVE.

## 04.12.2026 - Universelle Dokumentenerkennung, Phase 3b (Pruefmaske des Vorgangs)

- Task: Fahrplan 3b (Master-Spezifikation Abschnitte 7, 12, 14, 15).
- Files: C `SmartDocumentUploadController`, `ErkennungKorrekturController` (neu); S `HealthFamilySetupService`, `UniversalDocumentRecognizer` (`BESTAETIGT`); Cmd `ErkennungKorrekturenAufraeumen` (neu); V `admin/documents_inbox`, `admin/erkennung_korrekturen` (neu), `admin/system_health`; `routes/web.php`, `routes/console.php`; Test `ErkennungVorgangTest`; Doku.
- Components: Dokumenten-Eingang (Vorgang/Mehrfachauswahl), Familien-Anlage, Systemzustand.
- Database: keine Migration (nutzt `documents.customer_family_id` und `erkennung_korrekturen` aus 3a).
- API: `batch_preview`/Inbox-Meta liefern zusaetzlich `dokumente`, `beziehungen`, `typen`; Anlage-Antwort `health.mitglieder`; neue Routen `admin.documents.dokumenttyp`, `admin.erkennung_korrekturen`.
- Side effects: ein bestaetigter/korrigierter Typ setzt `ai_type` sofort (auch fuer die Vertragsanlage); eine erneute Analyse erzeugt den Umschlag neu.
- Tests: volle Suite SQLite + MySQL, phpstan/pint; Chromium Desktop 1366 px + iPhone 13: Liste, Typ-Korrektur (200, Etikett "bestaetigt"), Beleg-Etikett, Auswertungsseite, keine JS-Fehler.
- Result: ACTIVE.

## 04.12.2026 - Universelle Dokumentenerkennung, Phase 3a (Backend)

- Task: Betreiber-Auftrag Phase 3 + MASTER DEVELOPMENT SPECIFICATION (Abschnitte 1-19); hier PR 3a, Fahrplan 3b-3g im Plan-Dokument.
- Files: neu `app/Services/Ai/Universal/*` (7 Klassen), Support `Kennung`, `Krankenkassenname`, `Laendercode`, Parser `HeiratsurkundeParser`, M `ErkennungKorrektur`, Migration `2026_12_04_120000_universelle_erkennung`; geaendert `DocumentAnalyzer`, `GeburtsurkundeParser`, `GehaltsabrechnungParser`, `FamilyBundleService`, `Document` (Typen, fillable), `PersonenName::istPartikel` (public), `AppServiceProvider`; Tests + Fixtures (synthetisch); Doku.
- Components: Dokumentanalyse (jedes Ergebnis traegt `data.erkennung`), Familienvorschlag (Urkunden belegen Beziehungen).
- Database: Tabelle `erkennung_korrekturen` (Werte verschluesselt); Spalte `documents.customer_family_id` (uuid, nullable, FK `customer_family`, nullOnDelete).
- API: keine neuen Routen. Neue Typen in `Document::AI_TYPES`: heiratsurkunde, aufenthaltsgestattung, duldung, fiktionsbescheinigung, schulbescheinigung, arbeitgeberbescheinigung, steuerbescheinigung, kontoauszug, versicherungsnachweis.
- Side effects: Dokumente ohne Vorlage bekommen statt der Stichwort-Heuristik die Punkte-Klassifikation (Konfidenz 60/40/20 nach Sicherheit); ein "erkannter" Typ mit Name reicht auch bei langem Text fuer die kostenlose Stufe.
- Tests: volle Suite SQLite + MySQL 8 lokal, phpstan/pint gruen; 3 von 4 Vorlagen-Tests scheitern gegen die alten Parser (Beweis). Echte Uploads (nicht im Repo) durch die Kette: siehe Messtabelle im Plan.
- Result: ACTIVE.

## 04.12.2026 - Familienerkennung aus Kartenstapeln: Gesundheitskarte, Mehrfachkarten, Hauptperson nur mit Beleg

- Task: Betreiber-Meldungen (DAK-Familie als Adobe-Scan, CamScanner-Karten) + Spezifikation "Intelligente Familienverwaltung und Krankenversicherungswechsel" + Phase 2 "Integration in das bestehende CRM".
- Files: Support `Krankenversichertennummer`, `KassenIk` (neu); `GesundheitskarteParser`, `AufenthaltstitelParser`, `CompositeDocumentTemplateParser`, `Concerns/LiestDeutscheAusweiskarte`; `Ocr/LiestErsatzfassung` (neu), `TesseractTextExtractor`, `DocumentAnalyzer`; `Health/FamilyBundleService` (neu geschrieben), `HealthFamilySetupService`; `SmartDocumentUploadController`; V `admin/documents_inbox`; `phpstan-baseline.neon` (-11 Eintraege); Tests `FamilienKartenErkennungTest`, `OcrErsatzlesungTest`, `KrankenversichertennummerTest` (neu), `HealthFamilySwitchTest` (nachgezogen); CLAUDE.md, FEATURE_MAP, KNOWN_ISSUES.
- Components: Dokumenten-Eingang (Analyse + Familienabschnitt), Kundenanlage aus Vorgaengen. DB: keine Migration. API: `batch_preview`/Inbox-Meta liefern `family_vorschlag`, `family_bestand`; `haupt_suggest` kann jetzt `null` sein.
- Side effects: ohne Beleg ist KEINE Person als hauptversichert vorausgewaehlt (Absenden verlangt die Wahl); Karten-Dokumente tragen `data.weitere_karten`; Kartenfotos ohne Parser-Treffer brauchen eine zweite OCR-Lesung (Zeit, kein Geld).
- Tests: volle Suite SQLite + MySQL 8 lokal; `composer lint`/`composer stan` gruen; echte Kundendateien (nicht im Repo) durch die echte Kette: 4 Personen der DAK-Familie mit Versichertennummer, Kasse, Geburtsdatum; beide CamScanner-Karten erkannt; Chromium: Familienabschnitt, Pflichtwahl der Hauptperson, Anlage mit korrekter Akte.
- Result: ACTIVE.

## 02.12.2026 - Alle uebrigen Dialoge der Beraterwelt im gemeinsamen Design

- Task: Betreiber "تابع" - die restlichen Dialoge auf dieselben Bausteine wie Aufgaben/Eingang.
- Files: V `admin/customer_show` (5 Dialoge), `admin/partials/family_relations`, `admin/announcements`, `admin/appointments`, `admin/tarifrechner`, `admin/internal_chat/_new_modal`, `admin/message_templates`, `admin/partners`, `admin/partner_show`, `admin/compose_email`, `admin/banners`; `resources/css/components.css` (`.dialog-einfach`, `.dialog-zu-fest`, `.dialog-titel-einfach`, `.dialog-aktionen-einfach`, `.dialog-ohne-rand`); Test `DialogeUndPdfExportTest` (Waechter); CLAUDE.md, FEATURE_MAP.
- Components: 17 Dialoge der Beraterwelt. DB/API: keine.
- Side effects: Knopfleiste klebt unten; auf dem Telefon kommen die Dialoge von unten. IDs, Handler und Texte unveraendert. Kundenportal unberuehrt.
- Tests: volle Suite gruen bis auf die 6 Signaturtests ohne lokales qpdf (CI hat qpdf); `composer lint`/`composer stan` gruen; Chromium Desktop 1366 px + iPhone 13 fuer 8 Dialoge: Knopfleiste im Bild, kein horizontales Scrollen, keine JS-Fehler.
- Nebenbei: `main` war seit PR #446 rot (Deploy uebersprungen). Behoben: Pint-Formatierung in `CustomerDocumentController` und `DokumenteLoeschenImReiterTest`; PHPStan-Typfehler (`Document::whereKey($id)->firstOrFail()` statt `findOrFail` - liefert garantiert EIN Dokument); Tippfehler im Test (`data-doc-select value=` statt `data-doc-select" value=`); die neue Filter-Option hiess "⧉ Doppelt" wie der Dokument-Hinweis und brach `DoppeltesHochladenTest` (zaehlt genau diesen Hinweis) - sie heisst jetzt "Doppelte Dateien".
- Result: ACTIVE.

## 28.11.2026 - Dialoge im gemeinsamen Design + PDF-Export der Vertragsliste

- Task: Betreiber-Wunsch, die offenen Punkte der UI-Modernisierung in einem PR zu erledigen.
- Files: V `admin/tasks` (Aufgaben-Dialog), `admin/documents_inbox` (Zuordnen-Dialog, Erkannter Text, Feldstatus-Farben als Tokens), `admin/contracts` (Knopf PDF); `Admin\ContractController` (`format=pdf`, `vertragsPdf`); `App\Services\Pdf\TabellenPdf` (neu); `resources/css/components.css` (Dialog-Bausteine); Test `DialogeUndPdfExportTest` (neu); CLAUDE.md, FEATURE_MAP.
- Components: Aufgaben, Dokumenten-Eingang, Vertragsliste. DB: keine. API: keine neue Route (`contracts.export` nimmt `format=pdf`).
- Side effects: Aktionsleiste der Dialoge steht fest unten (vorher am Ende des Formulars). Funktionen, IDs, Texte unveraendert.
- Tests: volle Suite gruen bis auf die 6 Signaturtests ohne lokales qpdf (CI hat qpdf); `composer lint`/`composer stan` gruen; PDF mit poppler geprueft (pdfinfo/pdftotext/pdftoppm: 2 Seiten A4 quer, Umlaute, Kuerzung, Summe); Chromium Desktop 1366 px + iPhone 13: Aktionsleiste im Bild, kein horizontales Scrollen, keine JS-Fehler.
- Result: ACTIVE.

## 27.11.2026 - Aufgaben und Dokumenten-Eingang im gemeinsamen Design

- Task: Betreiber-Wunsch, beide Seiten an das neue Design der Beraterwelt anzugleichen.
- Files: V `admin/tasks`, `admin/documents_inbox`, `admin/partials/inbox_doc_row`; `TaskController` (`counts.today`); `resources/css/components.css`; Test `EingangUndAufgabenDesignTest` (neu); CLAUDE.md, FEATURE_MAP.
- Components: Aufgaben, Dokumenten-Eingang. DB/API: keine.
- Side effects: Knopf "Dokumente hochladen" im Kopf oeffnet dieselbe Dateiauswahl wie die Ablagezone. Funktionen, Formulare und Texte unveraendert.
- Tests: volle Suite gruen bis auf die 6 Signaturtests ohne lokales qpdf (CI hat qpdf); `composer lint`/`composer stan` gruen; Chromium Desktop 1440 px + iPhone 13 ohne horizontales Scrollen und ohne JS-Fehler.
- Result: ACTIVE.

## 27.11.2026 - UI-Modernisierung der Beraterwelt (ein PR)

- Task: Betreiber-Auftrag "ein Stil fuer das ganze System, verbessern statt umbauen"; Hintergrund bleibt warmes Beige, Provisionen auf dem Dashboard nur fuer den Admin.
- Files: `App\Services\Dashboard\DashboardUebersicht` (neu), `AdminController::dashboard`, `Admin\ContractController` (Sortierung, `exportContracts`), `AiAssistantController` (`leads`, `assignLead`, `convertLead`), `routes/web.php` (3 Routen), V `admin/dashboard`, `admin/contracts`, `admin/ai_leads`, `layouts/admin`, Komponenten `admin/kpi`, `admin/symbol`, `admin/nav-item` (Tooltip), `resources/css/components.css`, `resources/js/ui.js`; Tests `UiModernisierungTest` (neu), `ImprovementRoundTest` (prueft jetzt den Abschnitt "Zuletzt geoeffnet").
- Components: Dashboard, Vertragsliste, Interessenten, Beraterwelt-Layout. DB: keine. API: 3 neue POST-Routen.
- Side effects: Erfolgsmeldungen stehen oben rechts und verschwinden nach 6 s (Fehler/Warnungen bleiben). Das Sparten-Diagramm zaehlt jetzt NUR das Portfolio und nur aktive Vertraege (vorher gesamter Bestand inkl. fremder Kunden). Neue Routen erscheinen im Routen-Inventar.
- Tests: volle Suite gruen bis auf 6 Signaturtests ohne lokales qpdf (CI hat qpdf); `composer lint`/`composer stan` gruen; Chromium Desktop 1440 px + iPhone 13 ohne horizontales Scrollen und ohne JS-Fehler (Dashboard, Vertraege, Interessenten, schmale Leiste, Mehrfachauswahl).
- Result: ACTIVE.

## 27.11.2026 - Seitenleisten-Logo flach nach Vorlage

- Task: Betreiber-Vorlage fuer das Logo der Beraterwelt-Seitenleiste.
- Files: `public/images/logo-sidebar.png` (neu erzeugt aus `logo-white.png`: D oben gruen, unten weiss, Schrift weiss), `layouts/admin` (`?v=2` gegen alten Browser-Cache), CLAUDE.md.
- Components: Beraterwelt-Layout. DB/API: keine. Kein Zeichen (R): eine eingetragene Marke ist nicht belegt.
- Tests: `AssetLadungTest`, `KundendatenUndHausnummerTest`; im Browser angesehen.
- Result: ACTIVE.

## 27.11.2026 - Kundenakte exakt nach Vorlage + Logo in der Seitenleiste

- Task: Betreiber-Vorlage 1:1 (Raster, Reihenfolge, Logo), ohne Google-Karte.
- Files: `admin/partials/kundendaten`, `kunde_kopf`, `kundendaten_zeile`, neu `portal_zugang`, `admin/customer_show`, `layouts/admin`, `App\Support\BrandAssets::sidebarLogo`, `public/images/logo-sidebar.png`; Tests `KundendatenUndHausnummerTest`, `AssetLadungTest`, `AbhaengigeKinderTest`.
- Components: Kundenakte (Uebersicht), Beraterwelt-Layout. DB/API: keine.
- Side effects: alte Knoepfe "Zusammenfuehren/Loeschen" am Seitenende entfallen (stehen in der Fusszeile der Uebersicht; Loeschen nur noch fuer admin sichtbar - die Route war schon admin-only). Kopfzeile ohne Wortmarke.
- Tests: volle Suite gruen bis auf 6 Signaturtests ohne lokales qpdf (CI hat qpdf); Chromium Desktop 1700 px / iPhone 390 px ohne horizontales Scrollen und ohne JS-Fehler.
- Result: ACTIVE.

## 27.11.2026 - Kundenakte im neuen Layout (Kopf, Kontaktleiste, Karten, Schnellaktionen)

- **Task**: Betreiber-Vorlage "modernes CRM": Kopf mit Status und Kontaktleiste, Daten in Karten, rechte Spalte mit Status und Schnellaktionen.
- **Files Changed**: neu `admin/partials/kunde_kopf.blade.php`, `admin/partials/kundendaten_zeile.blade.php`; `admin/partials/kundendaten.blade.php` (Karten-Layout), `admin/customer_show.blade.php` (Kopf, Portal aufklappbar, Reiter), `Support\Kundendatenblatt::bereichAlsText`; Test `KundendatenUndHausnummerTest`; `CLAUDE.md`, `FEATURE_MAP.md`.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: "E-Mail verfassen" steht jetzt im Menue "•••"; Portal-Zugang ist zugeklappt.
- **Tests Performed**: Feature-Tests, Chromium Desktop 1500 px + iPhone 390 px (kein waagerechter Bildlauf, keine JS-Fehler), Kopieren im Browser geprueft.
- **Result**: erledigt.

## 27.11.2026 - Hausnummer geht nicht mehr verloren + Kundendaten-Uebersicht mit Kopieren

- **Task**: Betreiber: Hausnummer bleibt nach dem Dokumenten-Upload leer; Kundendaten nur ueber "Bearbeiten" sichtbar - gewuenscht Uebersicht mit Kopierfunktion und "Alle Kundendaten kopieren".
- **Files Changed**: `Support\Anschrift` (`trenne`), `Ai\Concerns\ValidatesExtractedFields`, `AdminController` (`formAddress`, `addressColumns`, `customerDataCopied`), `CustomerAutoCreationService`, `DocumentIntakeService` (`anschriftAlsBlock`, Adress-Block bei der Uebernahme), neu `Support\Kundendatenblatt`, `admin/partials/kundendaten.blade.php`, `admin/customer_show.blade.php`, `Console\Commands\HausnummerNachtragen`, `routes/web.php`; Tests `KundendatenUndHausnummerTest`, `AnschriftTrennenTest`; `CLAUDE.md`, `KNOWN_ISSUES.md` (KI-137), `FEATURE_MAP.md` (F-106), `ROUTES_INVENTORY.md`.
- **Database Changes**: keine (Bestand per `kunden:hausnummer-nachtragen --ausfuehren`, nur ergaenzen). **API Changes**: `POST admin/customers/{id}/daten-kopiert` (Portfolio-Scope, throttle 60/min).
- **Potential Side Effects**: Karten "Persoenliche Daten" und "Kranken-, Renten- & Steuerdaten" sind in der neuen Karte aufgegangen; Bearbeiten-Formular zeigt die strukturierte Anschrift; Speichern leert `address_house_suffix` (steht im Feld "Nr." mit); auch der CSV-Import trennt jetzt "Warthestr. 4 A" in Strasse + Hausnummer.
- **Tests Performed**: siehe PR.
- **Result**: erledigt.

## 27.11.2026 - Vertraege und Analyse als EIN Bereich

- **Task**: Betreiber: Vertraege und Bericht/Analyse sollen ein System sein - aus dem Vertragsbereich heraus alles sehen (neue Kunden, neue Vertraege usw.).
- **Files Changed**: neu `admin/partials/vertraege_bereich.blade.php` (Reiter), eingebunden in `admin/contracts`, `admin/reports`, `admin/reports_monat`, `admin/reports_neukunden`, `admin/reports_liste`; `Admin\ContractController::contracts` ("Diesen Monat"); `AdminNavigation` (Menuepunkt Berichte entfernt, `admin.reports*` markiert Vertraege); Tests `VertraegeUndMonatsberichtTest` (+3), `AdminNavigationTest`, `ReportsDashboardTest`; `CLAUDE.md`, `FEATURE_MAP.md`.
- **Database Changes**: keine. **API Changes**: keine (alle Routen unveraendert).
- **Potential Side Effects**: Seitenleiste wieder 16 Punkte; Seitentitel der Analyse heisst "Verträge – Analyse".
- **Tests Performed**: CI (lokal kein `composer install` moeglich).
- **Result**: erledigt, CI ausstehend.

## 26.11.2026 - Vertraege und Berichte zusammengefuehrt: Filter, Kennzahlen, Monatsuebersicht, Berichte in der Seitenleiste

- **Task**: Betreiber: "jeden Monat wissen, wie viele Kunden, aus welcher Sparte, mit Namen" - und die Berichte lagen in den Einstellungen, wo sie niemand oeffnete.
- **Files Changed**: `Admin\ContractController::contracts` (+ `vertragsFilter`, `mitVertragsFilter`), `ReportController::monat`, neu `admin/reports_monat.blade.php`, `admin/contracts.blade.php`, Reiter in `admin/reports.blade.php` und `admin/reports_neukunden.blade.php`, `AdminNavigation` (Berichte in Gruppe Kunden), `routes/web.php`; Tests `VertraegeUndMonatsberichtTest` (neu), `AdminNavigationTest`; `CLAUDE.md`, `FEATURE_MAP.md`, `ROUTES_INVENTORY.md`.
- **Database Changes**: keine. **API Changes**: `GET admin/reports/monat` (alle Staff-Rollen, Portfolio-Scope); `admin/contracts` nimmt `sparte`, `gesellschaft`, `stufe`, `abschluss`.
- **Potential Side Effects**: Seitenleiste hat einen Punkt mehr (Grenze im Test 16 -> 17); "Berichte" steht nicht mehr in den Einstellungen; fuer Mitarbeiter ohne Verwaltungsrolle entfaellt die Untergruppe "Auswertung" dort.
- **Tests Performed**: CI (lokal kein `composer install` moeglich).
- **Result**: erledigt, CI ausstehend.

## 26.11.2026 - Sicherheitsupdate Symfony 7.4.24 (Deploy-Blocker)

- **Task**: `composer audit` auf `main` meldete 5 neue Advisories vom 25.11.2026 (symfony/http-kernel CVE-2026-133743, symfony/mailer CVE-2026-133751/-133755, symfony/routing CVE-2026-133746/-133754); der Audit-Job liess den Deploy von PR 432/433 ueberspringen.
- **Files Changed**: `composer.lock` (Patch-Versionen innerhalb 7.4: http-kernel/http-foundation/routing 7.4.23 -> 7.4.24, mailer/mime/var-dumper 7.4.22 -> 7.4.24, egulias/email-validator 4.0.4 -> 4.0.5).
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: keine erwartet (Patch-Releases). Nebenbei am 25.11.2026 in PR 432: league/csv 9.29.0 -> 9.29.1 (GHSA-m9j4-54gj-jvf8).
- **Tests Performed**: `composer audit --locked` lokal ohne Befund; Testsuite in CI.
- **Result**: erledigt, CI ausstehend.

## 25.11.2026 - Fehlerliste abgearbeitet: Provisionsimport, vergebene Vertragsnummer, SQL-Werte (KI-134, KI-135, KI-136)

- **Task**: Betreiber schickte die 13 offenen Eintraege von `/admin/fehler`: "reparieren und PR".
- **Files Changed**: `CommissionContractBuilder`, `DocumentIntakeService`, `SmartDocumentUploadController`, `admin/documents_inbox.blade.php`, `ErrorRecorder`; neu `App\Exceptions\VertragsnummerVergebenException`, Migration `2026_11_25_120000_fehlermeldungen_ohne_sql_werte`; Tests `ContractCommissionImportTest`, `SmartDocumentUploadTest`, `ErrorVisibilityTest`; `CLAUDE.md`, `KNOWN_ISSUES.md`.
- **Database Changes**: Daten-Migration (bereinigt `error_events.message` bei Datenbank-Fehlern, keine Schemaaenderung). **API Changes**: Antworten der Eingangs-Zuordnung tragen zusaetzlich `contract_hinweis`.
- **Potential Side Effects**: Ein Dokument mit einer Vertragsnummer, die an einer anderen Akte steht, wird weiterhin zugeordnet, erzeugt aber keinen Vertrag mehr (vorher 500). Datenbank-Meldungen in der Fehlerliste sind kuerzer.
- **Bewusst NICHT im Code**: SMTP 451 (Ratelimit Hostinger), Rechte auf `storage/` (`UnableToCreateDirectory`, `touch()`), fehlendes GD, fehlende Spalte `require_email_verification` und die unbekannten Artisan-Befehle - Server-/Deploy-Zustand bzw. im aktuellen `main` bereits behoben; siehe PR-Beschreibung.
- **Tests Performed**: siehe PR.
- **Result**: erledigt, CI ausstehend.

## 25.11.2026 - Berichte 2.0: jede Zahl bis zum Kunden/Vertrag, Excel-Export, Staedte/Mitarbeiter/Gesellschaften (KI-133)

- **Task**: Betreiber: "wir wissen nicht genau, mit wie vielen Kunden wir im Monat gearbeitet haben, aus welcher Sparte, welcher Stadt/welchem Bundesland, und welche Kunden Vertraege bekommen haben".
- **Files Changed**: neu `App\Services\Reporting\BerichtsListe`, View `admin/reports_liste`, Test `BerichteDrillDownTest`; geaendert `DashboardAnalyticsService`, `AnalyticsFilters`, `ReportController`, `App\Support\Bundesland`, `admin/reports.blade.php`, `partials/analytics/{filter_bar,kpi_card,bar_list}`, `resources/css/analytics.css`, `routes/web.php`, `ReportsDashboardTest` (Kartenbasis); `CLAUDE.md`, Wissensbasis (`ROUTES_INVENTORY` neu erzeugt).
- **Database Changes**: keine. **API Changes**: `GET admin/reports/liste` (alle Staff-Rollen, Portfolio-Scope; `?format=csv|xlsx` nur admin/manager).
- **Potential Side Effects**: `karte.gesamt` meint jetzt die Kunden AUF der Karte (Anteile aendern sich, wenn Kunden ohne PLZ existieren); "Bestandskunden" = vor dem Zeitraum angelegt; Kachelzeile hat 8 statt 6 Kacheln (4 je Zeile).
- **Tests Performed**: `BerichteDrillDownTest` (17 Faelle), Berichts-/CSP-/Design-Waechtertests, volle Suite (5 Fehler nur `SignaturQualitaetsmatrixTest` mangels `qpdf` in der Sitzungsumgebung), `pint`, `phpstan`; Headless-Chromium mit Demo-Daten: Kachel -> Liste gleiche Zahl, Monatsauswahl, Excel-Download, Telefonbreite ohne seitliches Scrollen, keine JS-Fehler.
- **Result**: erledigt.

## 23.11.2026 - Handyfotos aufrichten, Fahrzeugschein vom echten Foto lesen (KI-132)

- **Task**: Betreiber schickte ein echtes Fahrzeugschein-Foto: "erkenne die Datei".
- **Files Changed**: neu `App\Support\ExifAusrichtung`, `App\Support\FinVerlesen`, Test `tests/Unit/FotoAusrichtungTest.php`, Fixture `fahrzeugschein_ocr_handyfoto.txt` (Daten ausgetauscht); geaendert `TesseractTextExtractor`, `ImagesToPdfService`, `FahrzeugscheinParser`, `DocumentIntakeService::findVehicleMatch`, `FahrzeugscheinZuordnungTest`, CI (`exif`-Erweiterung).
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Jedes Handyfoto mit EXIF-Drehung wird jetzt aufrecht gelesen (vorher seitlich) - Parser koennen bei solchen Fotos erstmals greifen. Bei duennem OCR-Text kostet der zweite Lauf einen weiteren Tesseract-Aufruf (~1-2 s).
- **Tests Performed**: echte Aufnahme mit dem echten Extraktor (Tesseract) gelesen und durch die ganze Parser-Kette geschickt; bisherige Fahrzeugschein- und Itzehoer-Fixtures liefern unveraendert dasselbe; `php -l`; volle Suite, pint und stan ueber CI.
- **Result**: erledigt, CI ausstehend.

## 23.11.2026 - Itzehoer-Police und Fahrzeugschein gratis lesen, Zuordnung ueber FIN/Kennzeichen (KI-129, KI-130), Antrags-Zusammenfassung spaltenweise (KI-131)

- **Task**: Betreiber: "Erkenne den Vertrag (Itzehoer-Police) im Eingang" und "beim Fahrzeugschein Kunde und Vertrag ueber Kennzeichen oder FIN finden und ins System bringen" und "die KRAVAG-Zusammenfassung erkennt Name, Anschrift, Konto, E-Mail nicht".
- **Files Changed**: neu `ItzehoerKfzPoliceParser`, `FahrzeugscheinParser`, Tests `ItzehoerKfzPoliceParserTest`, `FahrzeugscheinZuordnungTest`, Fixtures (anonymisiert); geaendert `AppServiceProvider` (Reihenfolge), `DocumentIntakeService::findVehicleMatch`, `AnalyzeDocumentJob`, `TarifcheckKfzAntragUebersichtParser` (Rueckfallwege fuer getrennte Beschriftung/Wert) + 2 Fixtures.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Dokumente mit Fahrzeugdaten werden jetzt automatisch zugeordnet, wenn die FIN genau zu einem Kunden gehoert (vorher nur Vorschlag). Ein Kennzeichen allein bleibt Vorschlag; ein staerkerer Namens-Treffer gewinnt dann.
- **Tests Performed**: Parser am echten PDF (`pdftotext -layout`) und an Tesseract-Ausgaben einer Fahrzeugschein-Nachbildung (PNG/JPEG) ausgefuehrt; ganze Parser-Kette lokal durchlaufen; `php -l`; volle Suite, pint und stan ueber CI.
- **Result**: erledigt, CI ausstehend.

## 23.11.2026 - Doppelte Dokumente im Bestand bereinigen, Papierkorb 30 Tage (KI-128)

- **Task**: Betreiber: das System soll die Dateien pruefen und doppelte entfernen.
- **Files Changed**: neu `DokumentDublettenService`, `DokumentPapierkorb`, Befehle `DokumentDuplikateBereinigen`/`DokumentPapierkorbLeeren`, Migration `2026_11_23_120000_dokument_papierkorb`; `CustomerDocumentController`, `AdminController`, `admin/customer_show.blade.php`, `routes/web.php`, `routes/console.php`; Test `DokumentDuplikateBereinigenTest`; `CLAUDE.md`, Wissensbasis (`ROUTES_INVENTORY` neu erzeugt).
- **Database Changes**: neue Tabelle `dokument_papierkorb`. **API Changes**: `POST admin/customers/{id}/documents/duplikate-bereinigen`, `POST admin/dokument-papierkorb/{id}/wiederherstellen` (beide admin/manager).
- **Potential Side Effects**: entfernte Kopien verschwinden aus Akte, Eingang und Portal; KI-Protokoll-Verknuepfung wird beim Entfernen geleert und beim Wiederherstellen zurueckgesetzt.
- **Tests Performed**: neuer Test, volle Suite, `pint`, `phpstan`, Headless-Chromium.
- **Result**: erledigt.

## 23.11.2026 - Doppelt hochgeladene Dokumente erkennen, ersetzen oder ueberspringen (KI-126, KI-127)

- **Task**: Betreiber: eine schon vorhandene Datei wird beim erneuten Hochladen nicht erkannt - weder "bereits vorhanden" noch "alte ersetzen?".
- **Files Changed**: `CustomerDocumentController`, `StoreCustomerDocumentRequest`, `AdminController` (eager load), `EmailAttachmentService`, neu `app/Support/Dateiname.php`, `admin/customer_show.blade.php`, Test `tests/Feature/DocumentIntake/DoppeltesHochladenTest.php`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine (nutzt vorhandenes `documents.content_hash`). **API Changes**: `POST admin/customers/{id}/documents` antwortet bei Konflikt ohne `bei_konflikt` mit 409 + `konflikte`; neues Feld `bei_konflikt` (ersetzen/ueberspringen/beide_behalten); Erfolgsantwort traegt `ersetzt`/`uebersprungen`/`message`.
- **Potential Side Effects**: Wer bisher absichtlich dieselbe Datei zweimal ablegte, muss jetzt "Beide behalten" waehlen. Ersetzen aendert NICHT Kategorie/Vertrag/Sichtbarkeit des alten Dokuments.
- **Tests Performed**: neuer Test (ohne Fix 6 von 9 rot), volle Suite, `pint`, `phpstan`, Dialog im Headless-Chromium.
- **Result**: erledigt.

## 23.11.2026 - ADAC-Variante der Antrags-Zusammenfassung + zwei Vertraege je Vorgang (KI-125)

- **Task**: Betreiber: ADAC-Variante (zwei Bilder) erkennen; enthalten die Unterlagen zwei Vertraege (Auto + Pannenhilfe/ADAC), beide erkennen und direkt in der Kundenakte anlegen koennen.
- **Files Changed**: `TarifcheckKfzAntragUebersichtParser` (Haelften, Logo-Silbentrennung, Rechtsform, Beitrag ueber Streichpreis, SB, Club-Mitgliedschaft), `DocumentIntakeService` (`mergeExtractions` nach Sparte, `vertragsGruppen`, `ohneDoppelteVertraege`, `createWeitereVertraege`), `SmartDocumentUploadController` (4 Wege, Antwort `weitere_contract_ids`), `admin/documents_inbox.blade.php` (Hinweis in der Pruefmaske), `phpstan-baseline.neon` (7 nicht mehr auftretende Eintraege entfernt, 2 Zaehler gesenkt), Tests `WeitereVertraegeTest`, `TarifcheckKfzAntragUebersichtParserTest`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine (neuer Schluessel `weitere_vertraege` in `documents.ai_extracted`). **API Changes**: Zuordnungs-Antworten tragen `weitere_contract_ids`.
- **Potential Side Effects**: Vorgaenge mit Dokumenten VERSCHIEDENER Sparten liefern jetzt mehrere Vertraege statt eines gemischten. Vorgaenge mit einer Sparte unveraendert (Test).
- **Tests Performed**: echte Kette am Original (beide Bilder einzeln, gebuendelt in beiden Reihenfolgen); volle Suite, `pint`, `phpstan`.
- **Result**: erledigt.

## 23.11.2026 - Kfz-Antrags-Zusammenfassung (Screenshot) gratis lesen (KI-124)

- **Task**: Betreiber: "das System soll auch solche Bilder erkennen" - Screenshot der Zusammenfassung der Kfz-Antragsstrecke mit Gesellschaft, Beginn, Deckung, Kilometerstand und kompletten Kundendaten.
- **Files Changed**: neu `app/Services/Ai/TemplateParsers/TarifcheckKfzAntragUebersichtParser.php`, Test `tests/Feature/Ai/TarifcheckKfzAntragUebersichtParserTest.php`; `AppServiceProvider` (Registrierung VOR `WgvKfzPoliceParser`), `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: greift nur bei "Ihr Beitrag" + "Ihr Tarif" + "Versicherungsnehmer" + ("Versicherungsumfang" oder "Ihr Auto") und ohne "Referenznummer". Bereits hochgeladene Bilder profitieren erst nach "Neu analysieren".
- **Tests Performed**: echte Kette (Tesseract -> Composite) am Original-Screenshot als PNG, JPEG, verkleinert und als PDF-Scan mit 72/96/150 dpi (72 dpi reproduzierte den Betreiber-Upload "Ihr Beitra"); `php artisan test` (volle Suite), `composer lint`, `composer stan`.
- **Result**: erledigt.

## 22.11.2026 - Echte Kundennamen aus Code, Tests und Doku entfernt

- **Task**: Betreiber-Freigabe "Namen entfernen". Das Repository ist oeffentlich; in Tests, Kommentaren, Platzhaltern und Doku standen Namen, Kundennummern und ein Geburtsdatum aus echten Betreiber-Meldungen (KI-063, KI-096 u.a.).
- **Files Changed**: 20 Dateien (CLAUDE.md, KNOWN_ISSUES, CHANGELOG, sechs Dienste/Parser nur Kommentare, eine Migration nur Kommentar, drei Views nur Platzhalter, acht Testdateien). Ersetzt durch erfundene Werte (Haddad, Mansour, Saleh, Nasser; Kundennummern 26009xx).
- **Database Changes**: keine. **API Changes**: keine. Kein Verhalten geaendert.
- **Potential Side Effects**: keine; Tests pruefen dieselben Faelle mit anderen Namen.
- **Offen**: die Git-Historie enthaelt die alten Werte weiter; weitere reale Kontaktdaten in aelteren Parser-Tests (E-Mail, Mobilnummern) sind noch nicht ersetzt.
- **Tests Performed**: `php -l`; volle Suite, pint und stan ueber CI.
- **Result**: erledigt, CI ausstehend.
## 22.11.2026 - Eltern-Vorschlag fuer Kinder in der Familienkarte

- **Task**: Betreiber-Frage "warum verknuepft das System Kunden mit gleichem Familiennamen nicht? Bei Kindern sollen sofort moegliche Eltern vorgeschlagen werden."
- **Files Changed**: neu `app/Support/FamilienName.php`, Test `tests/Feature/ElternVorschlagTest.php`; geaendert `FamilyRelationService` (`elternVorschlaege`, Eintrag in `overview`), `admin/partials/family_relations.blade.php`, `admin/customer_show.blade.php`; `CLAUDE.md`.
- **Database Changes**: keine. **API Changes**: keine (Verknuepfen ueber die bestehende Route `admin.customer.family.link`).
- **Potential Side Effects**: zwei zusaetzliche Abfragen beim Oeffnen der Akte eines Kindes ohne Elternteil. Nichts wird automatisch verknuepft.
- **Tests Performed**: `php -l`; volle Suite, pint und stan ueber CI.
- **Result**: erledigt, CI ausstehend.
## 22.11.2026 - CosmosDirekt-Kfz-Beitragsrechnung gratis lesen (KI-123)

- **Task**: Betreiber-Meldung: die Cosmos-Beitragsrechnung wurde ohne KI nicht erkannt ("Rechnung 40 %", kein Kunde, KI-Freigabe empfohlen).
- **Files Changed**: neu `app/Services/Ai/TemplateParsers/CosmosDirektKfzBeitragsrechnungParser.php`, Test `tests/Feature/Ai/CosmosDirektKfzBeitragsrechnungParserTest.php`; `AppServiceProvider` (Registrierung hinter `AdmiralDirektKfzParser`), `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: greift nur bei "Cosmos" UND "Beitragsrechnung für Ihre Autoversicherung"; andere Cosmos-Sparten und CHECK24-Protokolle bleiben unberuehrt. Bereits hochgeladene Dokumente profitieren erst nach "Neu analysieren".
- **Tests Performed**: Parser am echten PDF (pdftotext -layout) ausgefuehrt, alle Felder korrekt, die Kfz-Parser davor liefern null; Testfaelle mit einem Assertion-Ersatz ausgefuehrt (30 Pruefungen gruen). `php artisan test`/`pint`/`stan` in dieser Umgebung NICHT ausfuehrbar (Composer-Downloads von GitHub gesperrt) - CI prueft.
- **Result**: erledigt, Pruefung durch CI ausstehend.

## 21.11.2026 - Eingang erkennt Bestandskunden im OCR-Text (KI-122)

- **Task**: Betreiber-Meldung: Unterlagen einer Familie blieben im Eingang mit "Kein Kunde gefunden", obwohl ein Scan IBAN und vollen Namen eines Bestandskunden trug und ein Dokument desselben Vorgangs ihm schon zugeordnet war.
- **Files Changed**: neu `app/Services/Matching/KundenImTextFinder.php`, Test `tests/Feature/DocumentIntake/KundeImDokumenttextTest.php`; geaendert `DocumentAnalyzer` (merkt sich den gelesenen Text im Speicher), `AnalyzeDocumentJob`, `HeuristicDocumentClassifier`, `DocumentIntakeService`, `SmartDocumentUploadController::customerSuggestions`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine (neuer Schluessel `kunden_im_text` in `documents.ai_extracted`). **API Changes**: `admin.documents.customer_suggestions` liefert zusaetzliche Vorschlaege (Text, Vorgang).
- **Potential Side Effects**: eine Abfrage mehr je Analyse (Namens-Vorauswahl per LIKE, IBAN-Vergleich ueber Kunden mit Bankdaten). Nie automatische Zuordnung. Altbestand im Eingang profitiert erst nach "Neu analysieren"; der Vorgangs-Vorschlag wirkt sofort.
- **Tests Performed**: `php -l` aller geaenderten Dateien. `php artisan test`/`pint`/`stan` in dieser Umgebung NICHT ausfuehrbar (Composer-Downloads von GitHub gesperrt) - CI prueft.
- **Result**: erledigt, Pruefung durch CI ausstehend.
## 21.11.2026 - Facebook-Empfehlungen: automatische Freigabe (F-104)

- **Task**: Betreiber: "keine Zeit, selbst auszuwaehlen".
- **Files Changed**: `FacebookBewertung` (`automatischFreigebbar`, Energie/Internet-Bezug, Makler-Hinweis), `FacebookBewertungAbruf::automatischFreigeben`, Controller + Route `admin.facebook_bewertungen.automatik`, Pruefseite, Migration `2026_11_21_130000_facebook_bewertungen_automatisch`, `CLAUDE.md`, arabische Anleitung.
- **Database Changes**: Spalte `facebook_bewertungen.auto_freigegeben`.
- **Potential Side Effects**: nach dem Deploy gibt der naechste Abruf unbedenkliche Empfehlungen sofort frei.
- **Tests Performed**: `FacebookBewertungenTest` (13), volle Suite.
- **Result**: erledigt.

## 21.11.2026 - Facebook-Empfehlungen auf der Startseite (F-104)

- **Task**: Betreiber-Wunsch: echte Kundenbewertungen von Facebook auf der Website zeigen. "Beratung" ist bei Strom/Gas/Internet echt und darf in einer Empfehlung stehen, bei Versicherungen nicht.
- **Files Changed**: `app/Models/FacebookBewertung.php`, `app/Support/FacebookEmpfehlung.php`, `app/Services/Social/FacebookBewertungAbruf.php`, `app/Console/Commands/FetchFacebookBewertungen.php`, `app/Http/Controllers/Admin/FacebookBewertungController.php`, `resources/views/admin/facebook_bewertungen.blade.php`, `resources/views/website/home.blade.php`, `public/website-assets/site.css`, `routes/web.php`, `routes/console.php`, `AdminNavigation`, `docs/ANLEITUNG_FACEBOOK_BEWERTUNGEN_AR.md`, `CLAUDE.md`.
- **Database Changes**: neue Tabelle `facebook_bewertungen` (nur Kurzname, Text, Art, Datum, Pruefstatus).
- **API Changes**: drei Admin-Routen (`admin.facebook_bewertungen*`). Kein oeffentlicher Endpunkt.
- **Potential Side Effects**: ohne `pages_read_user_content` meldet der Abruf einen verstaendlichen Fehler (Exitcode 1, Systemzustand rot) - die Website zeigt dann weiter das feste Zitat. Die statische Uebergangs-Site ist nicht betroffen.
- **Tests Performed**: `FacebookBewertungenTest` (11), volle Suite.
- **Result**: erledigt; Freischaltung durch den Betreiber offen.

## 20.11.2026 - Nachtrag KI-121: statische Uebergangs-Website

- **Task**: Betreiber-Meldung: die live erreichbare dienstly24.de (statische Site, nicht die App) zeigte weiter "Beratung", "Makler-Service", "Wir vergleichen", Maklerpools und einen Login-Link.
- **Files Changed**: `website/index.html`, `website/agb.html`, `website/widerruf.html`, WhatsApp-Vorbelegung in allen `website/*.html`; Test `TippgeberTexteTest`; `CLAUDE.md`.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: wirkt erst nach dem Hochladen der Dateien auf das statische Hosting. Login-Knopf fuehrt jetzt zum Chat.
- **Tests Performed**: `TippgeberTexteTest` (neu: statische Dateien), Seite in Chromium (DE/AR, keine Treffer, keine JS-Fehler).
- **Result**: erledigt.

## 20.11.2026 - Kein Beratungs-/Makler-Wortlaut mehr (KI-121)

- **Task**: Betreiber-Vorgabe: jede Formulierung, die Dienstly24 als Berater/Makler/Vergleicher darstellt, neutral umstellen (DE+AR, Titel/Meta, Leistungsseiten in der DB, Mails, KI-Prompts); `versicherungsmakler-hamburg` per 301 auf eine neutrale Adresse.
- **Files Changed**: neu `app/Support/Tippgeber/ServiceSeitenTexte.php`, `app/Console/Commands/WebsiteTippgeberTexte.php`, Migration `2026_11_20_140000_leistungsseiten_tippgeber_texte`, Test `TippgeberTexteTest`; geaendert Views `website/home`, `website/layout`, `website/hamburg`, `services/index`, `services/show`, `website/legal/agb`, `legal/page`, `auth/login`, `portal/messages`, Mails `customer_message`, `schutzbrief_renewal`, `registration_verification`, `contract_switch`; `ServicePageSeeder`, `StructuredData`, `WebsiteController`, `ServicePageController`, `routes/web.php`, `CustomerMessageMail`, `CustomerMessageNotifier`, `AssistantPrompt`, `WebsitePrompt`, `lang/ar.json`; Tests `SeoSichtbarkeitTest`, `EinwilligungUndHamburgTest`, `StructuredDataTest`, `WebsiteMergeTest`, `ExtraBasicAuthTest`, `PortalAuthArabicTest`, `GoogleBewertungTest`; `CLAUDE.md`, `docs/TIPPGEBER_TEXTKONFLIKTE.md`, Wissensbasis.
- **Database Changes**: Daten-Migration: Leistungsseiten-Texte (bekannte Saetze) neutral, Seite `versicherungsmakler` -> `so-arbeiten-wir`, aus Leistungsseiten uebernommene KI-Wissensbasis-Eintraege ebenso; Sicherung unter `storage/app/private/backups/`. Keine Schema-Aenderung.
- **API Changes**: Route `/dienstly24-hamburg` (+ `/ar/`), alte Adresse 301; `/leistungen/versicherungsmakler` -> 301 `/leistungen/so-arbeiten-wir` (`ROUTES_INVENTORY.md` neu erzeugt).
- **Potential Side Effects**: Google sieht neue Titel/Adressen (301 erhaelt das Ranking weitgehend); das Suchwort "Versicherungsmakler" wird bewusst nicht mehr bedient. Selbst im Admin geschriebene Saetze mit "Beratung" bleiben stehen - die Migration nennt sie im Deploy-Log. Startseite ohne Maklerpool-Abschnitt und mit nur noch einem Kundenzitat.
- **Tests Performed**: `TippgeberTexteTest` (alle oeffentlichen Seiten DE+AR), volle Suite, `pint`; Seiten in Chromium angesehen.
- **Result**: erledigt.

## 20.11.2026 - Vertrags-Erinnerungen im Tippgeber-Rahmen (KI-120)

- **Task**: Erinnerungstexte ohne 34d-Erlaubnis zulaessig formulieren (Vorlage A/B, DE+AR), Fristfehler beheben, Strom/Gas/Internet/GKV pausieren, Kurzreferenz fuer WhatsApp, Tippgeber-Hinweis im Abwesenheitstext.
- **Files Changed**: neu `config/erinnerung.php`, `app/Support/{Kuendigungsfrist,ErinnerungsSparte,ErinnerungsTexte,ErinnerungsAnrede}.php`, `app/Services/Erinnerung/VertragsErinnerung.php`, `app/Mail/VertragsErinnerungMail.php`, `app/Listeners/Messaging/KurzreferenzNotieren.php`, Views `emails/erinnerung/vertrag(_text)`, Migration `2026_11_20_130000_kurzreferenz_an_wechsel_erinnerungen`, Tests `VertragsErinnerungTest`, `tests/Unit/KuendigungsfristTest.php`, Doku `docs/ERINNERUNG_TEXTENTWUERFE.md`, `docs/TIPPGEBER_TEXTKONFLIKTE.md`, `docs/vorschau-erinnerung/`; geaendert `ContractSwitchReminderService`, `ContractSwitchReminder`, `AssistantTexts`, `TriggerAiAssistant`, `AppServiceProvider`, `.env.example`, Tests `EmailMarketingImprovementsTest`, `HealthContractExtractionTest`, `KundenportalSperreTest`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: `contract_switch_reminders.kurzreferenz` (nullbar, unique). **API Changes**: keine Route.
- **Potential Side Effects**: Strom/Gas/Internet/GKV bekommen keine Erinnerung mehr, bis Texte freigegeben sind. Kfz-Erinnerungen enden am Fristtag (30.11. statt 01.12.); Vertraege ohne bisherige Erinnerung bekommen nach der Frist einmal Vorlage B.
- **Tests Performed**: neue Tests (Frist-Grenzfaelle, A/B/keine, leere Zeilen, Anrede, Arabisch, keine Portal-Links, Abmeldung, verbotene Woerter, Kurzreferenz-Notiz), volle Suite, `pint`; Vorschau in Chromium (DE A, DE B, AR A).
- **Result**: erledigt.

## 20.11.2026 - Kundenportal gesperrt (keine Erlaubnis nach 34d GewO), Gast-Chat (KI-119)

- **Task**: Betreiber-Vorgabe: Kundenportal systemweit sperren, Kunden erreichen uns weiter ohne Anmeldung (Chat, WhatsApp, Telefon, E-Mail); Erinnerungen laufen weiter.
- **Files Changed**: neu `config/portal.php`, `app/Support/Kundenportal.php`, `app/Support/ChatReferenz.php`, `app/Http/Middleware/KundenportalSperre.php`, `app/Http/Controllers/WebChatController.php`, `app/Services/Messaging/Channels/WebChatAdapter.php`, Migration `2026_11_20_120000_webchat_kanal`, Views `errors/portal-gesperrt`, `support/chat`, `emails/_kontaktwege`; geaendert `bootstrap/app.php`, `config/logging.php`, `routes/web.php`, `routes/console.php`, `HomeController`, `PasswordResetLinkController`, `PortalAccessService`, `SendPortalInvitations`, `CustomerMessageMail`, `Channel`, `AppServiceProvider`, Mails `ticket_reply`/`document_request`/`customer_message`, `website/layout`, `services/index`/`show`, `legal/page`, `support/form`/`thanks`, `lang/ar.json`, `phpunit.xml`, `DesignSystemTest`; Test `KundenportalSperreTest`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: eine neue Zeile in `channels` (`webchat`), nichts geaendert oder geloescht. **API Changes**: neue Routen `chat`, `chat.send`, `chat.verlauf` (`ROUTES_INVENTORY.md` neu erzeugt); Portal-Routen antworten bei Sperre mit 503.
- **Potential Side Effects**: Mit dem Deploy ist das Portal GESPERRT (Standard AUS). Kunden werden beim naechsten Aufruf abgemeldet. Portal-Einladungen, Kunden-Reset-Links und die "Bitte einloggen"-Erinnerung entfallen (Personal sieht eine Meldung). Antwort-/Nachrichten-Mails tragen den Text jetzt in der Mail. Chat-Links zeigen auf die Portal-Adresse (`/chat`), umstellbar per `CUSTOMER_CHAT_BASE_URL`.
- **Tests Performed**: `KundenportalSperreTest` (25 Faelle, u.a. jede `portal*`-Route einzeln), volle Suite, `pint`; Wartungsseite und Chat in Chromium (iPhone 13 + Desktop). `phpstan` lokal nicht lauffaehig (Paket nicht ladbar), laeuft in CI.
- **Result**: erledigt.

## 20.11.2026 - KI nur nach Freigabe, Karten gratis lesen (KI-116, KI-117, KI-118, Nachtrag KI-115)

- **Task**: Betreiber: "erst fragen, dann KI - Kosten sehr stark senken"; BIG-Gesundheitskarte und Berliner-Sparkasse-girocard liefen zur KI.
- **Files Changed**: `DocumentAnalyzer`, `AnalyzeDocumentJob`, `Document` (Spalte `ki_freigabe_offen`), neue Migration `2026_11_20_100000_dokumente_ki_freigabe`, `TesseractTextExtractor`, `config/services.php` (`ocr.zweiter_lauf_unter_zeichen`), `GesundheitskarteParser`, `BankkarteParser`, `AiEmailClassifier`, `EmailWorkflowService`, `SettingsController`, `UpdateSettingsRequest`, Views `admin/settings`, `admin/partials/inbox_doc_row`; Tests `KiNurNachFreigabeTest`, `OcrKartenNachlesenTest`, `GesundheitskarteEhicOcrTest`, `BankkarteParserTest` (erweitert), fuenf Eskalations-Testklassen stellen den automatischen Betrieb ausdruecklich ein; `phpstan-baseline.neon` (-3, Ursache behoben); `CLAUDE.md`, Wissensbasis.
- **Database Changes**: `documents.ki_freigabe_offen` (boolean, Standard false). **API Changes**: keine Route.
- **Potential Side Effects**: Dokumente, die bisher automatisch per KI gelesen wurden, bleiben beim kostenlosen Ergebnis und tragen "KI empfohlen – wartet auf Freigabe". Automatische Zuordnung haengt damit an der kostenlosen Erkennung. E-Mail-Kategorievorschlaege per KI entfallen, bis sie eingeschaltet werden. Kartenfotos kosten einen zweiten Tesseract-Lauf (nur bei < 600 Zeichen).
- **Tests Performed**: neue Tests scheitern ohne den Fix (16 von 23); an den eingesandten Kartenfotos mit Tesseract 5.3 nachgemessen (Bild -> PDF -> OCR -> Parser, beide Karten vollstaendig gratis); volle Suite, `phpstan`, `pint`.
- **Result**: erledigt.

## 20.11.2026 - Dokumenten-Eingang: Vorgang einem Bestandskunden zuordnen + Bankkarte gratis (KI-114, KI-115)

- **Task**: Betreiber-Meldung: Unterlagen eines vorhandenen Kunden lassen sich nicht als ein Vorgang zuordnen ("Es existiert bereits ein aehnlicher Kunde ... Bitte stattdessen zuordnen" ohne Weg dorthin); pruefen, dass Dokumente gratis gelesen werden.
- **Files Changed**: `app/Http/Controllers/SmartDocumentUploadController.php`, `routes/web.php`, `resources/views/admin/documents_inbox.blade.php`, neu `app/Services/Ai/TemplateParsers/BankkarteParser.php`, `app/Providers/AppServiceProvider.php`, neu `tests/Feature/DocumentIntake/BestandskundeStapelZuordnungTest.php`, `tests/Feature/Ai/BankkarteParserTest.php`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: neue Route `admin.documents.assign_batch` (`ROUTES_INVENTORY.md` neu erzeugt); 422 der Neuanlage traegt bei einer Dublette zusaetzlich `duplicate`.
- **Potential Side Effects**: Dubletten-Meldung nennt einen Kunden ausserhalb des Portfolios nicht mehr beim Namen. Ein Bankkarten-Foto, das vorher per KI gelesen wurde, wird jetzt gratis gelesen (Typ unveraendert `sepa_mandat`).
- **Tests Performed**: beide neuen Testdateien (scheitern ohne den Fix), volle Suite, `phpstan`, `pint`; Ablauf in Chromium (Dublette -> Knopf -> 3 Dokumente zugeordnet; Auswahlleiste -> Suche -> 2 Dokumente zugeordnet).
- **Result**: erledigt.

## 19.11.2026 - Tiefe (3D) auch fuer Reiter, Filter-Chips und Buchstaben-Leiste

- **Task**: Betreiber-Wunsch: die Knopf-Optik ueberall, auch Kunden-Chips (Alle/Strom/Gas ...) und A-Z.
- **Files Changed**: `resources/css/components.css` (Tokens `--tiefe-*`), `layouts/admin.blade.php` (`.tab-row .tab`), Views `customers`, `contracts` (gemeinsame `tab-row` statt Unterstreichung), `customer_show`, `customer_chat`, `compose_email`, `tarifrechner`, `commissions`, `reports`, `reports_neukunden`, `signatures/index`, Partials `email_tabs`, `provision_styles`, `contract_kfz_fields`; `tests/Feature/Knoepfe3dTest.php`; `CLAUDE.md`, `FRONTEND_MAP.md`.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: rein optisch; Zaehlerformat der Vertragsreiter "(N)" bleibt (Tests).
- **Tests Performed**: `Knoepfe3dTest` erweitert; Musterseite in Chromium.
- **Result**: erledigt.

## 19.11.2026 - Knoepfe mit leichter Tiefe (3D) in der ganzen Anwendung

- **Task**: Betreiber-Wunsch: die Knopf-Optik der neuen Signaturen-Liste ueberall.
- **Files Changed**: `resources/css/components.css` (`.btn` + Varianten), `resources/css/bedienung.css` (Sammel-Leiste), `resources/views/layouts/portal.blade.php` (flache Hover-Ueberschreibung entfernt), neu `tests/Feature/Knoepfe3dTest.php`; `CLAUDE.md`, `FRONTEND_MAP.md`.
- **Components Affected**: alle `.btn` in Beraterwelt, Kundenportal, Partnerportal. Website und Fehlerseiten laden das Bundle nicht - unveraendert.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Verlauf/Schatten nur bei `.btn.btn-*`; eine Variante OHNE `.btn` (Anmeldeseiten auf dunklem Glas) bleibt flach. Inline-`background` an einem Knopf gewinnt weiterhin.
- **Tests Performed**: `Knoepfe3dTest`; Musterseite mit dem gebauten CSS in Chromium (hell + dunkle Sammel-Leiste).
- **Result**: erledigt.

## 19.11.2026 - E-Signatur: Liste neu gestaltet + Vorschau beim Ueberfahren (KI-113)

- **Task**: Betreiber-Meldung: Liste unprofessionell (abgeschnitten, zu viele Knoepfe), Vorschau beim Ueberfahren von "Anzeigen" wie im Rest des Systems.
- **Files Changed**: `resources/views/admin/signatures/index.blade.php`, `app/Http/Controllers/Admin/SignatureController.php`, `app/Services/Signature/SignedPdfBuilder.php`, `routes/web.php`, neu `tests/Feature/SignaturListeVorschauTest.php`; `CLAUDE.md`, Wissensbasis, `docs/ANLEITUNG_SIGNATUREN_AR.md`.
- **Database Changes**: keine. **API Changes**: neue Route `admin.signatures.preview` (`ROUTES_INVENTORY.md` neu erzeugen).
- **Potential Side Effects**: Vorschau eines laufenden Vorgangs stempelt im Speicher (Rechenzeit wie ein Abschluss ohne Protokoll); gedrosselt 120/min.
## 19.11.2026 - E-Signatur: mehrere Personen mit derselben E-Mail (KI-112)

- **Task**: Betreiber-Meldung: bei zwei Unterzeichnern mit einem Postfach weiss der Kunde nicht, wo er unterschreiben soll.
- **Files Changed**: `app/Models/SignatureSigner.php`, `app/Http/Controllers/SignatureSigningController.php`, `app/Mail/SignatureInvitationMail.php`, Views `signature/{sign,done,_layout}`, `emails/signature_invitation`, `admin/signatures/show`, `lang/{de,ar,en}/signing.php`, neu `tests/Feature/SignaturMehrerePersonenTest.php`; `CLAUDE.md`, Wissensbasis, `docs/ANLEITUNG_SIGNATUREN_AR.md`.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Einladungen an Vorgaenge mit mehreren Unterzeichnern tragen oben einen "fuer NAME"-Kasten; bei geteilter Adresse steht der Name im Betreff.
- **Tests Performed**: in der Arbeitsumgebung NICHT ausfuehrbar (Composer-Downloads von GitHub blockiert) - nur `php -l`; Testlauf in CI.

## 19.11.2026 - E-Signatur: unterschriebenes Dokument ergaenzen (KI-111)

- **Task**: Betreiber-Meldung: nach dem Abschluss weiteren Kunden unterschreiben lassen, vergessene Stelle nachholen, Textfeld ergaenzen.
- **Files Changed**: `app/Services/Signature/SignatureRequestService.php`, `app/Http/Controllers/Admin/SignatureController.php`, `app/Policies/SignatureRequestPolicy.php`, `app/Models/{SignatureRequest,SignatureEvent}.php`, `routes/web.php`, Views `admin/signatures/{index,show}`, neu `tests/Feature/SignaturErgaenzenTest.php`; `CLAUDE.md`, Wissensbasis, `docs/ANLEITUNG_SIGNATUREN_AR.md`.
- **Database Changes**: `signature_requests.ergaenzt_id` (nullable, Index) - rein additiv.
- **API Changes**: neue Route `admin.signatures.supplement`. `ROUTES_INVENTORY.md` muss mit `scripts/wissensbasis-routen.php` neu erzeugt werden.
- **Potential Side Effects**: keine an bestehenden Vorgaengen - das unterschriebene PDF wird nur gelesen.
- **Tests Performed**: in der Arbeitsumgebung NICHT ausfuehrbar (Composer-Downloads von GitHub blockiert) - nur `php -l`; Testlauf in CI.

## 19.11.2026 - E-Signatur: Neu anfordern, Link fuer WhatsApp / Unterschrift im Buero, Einladung mit WhatsApp-Bezug (KI-110)

- **Task**: Betreiber-Meldung: falsch Unterschriebenes nicht neu anforderbar, kein WhatsApp-/Vor-Ort-Weg, Einladungs-Mail wirkt auf Kunden wie Betrug; arabische Mail fuer arabische Kunden.
- **Files Changed**: `app/Http/Controllers/Admin/SignatureController.php`, `app/Services/Signature/SignatureRequestService.php`, `app/Policies/SignatureRequestPolicy.php`, `app/Models/{SignatureRequest,SignatureEvent}.php`, `routes/web.php`, Views `admin/signatures/{index,show}` + neu `admin/signatures/link`, `emails/signature_invitation`, `lang/{de,ar,en}/signing.php`, neu `tests/Feature/SignaturNeuAnfordernUndLinkTest.php`, `tests/Feature/SignatureLocalizationTest.php`; `CLAUDE.md`, Wissensbasis, `docs/ANLEITUNG_SIGNATUREN_AR.md`.
- **Database Changes**: `signature_requests.replaces_id` (nullable, Index) - rein additiv.
- **API Changes**: neue Routen `admin.signatures.link`, `admin.signatures.reissue`; `admin.signatures.send` nimmt `ohne_mail`. `ROUTES_INVENTORY.md` muss mit `scripts/wissensbasis-routen.php` neu erzeugt werden (in der Arbeitsumgebung nicht ausfuehrbar).
- **Potential Side Effects**: Betreff und Text der Einladung/Erinnerung sind geaendert (alle Sprachen) und nennen ausdruecklich WhatsApp. Ein neuer Link ersetzt einen frueher versendeten (nur der Hash wird gespeichert - wie bei der Erinnerung).
- **Tests Performed**: in der Arbeitsumgebung NICHT ausfuehrbar (Composer-Downloads von GitHub blockiert) - nur `php -l`; Testlauf in CI.

## 19.11.2026 - WhatsApp-Nummer manuell anbinden (whatsapp:add-account)

- **Task**: Betreiber-Auftrag: Testnummer von Meta ohne Embedded Signup anbinden (Video fuer das App Review).
- **Files Changed**: neu `app/Console/Commands/WhatsAppKontoAnlegen.php`, `tests/Feature/Messaging/WhatsAppKontoAnlegenTest.php`; `MetaOnboardingClient` (`subscribeWabaAntwort`); `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine (Konto in `channel_accounts`, Kanal `whatsapp` wird aktiv geschaltet). **API Changes**: keine.
- **Potential Side Effects**: der Kanal `whatsapp` ist danach aktiv (Voraussetzung fuer Antworten aus dem Postfach).
- **Tests Performed**: in der Arbeitsumgebung NICHT ausfuehrbar (PHP 8.3 statt 8.4, Composer-Downloads blockiert) - nur `php -l`; Testlauf in CI.
## 19.11.2026 - CI wieder gruen: phpunit 13 zurueck auf 12 (PHP 8.3)

- **Task**: Seit PR #400 (Dependabot, phpunit 12.5.30 -> 13.4.6) brach `composer install` in JEDEM CI-Job ab - phpunit 13 verlangt PHP 8.4, CI und Server laufen auf 8.3. Weil der Deploy an `needs: [test, audit]` haengt, wurden #401 und #402 nicht ausgeliefert.
- **Files Changed**: `composer.json`, `composer.lock` (Stand vor #400, sonst unveraendert), `.github/dependabot.yml` (Major-Updates von phpunit gesperrt, bis Server und CI auf PHP 8.4 sind).
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: keine im Betrieb (phpunit ist nur Entwicklungsabhaengigkeit).
- **Tests Performed**: Lockfile geprueft - kein Paket verlangt mehr PHP 8.4; der Lauf selbst in CI.

## 19.11.2026 - WhatsApp-Webhook: Protokoll + Signatur mit aktuellem App-Secret (KI-109)

- **Task**: Betreiber-Auftrag: letzte Meta-Zustellungen ("statuses" / "failed") pruefen; kamen sie nicht an, Ursache beheben und jede Nutzlast protokollieren.
- **Files Changed**: `app/Http/Controllers/Webhooks/WhatsAppWebhookController.php`, `app/Services/Messaging/Channels/WhatsAppAdapter.php`, `config/logging.php`, `.env.example`; neu `tests/Feature/Messaging/WhatsAppWebhookProtokollTest.php`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: `/webhooks/whatsapp` antwortet auf signierte Zustellungen ohne Rufnummern-Kennung mit 200 statt 403.
- **Potential Side Effects**: neue Logdatei mit personenbezogenen Inhalten (Rufnummern, Nachrichtentexte) - 14 Tage Aufbewahrung (`WHATSAPP_WEBHOOK_LOG_DAYS`).
- **Tests Performed**: in der Arbeitsumgebung NICHT ausfuehrbar (PHP 8.3 statt 8.4, Composer-Downloads blockiert) - nur `php -l`; Testlauf in CI.

## 18.11.2026 - FIN: Buchstaben I/O/Q werden abgelehnt (KI-108)

- **Task**: Betreiber-Meldung: in der FIN wird "O" statt "0" erfasst; eine FIN enthaelt nie den Buchstaben O.
- **Files Changed**: neu `app/Rules/Fahrgestellnummer.php`; `app/Http/Controllers/Admin/ContractController.php`; `resources/views/admin/partials/{contract_kfz_fields,contract_form_fields}.blade.php`; neu `tests/Feature/FahrgestellnummerValidierungTest.php`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Ein Vertrag, dessen gespeicherte FIN bereits I/O/Q enthaelt, laesst sich erst nach Korrektur der FIN speichern (gewollt - die Meldung nennt den Grund). Kfz-FIN wird grossgeschrieben gespeichert.
- **Tests Performed**: neuer Test gegen alten Stand (5/5 rot) und neuen (5/5 gruen); volle Suite; `composer stan` und `composer lint` gruen.

## 12.11.2026 - System-Audit: Host-Header-Vergiftung, 2FA-Ersatzcodes, Browser-Cache (KI-103..107)

- **Task**: Betreiber-Auftrag "System und Website vollstaendig pruefen, Luecken beheben".
- **Gefunden und behoben**: KI-103 (HIGH, Reset-/Bestaetigungslink folgte dem Host-Header), KI-104 (LOW, Ersatzcodes ohne gemeinsame Bremse), KI-105 (LOW, kein `no-store`). **Offen registriert**: KI-106 (CI-Actions per SHA pinnen), KI-107 (ausgeblendete Fremdvertraege in der Upload-Auswahl).
- **Files Changed**: neu `app/Support/VertrauterHost.php`; `app/Mail/PasswordResetMail.php`, `app/Http/Controllers/Auth/{RegisteredUserController,TwoFactorController}.php`, `app/Http/Middleware/SecurityHeaders.php`; Tests `Security/HostHeaderVergiftungTest` (neu), `Security/ZweiFaktorEinrichtungUmgehungTest`, `Security/ContentSecurityPolicyTest`; `CLAUDE.md`, Wissensbasis.
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: Anwendungsseiten werden nicht mehr aus dem Browser-Cache gezeigt (Zurueck-Taste laedt neu). Reset-Mails von einem unbekannten Host tragen die Portal-/Admin-Adresse aus den Einstellungen.
- **Tests Performed**: jeder neue Test gegen den alten Stand (rot) und den neuen (gruen); volle Suite lokal (ohne qpdf/tesseract: die davon abhaengigen Signatur-/OCR-Faelle laufen nur in CI); Pint gruen; `composer audit` und `npm audit` ohne Befund; `npm run build` gruen. `composer stan` lokal nicht moeglich (KI-018) -> CI. Live-Domains aus der Audit-Umgebung NICHT erreichbar (Netzrichtlinie) - Kopfzeilen, TLS und Server-Konfiguration der Produktion sind damit ungeprueft.

## 09.11.2026 - Tippgeber: Nachzug auf Startseite, Hamburg-Seite, Widerruf, Leistungsuebersicht

- **Task**: Nach #395 standen ausserhalb der Rechtsseiten noch Aussagen, die Dienstly24 als Berater/Vermittler darstellen ("Ihr Makler-Service", "wir beraten", "Erstberatung", "ueber uns vermittelte Vertraege"). Dazu der nach dem Merge gepushte AGB-Satz.
- **Files Changed**: `resources/views/website/{home,hamburg}.blade.php`, `resources/views/website/legal/{agb,widerruf}.blade.php`, `resources/views/services/index.blade.php`, `lang/ar.json`.
- **Database Changes**: keine. Die Intro-Texte der Leistungsseiten (DB, im Admin pflegbar) sind NICHT angefasst.
- **Tests Performed**: CI.

## 09.11.2026 - CI wieder gruen: qpdf 12 (Ubuntu 26) und symfony-Sicherheitsupdates

- **Task**: Nach der Umstellung von `ubuntu-latest` auf Ubuntu 26 scheiterten 131 Signatur-Tests, dazu meldete `composer audit` 7 neue Hinweise - der Deploy war damit blockiert.
- **Ursache 1 (qpdf 12)**: `qpdf --check` meldet eine Seite OHNE `/Resources` (weder eigen noch geerbt) jetzt als Warnung (Exit 3), und ein Neuschreiben repariert das nicht - die Eingangspruefung lehnte die handgebauten Test-PDF als "beschaedigt" ab. Mit libqpdf 12.4 nachgemessen: gueltige PDF (auch mit GEERBTEN Ressourcen) bestehen weiterhin. Der Produktionscode ist korrekt, die Test-PDF waren nach PDF-Norm unvollstaendig (`/Resources` ist Pflicht) und tragen jetzt `/Resources << >>`.
- **Ursache 2 (AppArmor)**: qpdf darf unter Ubuntu 26 keine Datei ohne Endung `.pdf` oeffnen ("Permission denied"). Der Produktionscode nutzt laengst `ein.pdf`/`aus.pdf`; nur `tests/Support/SignaturPdfFixtures.php` legte Dateien per `tempnam()` ohne Endung an.
- **Ursache 3 (Audit)**: symfony/http-foundation, http-kernel, mime, routing -> 7.4.22/7.4.23 (nur Patch-Stand, `composer update --with-dependencies`).
- **Files Changed**: 13 Feature-Tests (Test-PDF), `tests/Support/SignaturPdfFixtures.php`, `composer.lock`, `CLAUDE.md`.
- **Database Changes**: keine. **API Changes**: keine.
- **Tests Performed**: qpdf-12-Verhalten mit pikepdf 10.18 (libqpdf 12.4.2, QPDFJob = dieselbe Logik wie die Kommandozeile) nachgestellt; `composer audit` nach dem Update ohne Befund; volle Suite in CI.

## 09.11.2026 - Rechtstexte: Dienstly24 als Tippgeber, nicht als Vermittler

- **Task**: Betreiber-Vorgabe: Dienstly24 ist Tippgeber (keine Erlaubnis/Registrierung nach Paragraph 34d GewO). Impressum, Erstinformation und weitere Texte bezeichneten Dienstly24 als "vertraglich gebundenen Vermittler (Untervermittler)" - eine falsche Angabe ueber das eigene Unternehmen.
- **Files Changed**: `resources/views/website/legal/{erstinformation,impressum,agb}.blade.php`, `resources/views/website/hamburg.blade.php`, `resources/views/website/partials/whatsapp.blade.php`, `database/seeders/ServicePageSeeder.php`, neu `database/migrations/2026_11_09_100000_tippgeber_text_versicherungsmakler_seite.php`, neu `tests/Feature/TippgeberRolleTest.php`, `tests/Feature/SeoSichtbarkeitTest.php`, `tests/Feature/EinwilligungUndHamburgTest.php`, `CLAUDE.md`.
- **Components Affected**: Website (Rechtsseiten, Hamburg-Seite, WhatsApp-Button, Leistungsseite /leistungen/versicherungsmakler).
- **Database Changes**: Daten-Migration ersetzt auf der bestehenden Leistungsseite `versicherungsmakler` woertlich sechs Saetze (DE/AR); im Admin bereits geaenderte Texte bleiben unberuehrt. Kein Schema.
- **API Changes**: keine.
- **Potential Side Effects**: WhatsApp-Standardtext lautet jetzt "Rueckruf von einem Experten" statt "Beratung". Erstinformation nennt zusaetzlich DIHK-Registerstelle, PKV-Ombudsmann und die Tippgeber-Verguetung.
- **Tests Performed**: `php -l` auf allen PHP-Dateien. Volle Suite lokal NICHT lauffaehig (Composer erreicht GitHub-Downloads in dieser Umgebung nicht) - laeuft in CI am PR.
- **Result**: Keine Seite stellt Dienstly24 mehr als Vermittler dar; Beratung/Vermittlung liegt erkennbar bei NESA.

## 11.10.2026 - DEVK-Kfz-Versicherungsschein / Anpassung wird erkannt (KI-102)

- **Task**: Betreiber-Meldung: "Anpassung Kfz-Versicherung" der DEVK wird nicht erkannt.
- **Files Changed**: neu `app/Services/Ai/TemplateParsers/DevkKfzPoliceParser.php`, `tests/Feature/Ai/DevkKfzPoliceParserTest.php`, `tests/Fixtures/devk_kfz_anpassung.txt` (echte Textebene, Personendaten ausgetauscht); `app/Providers/AppServiceProvider.php`; `CLAUDE.md`, `FEATURE_MAP.md`, `KNOWN_ISSUES.md`.
- **Components Affected**: Dokumenten-Eingang (Kfz-Policen der DEVK).
- **Database Changes**: keine.
- **API Changes**: keine.
- **Potential Side Effects**: Ein DEVK-Versicherungsschein wird nicht mehr vom CHECK24-Protokoll-Parser beansprucht. Die Anpassung ergaenzt den vorhandenen Vertrag ueber Vers.-Nr./FIN (bestehender Abgleich), ohne einen Beginn zu setzen.
- **Tests Performed**: `DevkKfzPoliceParserTest` 6 (Kettentest rot ohne Fix); echtes PDF per pdftotext durch die Kette; volle Suite, Pint. PHPStan lokal NICHT lauffaehig (Paket nur ueber gesperrten Host), laeuft in CI.
- **Result**: Person, Vertrag, Fahrzeug, SF-Klasse, Deckung und Beitrag werden gratis gelesen.

## 09.10.2026 - NAFI-Kfz-Antrag: Versicherer mit Klammerzusatz (KI-101)

- **Task**: Betreiber-Meldung "manchmal erkennt das System den Vertrag nicht" am KRAVAG-Antrag.
- **Files Changed**: `app/Services/Ai/TemplateParsers/NafiKfzAntragParser.php`, `tests/Feature/Ai/NafiKfzAntragParserTest.php`; `CLAUDE.md`, `KNOWN_ISSUES.md`.
- **Components Affected**: Dokumenten-Eingang (Kfz-Antraege aus NAFI).
- **Database Changes**: keine.
- **API Changes**: keine.
- **Potential Side Effects**: Versicherer aus dem Feld ohne Klammerzusatz ("KRAVAG LOGISTIC" statt leer); bei unlesbarem Feld Rueckfall auf den Briefkopf.
- **Tests Performed**: `NafiKfzAntragParserTest` (3 neue, rot ohne Fix), echter Antrag per pdftotext durch den Parser; volle Suite, Pint, PHPStan.
- **Result**: Aus dem Antrag entsteht wieder ein Vertrag.

## 09.10.2026 - Bedienung: Auswahl, Popover, Datum TT.MM.JJJJ, Sammelaktionen Aufgaben, Geburtsort optional

- **Task**: Betreiber-Auftrag "Bedienung im gesamten System professioneller, eindeutiger, kontrollierbar" (7 Punkte), zentral gebaut.
- **Files Changed**: neu `resources/css/bedienung.css`, `resources/js/datum.js`, `resources/js/datum-logik.js`, `resources/views/partials/feldfehler.blade.php`, `tests/js/datum-logik.test.js`, `tests/Feature/AufgabenSammelaktionTest.php`, `tests/Feature/GeburtsortOptionalTest.php`, `docs/BEDIENUNG_UX_2026-10-09.md`; geaendert `components.css`, `app.css`, `app.js`, `ui.js`, Layouts admin/portal/partner, `TaskController`, `AdminController`, `PortalController`, Views `tasks`, `contract_edit/create/new`, `customer_edit/create`, `portal/profile`, Partials `contract_origin_fields`, `contract_form_fields`, `beziehung_festlegen`, `routes/web.php`, `lang/ar.json`, `package.json` (`test:js`), `.github/workflows/deploy.yml`; `CLAUDE.md`, Wissensbasis.
- **Components Affected**: jedes Formular (Checkbox/Radio, Datum, Feldfehler), Popover/Menues, Aufgabenliste, Vertragsformular, Kundenformular, Kundenportal-Profil.
- **Database Changes**: keine (`customers.birth_place` war bereits nullable).
- **API Changes**: `POST admin/tasks/sammelaktion` (`admin.tasks.bulk`), `POST admin/tasks/sammelaktion/rueckgaengig` (`admin.tasks.bulk_undo`), beide staff + throttle.
- **Potential Side Effects**: Datumsfelder sind jetzt Textfelder mit Maske (Original bleibt verborgen als Formularfeld); Skripte, die `.value` des Originals setzen, aktualisieren die Anzeige mit. Reiter der Beraterwelt aktiv gruen statt graphit. `?tab=<unbekannt>` zeigt "Meine Aufgaben".
- **Tests Performed**: `AufgabenSammelaktionTest` 11, `GeburtsortOptionalTest` 3 (ohne Fix 3/3 rot), `npm run test:js` 6; volle Suite; Pint sauber; PHPStan lokal NICHT lauffaehig (Paket nur ueber gesperrten Host), laeuft in CI. Browser: Herkunft aendern + speichern, Datum tippen/einfuegen/31.02., Router-Segment, Sammelaktion + Rueckgaengig, Beziehungs-Dialog (1366/820 px), Sweep ueber 87 Admin- und 15 Portalseiten.
- **Result**: gebaut; offene mittlere/niedrige Punkte in `docs/BEDIENUNG_UX_2026-10-09.md`.

## 08.10.2026 - Vertragsrollen: versicherte Personen, Beitragszahler, Beguenstigte (PR-6)

- **Task**: PR-6 des freigegebenen Dubletten-/Familien-Plans. Der Versicherungsnehmer bleibt `contracts.customer_id`; weitere Personen eines Vertrags werden verknuepft statt in eine Akte gezwungen.
- **Files Changed**: Migration `2026_10_08_110000_vertrag_beteiligte`; neu `App\Models\VertragBeteiligter`, `App\Services\Vertrag\VertragBeteiligteService`, `Admin\VertragBeteiligteController`, View `admin/partials/vertrag_beteiligte`; geaendert `Admin\ContractController::contractEdit`, `AdminController::show`, Views `contract_edit`, `customer_show`, `partials/kundensuche_script` (`data-verknuepfen-optional`), `routes/web.php`; Test `VertragBeteiligteTest`; `CLAUDE.md`, Wissensbasis.
- **Components Affected**: Vertrag bearbeiten (Karte "Personen am Vertrag"), Kundenakte Registerkarte "Vertraege" (Karte "Beteiligt an Vertraegen anderer Kunden"), Version History, Kunden-Zusammenfuehrung (generisch).
- **Database Changes**: neue Tabelle `vertrag_beteiligte` (reversibel). Kein bestehender Datensatz wird geaendert.
- **API Changes**: `POST admin/contracts/{id}/beteiligte` (`admin.contract.beteiligte.store`), `DELETE admin/vertrag-beteiligte/{id}` (`admin.contract.beteiligte.destroy`) - alle Personalrollen, Zugriff auf VN UND verknuepfte Akte geprueft.
- **Potential Side Effects**: keine Kennzahl aendert sich - Beteiligungen zaehlen nicht zu den eigenen Vertraegen, nicht in die Beitragsuebersicht und nicht ins Portal (Portal je Person ist PR-7).
- **Tests Performed**: `VertragBeteiligteTest` 10 Faelle (alle rot ohne die neue Tabelle/Route); volle Suite 3515, 3510 gruen, 5 uebersprungen (OCR, lokal kein tesseract); PHPStan 0 Fehler, Pint sauber. Nicht im Browser angesehen.
- **Result**: gebaut.

## 07.10.2026 - Kinder unter 16: keine eigene Kundennummer, Erinnerung mit 15 (KI-096)

- **Task**: Betreiber-Auftrag 07.10.2026 - "Lina Haddad" (Kind) trug die Kundennummer 2600981. Regel: unter 16 keine Nummer, kein Vertrag, kein Portal; Kind unter dem Vater (sonst Mutter); Erinnerung mit 15; Nummer ab 16; beide Alter als Einstellung. Bestand ZUERST pruefen, dann auf Freigabe umstellen.
- **Files Changed**: Migration `2026_10_07_120000_abhaengige_kinder_ohne_kundennummer`; neu `App\Support\FamilienAlter`, `ArchivierteKundennummer`, `Family/AbhaengigesKindService`, `AbhaengigerKundeException`, Befehle `ErinnereKinderPortalVorbereitung`, `PruefeKinderMitKundennummer`, `StelleKindAufAbhaengigUm`; geaendert `Customer`, `CustomerFamilyRelation`, `Contract`, `CustomerNumberGenerator`, `CustomerAutoCreationService`, `FamilyRelationService`, `ApplyFamilyTransitions`, `PortalAccessService`, `DocumentIntakeService`, `AdminController`, `Admin\ContractController`, `CustomerFamilyRelationController`, `SmartDocumentUploadController`, `RegisteredUserController`, `SettingsController` + `UpdateSettingsRequest`, Views `customer_show`, `partials/family_relations`, `family_transitions`, `customers`, `settings`, `routes/web.php`, `routes/console.php`, `lang/ar.json`; Tests `AbhaengigeKinderTest` (neu), `CustomerFamilyRelationTest` (nachgezogen); `CLAUDE.md`.
- **Components Affected**: jede Kundenanlage, Vertragsanlage, Portal-Einladung, Registrierung, Familien-Registerkarte, Einstellungen, Planer.
- **Database Changes**: `customers.customer_number` nullbar, neue Spalte `customers.portal_vorbereitung_erinnert_at`, neue Tabelle `archivierte_kundennummern`. Bestandsdaten werden von der Migration NICHT veraendert.
- **API Changes**: Route `POST admin/customers/{id}/kundennummer-vergeben` (`admin.customer.kundennummer_vergeben`).
- **Potential Side Effects**: Das Selbststaendigkeitsalter steigt von 15 auf 16 - Kinder, die 15 sind, gelten wieder als abhaengig (Anzeige, Vererbung der Kontaktdaten). Neue Kinderakten erscheinen in Listen ohne Kundennummer. Ein Vertrag kann nicht mehr an einer Kinderakte angelegt werden.
- **Tests Performed**: `AbhaengigeKinderTest` 23 Faelle (20 davon rot auf dem alten Stand); volle Suite, PHPStan 0, Pint sauber.
- **Result**: KI-096 FIXED im Code; Bestand wartet auf `kunden:kinder-pruefen` + Freigabe.
## 08.10.2026 - Haushalt: Mitglieder, Hauptansprechpartner, Vertraege des Haushalts (PR-5b)

- **Task**: PR-5 des freigegebenen Dubletten-/Familien-Plans, zweiter Teil.
- **Files Changed**: Migration `2026_10_08_100000_haushalte`; neu `App\Models\Haushalt`, `App\Models\HaushaltMitglied`, `App\Services\Haushalt\HaushaltService`, `Admin\HaushaltController`, Befehl `haushalte:aus-beziehungen-bilden`, Views `admin/partials/haushalt`, `admin/partials/kundensuche_script` (aus `linked_customers` herausgeloest, jetzt fuer jede Karte); `Customer::haushaltMitgliedschaften()`; `AdminController::show`; `DuplicateDetectionService` (Mitbewohner sind keine Dublette); `routes/web.php`; Test `HaushaltTest`; `CLAUDE.md`, Wissensbasis.
- **Components Affected**: Kundenakte (Registerkarte "Familie"), Dubletten-Pruefung, Kunden-Zusammenfuehrung (generisch, UNIQUE verwirft doppelte Zeilen).
- **Database Changes**: neue Tabellen `haushalte`, `haushalt_mitglieder` (reversibel). Kein bestehender Datensatz wird geaendert; die Uebernahme aus "Gleicher Haushalt" ist ein eigener Befehl mit Probelauf.
- **API Changes**: `POST admin/customers/{id}/haushalt`, `POST admin/haushalte/{haushaltId}/mitglieder`, `POST admin/haushalt-mitglieder/{id}/austragen|hauptansprechpartner|beitragszahler` - alle Personalrollen, Zugriff auf jede beteiligte Akte geprueft.
- **Potential Side Effects**: Paare im selben aktuellen Haushalt verschwinden aus der Dubletten-Liste (nach dem Auszug erscheinen sie wieder).
- **Tests Performed**: `HaushaltTest` 10 Faelle (der Dubletten-Fall scheitert ohne die Aenderung im Abgleich, alle anderen ohne die neuen Tabellen); volle Suite 3482, 3477 gruen, 5 uebersprungen (OCR, lokal kein tesseract); PHPStan 0 Fehler, Pint sauber. Nicht im Browser angesehen.
- **Result**: gebaut.

## 08.10.2026 - Weitere Beziehungsarten: Lebenspartnerschaft, Lebensgefaehrten, Grosselternteil - Enkel (PR-5a)

- **Task**: PR-5 des freigegebenen Dubletten-/Familien-Plans, erster Teil (Beziehungsarten). Der Haushalt folgt als PR-5b.
- **Files Changed**: `CustomerRelationship` (neue Arten, `DIRECTED_TYPES`, `isDirected()`, Richtungstexte), `CustomerFamilyRelation` (Rollen `lebenspartner`, `partner`, `grossvater/grossmutter/grosselternteil`, `enkel/enkelin/enkelkind`, `GRANDCHILD_ROLES`, `GRANDPARENT_ROLES`, `PARTNER_ROLES`, `inverseRole`), `CustomerRelationshipService` (Abbildung Art <-> Rolle, Bestaetigt-Pruefung), `FamilyRelationService::overview` (Gruppen Enkel/Grosseltern, "Weitere" = Rest), `Admin\DuplicateController` (Richtung Pflicht bei beiden gerichteten Arten), Views `beziehung_festlegen`, `beziehung_festlegen_script`, `linked_customers`, `family_relations`; Rueckbau-Pruefung der Migration `2026_10_02_090000`; Tests `WeitereBeziehungsartenTest`, `KundenbeziehungenTest`; `CLAUDE.md`, Wissensbasis.
- **Components Affected**: "Beziehung festlegen" (Dubletten-Pruefung, Verwandte Kunden, Kundenakte), Registerkarte "Familie".
- **Database Changes**: keine Migration (`type`/`relationship_type` sind Zeichenketten). Der `down()` der Migration vom 02.10.2026 bricht jetzt bei jeder Art ab, die er nicht abbilden kann.
- **API Changes**: die Beziehungs-Endpunkte nehmen die drei neuen Arten an; `grosseltern_enkel` verlangt die Richtung wie `elternteil_kind`. Die Sammel-Aktion kennt keine gerichtete Art.
- **Potential Side Effects**: Familienkarte heisst "Partner/in" statt "Ehepartner/in" (umfasst jetzt alle Partnerrollen). Bestehende Daten werden nicht veraendert.
- **Tests Performed**: `WeitereBeziehungsartenTest` 9 Faelle (alle rot ohne den Fix); volle Suite 3472, 3467 gruen, 5 uebersprungen (OCR, lokal kein tesseract); PHPStan 0 Fehler, Pint sauber. Nicht im Browser angesehen.
- **Result**: gebaut.

## 08.10.2026 - Gemeinsam genutzte Kontaktdaten + Hausnummer einmal (PR-4, KI-069, KI-095)

- **Task**: PR-4 des freigegebenen Dubletten-Plans.
- **Files Changed**: neu `App\Support\Anschrift`, `App\Models\GeteilterKontaktwert`, Migration `2026_10_08_090000_geteilte_kontaktdaten`, Befehl `kunden:anschriften-pruefen` (`PruefeKundenAnschriften`); `Customer::fullAddress/householdKey`; `DuplicateDetectionService` (Blocking/Signale ohne markierte Werte, `gemeinsameWerte()`, `SIGNAL_ART`); `Admin\DuplicateController::geteiltMarkieren/geteiltAufheben`; `routes/web.php`; `admin/customer_duplicates.blade.php`; Tests `GeteilteKontaktdatenTest`, `tests/Unit/AnschriftTest.php`; `CLAUDE.md`, Wissensbasis.
- **Components Affected**: Dubletten-Pruefung, Anzeige der Anschrift ueberall, Haushalts-Schluessel.
- **Database Changes**: neue Tabelle `geteilte_kontaktdaten` (reversibel). Kein bestehender Datensatz wird geaendert.
- **API Changes**: `POST admin/customers/duplicates/geteilt` (customer_a, customer_b, art, notiz), `DELETE admin/customers/duplicates/geteilt/{id}` - beide nur admin/manager.
- **Potential Side Effects**: Anschriften mit doppelter Hausnummer erscheinen ueberall korrekt; "Straße"/"Str." gilt jetzt als dieselbe Anschrift, dadurch koennen in der Dubletten-Liste wenige NEUE Adress-Treffer auftauchen. Wird der APP_KEY gewechselt, greifen die Markierungen nicht mehr (Paare erscheinen wieder, nichts geht verloren).
- **Tests Performed**: `GeteilteKontaktdatenTest` 12 Faelle (9 rot ohne den Fix), `AnschriftTest` 6 Faelle; volle Suite, PHPStan, Pint (Ergebnis im PR).
- **Result**: KI-069 und KI-095 FIXED.

## 07.10.2026 - Merge-Vorschau: abweichende Angaben waehlen (PR-3c, KI-094)

- **Task**: PR-3c des freigegebenen Dubletten-Plans (Schritt 3, letzter Teil).
- **Files Changed**: `CustomerMergeService` (`STAMMDATEN`, `FELDGRUPPEN`, `abweichendeFelder()`, `applyFeldwahl()`, `merge(..., $feldwahl)`, keine Teil-Ergaenzung behaltener Gruppen); `CustomerMergeUndoService` (uebernommene Werte zurueck); `Admin\DuplicateController::mergeForm/mergeCustomers`; `admin/customer_merge.blade.php` (Abschnitt "Abweichende Angaben", Auswahl per Suche laedt die Vorschau fuer genau dieses Paar, veraltete Texte "geloescht"/"nicht rueckgaengig" korrigiert); neu `tests/Feature/MergeFeldwahlTest.php`; `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`.
- **Components Affected**: Kunden-Zusammenfuehrung (Einzel-Merge; Sammel-Merge behaelt den Hauptkunden, mischt aber keine Anschriften mehr).
- **Database Changes**: keine (Protokoll bekommt den Schluessel `uebernommen`).
- **API Changes**: `POST admin/customers/{id}/merge` nimmt `feldwahl[<gruppe>]=haupt|duplikat`.
- **Potential Side Effects**: Weicht die Anschrift ab und bleibt der Hauptkunde, wird sie nicht mehr aus der anderen ergaenzt - einzelne Teilfelder koennen deshalb leer bleiben, wo frueher ein falscher Wert stand.
- **Tests Performed**: `MergeFeldwahlTest` 10 Faelle (9 rot ohne den Fix). Volle Suite 3442, 3437 gruen, 5 uebersprungen (OCR, tesseract lokal nicht installiert). PHPStan 0 Fehler, Pint sauber. Nicht im Browser angesehen.
- **Result**: KI-094 FIXED; Schritt 3 des Plans abgeschlossen.

## 07.10.2026 - NAFI-Kfz-Antrag: Vertrag wird wieder angelegt (KI-093)

- **Task**: Betreiber-Meldung 07.10.2026 - beim Kfz-Antrag (andsafe, NAFI) erschienen im Eingang nur die Kundendaten, kein Vertrag.
- **Files Changed**: `NafiKfzAntragParser` (Versicherer hinter der Tarifkennung, Leistung "(kw/ps/ccm)", TSN/Typ), `tests/Feature/Ai/NafiKfzAntragParserTest.php`, `CLAUDE.md`, `KNOWN_ISSUES.md`.
- **Components Affected**: Dokumenten-Eingang (Kfz-Antraege aus NAFI).
- **Database Changes**: keine.
- **API Changes**: keine.
- **Potential Side Effects**: Antraege, deren Versicherer vorher leer blieb, legen jetzt einen Vertrag (Stufe antrag) an. Bereits hochgeladene Dokumente aendern sich erst bei erneuter Analyse.
- **Tests Performed**: `NafiKfzAntragParserTest` 8 Faelle (3 neu, rot ohne den Fix); volle Suite, PHPStan, Pint.
- **Result**: KI-093 FIXED.

## 04.10.2026 - Zusammenfuehrung rueckgaengig machen, Abschluss nach 30 Tagen (KI-064, Teil 2)

- **Task**: PR-3b des freigegebenen Dubletten-Plans (Schritt 3). Die Feldwahl in der Vorschau folgt als PR-3c.
- **Files Changed**: neu `CustomerMergeUndoService`, neu Befehl `CloseCustomerMerges` (`kunden:zusammenfuehrungen-abschliessen`, Planer 05:45); `CustomerMerge` (`RUECKGAENGIG_TAGE`); `CustomerMergeService` (Protokoll merkt `verlierer_war_aktiv`); `Customer::mitArchiv()` typisiert; `Admin\DuplicateController::undoMerge` + Route `admin.customer.merge.undo` (role:admin); `AdminController::customerShow` + `admin/customer_show.blade.php` (Karte "In diese Akte zusammengefuehrt"); neu `tests/Feature/MergeRueckgaengigTest.php`; `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`, `ROUTES_INVENTORY.md` (per Skript).
- **Components Affected**: Kundenakte (nur admin), Kunden-Zusammenfuehrung, Planer.
- **Database Changes**: keine.
- **API Changes**: neue Route `POST admin/customers/zusammenfuehrungen/{merge}/rueckgaengig`.
- **Potential Side Effects**: Nach 30 Tagen werden Stammdaten und Protokoll archivierter Akten geleert - ab dann ist eine Zusammenfuehrung endgueltig. Was nach dem Merge am Hauptkunden neu entstand, bleibt dort auch nach dem Rueckgaengigmachen.
- **Tests Performed**: `MergeRueckgaengigTest` 9 Faelle. Volle Suite 3390, 3385 gruen, 5 uebersprungen (OCR, tesseract lokal nicht installiert). PHPStan 0 Fehler, Pint sauber.
- **Result**: KI-064 FIXED.
## 07.10.2026 - E-Signatur Teil B: interne Unterschrift (Meine Unterschrift, Handy-QR, Zwischenstand)

- **Task**: Betreiber-Auftrag 04./07.10.2026 Teil B - ein Mitarbeiter/Geschaeftsfuehrer unterschreibt selbst, bevor das Dokument an den Kunden geht; Entscheidungen 07.10.2026 (2FA Pflicht, 4-h-Fenster je Sitzung/Geraet, Bestaetigung je Dokument; Upload nur Personal mit 2FA und Admin-Glocke; Handy-QR 10 Min einmal).
- **Files Changed**: Migration `2026_10_07_100000_interne_unterschrift`; neu `UserSignature`, `SignatureHandoff`, `SignatureInternalSigning`, `InternalSigningService`, `UserSignatureService`, `InterneFreigabe`, `SignatureHandoffService`, `Admin\InternalSignatureController`, `SignatureHandoffController`, `InterneUnterschriftException`, Views `admin/signatures/my_signature`, `admin/signatures/partials/intern_dialog`, `signature/handoff`, `public/js/unterschrift-pad.js`; geaendert `SignedPdfBuilder` (Basis = Zwischenstand, Protokoll "Interne Unterschriften"), `SignedPdfVerifier`/`SignatureQualityGate` (Feldauswahl, Warnung > 5 s), `PdfStamper` (eindeutige Bildnamen, KI-092), `SignatureRequestService` (Feld `intern`, Versand wartet/abgeschlossen), `SignaturePageRenderer`, `SignatureSigningController::document`, `SignatureRequestPolicy`, `Admin\SignatureController`, `EmployeeController` + `employee_edit`, `TwoFactorService::markVerified`, `Bildfreistellung::tinteFreistellen`, `Unterschriftsbild::ausZeichnung`, Editor/Detailseite/Liste, `routes/web.php`, `CLAUDE.md`.
- **Components Affected**: Signatur-Editor, Versand, Unterzeichner-Ansicht (sieht die Fassung mit interner Unterschrift), Abschluss-PDF und Protokoll, Mitarbeiterverwaltung, Profil.
- **Database Changes**: 3 neue Tabellen, Spalten an `users`, `signature_fields`, `signature_requests` - rein additiv.
- **API Changes**: Routen `admin.meine_unterschrift*`, `admin.signatures.internal.sign`, `admin.signatures.internal.reset`, `signature.handoff.show/.store` (oeffentlich, Token).
- **Potential Side Effects**: Bildnamen im PDF heissen jetzt `D24Sig<obj>` statt `D24Sig<Seite>x<n>` (Diagnose/Selbsttest lesen die Namen aus dem Stempler, nicht fest). Ein Versand mit offener interner Unterschrift eines Kollegen bleibt Entwurf und laeuft danach automatisch. Admins duerfen von sich aus intern unterschreiben.
- **Tests Performed**: `InterneUnterschriftTest` (21 Faelle); volle Suite, PHPStan 0, Pint sauber; Headless-Chromium: Profil zeichnen + Code, Editor-Karte, Pruefdialog, Unterschreiben-und-senden, Zwischenstand-Vorschau, Touch-Zeichnen am iPhone-Viewport (kein seitlicher Bildlauf), Handy-Seite.
- **Result**: Teil B fertig; KI-092 FIXED; KI-090 Warnung eingebaut (weiter OPEN).

---

## 04.10.2026 - E-Signatur: Qualitaetsgate, Testmatrix, Eingangspruefung (Audit Teil A, KI-080..091)

- **Task**: Betreiber-Auftrag 04.10.2026 Teil A - "keine Unterschrift darf je wieder erfasst, aber unsichtbar sein, ohne dass wir es wissen".
- **Files Changed**: neu `SignatureQualityGate`, `PdfEingangspruefung`, `CheckSignatureQuality` (`signaturen:qualitaet-pruefen`), `Admin\SignatureQualityController` + `admin/signatures/quality.blade.php`, `SignaturQualitaetMail` + `emails/signatur_qualitaet.blade.php`, Migration `2026_10_04_120000_signatur_qualitaetspruefung`; geaendert `SignedPdfVerifier` (alle Feldarten, poppler, qpdf), `SignatureSigningService` (Gate, Dauer, Link-Frist nach Abschluss), `SignedPdfRegenerator`, `SignatureRequestService` (Eingangspruefung, Gate vor Versand, Feldbezug), `SignedPdfBuilder` (Umlaute, volle Texte, Upload-Hash), `PdfStamper` (Protokoll-Umbruch, Mehrseitigkeit, Sichtbereich), `PdfDocument`/`PdfPage` (CropBox), `FeldGeometrie`, `SignaturePageRenderer`/`PdfSichtbarkeit` (-cropbox), `SignatureDiagnostics` (offene Vorgaenge simulieren), `CompanySignatureAssetService` (zu helle Bilder), `SignatureSigningController` (410 nach Frist), `Admin\SignatureController` (Original-Download protokolliert), `SystemHealthService`, `routes/web.php`, `routes/console.php`, `config/services.php`, `lang/de/signing.php`, CI (`qpdf`), `docs/AUDIT_2026-10-04_SIGNATUR.md`, `docs/TESTUMGEBUNG.md`, `scripts/testumgebung-pruefen.sh`; Tests `SignaturQualitaetsmatrixTest`, `SignaturQualitaetsgateTest`, `ProtokollUmbruchTest`, `tests/Support/SignaturPdfFixtures.php`.
- **Components Affected**: Signatur-Upload, Versand, Abschluss, Neu-Erzeugen, Unterzeichner-Link, Systemzustand, Planer.
- **Database Changes**: `signature_requests` + `feld_bezug` (Default `mediabox` = Bestand), `upload_original_path`, `upload_original_hash`, `quality_status` (Index), `quality_checked_at`, `quality_findings`, `render_ms`. Rein additiv.
- **API Changes**: neue Routen `admin.signatures.quality`, `.quality.check`, `.quality.regenerate` (nur admin).
- **Potential Side Effects**: Versand wird abgelehnt, wenn eine bereits gesetzte Unternehmenssignatur im Bild nicht sichtbar waere. Beschaedigte Uploads werden von qpdf neu geschrieben (Basis-Hash != Upload-Hash, beide im Protokoll). Der Unterzeichner-Link liest das fertige Dokument nur noch 7 Tage. Ohne qpdf auf dem Server entfaellt nur die Strukturpruefung.
- **Tests Performed**: neue Tests 21 Faelle; volle Suite gruen, 0 uebersprungen; PHPStan 0, Pint sauber. Messung (Median 3 Laeufe): Abschluss 1 Seite 28 -> 108 ms, 12 Seiten 108 -> 1079 ms.
- **Result**: KI-080..088 FIXED; KI-089..091 OPEN (dokumentiert).

---

## 04.10.2026 - Zusammenfuehren archiviert statt zu loeschen, alte Kundennummer bleibt auffindbar (KI-064, Teil 1)

- **Task**: PR-3a des freigegebenen Dubletten-Plans (Schritt 3). Rueckgaengig und Feldwahl folgen als PR-3b.
- **Files Changed**: Migration `2026_10_04_090000_kunden_archiv_statt_loeschen_beim_zusammenfuehren`; `Customer` (globaler Scope, `mitArchiv()`, `aufgegangenIn()`, Alias in `scopeSearch`); neu `CustomerMerge`; `CustomerMergeService` (archivieren statt loeschen, Protokoll, Ketten umhaengen, Verlierer-Konto stilllegen statt loeschen); `CustomerDeletionService` (Huellen + Konten mitloeschen); `CustomerNumberGenerator` (archivierte Nummern belegt); `AdminController::customerShow` (Weiterleitung); neu `tests/Feature/MergeArchivTest.php`; `CustomerMergeServiceTest`, `CustomerMergeDataPreservationTest` nachgezogen; `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`, `DATABASE_MAP.md`.
- **Components Affected**: Einzel-, Sammel- und Ein-Klick-Merge, Kundensuche, Kundenakte (alte Links), Kundennummernvergabe, Kundenloeschung/Purge.
- **Database Changes**: `customers.merged_into_id` (FK auf customers, cascadeOnDelete), `customers.archived_at` (Index); neue Tabelle `customer_merges`. `down()` bricht ab, solange archivierte Akten existieren.
- **API Changes**: `Customer`-Abfragen liefern archivierte Akten nicht mehr (globaler Scope); `Customer::mitArchiv()` schliesst sie ein.
- **Potential Side Effects**: Der unterlegene Portalzugang bleibt (stillgelegt) bestehen und belegt seine Login-Adresse weiter. Huellen und das Protokoll tragen Kundendaten, bis der Hauptkunde geloescht wird - die Aufbewahrungsfrist regelt PR-3b.
- **Tests Performed**: `MergeArchivTest` 8 Faelle. Volle Suite 3381, 3376 gruen, 5 uebersprungen (OCR, tesseract lokal nicht installiert). PHPStan 0 Fehler, Pint sauber.
- **Result**: KI-064 IN_PROGRESS (Archiv, Alias, Protokoll fertig).

---

## 03.10.2026 - Merge-Sperren: zwei Portalzugaenge, Familienrollen, Sammel-Merge nur "sicher" (KI-065/066/068)

- **Task**: PR-2 des freigegebenen Dubletten-Plans (Schritt 3, erster Teil).
- **Files Changed**: `CustomerMergeService` (`mergeBlockers()`, `hasActivePortalAccess()`, `merge(..., $uebersteuertMit)`, `mergeFamilyRelations()`, unterlegener aktiver Zugang wird deaktiviert statt geloescht), neu `MergeBlockedException`; `Admin\DuplicateController` (Einzel-Merge und Formular lesen `mergeBlockers()`, Sammel-Merge nur `sicher` ohne Sperre); `admin/customer_merge.blade.php` ("Zusammenfuehren gesperrt"); neu `tests/Feature/MergeSperrenTest.php`; `DuplicateBulkMergeTest`, `CustomerMergeDataPreservationTest`, `DublettenFamilieTest` nachgezogen (Sammel-Merge braucht jetzt gleiches Geburtsdatum); `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`.
- **Components Affected**: Einzel-, Sammel- und Ein-Klick-Merge.
- **Database Changes**: keine.
- **API Changes**: `CustomerMergeService::merge()` wirft `MergeBlockedException`, wenn Sperrgruende bestehen und keine Begruendung uebergeben wird.
- **Potential Side Effects**: Paare mit gleichem Namen OHNE Geburtsdatum sind nicht mehr sammel-zusammenfuehrbar - sie laufen einzeln ueber "Pruefen & zusammenfuehren".
- **Tests Performed**: `MergeSperrenTest` 8 Faelle; ohne Fix 7 rot (der achte belegt den Fehlbefund KI-067). Volle Suite 3373, 3368 gruen, 5 uebersprungen (OCR, tesseract lokal nicht installiert). PHPStan 0 Fehler, Pint sauber.
- **Result**: KI-065, KI-066, KI-068 FIXED; KI-067 WONT_FIX (Fehlbefund).

---

## 03.10.2026 - Dubletten: Familienmitglieder nie als "sicher", nie per Ein-Klick zusammengefuehrt (KI-063)

- **Task**: Betreiber-Auftrag "Moegliche Dubletten / Verwandte Kunden / Beziehung festlegen", Schritt 1 (Bestandsaufnahme, Befunde KI-063..068) und Schritt 2 Teil 1 (PR-1 des freigegebenen Plans). Anlass: Vater und Sohn Saleh als "44 % · ✓ sicher".
- **Files Changed**: `DuplicateDetectionService` (`classify()`, `identityConflicts()`, Familienrollen-Paare ausgeschlossen, Sortierung nach Klasse), `Admin\DuplicateController` (alle drei Merge-Wege lesen die Klasse; Gruppenpruefung; Uebersteuern mit Begruendung), `admin/customer_duplicates.blade.php`, `admin/customer_merge.blade.php`; neu `tests/Feature/DublettenFamilieTest.php`; `DuplicateBulkMergeTest` (sicheres Paar braucht jetzt gleiches Geburtsdatum); `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`.
- **Components Affected**: Dubletten-Seite, "Alle sicheren zusammenfuehren", Sammel-Merge, Einzel-Merge.
- **Database Changes**: keine. **API Changes**: `POST /admin/customers/{id}/merge` nimmt bei Widerspruch zusaetzlich `konflikt_bestaetigt` + `konflikt_begruendung`.
- **Potential Side Effects**: "Alle sicheren zusammenfuehren" erfasst deutlich weniger Paare - nur noch gleicher Name UND gleiches Geburtsdatum (vorher genuegte z. B. gleiche IBAN/E-Mail). Paare mit Widerspruch verschwinden nicht, sie stehen als "Moegliche Familie" am Ende der Liste. Der Score bleibt als Sortierzahl.
- **Tests Performed**: `DublettenFamilieTest` 10 Faelle; ohne Fix 5 rot (die uebrigen nutzen die neue Schnittstelle). Volle Suite 3349 gruen, 5 uebersprungen (OCR, tesseract lokal nicht installiert; CI hat es). PHPStan 0 Fehler, Pint sauber. Im Browser (Headless-Chromium, 1280 px und 390 px) nachgesehen: Familien-Karte ohne Prozent/"sicher"/Merge-Knopf, Merge-Formular mit Widerspruch und Uebersteuern, kein waagerechter Bildlauf, keine JS-Fehler.
- **Result**: KI-063 FIXED; KI-064..068 erfasst (OPEN, Folge-PRs).

---

## 02.10.2026 - Antrag auf Familienversicherung: Mitglied, Partner und Kinder (KI-053, KI-054)

- **Task**: Betreiber-Auftrag mit zwei echten PDF (ausgefuellter Antrag + Blankoformular): "erkenne diese Art von Familien-Antraegen, damit das System beim Hochladen den Antragsteller, die Ehefrau und die Kinder erkennt und sie automatisch unter der Akte des Antragstellers anlegt."
- **Files Changed**: `FamilienversicherungParser` (zweite Bauform: KKH-Vordruck 0765), `GeburtsurkundeParser` (Erkennung verlangt jetzt einen Standesamts-Beleg), `LiestSpalten` (neuer Baustein `zellenDerZeile`, `spaltenAus` nutzt ihn), `DocumentIntakeService::linkFamilienversicherungAngehoerige()`, `SmartDocumentUploadController::createCustomersFromPersons` (Paarung Person<->Kunde + Aufruf der Rollen-Verknuepfung), `ClaudeDocumentAiProvider` (Prompt-Absatz), `DocumentAnalyzer::hasAnyPersonField` (versteht den Pseudo-Namen `personen`); neu `tests/Feature/Ai/FamilienversicherungFaveParserTest.php` (20 Faelle), neu `tests/Feature/FamilienversicherungAnlageTest.php` (7 Faelle); `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`.
- **Components Affected**: Dokumenten-Eingang (Typ-Erkennung, Mehrpersonen-Anlage "Kunden anlegen", Review-Modal), Familienbeziehungen (`customer_family_relations`, `customer_relationships`), KI-Eskalation, Geburtsurkunden-Erkennung.
- **Database Changes**: keine. Es entstehen Zeilen in den vorhandenen Beziehungstabellen.
- **API Changes**: keine. `POST /admin/documents/{id}/create-customers-from-persons` unveraendert; `linked` zaehlt bei einem Familienversicherungs-Antrag die ueber die ROLLE verknuepften Angehoerigen statt der Namensgleichen.
- **Potential Side Effects**: Der `GeburtsurkundeParser` loest nicht mehr aus, wenn das Wort "Geburtsurkunde" nur im Kleingedruckten steht - ein echter Standesamts-Vordruck traegt immer Standesamt/Urkundsperson/Registernummer. Ein Foto einer Urkunde, auf dem ALLE diese Worte unlesbar sind, laeuft jetzt in die KI-Eskalation statt in eine halbe Erkennung. Die aeltere Bauform des Familienversicherungs-Fragebogens ist unberuehrt (eigener Test).
- **Tests Performed**: An der ECHTEN PDF-Textebene gemessen (pdftotext -layout, beide Dateien). Ausgangszustand belegt: die Kette lieferte `geburtsurkunde` mit dem VORNAMEN DER EHEFRAU als "Kind". Gegenprobe ohne den Fix: 22 von 24 Faellen rot. Danach alle 27 gruen; Waechter-Test fuehrt die echte Kette AUS DEM CONTAINER. Volle Suite gruen; `pint --test` sauber; PHPStan Stufe 5 ohne neuen Baseline-Eintrag.
- **Result**: KI-053 FIXED, KI-054 FIXED.

---

## 03.10.2026 - E-Signatur Phase 0: Unterschriften sichtbar, Selbsttest, Neuerzeugung (KI-055..058, 061, 062)

- **Task**: Betreiber-Auftrag Phase 0 "Signaturen fehlen im fertigen PDF". Grundlage: Ausgabe von `signaturen:diagnose` auf dem Server (17 geprueft, 11 betroffen; Ursachen U11 8x, U1 6x, U2 1x; poppler "XObject 'D24Sig1x0' is unknown"; `--zeichen`: 0 von 1424 Namen ausserhalb WinAnsi).
- **Files Changed**: `PdfStamper` (Ressourcen per Referenz KI-062, indirektes /Contents KI-056, Farbbild + /SMask KI-055, `platzierteBilder()`), `PdfStamp` (`freistellen`), neu `App\Support\Bildfreistellung`, neu `App\Support\FeldGeometrie`, `SignedPdfBuilder` (eine Umrechnung, Firmenbild freigestellt, Protokollzeile "Neu erzeugt"), neu `PdfSichtbarkeit` (aus der Diagnose herausgeloest), neu `SignedPdfVerifier`, neu `SignedPdfRegenerator`, `SignatureSigningService` (Selbsttest vor Abschluss, beide Hashes im Ereignis), `SignatureStatus::COMPLETION_FAILED`, `SignaturePageRenderer` (KI-057), `SignatureDiagnostics` (Ursachen nur fuer unsichtbare Felder, sonst Risiken), `SignatureRequestPolicy::regenerate`, Route `admin.signatures.regenerate`, `admin/signatures/show.blade.php`, `SignatureEvent` (`pdf_regenerated`), neu `signaturen:neu-erzeugen`; Tests neu `SignaturPdfSichtbarkeitTest` (10), `tests/Unit/BildfreistellungTest.php` (5), umgebaut `SignaturDiagnoseTest` (9); `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`, `BACKEND_MAP.md`.
- **Components Affected**: Abschluss einer Signaturanfrage, fertiges PDF, Vorschau, Detailseite (Fehlerzustand), Uebersicht (Reiter "In Bearbeitung" enthaelt den neuen Zustand).
- **Database Changes**: keine Migration. Neuer Statuswert `completion_failed` in der bestehenden String-Spalte.
- **API Changes**: neue Route POST `/admin/signaturen/{id}/neu-erzeugen`.
- **Potential Side Effects**: Firmenbilder mit weissem Grund erscheinen freigestellt (gewollt). Neue PDF sind etwas groesser (Farbbild statt 1x1-Flaeche), aber kleiner als vorher bei grossen Stempeln (Verkleinern auf 300 dpi). Ein Abschluss kann jetzt sichtbar scheitern statt still ein unbrauchbares Dokument zu liefern. Bestand wird NICHT automatisch geaendert - erst `signaturen:neu-erzeugen --alle --ausfuehren`; das alte PDF bleibt liegen.
- **Tests Performed**: Gegenprobe mit dem alten Stempler: 4 von 10 neuen Faellen rot (Ressourcen-Referenz, indirektes /Contents, Stempel farbig, nur Stempel). Ergebnis-PDF gerendert und angesehen (Unterschrift, roter Stempel, Formularlinie unter dem freigestellten Stempel sichtbar). Volle Suite 3355/3355 gruen, 0 uebersprungen; `composer stan` 0 Fehler; `composer lint` gruen.
- **Result**: KI-055, KI-056, KI-057, KI-058, KI-061, KI-062 FIXED. KI-059/060 bleiben OPEN (Verdacht; auf dem Server nicht beobachtet: keine Fortschreibungen, Generation 0).

---

## 02.10.2026 - E-Signatur: Diagnosebefehl `signaturen:diagnose` (KI-055..061 erfasst)

- **Task**: Betreiber-Meldung "Unterschriften erscheinen nicht im fertigen PDF" (Kunde UND Firmenstempel, Beispiel 9982d7a2-...). Betreiber-Vorgabe: VOR jedem Fix einen Diagnosebefehl bauen, auf der gemeldeten Anfrage laufen lassen und alle betroffenen Anfragen mit Ursache listen.
- **Files Changed**: neu `app/Services/Signature/SignatureDiagnostics.php`, neu `app/Console/Commands/DiagnoseSignatures.php`, `app/Services/Pdf/PdfDocument.php` (drei LESENDE Hilfsmethoden: `objectVersions`, `objectStreamMembers`, `headerOffset`), neu `tests/Feature/SignaturDiagnoseTest.php` (7 Faelle); `CLAUDE.md`, `KNOWN_ISSUES.md`, `FEATURE_MAP.md`, `BACKEND_MAP.md`.
- **Components Affected**: keine Laufzeitkomponente - der Befehl ist streng lesend und wird von keiner Route und keinem Planer aufgerufen.
- **Database Changes**: keine. **API Changes**: keine (ein neuer Artisan-Befehl).
- **Potential Side Effects**: keine im Betrieb. Der Bildvergleich rendert mit pdftoppm in ein Temp-Verzeichnis und loescht es.
- **Tests Performed**: 7 neue Faelle (sauber -> sichtbar ohne Ursache; deckendes Logo -> U1; indirektes /Contents -> U2; fehlendes PDF -> Nachbau im Speicher, nichts gespeichert; Befehl veraendert weder Dateien noch Ereignisse noch die Zeile und nennt keine Personendaten; Bestandslauf listet nur Betroffene; WinAnsi-Pruefung nennt Zeichen, nie Namen). Volle Suite 3338/3338 gruen, 0 uebersprungen, `composer stan` 0 Fehler, `composer lint` gruen.
- **Nachtrag 03.10.2026 (CI rot im MySQL-Job)**: dort fehlte poppler - der Job installiert jetzt dieselben Pakete wie der SQLite-Job (`deploy.yml`, `docs/TESTUMGEBUNG.md`). Dabei aufgefallen: ohne `pdftoppm` wertete der Befehl die "nicht gefunden"-Meldung als Ursache U11 und fuehrte JEDE Anfrage als betroffen. U11 zaehlt jetzt nur bei tatsaechlich gerenderter Seite, sonst "nicht_pruefbar" + Hinweis (Test `test_ohne_pdftoppm_ist_nichts_pruefbar_aber_nichts_beschuldigt`, scheitert ohne die Aenderung).
- **Result**: Ursachen KI-055 (Firmenbild) und KI-056 (indirektes /Contents) am echten Ablauf belegt; KI-057..061 erfasst. Fix bewusst NICHT in diesem PR - erst die Ausgabe vom Server.

---

## 02.10.2026 - Namenspartikel an den Nachnamen, Wissensbasis konfliktfest (KI-051, KI-052)

- **Task**: Betreiber-Auftrag: "loese das Problem der arabischen Namen" und "loese, dass sich die Datei nicht mehr zusammenfuehren laesst - das war vorher nicht so".
- **Files Changed**: neu `app/Support/PersonenName.php`, neu `tests/Unit/PersonenNameTest.php` (19 Faelle); `ValidatesExtractedFields::validatedPerson()` (Regel eingehaengt); neu `.gitattributes`, neu `tests/Feature/WissensbasisRegisterTest.php` (5 Faelle); `GehaltsabrechnungParserTest` (Erwartung auf das richtige Ergebnis nachgezogen); `CLAUDE.md`, `KNOWN_ISSUES.md`.
- **Components Affected**: JEDE Quelle von Personendaten - 23 Vorlagen-Parser, KI-Antwort, OCR-Heuristik, Mehrpersonen-Liste. Zusammenfuehren von Zweigen.
- **Database Changes**: keine. Bestandsdaten werden NICHT nachtraeglich umgeschrieben - die Regel wirkt ab der naechsten Analyse.
- **API Changes**: keine.
- **Potential Side Effects**: Neu analysierte Dokumente liefern fuer Namen mit Partikel einen anderen (richtigen) Schnitt als frueher. Fuer den Kundenabgleich ist das unkritisch, weil dort ueber Namensteile verglichen wird; Altbestand bleibt unveraendert. `merge=union` gilt nur fuer die zwei Protokolldateien.
- **Tests Performed**: 19 Unit-Faelle inkl. der Gegenproben ("Al Pacino" bleibt, "abdul" wird nicht angefasst); durch die ECHTE Parser-Kette geprueft ("Yusuf Al Rahman" -> Yusuf / Al Rahman). union-Merge am Versuchsaufbau nachgestellt (zwei Zweige, beide Eintraege erhalten, kein Konflikt). Mutationsprobe am Waechter: doppelte Kennung -> 2 von 5 Faellen rot. Volle Suite gruen; `pint --test` sauber; PHPStan Stufe 5: 0 Fehler.
- **Result**: KI-051 FIXED, KI-052 FIXED.

---

## 02.10.2026 - Krankenkassen-Bestaetigung: der Empfaenger ist der Arbeitgeber (KI-050)

- **Task**: Betreiber-Meldung mit einem echten Schreiben einer gesetzlichen Krankenkasse ("Bestaetigung: <Name> ist bei uns versichert"): "erkenne die Datei, damit das System sie erkennt".
- **Files Changed**: neu `app/Services/Ai/TemplateParsers/MitgliedsbescheinigungParser.php`, neu `app/Services/Ai/Concerns/LiestSpalten.php`; `GehaltsabrechnungParser` (nutzt den gemeinsamen Baustein statt einer privaten Kopie), `Document::AI_TYPES` (neuer Typ `mitgliedsbescheinigung`), `AppServiceProvider` (Registrierung vor den Beitritts-Formularen), `ClaudeDocumentAiProvider` (Prompt-Absatz); neu `tests/Feature/Ai/MitgliedsbescheinigungParserTest.php` (13 Faelle); `phpstan-baseline.neon` (3 Muster nachgezogen, KEIN neuer Eintrag).
- **Components Affected**: Dokumenten-Eingang (Typ-Erkennung, Kunden-Zuordnung, Review-Modal Gruppe "Arbeitgeber"), KI-Eskalation, Entgeltabrechnungs-Parser (nur Umbau, Verhalten unveraendert).
- **Database Changes**: keine. `customers.employer_name`/`employer_address` bestehen seit dem Arbeitsvertrag-Parser.
- **API Changes**: keine.
- **Potential Side Effects**: Ein neuer Dokumenttyp erscheint in der Typ-Liste. Schreiben, die bisher "Sonstiges" waren und zur KI gingen, werden jetzt gratis gelesen - das spart je Dokument einen KI-Aufruf. Der Typ ist bewusst NICHT in `NEW_BUSINESS_TYPES`: sonst entstuende ein zweiter Kranken-Vertrag fuer dieselbe Mitgliedschaft.
- **Tests Performed**: Am ECHTEN Schreiben gemessen - vorher kein Parser-Treffer und die Service-Adresse der Kasse als Kunden-E-Mail, nachher Name, Geburtsdatum, Geschlecht, Kasse, RVNR, Versicherungsbeginn und Arbeitgeber samt Anschrift; beide Wege (Foto/Tesseract und PDF-Textebene mit geteilten Zeilen) liefern dasselbe. Gegenprobe: verlesene RVNR wird verworfen. Mutationsprobe: ohne Registrierung bzw. ohne Typ scheitern die beiden Waechter-Tests. Volle Suite 3230/3230 gruen, 0 uebersprungen; `pint --test` sauber; PHPStan Stufe 5: 0 Fehler.
- **Result**: KI-050 IMPLEMENTED.

---

## 01.10.2026 - Kundenbeziehungen: "Beziehung festlegen" statt nur "Ehepaar"

- **Task**: Betreiber-Auftrag: in der Dubletten-Pruefung gab es nur "Ehepaar" und "Kein Duplikat"; Vater/Sohn, Geschwister, Nachbarn, Haushalt gingen verloren. Allgemeine Beziehung mit Art und (bei Elternteil-Kind) Richtung, Abschnitt "Verknuepfte Kunden" in der Kundenakte, Gleichlauf mit der Registerkarte "Familie".
- **Files Changed**: Migration `2026_10_02_090000_beziehungsarten_an_customer_relationships`; `CustomerRelationship` (Arten, Guard, Vorschlag); neu `app/Services/Relationships/CustomerRelationshipService.php`; `FamilyRelationService` (Gleichlauf statt `exemptFromDuplicates`), `CustomerFamilyRelation` (`duplicateExemptionType` entfernt); `DocumentIntakeService` (3 Stellen -> `markRelatedUnconfirmed`); `CustomerMergeService` (Art + Richtung beim Umhaengen); `DuplicateDetectionService` (Anzeige-Art bei mehreren Zeilen); `Admin\DuplicateController`, `AdminController::customerShow`; Routen `customers.relationships.confirm`, `customer.relationships.store`; Views `customer_duplicates`, `customer_relationships`, `customer_show`, neu `partials/beziehung_festlegen(_script)`, `partials/linked_customers`; Tests neu `KundenbeziehungenTest`, nachgezogen 5 Testdateien (alte Artnamen).
- **Components Affected**: Dubletten-Pruefung, Verwandte Kunden, Kundenakte, Registerkarte Familie, Dokumenten-Eingang (Familien-Verknuepfung), Kunden-Zusammenfuehrung.
- **Database Changes**: `customer_relationships.parent_customer_id` (FK, nullable); UNIQUE (a, b) -> (a, b, type); Daten: spouse->ehepartner (ohne Rolle), household->gleicher_haushalt, family->aus Familienrollen abgeleitet sonst sonstige_verwandte. Vor Produktion: Backup + Probelauf auf Kopie.
- **API Changes**: keine (zwei neue Admin-POST-Routen).
- **Potential Side Effects**: Aenderungen in der Registerkarte "Familie" aendern jetzt die Art in `customer_relationships` mit (und umgekehrt). "Kein Duplikat" ueberschreibt keine vorhandene Beziehung mehr. Dokumenten-Eingang ueberschreibt keine Familienart mehr (frueher: Ehepaar -> family). Altbestand-Ehepaare erscheinen als "unbestaetigt" bis zur Pruefung.
- **Tests Performed**: neu `KundenbeziehungenTest` (25 Faelle), 5 Testdateien auf die neuen Artnamen nachgezogen; volle Suite 3236 gruen, 5 uebersprungen (OCR - tesseract/poppler fehlen in der Arbeitsumgebung), 1 rot und VORBESTEHEND (`ReportsDashboardTest::test_verlaengerung_ist_ablauf_im_zeitraum_ohne_kuendigung` scheitert auch auf dem unveraenderten Basis-Commit 8d16b84 - Datum "Monatsanfang + 2 Tage" liegt am 1./2. eines Monats in der Zukunft); `composer stan` 0 Fehler, `composer lint` sauber. Migration real auf einer Wegwerf-SQLite mit Altbestand (spouse/family/household/not_duplicate + Familienrollen): Zaehlung auf der Konsole, Rueckbau verweigert ("1 Paar(e) mit mehreren Beziehungsarten"), Migration bleibt angewendet. Browser (Chromium headless): Dialog, Elternteil-Vorschlag (aelterer vorausgewaehlt), Sammelaktion, Filter "Ehepaar (unbestaetigt)" + Bestaetigen, Kundenakte mit Sofort-Suche, Telefonbreite ohne waagerechten Ueberlauf, keine JS-Fehler. Dabei gefunden und behoben: "Verwandte Kunden" lud ab zwei Zeilen Vertraege nach (Lazy-Loading-Sperre -> 500) - eigener Test, scheitert ohne den Fix.
- **Nachtrag (Merge mit main, 02.10.2026)**: den datumsabhaengigen `ReportsDashboardTest` hatte dieser PR zunaechst selbst repariert; PR #365 hat ihn parallel als KI-048 behoben - uebernommen wird dessen Fassung. Der Befund der Dubletten-Seite heisst KI-049 (KI-046/047 waren in #365 vergeben). Die Migration liegt jetzt auf `2026_10_02_090000_...` - #365 brachte eine Migration mit identischem Zeitstempel `2026_10_01_100000`; die Reihenfolge haette am Dateinamen gehangen. Sie ist noch nirgends gelaufen, die Umbenennung ist also gefahrlos.
- **Result**: IMPLEMENTED.

---

## 01.10.2026 - KFZ Phase 1: SF-Sondereinstufung mit Bezugsfahrzeug (KI-046)

- **Task**: Betreiber-Auftrag KFZ-Modul, Phase 1: der Erstwagen einer Zweitwagen-/Drittwagen-/Familien-Einstufung wird strukturiert und verknuepft erfasst statt zweckentfremdet in der Vorversicherung.
- **Files Changed**: Migration `2026_10_01_100000_create_vehicle_sf_references`; neu `config/kfz_rules.php`, `app/Models/VehicleSfReference.php`, `app/Services/Kfz/SfReferenceService.php`, `SfReferenceValidator.php`, `SfReferenceNotifier.php`, `app/Console/Commands/KfzZweitwagenPruefen.php`, Views `partials/contract_kfz_sf_reference`, `partials/contract_sf_erstwagen_badge`, `docs/project-knowledge/KFZ_RULES.md`; geaendert `Contract` (Relation `sfDependents`, Listener, KI-047), `ContractVehicleDetail` (Rang/Rueckstufung/Vorschlag/Anzeige, Listener), `VehicleSfEntry`, `Admin\ContractController`, `AdminController` (Eager Loading), `SettingsController` + `UpdateSettingsRequest` + `settings.blade.php` (Schalter), Views `contract_kfz_fields`, `contract_kfz_cockpit`, `contract_edit`, `customer_show`; `routes/web.php`.
- **Components Affected**: Vertragsformular KFZ, Vertragsakte, Kundenakte (Vertragszeile), Einstellungen, Glocke/Aufgaben.
- **Database Changes**: neue Tabelle `vehicle_sf_references`; `vehicle_sf_history` + `special_reason`, `reference_label`, `reference_contract_id`; `contract_vehicle_details` + `no_previous_insurance`. Rein additiv, kein Datenverlust.
- **API Changes**: neue JSON-Route `GET admin/sf-bezug/{customerId}/suche` (`admin.contract.sf_reference_search`, Portfolio-Pruefung, throttle 240/min).
- **Potential Side Effects**: Ein als Fremdvertrag angelegter Erstwagen steht im Kundenbestand (Abschnitt Fremdvertraege, Herkunft "ungeprueft") - nicht im Eigenbestand, keine Courtage. KI-047: `deleting`-Listener am Vertrag laufen jetzt alle (bisher nur der erste).
- **Tests Performed**: neu `SfBezugsfahrzeugTest` (19), `KfzSfRegelnTest` (6); volle Suite, `composer stan`, `composer lint` - Ergebnis im PR. Basislauf auf `main` vor der Aenderung: 1 datumsabhaengiger Fehlschlag (KI-048), 5 uebersprungen (OCR-Werkzeuge fehlen in dieser Umgebung).
- **Nachtrag (CI)**: Beide Testjobs der CI waren rot - einzig durch den datumsabhaengigen `ReportsDashboardTest` (KI-048, am Monatsersten immer rot, auch auf `main`). Im selben PR behoben (Uhr im Test fest auf den Monatsersten), damit der PR mergebar wird.
- **Result**: IMPLEMENTED (Phase 1 von 3; Phase 2/3 geplant, Regeln in KFZ_RULES.md).

---

## 30.09.2026 - Entgeltabrechnung: Kunde und Arbeitgeber werden gelesen (KI-045)

- **Task**: Betreiber-Meldung mit einer echten Abrechnung: "erkenne den Lohnzettel - uns interessieren Name und Anschrift des Kunden und der Name des Arbeitgebers; der steht ueblicherweise EINZEILIG ueber der Kundenanschrift".
- **Files Changed**: `GehaltsabrechnungParser` (Titel-Liste, Empfaengerblock ueber Spaltenposition, Arbeitgeber, Geburtsdatum, IBAN, Netto); neu `app/Support/Adresszeile.php`; `ClaudeDocumentAiProvider` (Prompt-Absatz zur Entgeltabrechnung); `tests/Feature/Ai/GehaltsabrechnungParserTest.php` (+6 Faelle).
- **Components Affected**: Dokumenten-Eingang (Typ-Erkennung, Kunden-Zuordnung, Review-Modal Gruppe "Arbeitgeber"), KI-Eskalation.
- **Database Changes**: keine. `customers.employer_name`/`employer_address` bestehen seit dem Arbeitsvertrag-Parser.
- **API Changes**: keine.
- **Potential Side Effects**: Die Typ-Erkennung greift bei sechs weiteren Ueberschriften - ein Dokument, das bisher "Sonstiges" war, kann jetzt `gehaltsabrechnung` werden. Der Arbeitgeber steht zusaetzlich als Feld (bisher nur Zusammenfassung); uebernommen wird er weiterhin nur per Haken im Review.
- **Tests Performed**: Am ECHTEN Dokument gemessen (pdftotext -layout) - vorher `NULL`, nachher Name, Anschrift, Arbeitgeber + Anschrift, Geburtsdatum, IBAN, Brutto/Netto. Gegenprobe an der bisherigen Bauform: unveraendert vollstaendig, zusaetzlich Arbeitgeber-Felder. Mutationsprobe: 6 der 8 Parser-Tests scheitern ohne den Fix. Volle Suite 3188/3188 gruen, 0 uebersprungen; `pint --test` sauber; PHPStan Stufe 5: 0 Fehler.
- **Result**: IMPLEMENTED.

---

## 30.09.2026 - KI-044: Rueckseite von Aufenthaltstitel und Personalausweis

- **Task**: Betreiber-Meldung mit zwei Fotos: vom Personalausweis und vom Aufenthaltstitel werden vor allem Anschrift und Geburtsort gebraucht, erkannt wurde nur die Vorderseite.
- **Files Changed**: neu `app/Services/Ai/Concerns/LiestDeutscheAusweiskarte.php`, `app/Services/Ai/TemplateParsers/PersonalausweisParser.php`; `AufenthaltstitelParser` (auf den Baustein umgestellt), `AppServiceProvider` (Registrierung vor dem Aufenthaltstitel), `DocumentAnalyzer::acceptTemplateOrEscalate` (`pflichtangaben`), `TesseractTextExtractor` (MRZ im Original nachlesen), `ClaudeDocumentAiProvider` (Prompt: Personalausweis); Test neu `AusweiskartenRueckseiteTest`.
- **Database Changes**: keine.
- **API Changes**: keine.
- **Potential Side Effects**: Fotos des Personalausweises werden jetzt gratis gelesen (Typ `personalausweis`) statt ueber Heuristik/KI. Eine erkannte Ausweis-Rueckseite OHNE lesbare Anschrift bzw. eine Personalausweis-Vorderseite ohne Geburtsort geht jetzt zur KI (Kosten nur in diesem Fall; Duplikat-Kostendeckel gilt). Fuer kleine Kartenfotos, deren vergroesserte Fassung keine MRZ ergibt, laeuft Tesseract ein zweites Mal (nur Kartenfotos).
- **Tests Performed**: neuer Test ohne Fix 12/14 rot; volle Suite gruen (3210 Tests); `composer stan`, `composer lint` gruen. Real: die eingesandten Fotos durch den echten `TesseractTextExtractor` + Parser-Kette - Personalausweis-Rueckseite liefert Name, Geburtsdatum, Staatsangehoerigkeit und Dokumentennummer (`LILMT...` per Pruefziffer zu `L1LMT...` repariert); die Anschrift ist auf diesem stark verkleinerten Foto unlesbar -> geht jetzt zur KI statt still zu fehlen. Das eAT-Foto (beide Seiten auf 568 px) ist fuer OCR zu klein; die Faelle sind mit dem am Foto gemessenen OCR-Rauschen als Test nachgebaut.
- **Nachtrag (zweites Foto des Betreibers, 30.09.2026)**: auf dem neuen Foto las die Originalgroesse alles, die vergroesserte Fassung aber keine MRZ und nur verstuemmelte Beschriftungen ("Anschrif/Addrenn") - das Nachlesen loeste nicht aus, und "24768 Rendsburg 4" / "Fockbeker Chaussee 90 |" / '"72 cm ...' scheiterten am Randrauschen. Behoben (Wortanfaenge, Rauschen am Zeilenende, Endungs-Lesung als Rueckfall); jetzt liefert der echte Weg auf dem Foto Name, Geburtsdatum, Nummer UND Anschrift gratis. Neuer Testfall ohne Fix rot; volle Suite 3211 gruen, stan/lint gruen.
- **Result**: KI-044 FIXED.

---

## 29.09.2026 - KI-033: Formular-Anfragen mit ungeprueftem Absender

- **Task**: Betreiber-Entscheidung zur Designfrage KI-033: Zuordnung per E-Mail bleiben lassen, aber als "Absender nicht verifiziert" markieren und dem Kunden erst nach Bestaetigung zeigen.
- **Files Changed**: neu `app/Support/FormularAbsender.php`; `SupportFormController`, `WebsiteController::submitContact`, `WebsiteContactController`, `ServicePageController::submit`, `WebsiteInquiryController::store`; `Ticket` (Konstanten, `scopeKundenSichtbar`, `absenderBestaetigen`, `vonKundenaktLoesen`), `TicketEvent` (zwei Ereignisse); `PortalController` (alle Ticket-Abfragen); KI-Werkzeuge `GetOpenTickets`, `GetProcessStatus`, `CreateTicket`, `RequestDocument`; `TicketNotifier`, `AutoCloseResolvedTickets`, `TicketController` (Antwortweg, zwei neue Aktionen); Views `admin/ticket_show`, `admin/tickets`, `emails/support_inquiry`; Routen; `ROUTES_INVENTORY.md` neu erzeugt (enthaelt dabei auch drei bisher fehlende Routen aus F-011).
- **Database Changes**: Migration `2026_09_29_100000_absender_pruefung_an_tickets` - `tickets.absender_status`, `absender_geprueft_von`, `absender_geprueft_am` (alle nullable, kein Nachtrag).
- **API Changes**: `POST /admin/tickets/{id}/absender-bestaetigen`, `POST /admin/tickets/{id}/absender-loesen`.
- **Potential Side Effects**: Kunden sehen eine Anfrage, die sie selbst ueber die WEBSITE (nicht das Portal, nicht per Token-Link) geschickt haben, erst nach Bestaetigung im Portal; die Antwort des Teams erreicht sie per E-Mail wie bisher bei Gast-Anfragen. `/api/website-inquiry` ordnet jetzt auch ueber `email2` zu (wie die anderen Formulare).
- **Tests Performed**: neuer Test ohne Fix rot (4 Mutationen, jede gefangen); volle Suite, PHPStan, Pint (TESTING_STATUS Lauf 8); Chromium: echtes Website-Formular mit der Adresse eines Kunden -> Hinweis in Liste und Detail, Kundenportal zeigt nichts (Detail 404), "Absender bestaetigen" per Klick -> danach im Portal sichtbar (200), keine JS-Fehler.
- **Result**: KI-033 FIXED.

---

## 28.09.2026 - Vertragsherkunft: Eigenvertrag, Fremdvertrag, uebernommen (F-011)

- **Task**: Betreiber-Auftrag: ein als Vorvertrag erfasster Fremdvertrag (z. B. ADAC) sah aus wie ein eigener; Wochen spaeter wurde an einem Vertrag ohne Mandat gearbeitet, und jede Kennzahl zaehlte ihn mit.
- **Files Changed**: Migration `2026_09_28_100000_vertragsherkunft`; `Contract` (Konstanten, Scopes, Relationen, Portal-Einstellung, KI-Hinweis); `Admin\ContractController`; `AdminController` (Dashboard, Kundenliste, Schnellsuche); `ReportController`, `DashboardAnalyticsService`, `EmployeeController`, `PartnerPortalController`, `PortalController`; `ChangeRequestReviewController` + `CustomerChangeRequest::contractId()`; `DocumentRequestController`; `SettingsController` + `UpdateSettingsRequest`; `ContractProvisionService`, `CommissionStatusEngine`, `CommissionContractBuilder`; KI-Werkzeuge `GetCustomerContractsTool`, `GetRelevantContractInformationTool`; Views (Formular-Partial, Abzeichen, Warnleiste, Vertragsliste, Kundenakte, Vertragsakte, Dashboard, Eingang, Aenderungsantraege, Einstellungen, Portal-Vertragsliste, zwei neue Seiten); `lang/ar.json`; Routen; neuer Test `VertragsherkunftTest`, 7 Tests um `origin` ergaenzt (Pflichtfeld bei Neuanlage).
- **Database Changes**: `contracts` + 7 Spalten (siehe DATABASE_MAP). Altbestand: `origin = brokered`, `origin_verified = false` (Annahme, Pruefliste im Dashboard). Migration umkehrbar.
- **API Changes**: 3 neue Routen unter `/admin/vertragsherkunft/...`; `/admin/contracts?herkunft=eigen|fremd|alle` (Standard eigen); Schnellsuche liefert `origin`.
- **Potential Side Effects**: Dashboard "Aktive Vertraege", Auswertungs-Dashboard, Kundenliste, Kundenakte, Berichte und Portal zaehlen Fremdvertraege nicht mehr mit; nach dem Deploy steht der GESAMTE Altbestand als "ungepruefte Herkunft" im Dashboard (gewollt). Fremdvertraege buchen keine Werber-Provision und erscheinen nie als "Provision fehlt". Wird ein Eigenvertrag nachtraeglich zum Fremdvertrag, bleibt eine schon gebuchte Provision stehen (bewusst keine automatische Gegenbuchung - Finanzentscheidung).
- **Tests Performed**: `php -l` aller geaenderten PHP-Dateien. Die Testsuite lief lokal NICHT: `composer install` scheitert in dieser Umgebung an `phpstan/phpstan` (nur als GitHub-ZIP im Lockfile, Host gesperrt - vgl. KI-018/`docs/TESTUMGEBUNG.md`). Massstab ist die CI des Pull Requests. `ROUTES_INVENTORY.md` im Nachgang mit `scripts/wissensbasis-routen.php` neu erzeugt (511 Routen, +3 unter `/admin/vertragsherkunft/...`; `vendor/` dafuer per `composer install --no-dev --prefer-source` - die Laufzeitpakete brauchen den gesperrten Host nicht).
- **CI (PR #359)**: erster Lauf rot - Pint (voll qualifizierte Klassennamen) und 21 Tests durch EINEN Blade-Fehler im Dashboard (`Wort@if` wird nicht als Direktive erkannt, `@endif` schon -> ParseError). Behoben; danach Pint, PHPStan (Stufe 5), Testsuite SQLite UND MySQL gruen. Geaenderte Vorlagen zusaetzlich lokal mit dem Blade-Compiler + `php -l` geprueft.
- **Result**: IMPLEMENTED, CI gruen.

---

## 28.09.2026 - PR #358: KI-042, KI-043, Einladungs-Lebenslauf, Nachpruefung KI-025..041

- **Task**: Betreiber-Auftrag nach der Threat-Model-Runde: KI-042 und KI-043 beheben, KI-025..041 erneut auf Umgehungen pruefen. KI-033/034/035 und die Mehrfachnutzung des Magic-Links bewusst NICHT angefasst.
- **Files Changed**: `Auth\TwoFactorController`, `TwoFactorService` (KI-042); `User` (Widerrufsstand, Adress-Hook, `setzeVerwaltungsPasswort`), `EinmalLink`, `CustomerWelcomeMail`, `PasswordSetupController`, `PortalAccessService`, `AdminController`, `EmployeeController::resendInvitation` (KI-043); Tests neu `ZweiFaktorEinrichtungUmgehungTest`, `ZugangslinkWiderrufTest`, `MitarbeiterEinladungErneutSendenTest`, erweitert `EinmalLinkTest`, `SignaturCodeUndGleichzeitigkeitTest` (Sperre selbst), `SuchlistenFremddatenTest` (Waechter verbreitert), `SprachumschalterWeiterleitungTest` (14 Randfaelle).
- **Database Changes**: Migration `2026_09_28_140000_zugangslink_version_an_users` - `users.zugangslink_version` (unsigned int, Default 0).
- **API Changes**: keine neuen Routen. Verhalten: Zugangslinks tragen `v`; alte Links werden nach Adress-/Passwortaenderung durch die Verwaltung, Reset und erneutem Senden ungueltig (403); `POST /sicherheit/zwei-faktor` leitet bei eingerichtetem Faktor zur Abfrage; Manager -> Einladung an Administrator 403.
- **Potential Side Effects**: Kunden, die eine AELTERE Willkommensmail anklicken, nachdem eine neuere verschickt wurde, sehen 403 mit Hinweis - gewollt. Ersteinrichtung der 2FA sperrt nach 5 falschen Codes fuer 300 s (wie die Abfrage). Bereits verschickte Links ohne `v` gelten bis zum ersten Widerruf an ihrem Konto.
- **Tests Performed**: jeder neue Test ohne Fix bzw. per Mutation rot nachgewiesen; volle Suite, PHPStan, Pint, `composer audit`, `npm audit` (siehe TESTING_STATUS Lauf 7); Sperre der E-Signatur zusaetzlich mit zwei echten PHP-Prozessen.
- **Result**: KI-042, KI-043 FIXED.

---

## 28.09.2026 - Pre-Merge-Review PR #358: KI-041

- **Task**: unabhaengige Nachpruefung vor dem Merge (Betreiber-Auftrag): jeder Fix auf Umgehungswege geprueft.
- **Files Changed**: `PortalAccessService::resetPortal` (setzt `password_changed_at`), `EinmalLink` (Kommentar), Tests `EinmalLinkTest` (+1), `InlineDateiauslieferungTest` (+1 Gegenprobe Nachweis-Upload mit gefaelschtem Typ - kein Fund, Waechter).
- **Database/API Changes**: keine.
- **Tests Performed**: neuer Test ohne Fix rot; volle Suite, PHPStan, Pint gruen (siehe TESTING_STATUS Lauf 6).
- **Result**: KI-041 FIXED.

---

## 28.09.2026 - System-Audit: KI-025 bis KI-040

- **Task**: Betreiber-Auftrag "vollstaendige, tiefe Pruefung" (Full Audit -> Verifikation -> Erstbericht -> Reparatur -> Tests -> Nachpruefung -> Schlussbericht). Bericht: `docs/AUDIT_2026-09-28_SYSTEMPRUEFUNG.md`.
- **Files Changed**: neu `app/Support/InlineDatei.php`, `app/Support/EinmalLink.php`; `Admin\CustomerDocumentController`, `PortalController`, `CustomerMessageController`, `PortalMessageController` (KI-025); `MagicLoginController`, `PasswordSetupController`, `CustomerWelcomeMail` (KI-026); `SignatureSigningController`, `SignatureSigningService`, `lang/{de,ar,en}/signing.php` (KI-027/030); `layouts/admin`, `layouts/portal`, `employee_edit`, `employee_show`, `email_inbox`, `email_message`, `banners` (KI-028/029); `WhatsAppWebhookController`, `WhatsAppAdapter` (KI-031); `routes/web.php` Sprachumschalter (KI-032); `ActivityLog` (KI-036); `SvgSanitizer` (KI-037); `NewPasswordController` (KI-038); `RegisteredUserController` (KI-039); `EmployeeController`, `PostfachController` (KI-040); `lang/ar.json`.
- **Database Changes**: keine (keine Migration).
- **API Changes**: keine neuen Routen. Verhalten: "Anzeigen" liefert Nicht-PDF/Nicht-Rasterbild als Download; `/admin/employees/{id}` fuer Nicht-Personal 404; Signatur-Code gedrosselt; Webhook stoesst je Rufnummer einen eigenen Job an.
- **Potential Side Effects**: Kunden, die nach dem Setzen ihres Passworts erneut den Magic-Link der Willkommensmail klicken, bekommen 403 mit dem Hinweis, sich mit Passwort anzumelden (gewollt). Word-/Excel-Dateien oeffneten schon vorher nicht im Browser - unveraendert Download.
- **Tests Performed**: Ausgangslage 3087/3087; danach 3121/3121 (34 neue, jeder neue Test ohne den Fix rot nachgewiesen), 0 uebersprungen; PHPStan 0; Pint gruen; `composer audit`/`npm audit` 0; Chromium: Kopfzeilen-Suche (kein eingeschleustes HTML), E-Mail-Eingang als Support (Suche 200, Zuordnen aktiv), keine JS-Fehler.
- **Result**: FIXED (KI-025..032, 036..040); KI-033..035 OPEN (Betreiber-Entscheidung).

---

## 24.09.2026 - CI wieder gruen: veralteter PHPStan-Baseline-Eintrag (KI-024)

- **Task**: Betreiber-Meldung "Problem beim Mergen". Ursache: Job "Codeformat und statische Analyse" rot - seit PR #354 auch auf `main`, #354 wurde deshalb nie ausgeliefert.
- **Files Changed**: `phpstan-baseline.neon` (2 veraltete Eintraege raus), `VermittlerAbrechnungController` (`LocalTime::for` statt Makro), `VermittlerRechnungAbgleich` (3 Typ-Befunde).
- **Database/API Changes**: keine. **Potential Side Effects**: keine fachlichen.
- **Tests Performed**: PHPStan lokal (Umgehung KI-018) 0 Fehler; volle Suite 3082 bestanden, 0 fehlgeschlagen; Pint gruen.
- **Result**: FIXED.

---

## 23.09.2026 - TARIFCHECK24: Status-Codes richtig, Rechnung als Beleg (KI-023)

- **Task**: Betreiber-Meldung: Rechnungen nicht als PDF/Bild hochladbar; Vertragsakte zeigte 75 EUR als gezahlt, obwohl offen. Ablauf: Referenz-Nr. -> monatliche CSV (Id + Status) -> Rechnung -> belegt bezahlt.
- **Files Changed**: `VermittlerStatusMap`, `Contract` (Status `verifiziert`, `bezahlt_belegt`), `VermittlerAbrechnungImporter` (belegte Zahlung nicht zurueckstufen), `VermittlerReportService`, `CommissionStatus` (Code 3), `VermittlerListeReader::textFromBinary`, neu `VermittlerRechnungAbgleich`, `VermittlerInvoice`, Migration `2026_09_23_120000_vermittler_rechnungen`, Controller + 4 Routen, Views `vermittler_invoice`, `vermittler_abrechnung`, `vermittler_report`, `contract_vermittler_box`, `commissions_internal/invoice`; Tests `VermittlerRechnungTest` (neu), `VermittlerAbrechnungTest` (1 Fall nachgezogen).
- **Database Changes**: neue Tabelle `vermittler_invoices`; `vermittler_settlements` + `invoice_id`, `invoice_amount`, `payment_confirmed_at`. Keine Datenumschreibung - der gespeicherte Wert `in_abrechnung` bleibt, nur seine Bedeutung/Beschriftung ist jetzt "offen".
- **API Changes**: 4 neue Routen unter `/admin/vermittler-abrechnung/rechnung...` (Recht `provisionen-verwalten`).
- **Potential Side Effects**: Vertraege mit Code 1 erscheinen jetzt orange "Offen" statt gruen; Code 3 geht nicht mehr in die Pruefliste; die Bestaetigungsquote sinkt auf den echten Wert.
- **Tests Performed**: neuer Test ohne Fix 12/12 rot, mit Fix gruen; volle Suite 3081 bestanden, 0 fehlgeschlagen (5 OCR lokal uebersprungen); Pint gruen; Browser (Chromium 1280 px): Vorschau, Uebernahme, Vertragsakte in allen drei Zustaenden, keine JS-Fehler.
- **Nachtrag (Betreiber-Entscheidung, selber Tag)**: die Monats-CSV ist der Arbeitsweg; Code 4 heisst "Bezahlt" (gruen) ohne Rechnung, der Rechnungs-Upload ist freiwillig. Echter Export (1805 Zeilen, 2023-2026) lokal eingelesen: 4,2 s, 0 fehlerhaft, Encoding/Dezimalkomma korrekt, zweiter Lauf idempotent. Neuer Test fuer den Monatsrhythmus (Status 1->4, 1->2, neuer Vorgang).
- **Result**: FIXED.

---

## 23.09.2026 - Provisionen nur mit dem Recht `provisionen-verwalten` (KI-022)

- **Task**: Betreiber-Frage am Screenshot: "Provisionen sieht nur der Admin -
  keine Mitarbeiter, keine Kunden?" Pruefung ergab: Kunden sicher; Mitarbeiter
  und Support sahen den Betrag in der Vertragsakte; Manager erreichten drei
  Provisionsbereiche ueber ihre Rolle.
- **Files Changed**: `routes/web.php`; `ProvisionController`,
  `CommissionController`, `VermittlerAbrechnungController` (HasMiddleware),
  `ReportController`, `EmployeeController`, `PartnerController`;
  `AdminNavigation`; Views `contract_vermittler_box`, `reports`,
  `reports_neukunden`, `dashboard`, `email_inbox`, `inbox_doc_row`,
  `partner_show`, `partners`, `employee_edit`, `_partner_fields`;
  neuer Test `ProvisionenNurFuerBerechtigteTest`, 4 Tests nachgezogen
  (Umleitung -> 403); CLAUDE.md, AUTH_SYSTEM, SECURITY_AUDIT, KNOWN_ISSUES,
  ROUTES_INVENTORY (neu erzeugt).
- **Components Affected**: Vertragsakte, Berichte, Provisionsbereiche,
  Mitarbeiter-/Partnerformular, Dokumenten-Eingang, Navigation.
- **Database Changes**: keine. **API Changes**: 22 Routen von
  `role:admin,manager` auf `can:provisionen-verwalten`; ohne Recht 403 statt
  Umleitung.
- **Potential Side Effects**: Manager OHNE Haken "Provisionen verwalten"
  verlieren Gutschriften, Ausgangs-Provisionen und Vermittler-Abrechnung -
  gewollt; der Admin vergibt das Recht einzeln.
- **Tests Performed**: neuer Test ohne Fix 4/5 rot, mit Fix gruen; volle
  Suite 3069 bestanden, 0 fehlgeschlagen (5 OCR-Faelle lokal ohne tesseract
  uebersprungen, CI hat es); Pint gruen; `composer stan` lokal nicht
  ausfuehrbar (KI-018), CI ist Massstab.
- **Result**: FIXED.

---

## 23.09.2026 - Reparaturrunde 1: was sich im Code beheben liess

- **Task**: Betreiber-Auftrag "Behebe, was sich beheben laesst" - alle Befunde aus
  KNOWN_ISSUES, die ohne Server-, Konto- oder Rechtshandlung behebbar sind.
- **Files Changed**:
  - `lang/ar.json` (+21), `resources/views/auth/register-pending.blade.php` (RTL-Abstand)
  - `app/Http/Controllers/EmployeeController.php` (Rechte-Liste der Mail)
  - `app/Support/Sprache.php` (neu), `app/Providers/AppServiceProvider.php`,
    `app/Http/Middleware/SetLocale.php`, `config/app.php`, `.env.example`
  - `app/Http/Controllers/TarifrechnerController.php`, `resources/views/admin/announcements.blade.php`
  - `app/Http/Controllers/AppointmentController.php`
  - `resources/views/website/legal/datenschutz.blade.php` (Turnstile-Absatz)
  - entfernt: 4 Auth-Controller, `auth/verify-email`, `auth/confirm-password`,
    `layouts/guest`, `App\View\Components\GuestLayout`, 10 Blade-Komponenten,
    2 Breeze-Tests; `routes/auth.php`, `EnsurePasswordChanged` (Ausnahmeliste)
  - `package.json`/`package-lock.json` (autoprefixer raus), `.github/workflows/deploy.yml`
  - 7 neue Testdateien (siehe TESTING_STATUS), Wissensbasis nachgezogen
- **Components Affected**: Auth-Routen, Mitarbeiter-Anlage, Ankuendigungen,
  Termine, Sprachwahl (Konsole/Queue), Datenschutzerklaerung, Portal (AR).
- **Database Changes**: keine. **API Changes**: 5 Routen entfernt
  (`verification.notice/verify/send`, `password.confirm` GET+POST) - von keiner
  Seite und keiner Middleware benutzt; 509 -> 504 Routen.
- **Potential Side Effects**: Konsole/Queue laufen jetzt auf Deutsch (vorher
  Englisch) - gewollt. Mitarbeiter sehen den Loeschknopf nur noch an eigenen
  Ankuendigungen. Ein Termin mit fremder/unbekannter `assigned_to`-Kennung wird
  abgelehnt statt 500.
- **Tests Performed**: jeder neue Test gegen den alten Stand (rot) und den
  neuen (gruen); Gegenproben fuer die Waechter; volle Suite 3069/3069, 0
  uebersprungen; Pint gruen; `npm run build` gruen; Browser (Chromium, 390 px
  AR und 1440 px): AR-Registrierungsseite, Ankuendigungen je Rolle,
  `/verify-email` 404. `composer stan` lokal nicht moeglich (KI-018) -> CI.
- **Result**: FIXED: KI-006, KI-007, KI-010, KI-011, KI-014, KI-015, KI-016,
  KI-017, neu gefunden und behoben KI-019, KI-020, KI-021; KI-012 IN_PROGRESS.
  Bewusst NICHT angefasst: KI-001 (Betreiber-Entscheidung, gehoert in die
  Aufgabe "Employee & Support Customer Access Architecture") und alle Punkte,
  die Server, Konten oder Anwalt brauchen.

---

## 23.09.2026 - Project Knowledge Base angelegt, Voll-Audit

- **Task**: Betreiber-Auftrag "Projekt als dauerhaftes System mit
  technischem Gedaechtnis fuehren": Voll-Inventur, Wissensbasis,
  Feature-/Issue-Register, Architektur, Audit, Fahrplan.
- **Ausgangsstand**: `main` @ 04c0823 (nach PR #353, BIMI).
- **Files Changed**:
  - neu `docs/project-knowledge/` (README, PROJECT_OVERVIEW, ARCHITECTURE,
    FRONTEND_MAP, BACKEND_MAP, DATABASE_MAP, API_MAP, ROUTES_INVENTORY
    (generiert), AUTH_SYSTEM, USER_FLOWS, FEATURE_MAP, INTEGRATIONS,
    DEPLOYMENT, UI_UX_AUDIT, SECURITY_AUDIT, PERFORMANCE_AUDIT,
    TESTING_STATUS, TECHNICAL_DEBT, KNOWN_ISSUES, REPAIR_ROADMAP, CHANGELOG)
  - neu `scripts/wissensbasis-routen.php` (erzeugt das Routen-Inventar, rein lesend)
  - `CLAUDE.md`: Arbeitsweise Punkt 8 + Verweis unter "Weitere Doku"
- **Components Affected**: keine Laufzeitkomponente (nur Dokumentation +
  ein Hilfsskript, das von keiner Route/keinem Befehl geladen wird).
- **Database Changes**: keine. **API Changes**: keine.
- **Potential Side Effects**: keine im Betrieb. Pint prueft das neue Skript
  (gruen).
- **Tests Performed**: volle Testsuite `php artisan test`: 3044/3044 gruen, 0 uebersprungen (Details in
  [TESTING_STATUS.md](TESTING_STATUS.md)), `vendor/bin/pint --test` fuer das
  Skript, `composer audit`, `npm audit --omit=dev --audit-level=high`,
  `npm run build`, `php artisan route:list`. `composer stan` in dieser
  Umgebung NICHT ausfuehrbar (KI-018) - CI prueft es.
- **Result**: Wissensbasis angelegt; 18 offene Befunde registriert
  (0 CRITICAL, 3 HIGH - alle Betrieb/Recht, keiner im Code), 13 historische
  als VERIFIED uebernommen; Fahrplan R-01..R-19.
