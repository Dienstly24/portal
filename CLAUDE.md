# Dienstly24 Portal — Projektkontext für Claude

Dies ist das CRM/Kundenportal von **Dienstly24**, einem Versicherungs- und
Energie-Makler. Laravel 13 / PHP 8.3+, gehostet auf einem Hostinger-VPS.
Domains: `admin.dienstly24.de` (Beraterwelt), `portal.dienstly24.de`
(Kundenportal). Die Kommunikation mit dem Betreiber läuft überwiegend auf
Arabisch; **antworte dem Nutzer auf Arabisch**, aber halte allen Code,
Commits, UI-Texte und Kommentare auf **Deutsch/ASCII**.

## Arbeitsweise (WICHTIG — immer so vorgehen)

1. **Nie direkt deployen.** Für jede Änderung einen Feature-Branch anlegen,
   committen, pushen und einen **Pull Request mit `base=main`** öffnen.
2. Der **Nutzer reviewt und merged selbst.** Merge auf `main` löst über
   GitHub Actions automatisch den Deploy aus.
3. **Prüfe bei jedem PR, dass `base=main` ist** (ein früherer PR wurde
   versehentlich gegen einen toten Branch geöffnet und lief ins Leere).
4. Nach einem Merge für Folgearbeit **immer `git fetch origin main` und neu
   branchen** — sonst arbeitet man auf veraltetem Stand.
5. Vor jedem Push **die volle Testsuite grün** halten: `php artisan test`.
6. UI-/E-Mail-Änderungen möglichst **real verifizieren** (Headless-Chromium
   unter `/opt/pw-browsers/…`, `playwright-core`), nicht nur Tests.
7. **Definition of Done (Betreiber-Vorgabe 15.09.2026):** Jede Aenderung
   an Architektur oder am Verhalten des Codes muss diese Datei
   mitziehen, wenn sie hier beschrieben ist. Eine CLAUDE.md, die den
   Code nicht mehr beschreibt, ist schlimmer als keine: sie laesst
   fertige Bausteine als "noch nicht gebaut" dastehen (so geschehen beim
   lesenden Partnerportal und beim Postfach) - und was hier als ungebaut
   steht, wird bei Reviews nicht geprueft, obwohl es produktiv laeuft.
   Zur Erledigung gehoert ausserdem: Code geaendert, Test der den Fehler
   BEWEIST (er muss ohne den Fix scheitern), volle Testsuite gruen,
   `composer stan` und `composer lint` gruen; bei Leistungsfragen eine
   Messung vorher/nachher, bei Sicherheitsfragen eine Gegenprobe aus der
   Rolle des Angreifers.
8. **Project Knowledge Base `docs/project-knowledge/`** (angelegt
   23.09.2026, Grundsatz CONTINUOUS AUDIT): strukturierte Karten
   (Architektur, Backend, Frontend, Datenbank, Routen, Auth), das
   **Feature-Register** (`FEATURE_MAP.md`, F-xxx), das **Issue-Register**
   (`KNOWN_ISSUES.md`, KI-xxx - die EINE Quelle fuer Befunde, Eintraege
   werden nie geloescht, nur OPEN -> FIXED -> VERIFIED), der Fahrplan
   (`REPAIR_ROADMAP.md`) und `CHANGELOG.md`. Zu Beginn jeder Sitzung
   `README.md` dort lesen (Ablauf steht darin) und pruefen, was seit dem
   letzten CHANGELOG-Eintrag gemergt wurde. Jede Aenderung zieht die
   betroffenen Dateien dort im SELBEN PR mit (gehoert zur Definition of
   Done wie diese Datei); das Routen-Inventar wird mit
   `scripts/wissensbasis-routen.php` neu erzeugt, nie von Hand gepflegt.
   Bei Widerspruch gilt der Code.

## Deploy

- CI/CD: `.github/workflows/deploy.yml` — Tests bei Push & PR; Deploy nur bei
  Push auf `main`.
- **Bekanntes Problem:** Der SSH-Deploy schlägt teils mit `i/o timeout` fehl
  (VPS-Erreichbarkeit/Firewall Port 22). Das ist **kein Code-Fehler**.
  Manueller Deploy auf dem Server:
  ```
  cd /var/www/dienstly24/portal && git fetch --all --prune \
    && git reset --hard origin/main && bash scripts/deploy.sh
  ```

## Feste Regeln (Sicherheit / DSGVO)

- **Löschen von Kunden:** Admin per UI **max. 30 pro Bulk-Aktion**;
  **Mitarbeiter dürfen NIE löschen**. Voll-Purge nur per CLI
  (`php artisan customers:purge --force`).
- `CustomerDeletionService` darf **niemals Staff-/Partner-Accounts** löschen
  (Guard: nur `role === 'customer'`).
- **Keine Geheimnisse im Chat/Repo** (SSH-Keys, Tokens, Passwörter) — nur
  GitHub Secrets / Server-`.env`.
- **Keine erfundenen Daten**: keine falschen Impressum-Angaben, USt-IdNr.
  oder Fake-Statistiken (z. B. „15.000 Kunden") in der UI.
- Magic-Login-Link nie in QR-Codes oder geteilten Assets einbetten.
- Terminal-Befehle für den Nutzer immer **Deutsch/ASCII**.

## Passwoerter & Zugang (Betreiber-Vorgabe 18.08.2026 - "Sicherheit sehr hoch")

- **EINE Regel fuer alle Pfade**: `App\Support\PasswordPolicy`. Kunden
  mind. **12** Zeichen, Personal/Partner mind. **14** (sie sehen fremde
  personenbezogene Daten). KEIN Zeichenklassen-Zwang (BSI/NIST: Laenge
  schlaegt Komplexitaet - erzwungene Sonderzeichen erzeugen "Passwort1!").
  Stattdessen **Abgleich gegen bekannte Datenlecks** (HaveIBeenPwned,
  k-Anonymity; in Tests aus, per `PASSWORD_BREACH_CHECK` abschaltbar,
  faellt bei Netzfehler auf "bestanden" zurueck). `Password::defaults()`
  ist in `AppServiceProvider` auf diese Quelle verdrahtet - neue Pfade
  bekommen die Regel automatisch.
- **NIE ein Klartext-Passwort verschicken oder anzeigen.** Die
  Mitarbeiter-Anlage hat kein Passwort-Feld mehr; es geht eine Einladung
  mit **signiertem Link** raus (`PasswordSetupController::invitationUrl`,
  **14 Tage**, `EmployeeWelcomeMail` bewusst NICHT queued - sie ist der
  einzige Weg ins Konto). Zugang wiederherstellen = "Einladung erneut
  senden" (`employees.resend_invitation`), nie ein vergebenes Passwort.
  Das erneute Senden entwertet jede fruehere Einladung (KI-043).
- **Signatur RELATIV** (`absolute: false` + `signed:relative`):
  `CustomerWelcomeMail` schreibt jeden Kundenlink auf die Portal-Domain
  um - eine ueber den HOST mitsignierte Adresse waere danach ungueltig.
- **Zwei Fristen, zwei Wege**: Selbst angeforderter Reset-Link = Broker,
  **60 Minuten** (`AUTH_PASSWORD_RESET_EXPIRE`). Einladung = signierter
  Link, 14 Tage. Frueher teilten sie sich einen Broker mit 3 Tagen - eine
  Frist, die fuer das eine zu lang und fuer das andere zu kurz war.
- **Startpasswort = Geburtsdatum bleibt**, aber es haelt nicht mehr
  dauerhaft: `users.must_change_password` + Middleware
  `EnsurePasswordChanged` fuehren beim naechsten Aufruf auf
  `/passwort-festlegen`. Das Geburtsdatum steht auf jedem Ausweis und in
  jedem Versicherungsschein - als Dauer-Passwort ist es oeffentlich.
  Erreichbar bleiben Abmelden, Sprachwechsel, Rechtsseiten und die
  regulaeren Passwort-Formulare (sonst Sackgasse). `resetPortal()` stellt
  den Zwang wieder scharf. Das bisherige Passwort erneut zu setzen wird
  abgelehnt.
- **Passwortwechsel wirft fremde Sitzungen raus**:
  `AuthenticateSession` liegt in der Web-Gruppe, jeder Wechsel ruft
  `logoutOtherDevices()`. Danach IMMER
  `App\Support\SessionPasswordHash::refresh($request)` - sonst fliegt der
  Nutzer aus seiner EIGENEN Sitzung und denkt, es habe nicht geklappt.
  Alle Schreibwege laufen ueber `User::setPassword()` (Zeitstempel,
  `portal_password_set_at`, Zwang aufheben an EINER Stelle).
- **"Passwort vergessen" ist auf Kunden zugeschnitten** (gemeldetes
  Problem: Kunden fanden den Weg nicht): Kennung ist E-Mail **oder
  KUNDENNUMMER** (steht auf jedem Schreiben) oder die Zweitadresse
  `email2`; Ergebnis ist eine **eigene Seite** mit Schritt-fuer-Schritt-
  Erklaerung, Spam-Hinweis, Gueltigkeitsdauer und Hilfe-Link. Die Antwort
  ist IMMER dieselbe, ob das Konto existiert oder nicht (keine
  Enumeration, DSGVO Art. 32) - einzige Ausnahme sind die internen
  `@dienstly24.internal`-Platzhalter, die technisch keine Mail empfangen
  koennen. Das Feld `email` wird weiterhin akzeptiert (alte Lesezeichen).
- **Arabische Formularfehler**: `lang/ar/validation.php` existiert jetzt.
  Ohne sie kamen alle Validierungsmeldungen auf Englisch - ausgerechnet
  in den Passwort-Formularen.
- Tests: `PasswordSecurityTest`, `PasswordFlowHardeningTest`.

## Zwei-Faktor-Anmeldung (Betreiber-Vorgabe 18.08.2026)

- **Pflicht fuer alle internen Rollen** (admin/manager/support/employee)
  UND partner - sie sehen fremde personenbezogene Daten. Kundenkonten
  bewusst NICHT: ein Kunde sieht nur die eigenen Daten, die Huerde waere
  groesser als der Gewinn. Steuerung: `User::requiresTwoFactor()`.
- **Voreinstellung AN** (`SystemSetting two_factor_required`, Schalter
  unter Einstellungen -> Sicherheit). Anders als beim KI-Assistenten ist
  AUS hier die Ausnahme: eine Schutzschicht, die man erst einschalten
  muss, ist in der Praxis meistens aus.
- **Niemand kann sich aussperren** - das war die Bedingung fuer die
  Pflicht: Einrichtung fuehrt das System beim naechsten Login selbst
  durch (`EnsureTwoFactor` -> `/sicherheit/zwei-faktor`), es gibt
  8 Ersatzcodes (gehasht wie Passwoerter, je genau EINMAL nutzbar),
  Admin-Reset in der Mitarbeiterakte (**nur admin**) und als letzte
  Rettung `php artisan 2fa:zuruecksetzen <email>` auf dem Server
  (`--alle-anzeigen` listet, wer eingerichtet hat). Abmelden,
  Sprachwechsel und Rechtsseiten bleiben in jedem Zustand erreichbar.
- **Erst bestaetigen, dann scharf**: `two_factor_confirmed_at` wird nur
  gesetzt, wenn ein gueltiger Code eingegeben wurde. Wer die Seite nur
  geoeffnet hat, ist nicht ausgesperrt. Ein bereits bestaetigtes
  Geheimnis wird NIE still ersetzt (sonst macht ein Seitenaufruf die
  funktionierende App ungueltig).
- **Sitzungsschluessel traegt die Benutzer-ID** (`2fa_ok:<id>`) - ein
  blosses Flag wuerde nach einem Kontowechsel in derselben Sitzung
  weitergelten.
- **Alles selbst gebaut, aber geprueft**: `App\Support\Totp` (RFC 6238,
  gegen die amtlichen Testvektoren getestet) und `App\Support\QrCode`
  (Byte-Modus, Fehlerkorrektur M, Versionen 1-20). Der QR-Code ist ein
  INLINE-SVG - das Geheimnis erreicht nie eine Datei, keinen Cache und
  keinen fremden Dienst. Der Schluessel steht IMMER auch abtippbar da
  (Telefon ohne Kamera). Die Golden-Hashes in `tests/Unit/QrCodeTest.php`
  sichern den geprueften Stand ab; aendert sich einer, wurde die
  Erzeugung veraendert - das faellt sonst erst beim Mitarbeiter auf, der
  seine App nicht einrichten kann.
- **Raten wird teuer**: 5 Fehlversuche je Konto+IP (300 s Sperre) plus
  Route-Throttle; jeder Fehlversuch und jede Aenderung am zweiten Faktor
  steht im ActivityLog (`two_factor_*`) - der Code selbst nie.
  **Es gibt genau EINEN Pruefweg** (KI-042, 28.09.2026): die Einrichtung
  ist in jedem Zustand erreichbar und pruefte frueher auch bei einem
  BESTAETIGTEN Faktor den Code - ohne Sperre, ohne Protokoll, und ein
  Treffer ersetzte die Ersatzcodes. Jetzt leitet sie dann zur Abfrage um,
  ohne einen Code anzusehen; die Ersteinrichtung zaehlt Fehlversuche im
  SELBEN Limiter-Schluessel (`2fa:<id>|<ip>`). Wer einen weiteren Weg
  baut, der einen Code annimmt, haengt ihn an dieselbe Bremse. Test
  `ZweiFaktorEinrichtungUmgehungTest`.
- `ExtraBasicAuth` bleibt als zusaetzliche Schicht bestehen, ist aber
  nicht mehr der einzige Schutz.
- Tests: `TwoFactorTest`, `tests/Unit/TotpTest.php`,
  `tests/Unit/QrCodeTest.php`. Arabische Betreiber-Anleitung:
  `docs/ANLEITUNG_ZWEI_FAKTOR_AR.md`.

## Systemzustand-Seite (Betreiber-Auftrag 19.08.2026)

- **Warum**: die riskanten Teile laufen im HINTERGRUND (Warteschlange,
  Planer, externe Dienste). Faellt dort etwas aus, gibt es keine
  Fehlermeldung und keine leere Seite - es passiert einfach nichts mehr.
  Analysen bleiben "in Pruefung", Erinnerungen gehen nicht raus, die KI
  schweigt. Bisher fiel das erst auf, wenn sich ein Kunde beschwert hat.
- `/admin/systemzustand` (`SystemHealthController`, `SystemHealthService`,
  View `admin/system_health.blade.php`), **nur admin/manager**. Die Seite
  ist REIN LESEND - kein Knopf, der etwas ausloest. Vier Abschnitte:
  Warteschlange, geplante Aufgaben, externe Dienste, Anmeldung/Sicherheit.
- **NIE ein Geheimnis ausgeben**, auch nicht teilweise: zu Schluesseln steht
  ausschliesslich "gesetzt" oder "fehlt" (Test sichert das ab). Ebenso
  **keine kostenpflichtigen Aufrufe beim Seitenaufbau** - geprueft wird die
  KONFIGURATION. Den echten Live-Test macht bewusst nur
  `php artisan ki:pruefen --live`.
- **Geplante Aufgaben: Laravel merkt sich den letzten Lauf NICHT.** Deshalb
  Tabelle `scheduled_task_runs` (eine Zeile je Aufgabe, kein Lauf-Archiv)
  plus Listener auf `ScheduledTaskStarting/Finished/Failed` im
  `AppServiceProvider`. Erst damit ist ein fehlender Cron-Eintrag oder eine
  falsche Planer-Zeitzone sichtbar. Das Protokollieren darf den Betrieb NIE
  stoeren - jeder Fehler dort wird geschluckt, die Aufgabe laeuft weiter.
  Ein erfolgreicher Lauf loescht `last_error` (sonst stuende dauerhaft eine
  behobene Meldung da), die Fehler-ZAEHLER bleiben (Historie).
- **Der Planer ist im Web-Aufruf leer**: `routes/console.php` wird nur im
  Console-Kontext geladen. `SystemHealthService::scheduledEvents()` stoesst
  daher den Console-Kernel an (idempotent) - ohne diesen Schritt meldete die
  Seite "keine geplanten Aufgaben", also ausgerechnet dort Fehlalarm, wo sie
  Vertrauen schaffen soll. Die Closures in `routes/console.php` haben
  deshalb jetzt `->name(...)` - ohne Namen faellt jede Closure auf denselben
  Schluessel.
- **Toter Worker**: nicht die Stapelhoehe zaehlt, sondern das ALTER des
  aeltesten Jobs (> 15 Min = niemand holt ihn ab). Ein voller Stapel ist
  normal, ein alter Job nie. Bei leerer Warteschlange ist ein toter Worker
  prinzipiell nicht erkennbar - die Seite sagt das ehrlich dazu.
- `/admin/systemzustand.json` liefert dieselbe Ampel fuer externe
  Ueberwachung (**HTTP 503**, wenn etwas handlungsbeduerftig ist) - bewusst
  nur Titel/Zustand/Kurzfassung, keine Einzelwerte.
- Tests: `SystemHealthTest`.

## Sichtbare Fehler (20.08.2026) - Ergaenzung zur Systemzustand-Seite

- **Warum**: ein 500er trifft einen ECHTEN Nutzer und landet in
  `storage/logs/laravel.log` - einer Datei, die im Alltag niemand oeffnet.
  Der Betreiber erfuhr davon nur, wenn sich jemand beschwert hat.
- `ErrorRecorder::record()` haengt in `bootstrap/app.php` an
  `$exceptions->report()`; die normale Behandlung (Logdatei, Fehlerseite)
  laeuft danach UNVERAENDERT weiter. Die Logdatei bleibt die ausfuehrliche
  Quelle (Stacktrace), die Tabelle ist nur das SIGNAL "etwas ist kaputt".
- **Eine Zeile je FINGERABDRUCK** (`sha1(Klasse|Datei|Zeile)`), nicht je
  Auftreten: ein Fehler, der 5000-mal auftritt, ist EIN Problem - und die
  Tabelle bleibt klein.
- **NUR DEFEKTE.** 404, 403, Validierung, abgelaufenes CSRF-Token,
  ModelNotFound und Throttle sind normales Nutzerverhalten (Liste
  `ErrorRecorder::IGNORED`, dazu jede HTTP-Ausnahme < 500). Wuerden sie
  mitgezaehlt, ginge der eine echte Defekt zwischen tausend
  Rauscheintraegen unter - die Anzeige waere wertlos.
- **KEINE personenbezogenen Inhalte**: Klasse, gekuerzte Meldung (500
  Zeichen), Datei/Zeile, Routenname bzw. Pfad OHNE Query-String, Methode,
  Status, zuletzt betroffener Nutzer. NIE Formularfelder, Query-Parameter,
  Header, Cookies oder IP (Test sichert das ab).
  **Auch keine SQL-WERTE** (KI-136, 25.11.2026): Laravel haengt an eine
  `QueryException` die Anweisung MIT eingesetzten Werten an, MySQL nennt den
  doppelten Wert selbst - so standen Vertragsnummern und Kunden-IDs in der
  Liste. `ErrorRecorder::meldung()` speichert die Treiber-Meldung mit
  ausgeblendeten Werten (`Duplicate entry '***'`) plus die Anweisung mit
  PLATZHALTERN (`getSql()`); die Werte stehen nur in der Logdatei.
- **Das Aufzeichnen darf nie selbst fehlschlagen** - jeder Fehler darin
  wird geschluckt, sonst wuerde aus einem Fehler ein zweiter und die
  Fehlerseite erreichte den Nutzer nie.
- Anzeige: Abschnitt "Fehler" auf `/admin/systemzustand` + Liste
  `/admin/fehler` (nur admin/manager) mit "Erledigt"/"Wieder oeffnen".
  Ein erneutes Auftreten OEFFNET einen erledigten Fehler wieder - behoben
  ist er erst, wenn er ausbleibt.
- `errors:prune` (taeglich 03:55) loescht nur ERLEDIGTE Eintraege aelter
  als 30 Tage. Ein offener Fehler bleibt stehen, egal wie alt: ein Problem
  verschwindet nicht durch Ignorieren.
- Tests: `ErrorVisibilityTest`.

## Batch-Laeufe: ein kaputter Datensatz stoppt nie den ganzen Lauf (19.08.2026)

- **Lehre**: die geplanten Aufgaben arbeiten Listen ab. Ohne Absicherung
  beendet die ERSTE Ausnahme den gesamten Lauf - ein Kunde mit kaputter
  Adresse verhinderte, dass ALLE weiteren ihre Erinnerung bekamen. Und weil
  das im Hintergrund passiert, merkte es niemand.
- Gemeinsamer Baustein `App\Console\Concerns\ProcessesRecordsSafely`:
  `verarbeiteEinzeln($records, $handler, $label)` faengt je Datensatz,
  protokolliert MIT Kennung (Log + Befehlsausgabe) und macht weiter;
  `ergebnisMitUebersprungenen()` liefert am Ende **Exitcode 1**.
  Reihenfolge ist Absicht: erst alles Machbare erledigen, DANN ehrlich
  melden. Der Exitcode macht die Aufgabe auf `/admin/systemzustand` rot -
  ein sichtbarer Teilausfall ist besser als ein stiller.
- Abgesichert: `documents:analyze-pending` und `ai:answer-pending` (die
  SICHERHEITSNETZE - ausgerechnet sie waren ungeschuetzt; beim ersten ist
  zusaetzlich der Rueckstau-Alarm gekapselt, damit die Meldung "Worker tot"
  nicht an etwas anderem scheitert), `health:apply-due-switches`,
  `tickets:auto-close`, `document-requests:remind`, `tasks:remind`.
- Die Erinnerungs-DIENSTE (`EscooterRenewalReminderService`,
  `SchutzbriefRenewalReminderService`, `ContractSwitchReminderService`)
  waren bereits je Vertrag abgesichert - dort wurde bewusst nichts
  geaendert.
- `reminder_sent_at` wird weiterhin erst NACH erfolgreichem Versand
  gesetzt: ein voruebergehender Mailfehler soll es morgen erneut versuchen.
  Eine dauerhaft kaputte Adresse meldet der Lauf dann taeglich - sichtbar,
  statt dass der Kunde still nie erinnert wird.
- Nebenbei behoben: `health:apply-due-switches` schrieb sein ActivityLog-
  `meta` vor-`json_encode`t, obwohl die Spalte als Array gecastet ist
  (doppelte Kodierung) - laeuft jetzt ueber `ActivityLog::record()`.
- Tests: `BatchResilienceTest`.

## Kein Web-Request wartet minutenlang auf einen fremden Dienst (20.08.2026)

- **Lexoffice** rief ohne ausdrueckliches Zeitlimit auf: Laravel wartet dann
  30 s je Versuch, mit `retry(2)` also bis zu 90 s. Drei Aufrufe (PDF
  rendern, Datei holen, Beleg hochladen) liefen ausserdem an `http()` vorbei
  und hatten gar keine Wiederholung. Jetzt eine gemeinsame Grundlage
  `baseHttp()` mit `timeout` (10 s) und `connectTimeout` (5 s),
  konfigurierbar ueber `LEXOFFICE_TIMEOUT`/`LEXOFFICE_CONNECT_TIMEOUT`. Die
  Aufrufer hatten bereits einen Fallback fuer "nicht erreichbar" - es fehlte
  nur die Bereitschaft, rechtzeitig aufzugeben.
- **Social-Sofortpost laeuft jetzt als Job** (`PublishSocialChannelJob`).
  Der Instagram-Weg (Container anlegen, bis zu 4x auf die Verarbeitung
  warten, veroeffentlichen, Permalink holen) dauert im schlechtesten Fall
  rund DREI MINUTEN - laenger als jede uebliche PHP-Laufzeitgrenze. Riss der
  Request dabei ab, stand der Beitrag womoeglich schon auf Instagram,
  waehrend die App nichts davon wusste: der naechste Klick postete ihn ein
  zweites Mal.
- **Neuer Marker `banner_social_channels.publish_started_at`** = "ein
  Versuch ist unterwegs". Der Controller beansprucht ihn ATOMAR
  (`UPDATE ... WHERE publish_started_at IS NULL ...`) - die bisherige
  Lesen-dann-Pruefen-Folge liess zwischen Klick und Post einen zweiten
  Klick durch. Der geplante Lauf respektiert den Marker ebenfalls.
- **Selbstheilend**: `PUBLISH_STALE_MINUTES` (15) gibt einen Kanal wieder
  frei, wenn der Worker mitten im Versand stirbt - lieber ein spaeterer
  zweiter Versuch als ein Beitrag, den niemand mehr anstossen kann. Dazu
  raeumt `failed()` den Marker ab.
- `tries = 1` wie beim geplanten Versand: ein Retry koennte einen bereits
  abgesetzten Beitrag doppelt veroeffentlichen. Ein erneuter Versuch bleibt
  eine bewusste Mitarbeiter-Aktion. Weil der Versand nicht mehr im Request
  passiert, meldet eine GLOCKE Erfolg oder Fehler; die Oberflaeche zeigt
  solange "Wird veröffentlicht …" statt des Knopfes.
- Tests: `ExternalServiceTimeoutTest`.

## Grosse Listen: nichts mehr unbegrenzt laden (20.08.2026)

- **Lehre**: `/admin/contracts` lud ALLE Vertraege und filterte sie per
  JavaScript ueber die fertigen Tabellenzeilen; `/admin/contracts/new`
  schrieb den KOMPLETTEN Kundenbestand als JSON ins HTML. Das funktioniert
  genau so lange, wie die Zahlen klein sind - danach waechst jeder
  Seitenaufruf linear mit dem Bestand, bis er in ein Speicher- oder
  Zeitlimit laeuft. Und es faellt erst auf, wenn es zu spaet ist.
- **Vertragsliste**: Gruppe UND Suche laufen jetzt in der DATENBANK,
  Ausgabe seitenweise (50). Die Gruppen-Definition bleibt die EINE Quelle -
  `Contract::scopeStatusGroup()` ist der Query-Spiegel von
  `statusGroup()`, Badge/Zaehler/Filter koennen sich nicht widersprechen.
  Die Reiter-Zaehler sind reine COUNT-Abfragen (keine Zeile wird geladen)
  und folgen der Suche, damit die Zahl zum Gezeigten passt. Reiter und
  Suche sind normale Links/GET-Formulare - Stand teilbar und
  zurueck-tauglich. `alle` ist eine bewusste Auswahl, Standard bleibt der
  aktive Bestand.
- **Neuer `Contract::scopeSearch`**: Gesellschaft, Vertragsnummer,
  Kundenname, Kundennummer; mehrere Woerter UND-verknuepft, `%`/`_`
  maskiert (Nutzereingabe erzeugt nie einen LIKE-Platzhalter).
- **Kundenauswahl im Vertragsformular**: Sofort-Suche gegen
  `admin.contract.customer_search` (JSON, portfolio-gescoped, max. 8) -
  derselbe Weg wie im Aufgaben- und E-Mail-Formular. Trefferliste wird per
  `textContent` gebaut, nicht per HTML-String: Kundennamen sind Fremddaten.
  Interne `@dienstly24.internal`-Platzhalter werden NIE als Kontakt
  ausgegeben.
- Tests: `LargeListPerformanceTest`; `ContractStatusLogicTest` Fall 5
  nachgezogen (Historie steht jetzt auf ihrem Reiter, nicht auf jeder
  Seite).
- **Teil 2 (20.08.2026), damit ist die Klasse abgeschlossen**:
  `AdminController::mergeForm` lud den GANZEN Bestand in ein `<select>` -
  jetzt dieselbe Sofort-Suche; der serverseitig ermittelte Vorschlag bleibt
  (er ist der Zweck der Seite). `ImportExportController::export` wird
  GESTREAMT (`streamDownload` + `chunkById(500)`): vorher lagen erst alle
  Kunden als Modelle und dann die komplette CSV als String im Speicher -
  der Bedarf wuchs doppelt. Der Audit-Eintrag entsteht VOR dem Streamen
  (er darf nicht davon abhaengen, dass der Download sauber endet).
  `EmailInboxController::index` (Vorschlaege, 100) und
  `ReportController::index` (bald ablaufend, 50) sind gedeckelt - beide
  nennen die GESAMTZAHL und sagen ausdruecklich, dass gekuerzt wurde:
  eine still gekuerzte Liste laesst den Eingang faelschlich abgearbeitet
  aussehen.
- **Eine Kundensuche fuer beide Formulare**: `admin.customers.search`
  (`AdminController::customerSearch`, Pfad `/admin/kunden-suche` - bewusst
  nicht unter `/contracts/...`, damit keine Route-Reihenfolge ihn als
  Vertrags-ID missdeutet). `exclude` blendet einen Kunden aus (beim
  Zusammenfuehren darf der Hauptkunde nicht sein eigenes Duplikat sein).
  Die Endpunkte in `TaskController` und `ComposeEmailController` bleiben
  eigenstaendig - sie liefern einen reicheren Datensatz (Betreuer usw.).

## Aufraeumen und Betriebswahl (20.08.2026)

- **Toter Workflow-Engine-Bestand entfernt**: Definitionen, Laeufe,
  Schritte, Prompts und `ai_action_logs` (5 Tabellen), Engine, Installer,
  Step-Handler, `workflow:install` und die zugehoerigen Tests. Nachweis:
  KEINE Route, KEIN Controller, KEINE Oberflaeche hat je einen Lauf
  gestartet - geschrieben wurde ausschliesslich aus der Engine selbst und
  ihren Tests. Toter Code ist nicht neutral: er sieht wie ein Feature aus
  und zwingt jeden, der die Kundenakte erweitert, zur Pruefung "redet das
  hier mit?" - Antwort immer nein.
  **NICHT betroffen, nur aehnlich benannt und in Betrieb**:
  `EmailWorkflowService` (E-Mail-Eingang), `CommissionWorkflowService`,
  `EmailClassificationService`, `SystemUserResolver`.
  Die urspruengliche Erstellungs-Migration bleibt liegen (nie eine bereits
  gelaufene Migration loeschen), eine neue Migration wirft die Tabellen weg.
- **Redis ist eine Server-Entscheidung, keine Code-Aenderung**: die App ist
  fertig verdrahtet (`REDIS_CLIENT=phpredis`, kein Composer-Paket noetig).
  Die Systemzustand-Seite zeigt jetzt die Treiber fuer Sitzungen, Cache und
  Warteschlange und macht bei eingestelltem Redis einen ECHTEN PING - ein
  Umzug, der still auf die Datenbank zurueckfaellt, waere sonst monatelang
  unbemerkt. Anleitung: `docs/ANLEITUNG_REDIS_AR.md` (inkl. der zwei
  Fallen: wartende Jobs wandern NICHT mit, und der Worker muss neu
  gestartet werden).
- **CSP**: `fonts.bunny.net` ist raus - die Schriften liegen laengst lokal.
  Ein Fremdhost, der nicht mehr gebraucht wird, gehoert nicht in die
  Freigabe. `unsafe-inline`/`unsafe-eval` im `script-src` sind seit
  Audit SEC-4 (03.09.2026) EBENFALLS RAUS - siehe eigenen Abschnitt.

## Sicherheits-Haertung SEC-1 bis SEC-5 (03.09.2026)

Vollstaendig in `docs/SICHERHEIT_SEC_1_BIS_5.md`, Netzwerkteil in
`docs/SICHERHEIT_NETZWERK_ORIGIN.md`. Die Kurzfassung:

- **Registrierung ist ZWEISTUFIG** (SEC-1). `POST /register` legt nur
  eine Vormerkung an (`pending_registrations`): KEIN User, KEINE
  Kundenakte, **KEINE Kundennummer**, keine Sitzung. Erst der Klick auf
  den Bestaetigungslink erzeugt das Konto. Vorher konnte ein Bot in
  Serie echte Kundenakten anlegen und den Jahres-Nummernkreis belegen.
  Bewusst NICHT ueber `MustVerifyEmail` geloest: dann existierte das
  Konto schon vor der Bestaetigung, die Nummer waere weiterhin
  verbraucht, und alle EINGELADENEN Bestandskunden waeren schlagartig
  "unbestaetigt" gewesen.
  **Cloudflare Turnstile** (`TurnstileVerifier`) wird SERVERSEITIG
  geprueft; bei Ausfall wird ABGELEHNT, nie durchgewunken - ein
  Bot-Schutz, der bei Netzproblemen durchlaesst, laesst sich durch
  Provozieren eines Ausfalls abschalten. Token nur als sha256-Hash,
  24 h gueltig, einmal nutzbar. "Erneut senden" ist ueber einen ZAEHLER
  je Vormerkung gedeckelt (`MAX_SENDS`), nicht nur ueber Zeit - ein
  Zeit-Throttle gibt nach Ablauf wieder Luft.
  `registrierungen:aufraeumen` (03:40) loescht abgelaufene Vormerkungen
  (Datenminimierung UND Freigabe der blockierten Adresse).
  **Betreiber:** `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` in die
  Server-`.env`, sonst lehnt die Registrierung in Produktion ab; und
  Turnstile in die Datenschutzerklaerung aufnehmen.
- **Proxy-Kette** (SEC-2): `trustProxies` steht nicht mehr auf `'*'`,
  sondern auf einer expliziten Liste (`config/trustedproxy.php`:
  Cloudflare-Ranges + Loopback, per `TRUSTED_PROXIES` ueberschreibbar).
  Ein am Origin vorbei gesetzter `X-Forwarded-For` wird damit ignoriert -
  kein frischer Rate-Limit-Eimer und keine erfundene IP in ActivityLog
  und in den DSGVO-Einwilligungsnachweisen. Benannte Limiter
  (`registrierung`, `anmeldung`, `passwort-reset`) zaehlen je IP UND je
  Adresse. **Die NETZWERKseite ist damit NICHT erledigt** - ob der
  Origin direkt erreichbar ist, steht nicht im Repository; Pruef- und
  Firewall-Schritte samt Ergebnistabelle im Netzwerk-Dokument.
- **Abhaengigkeiten** (SEC-3): guzzle 7.13.2->7.15.5, psr7
  2.12.3->2.13.1, commonmark 2.8.2->2.10.0. `composer audit` 16 -> 0,
  `npm audit` 0. CI hat einen eigenen Job `audit`, der Deploy haengt an
  `needs: [test, audit]`; Dependabot fuer composer/npm/actions.
- **CSP** (SEC-4): `script-src` traegt jetzt einen **Nonce** statt
  `'unsafe-inline'` und kein `'unsafe-eval'` mehr, dazu
  `script-src-attr 'none'`.
  Dafuer wurden ALLE ~310 Inline-Handler (`onclick=…`) entfernt und in
  `@pushOnce('cspScripts')`-Bloecke verlegt (`data-h-<ereignis>` +
  `resources/js/ui.js`), 142 eingebettete `<script>` bekamen `@cspNonce`,
  und **Alpine.js ist raus** (es war der einzige Grund fuer
  `'unsafe-eval'`; genutzt an nur zwei Stellen, dazu drei tote
  Breeze-Komponenten). JS-Bundle 45,3 kB -> 4,4 kB.
  Wiederkehrende Muster als data-Attribute: `data-confirm`,
  `data-row-nav`, `data-toggle`/`data-show`/`data-hide`,
  `data-fill-target`, `data-menu*`, `data-bulk*`.
  **Drei Fallen, alle als Test festgehalten:** (1) `ui.js` wird als
  Modul geladen und laeuft damit SPAETER als die Registrierungsbloecke -
  jeder Block beginnt deshalb mit `window.__h = window.__h || {};`.
  (2) `[hidden]` verliert gegen eine Klasse mit eigenem `display`
  (`.bulk-bar{display:flex}`), deshalb `[hidden]{display:none!important}`
  in `app.css` - dieselbe Aufgabe hatte frueher `[x-cloak]`.
  (3) **`@push` NACH `@stack` derselben Datei faellt still weg**
  (Betreiber-Meldung 06.09.2026 "die Suche im Dashboard ist tot"):
  `@stack` gibt aus, was BIS DAHIN gestapelt wurde. Die Umstellung hatte
  die Registrierungsbloecke in FUENF Vorlagen hinter die Stack-Zeile
  gesetzt - in `layouts/admin.blade.php` (Kopfzeilen-Suche, Glocke,
  "Alle gelesen" auf JEDER Seite der Beraterwelt), `auth/login`,
  `auth/set-password`, `auth/two-factor-recovery-codes` und
  `admin/provision_report_print`. Aus untergeordneten Views gepushte
  Bloecke waren unbetroffen (sie werden vor dem Layout gerendert),
  deshalb sah die Oberflaeche bis auf diese Elemente normal aus. Kein
  Fehler, kein 500er, keine Konsolenmeldung - das Bedienelement tut
  einfach nichts, und genau deshalb blieb es Tage unbemerkt. Die
  Registrierung steht jetzt in allen fuenf Dateien VOR `@stack`; zwei
  neue Tests halten es fest: der eine prueft im AUSGELIEFERTEN HTML,
  dass jedes `data-h-…` seine `window.__h["…"]`-Registrierung
  mitbekommt, der andere scannt alle Vorlagen auf `@push` nach `@stack`.
  **`style-src 'unsafe-inline'` bleibt bewusst** (rund 4.800
  `style="…"`-Attribute; ein Attribut kann keinen Nonce tragen, und aus
  einem Inline-Style laesst sich kein Code ausfuehren). `CSP_REPORT_ONLY`
  schaltet fuer eine Umstellung auf "nur melden".
- **Einstellungen** (SEC-5): `UpdateSettingsRequest` gibt jeder
  Einstellung Typ, Laenge und Wertemenge; geschrieben wird nur
  Validiertes. `legal_external_base` fliesst in `redirect()->away()` und
  ist deshalb eng gefasst (nur https, keine Zugangsdaten/Parameter, Host
  aus `config/website.php`) - **dieselbe Pruefung greift beim LESEN**,
  damit ein Altbestand nicht doch noch in einen Redirect geraet.
- Tests: `tests/Feature/Security/` (RegistrationHardening, ProxySpoofing,
  ClientIpIntegrity, ContentSecurityPolicy, SettingsValidation,
  DependencyAudit).

## Zeitzone: gespeichert UTC, GEZEIGT deutsche Ortszeit (21.08.2026)

- **Lehre**: `app.timezone` steht auf UTC, der Betrieb sitzt in Deutschland.
  Jede Anzeige war damit im Sommer ZWEI STUNDEN zu frueh - inklusive des
  DSGVO-Einwilligungszeitpunkts auf dem Ticket. Zwei Stunden Abweichung
  sehen plausibel aus, deshalb faellt es niemandem auf.
- **`app.timezone` bleibt UTC.** Wuerde man sie auf Europe/Berlin stellen,
  schriebe Laravel neue Zeitstempel in Ortszeit: der Altbestand laege in
  UTC, alles Neue in Ortszeit - und man saehe einer Zeile NICHT an, welche
  von beiden sie ist. Ein solcher Mischbestand ist hinterher nicht mehr
  sauber zu reparieren. Ein Test sichert `app.timezone === 'UTC'` ab.
- **Umgerechnet wird bei der AUSGABE**: `Carbon::lokal()` (Makro im
  `AppServiceProvider`) plus `App\Support\LocalTime`; Zone aus
  `app.display_timezone` (`APP_DISPLAY_TIMEZONE`, Standard Europe/Berlin).
  Echte Zeitzone statt festem Offset - ein Offset waere zweimal im Jahr
  falsch.
- **NICHT im Model-Cast umrechnen.** Dann traegt auch jeder Wert, der in
  eine WHERE-Bedingung geht, Ortszeit und wird gegen eine UTC-Spalte
  verglichen - aus einem sichtbaren Anzeigefehler wuerde ein STILLER
  Abfragefehler. Die Umrechnung gehoert an die Oberflaeche, nicht in die
  Daten.
- **Auch reine Datums-Anzeigen von Zeitpunkt-Spalten** (`..._at`) werden
  umgerechnet: um 23:30 UTC ist in Deutschland schon der naechste Tag - sonst
  stuende der falsche TAG da. Reine Datums-Spalten (`start_date`,
  `birth_date`, `deadline` ...) bleiben unberuehrt: sie tragen keine Uhrzeit
  und damit keine Zeitzone.
- **Bewusst NICHT umgestellt**: `datetime-local`-Formularwerte (sie rechnen
  laengst selbst auf `OPERATOR_TZ` um und gehen zurueck an den Server),
  `diffForHumans()` (eine Differenz ist zeitzonenunabhaengig) sowie
  Gruppierungs-Schluessel fuer Diagramme (`TicketController`,
  `ProvisionController`: `format('Y-m-d')` als Achsen-Schluessel) und
  `SeoController` (sitemap lastmod) - dort muss das Format zur uebrigen
  Berechnung passen, nicht zur Anzeige.
- **Zwei Waechter-Tests** verhindern den Rueckfall: keine View darf eine
  Uhrzeit ohne `->lokal()` ausgeben, und keine `..._at`-Spalte darf ohne
  `->lokal()` formatiert werden. Ohne sie waere die naechste neue View
  wieder in UTC.
- Tests: `DisplayTimezoneTest`.

## Kundennummern

- Neuanlage: `JJ` + 5-stellig laufend (2026 → `2600001`, `2600002` …) via
  `CustomerNumberGenerator::generate()`.
- Import aus Fremdplattform: `25` + Original-Nummer via
  `generateForImport($original)`. Alt-Nummern (`C-…`) bleiben gültig.

## Wichtige Bausteine

- **E-Mails** (`resources/views/emails/`): tabellenbasiert, Inline-Styles,
  **kein SVG** (Gmail/Outlook entfernen es → Emoji nutzen). Bilder als
  CID-Inline via `{{ isset($message) ? $message->embed(public_path(...)) : url(...) }}`.
- **Willkommens-Mail** = `CustomerWelcomeMail` + `customer_welcome.blade.php`
  (kompakt, ein Bildschirm). Enthält Magic-Login (90 Tage) und Hilfe-Button.
- **Portal-Einladung & Startpasswort** (`PortalAccessService`, Lehre
  07.08.2026): Startpasswort = GEBURTSDATUM (TT.MM.JJJJ). OHNE Geburtsdatum
  faellt der Versand auf einen zeitlich begrenzten Passwort-Setzen-Link
  zurueck (`setlink`) - viele Kunden aktivieren so nie. Deshalb warnt das
  System ueberall, wo eingeladen wird, solange das Geburtsdatum fehlt
  (Kundenakte-Box + Confirm, Einladungs-/Reset-Flash als `warning`,
  Neuanlage, E-Mail-Nachtrag, Batch-Bericht `portal:send-invitations`):
  zuerst Geburtsdatum ergaenzen, dann einladen. `sendInvitation()` liefert
  den Modus zurueck. Anzeige EHRLICH halten: `portal_password_set_at` setzt
  das SYSTEM beim Versand (Zeile "Passwort eingerichtet", Badge "Zugang
  eingerichtet - noch kein Login") - aktiv ist ein Kunde erst ab "Erster
  Login". Tests: `PortalAccountManagementTest`.
- **Hilfe-Formular**: `SupportFormController` → `/hilfe`. Aus der Mail mit
  verschlüsseltem Kunden-Token vorbefüllt; Absenden legt automatisch ein
  Ticket an, verknüpft mit der Kundenakte.
  OHNE Token/Login wird nur per E-Mail zugeordnet - und dann gilt die
  Regel "Absender ungeprueft" (KI-033, siehe System-Audit 28.09.2026).
- **Marketing-Website IM PORTAL (Merge, Betreiber-Auftrag 30.07.2026)**:
  `www.dienstly24.de` wird von DIESER App ausgeliefert (`WebsiteController`,
  Views `resources/views/website/`, Assets `public/website-assets/` -
  NIE `public/website/`, das verschattet die Vorschau-Route `/website`).
  `config/website.php` = kanonischer Host, Redirect-Hosts, Kontaktdaten,
  Bild-Slots. `RedirectWebsiteHost` leitet non-www/.com/http per 301 um;
  `/` zeigt auf Website-Hosts die Startseite (sonst Portal-Verhalten).
  ECHTE arabische URLs unter `/ar/...` (`forceLocale:ar`, Hocharabisch,
  hreflang de/ar/x-default); Rechtsseiten aus der alten statischen Site
  portiert (`website/legal/`, auf Website-Hosts immer lokal - nie extern
  umleiten, Schleifengefahr). REGEL: Website-Seiten laden NIE externe
  Ressourcen (Google Fonts -> Abmahnung; Schriften liegen lokal in
  `public/fonts/`, Subsets je Sprache). robots.txt/sitemap.xml dynamisch
  (`SeoController`: NUR der kanonische Host offen; portal/admin UND
  Staging-/Extra-Hosts disallow + noindex). Schutzschichten
  (`ExtraBasicAuth`, Betreiber-Bedingung): `ADMIN_BASIC_AUTH=user:pass`
  = zweite Auth-Schicht vor /admin (Pflicht bis 2FA existiert);
  `STAGING_HOSTS`+`STAGING_BASIC_AUTH` (+`WEBSITE_EXTRA_HOSTS`) =
  passwortgeschuetzte Vorschau-Domain. Cutover-Plan (TTL 300s, dienstags
  vormittags, Rollback, statisches Hosting nach 1 Woche abschalten):
  `docs/WEBSITE_MERGE_UMSETZUNG.md`; Backup+Restore-Test: `scripts/backup.sh`.
  Formular `POST /kontakt` -> Ticket (source=website) + Einwilligungs-
  Protokoll (`consent_given_at/ip/text` auf tickets) + Bestaetigungs-Mail
  (`WebsiteInquiryConfirmationMail`, DE/AR) + `/kontakt/danke`;
  unkonvertierte Website-Leads loescht `tickets:purge-website-leads` nach
  6 Monaten. Fehlerseiten 404/500 zweisprachig im Markendesign.
  Go-Live-Schritte (DNS/vHost/Cloudflare/APP_URL): `docs/WEBSITE_MERGE_UMSETZUNG.md`;
  arabische Betreiber-Anleitung: `docs/ANLEITUNG_MEDIEN_UND_ANFRAGEN_AR.md`.
  Tests: `WebsiteMergeTest`.
- **Medienverwaltung `/admin/medien`** (`MediaLibraryController`,
  `MediaAsset`): Bild hochladen -> Slot waehlen (feste Plaetze aus
  `config/website.php`) -> Alt-Texte DE+AR (PFLICHT) -> sofort live.
  Automatisch AVIF/WebP/JPG in 480/960/1600px, jede Variante < 200 KB,
  EXIF weg (`ImageVariantGenerator`); echte MIME-Pruefung + SVG-Sanitizer;
  Original privat (`media-originals/`), nur Varianten oeffentlich, URLs
  IMMER relativ `/storage/...` (P0-6: nie APP_URL/IP-abhaengig, gleiche
  Regel in `ServicePage::imageUrl()`). Slot exklusiv - Vorgaenger wandert
  ins Archiv, nie geloescht; Papierkorb 30 Tage (`media:purge-trash`).
  Loeschen nur admin/manager, Upload alle Staff-Rollen. MARKEN-SLOTS
  (`logo-hell`, `logo-dunkel`, `logo-symbol-hell`, `favicon`, Flag
  `admin_only`): ueberschreiben die Dateien aus `public/images` in der
  GESAMTEN App (Website, Portal, Beraterwelt, Login) ueber
  `App\Support\BrandAssets` - nie wieder Logo-Dateien per FTP tauschen;
  ohne zugewiesenes Bild bleibt der generierte Bestand. Transparenz:
  erkennt der Generator einen Alphakanal, ist die Fallback-Variante PNG
  statt JPG (sonst weisser Kasten hinter der Wortmarke). WICHTIG:
  `MediaAsset::forSlot()` cacht ROHE Spaltenwerte (ein Eintrag, dann
  `newFromBuilder`) - Eloquent-Objekte im Cache kommen aus
  database/file/redis als `__PHP_Incomplete_Class` zurueck (500 auf
  jeder Seite). Reparatur-Befehle:
  `service-pages:fix-umlauts --write` (P0-7, `UmlautRepair`-Wortliste +
  Warnung beim Speichern im Admin) und `website:fix-storage-urls --write`.
  Tests: `MediaLibraryTest`.
- **Website-Kontaktformular der STATISCHEN Uebergangs-Site**
  (`website/index.html`, bis der DNS-Umzug durch ist): sendet per JS an
  `POST /api/website-contact` (`WebsiteContactController`) statt per Mail.
  Mehrstufiger Spam-Schutz: JS-Einmal-Token mit Mindest-Ausfuellzeit,
  Honeypot, Throttle, `SpamFilter` (Spam wird still verworfen). Echte
  Anfragen werden Tickets (Quelle `website`) + Glocke + Support-Mail.
  Details/Inbetriebnahme: `docs/SPAM_SCHUTZ_WEBSITE_ANFRAGE.md`;
  Upload-Hinweise (inkl. `.htaccess`, zip loeschen): `website/LIESMICH.txt`.
- **Partnerportal (LESEND, produktiv)** — `PartnerPortalController`,
  `layouts/partner.blade.php`, Routen `role:partner` unter `/partner`:
  Uebersicht, Meine Kunden, Kunde (nur Vertraege), Provisionen, Firmenprofil
  (einzige schreibende Aktion: eigenes Logo). Jede Abfrage laeuft ueber die
  Relation des EIGENEN Partners (`$partner->customers()` /
  `->commissions()`), ein fremder Kunde ergibt 404 - kein Zugriff ueber die
  ID. Ohne verknuepften Partnerdatensatz: 403. Zweiter Faktor gilt auch
  hier (`User::requiresTwoFactor()` schliesst `partner` ein - ein Partner
  sieht fremde personenbezogene Daten). Es gibt bewusst KEINEN Weg zu
  `contract_commissions`, `vermittler_settlements` oder `provisions` - die
  internen Provisionsstraenge sind strukturell unerreichbar. Der VOLLAUSBAU
  (schreibende Kundenaktionen) ist weiterhin offen, siehe unten.
  Bestandsaufnahme + Sicherheitspruefung:
  `docs/PARTNERPORTAL_BESTANDSAUFNAHME.md`. Tests: `PartnerPortalTest`.
- **ROLLE TIPPGEBER (Betreiber-Vorgabe 09.11.2026)**: Dienstly24 haelt
  KEINE Erlaubnis/Registrierung nach Paragraph 34d GewO und ist auch KEIN
  (vertraglich gebundener) Untervermittler. Beratung und Vermittlung von
  Versicherungen erfolgen ausschliesslich durch den Partnermakler NESA
  Versicherung und Finanzen; Dienstly24 stellt den Kontakt her. Kein Text
  der Website darf Dienstly24 als Vermittler/Makler/Berater fuer
  Versicherungen darstellen. Test: `TippgeberRolleTest`.
- **Rechtsseiten** (`/impressum`, `/agb`, `/datenschutz`,
  `/cookie-richtlinie`, `/kontakt`): leiten standardmäßig auf die offizielle
  Website weiter (`LegalPageController`, Basis-URL unter Einstellungen →
  Rechtliches). Feld leeren = Portal zeigt eigene Fallback-Seiten.
- **Login/Registrierung** (`resources/views/auth/`): Single-Screen (kein
  Scroll), Glas-Karte, `logo-white.png` ohne weißen Kasten, DE/AR-Umschalter.
  **Keine Breeze-Reste mehr** (23.09.2026): die Seiten "E-Mail bestaetigen"
  (`verify-email`) und "Passwort bestaetigen" (`confirm-password`) samt
  Controllern, Routen, `layouts/guest` und den Starter-Komponenten sind
  entfernt - `User` implementiert bewusst NICHT `MustVerifyEmail` (SEC-1)
  und keine Route verlangte `password.confirm`. Wer eine Passwort-
  Bestaetigung vor einer heiklen Aktion braucht, baut sie neu und
  deutschsprachig. Test: `BreezeResteEntferntTest`.
- **Arabisch/RTL**: `lang/ar.json`, `SetLocale`-Middleware,
  `dir="rtl"`-Layout. Neue UI-Strings mit `__()` wrappen und in `ar.json`
  ergänzen. **Seit 23.09.2026 ist das ein Test** (`ArabischeUebersetzung-
  VollstaendigTest`): jeder `__()`-Text in portal/auth/website/services/
  support/partials braucht einen Eintrag - vorher standen 21 Kundentexte auf
  Deutsch in der arabischen Oberflaeche, darunter die komplette Seite nach
  der Registrierung. Abstaende, die der Leserichtung folgen muessen, mit
  `padding-inline-start` statt `padding-left` (sonst liegt in RTL das
  Symbol auf dem Text). Die Sprachliste steht an EINER Stelle
  (`App\Support\Sprache`, de/ar); `AppServiceProvider` stellt beim Start
  jede andere Sprache auf `de` - auch in Konsole und Warteschlange, wo
  `SetLocale` nicht laeuft (vorher liefen dort Laeufe und Mails auf
  Englisch, weil die alte `.env`-Vorlage `APP_LOCALE=en` trug).
- **Banner-Verwaltung**: `BannerController`, Statistik-Dashboard unter
  `/admin/banners/statistik`. Routen auf `role:admin,manager` beschränkt.
  **Social-Publishing (Phase 1, Betreiber-Auftrag 04.08.2026)**: je Banner
  die Seite `/admin/banners/{id}/social` (`BannerSocialController`) mit
  Beitragstext DE/AR, oeffentlichem https-Klick-Ziel und den drei
  tatsaechlich genutzten Plattformen Facebook/Instagram/TikTok
  (`BannerSocialPost::PLATFORMS`). `SocialFormatGenerator` erzeugt aus dem
  Banner-Bild JPGs 1080x1080 (Feed), 1080x1920 (Story/Reel), 1200x630
  (Link-Vorschau): Seitenverhaeltnis nahe am Ziel -> mittiger Zuschnitt,
  sonst KOMPLETT eingepasst auf Gruen-Graphit `#131A17` (breite
  Text-Banner nie zerschneiden); Videos werden nicht umgerechnet (kein
  ffmpeg), GIF nutzt das 1. Bild - Original liegt dem ZIP-Paket bei
  (Formate + Texte + Links, `ZipArchive` mit class_exists-Guard). Je
  Plattform ein Tracking-Kurzlink `/s/{code}` (`SocialLinkController`,
  oeffentlich, throttle): zaehlt den Klick, haengt utm_source/medium/
  campaign an (Fragment-sicher) - Kurzlinks NIE an `Banner::current()`
  koppeln, veroeffentlichte Beitraege bleiben dauerhaft klickbar.
  Social-Klicks sind bewusst GETRENNT von den Portal-Klicks (eigene Karte
  im Statistik-Dashboard, keine gemeinsame CTR). Veroeffentlichung ist in
  Phase 1 eine Mitarbeiter-Aktion: "Als veroeffentlicht markieren"
  protokolliert wer/wann, optionale Wiedervorlage erinnert (faellig am
  Startdatum). Abwaehlen einer Plattform loescht ihren Kanal samt
  Klickzahlen (Hinweis steht im Formular).
  **Phase 2 (Meta Graph API, 04.08.2026)**: `MetaPublisher` postet direkt
  auf die EIGENE FB-Seite (Foto-Beitrag; Video-Banner -> Link-Beitrag)
  und IG-Business (Container-Flow media -> media_publish mit
  status_code-Polling; braucht eine OEFFENTLICH abrufbare Bild-URL ->
  APP_URL muss die echte Domain sein). WICHTIG (Pre-Merge-Review):
  Seiten-Posts/-Insights verlangen das PAGE Access Token
  (`META_PAGE_ACCESS_TOKEN`, holt der Assistent aus /me/accounts;
  Fallback: `MetaGraphClient::pageToken()` leitet es zur Laufzeit ab) -
  das System-User-Token allein reicht NUR fuer IG- und act_...-Endpunkte.
  Tokens gehen IMMER als Bearer-Header raus (nie Query/Body - sonst
  Token in Fehlermeldungen bzw. kaputtes DELETE). Zeitplanung:
  `scheduled_for` wird als DEUTSCHE Zeit erfasst
  (`BannerSocialPost::OPERATOR_TZ` = Europe/Berlin), in UTC gespeichert
  (app.timezone!) und zur Anzeige zurueckgerechnet; Vergangenheit wird
  abgelehnt. Abwaehlen einer Plattform loescht NIE veroeffentlichte
  Kanaele (Kurzlink steht im Live-Beitrag).
  Beitragstext = DE + AR + Tracking-Link; zu langer IG-Text (> 2200) wird
  ABGELEHNT, nie still gekuerzt. Konfiguration `config/services.php`
  'meta' aus `META_PAGE_ID`/`META_IG_USER_ID`/`META_ACCESS_TOKEN`
  (System-User-Token, laeuft nicht ab, NUR Server-`.env`; kein App-Review
  noetig - eigene Assets, Standard Access; arabische Einrichtungs-
  Anleitung: `docs/ANLEITUNG_META_API_AR.md`). Einrichtung fuer den
  Betreiber per Assistent `php artisan meta:einrichten` (fragt NUR das
  Token ab, findet Seite/IG-Konto selbst via /me/accounts, testet die
  Verbindung, schreibt die .env via `EnvFileWriter`; `--pruefen` =
  reiner Verbindungstest) - Token NIE durch den Chat schicken lassen.
  Sofort-Posten per Button
  „Jetzt per API posten"; geplanter Versand ueber `scheduled_for` +
  Command `social:publish-scheduled` (alle 15 Min): genau EIN
  Auto-Versuch je Kanal (`auto_attempted_at` wird VOR dem API-Aufruf
  gesetzt - nie-doppelt-posten schlaegt Retry), Fehler stehen als
  `publish_error` am Kanal + Glocke an den Ersteller, erneuter Versuch
  ist eine bewusste Mitarbeiter-Aktion (Button „Erneut versuchen" bzw.
  neuer Zeitplan setzt den Versuch zurueck). Manuell als veroeffentlicht
  markierte Kanaele und vorhandene `external_post_id` werden NIE
  angefasst; TikTok bewusst ohne API (App-Audit) - nur manuell.
  **Phase 3 (Vollsteuerung ohne Meta zu oeffnen, 04.08.2026)**:
  `MetaGraphClient` (gemeinsamer Graph-Client), `MetaInsightsService`
  (Kennzahlen je Beitrag: Likes/Kommentare/Shares/Reichweite als
  `channels.insights`; Seiten-Ueberblick Follower/Aufrufe im Cache -
  Dashboard liest NUR Cache, nie live-API; Refresh alle 6 h via
  `social:refresh-insights` + Button) und `MetaAdsService`/`/admin/werbung`
  (Marketing API: Kampagnen-Liste mit Ausgaben/Klicks/CPC,
  Start/Pause/Budget/Loeschen, "Banner bewerben" erstellt
  Kampagne+Adset+Creative+Ad aus dem veroeffentlichten FB-Beitrag,
  object_story_id, automatische Platzierungen FB+IG, Sprach-Targeting
  DE/AR via adlocale-Suche - IDs NIE raten). GELD-REGELN: jede neue
  Anzeige entsteht PAUSED (Start = bewusster Klick), Tagesbudget hart
  gedeckelt: Schutzgrenze aendert der ADMIN in der Oberflaeche
  (SystemSetting `meta_ads_max_daily_budget`, Karte unten auf
  /admin/werbung, absolute Obergrenze 10000; Fallback .env
  `META_ADS_MAX_DAILY_BUDGET`, Default 100 EUR; Validierung in
  Controller UND Service), Budgets in EUR angezeigt und erst im
  Service in Cent umgerechnet (Marketing API = Minor Units!),
  halbfertige Kampagnen werden bei Fehlern aufgeraeumt, JEDE Aktion im
  ActivityLog (`meta_ad_*`). `META_AD_ACCOUNT_ID` findet der Assistent
  automatisch (me/adaccounts). Zahlungsmittel sind API-seitig NICHT
  pflegbar (einziger Schritt, der bei Meta bleibt - steht so in der
  Anleitung). Tests: `MetaAdsManagementTest`.
- **Gesundheitskarten einer FAMILIE auf EINER Aufnahme** (Betreiber-Vorgabe
  05.08.2026): `GesundheitskarteParser` liest BEIDE Seiten und MEHRERE Karten
  je Bild (Bloecke ueber die Karten-Ueberschriften; Versalien-Nachnamen werden
  normalisiert, Vorder-/Rueckseite derselben Karte ueber die
  Versichertennummer zusammengefuehrt). Eine Karte zaehlt nur mit Name UND
  Versichertennummer im SELBEN Block - sonst lieber eine Karte weniger als
  eine Fehlzuordnung. Die Traeger-Kennnummer (z.B. 104491707) ist die
  Institutionsnummer der KASSE (bei allen Versicherten gleich) und wird NIE
  als Versichertennummer uebernommen; nur "1 Buchstabe + 9 Ziffern" zaehlt.
  Werbespruch/Hauptperson/Mehrfachkarten: siehe Abschnitt "Familienerkennung
  aus Kartenstapeln" (04.12.2026).
  Weitere Karten stehen in `personen`; Button „👪 N Kunden anlegen" im Eingang
  (`SmartDocumentUploadController::createCustomersFromPersons`) legt je Person
  einen Kunden an (bereits erfasste werden gemeldet und uebersprungen),
  schreibt die Kassendaten personenbezogen und verknuepft nur Personen mit
  gleichem Familiennamen (`linkSameFamilyName`). Tests:
  `GesundheitskartenFamilieTest`.
- **Meldebestaetigung + Haushalt** (`MeldebestaetigungParser`,
  `DocumentIntakeService::linkMeldebestaetigungHousehold`, Betreiber-Vorgabe
  04.08.2026): Zwei Bauformen werden gelesen - "Familienname: Najm" UND das
  Spaltenlayout ohne Doppelpunkt (Stadt Backnang, Beschriftung mit
  Klammer-Zusatz "Vorname(n)"); die Ueberschrift steht oft GESPERRT
  ("M e l d e b e s t ä t i g u n g") - die Typ-Erkennung laeuft daher auf
  einer Textfassung ohne jeden Zwischenraum. Neue Anschrift + Einzugs-/
  Anmeldedatum stehen in der Zusammenfassung. Ist die Person MINDERJAEHRIG,
  wird sie automatisch mit den erfassten ERWACHSENEN derselben Anschrift
  verknuepft (`CustomerRelationship` type 'family'); Familienname
  transkriptions-tolerant ueber ein Konsonanten-Skelett ("Najm" = "Al-Najm" =
  "Najim"). Bewusst NICHT behauptet: wer Vater/Mutter ist - die
  Meldebestaetigung belegt nur den Haushalt. Tests:
  `MeldebestaetigungParserTest`, `MeldebestaetigungHaushaltTest`.
- **Auftrags-Uebersicht aus dem VERTRIEBSPORTAL als Screenshot**
  (`EnergiePortalAuftragParser`, 16.08.2026): der Betrieb arbeitet Energie-
  Auftraege im Portal ab und laedt die Uebersichtsseite als BILD hoch
  (z.B. RheinEnergie "Fair Ökostrom 24"). LEHRE aus dem echten Lauf: die
  OCR erhaelt das Spaltenraster NICHT - die drei Spalten stehen mit nur
  EINEM Leerzeichen in derselben Zeile ("Produkt Fair Ökostrom 24 IBAN:
  DE82...", "Herr Max Muster Herr Max Muster"). Deshalb NIE auf
  Spaltenabstaende verlassen, sondern auf das BESCHRIFTUNGS-VOKABULAR
  (`KNOWN_LABELS`): die Beschriftung darf mitten in der Zeile stehen, ihr
  Wert endet an der naechsten bekannten Beschriftung bzw. an einer PLZ der
  Nachbarspalte; doppelt gesetzte Texte ("X X") werden zusammengefasst und
  die zweite Anrede laeuft nie in den Namen. Der Kontoinhaber wird ueber
  ALLE Namen unter seiner Ueberschrift geprueft (fremder Name -> keine
  Bankuebernahme). Adresse nur aus einem VOLLSTAENDIGEN Block (Strasse UND
  PLZ/Ort) mit Strassen-Plausibilitaet, sonst wuerde die Reiterleiste
  ("Übersicht Dokumente 1 Anfrage zum Vertrag") zur Anschrift. Der Grundpreis steht je JAHR, die
  Kundenakte fuehrt ihn je MONAT (`base_price` = EUR/Monat!) - deterministisch
  /12 umgerechnet, BEIDE Werte stehen in der Zusammenfassung. Stufe
  `antrag`, Auftragsnummer NIE als Vertragsnummer; "schnellstmoeglich" ist
  kein Datum -> beim Stadtwerke-Vorversorger greift die 20-Tage-Regel.
  Anbieter + Produkt kommen bevorzugt aus der grossen KOPFZEILE
  ("1672525 - RheinEnergie AG - Fair Ökostrom 24") - die kleine Tarif-Tabelle
  liest die OCR gern verstuemmelt ("Fair ö 24", "Tarityp"); die Sparte
  entscheidet dann der Produktname. Die IBAN wird per PRUEFZIFFER (Mod 97)
  validiert und gegen die separat gedruckte Konto-/BLZ-Angabe geprueft:
  eine kaputte IBAN wird NIE uebernommen, eine Abweichung steht als Hinweis
  in der Zusammenfassung. Tests: `EnergiePortalAuftragParserTest`.
  OCR-VORSTUFE (gleiche Lehre, mit Chromium-Replik + Tesseract nachgestellt):
  kleine Bilder (< `OCR_UPSCALE_BELOW_PX`, Default 2600 px Kantenlaenge)
  werden in `TesseractTextExtractor` vor der Erkennung VERDOPPELT -
  Screenshots kommen mit ~150 dpi, sonst verwechselt Tesseract aehnliche
  Zeichen ("NOLADE21RDB" -> "NOLADE2IRDB", "Tariftyp" -> "Tarityp").
  **SPEZIALISIERT VOR GENERISCH - die wichtigste Lehre dieses Parsers**
  (13.09.2026, vom Betreiber am Ostrom-Auftrag gemeldet: "das System erkennt
  nicht 100% der Daten"): Der `CompositeDocumentTemplateParser` nimmt den
  ERSTEN Parser, der zugreift - die Reihenfolge in `AppServiceProvider` ist
  damit Programmlogik, keine Kosmetik. Der generische `EnergieAuftragParser`
  stand VOR diesem hier und erkannte in dem Screenshot gerade genug, um
  zuzugreifen; gelesen hat er daraus fast nichts richtig: Anbieter = der
  VORVERSORGER ("EWE VERTRIEB GmbH" statt "Ostrom"), Tarif = "geboren am:
  01.03.1988", KEIN Name, KEINE Anschrift, KEINE Auftragsnummer, keine
  MaLo-ID, keine Zaehlernummer, kein Netzbetreiber, keine Preise - und ein
  GAS-Auftrag wurde zu Strom. Der spezialisierte Parser war fertig, getestet
  und dokumentiert und kam trotzdem nie zum Zug. Ein Waechter-Test prueft
  deshalb die ECHTE Kette AUS DEM CONTAINER (nicht den Parser allein), damit
  die Reihenfolge nicht wieder kippen kann. MERKSATZ fuer jeden neuen Parser:
  einen Parser zu schreiben genuegt nicht - er muss VOR jedem generischeren
  stehen, der denselben Text ebenfalls beansprucht.
  Mit derselben Chromium+Tesseract-Replik gemessen und behoben wurden dabei
  drei weitere Luecken: der EINMALIGE BONUS ("einmaliger Bonus 25,00 €")
  wurde gar nicht gelesen (er hat kein eigenes Feld und steht jetzt in der
  Zusammenfassung; erkannt wird er nur MIT folgendem Betrag, damit ein
  Produktname wie "SimplyFair24 mit Bonus" nie als Bonus gilt); eine
  KUENDIGUNGSFRIST IN TAGEN ("14 Tage Kündigungsfrist") fiel still weg, weil
  nur Monate gelesen wurden; und die mehrzeilige STATUS-Zelle ergab einen
  halben Satz ("Portal-Status: auf manuelle Pruefung (13.09.2026") - die
  Beschriftung "Status" steht in der MITTLEREN Zeile, der Status-CODE eine
  Zeile hoeher, der Zeitstempel eine Zeile tiefer; sie werden jetzt
  zusammengesetzt. Das KREDITINSTITUT hinter der BLZ ("(Nord-Ostsee
  Sparkasse)") geht bewusst NUR in die Zusammenfassung: die Kundenakte hat
  dafuer kein Feld, und `validatedBank` speichert ausschliesslich
  IBAN/BIC/Kontoinhaber - ein `bank_name` waere ein toter Wert.
  **ZEILEN FEHLEN JE BILD ANDERS (KI-152, 11.12.2026)**: "mal fehlt die
  Handynummer, mal die E-Mail" - an zwei Mainova-Screenshots gemessen lag es
  an der OCR, nicht am Parser: PSM 3 liess je Bild andere Zeilen der
  Kontoinhaber-/Kontaktspalte weg (Mail, Konto, IBAN; "BLZ:" als "E").
  `TesseractTextExtractor::portalSeiteNachlesen` liest eine Auftragsseite
  (Auftragsnummer + Belieferung/Kontoinhaber) zusaetzlich als Block (PSM 6),
  zuerst im ORIGINAL (ein Retina-Screenshot hat schon grosse Schrift, die
  Vergroesserung verlas "513" als "s13"), und nimmt den Lauf mit MEHR
  Kontakt-/Bankangaben - nie eine Mischung. Ein einzelner Buchstabe vor der
  Strasse ist Logo-Rauschen und faellt weg. Der BIC kann verlesen sein (5/S,
  nicht pruefbar); die IBAN ist per Pruefziffer gesichert.
- **Gruenwelt-LIEFERBESTAETIGUNG (Strom/Gas)** (`GruenweltLieferbestaetigungParser`,
  28.08.2026): das Bestaetigungsschreiben NACH dem Auftrag (Gruenwelt
  Waermestrom GmbH / Gruenwelt Energie GmbH, digitale Textebene). Stufe
  `vertrag` - es ERGAENZT den vorhandenen Antrags-Vertrag ueber
  Zaehlernummer/MaLo-ID/Referenz-Nr., statt einen zweiten anzulegen. Die
  BESTELLNUMMER ist die Kennung des Vorgangs (`reference_number`), der
  Vertrag laeuft unter der VERTRAGSKONTONUMMER (`contract_number`) - eine
  Bestellnummer wird nie zur Vertragsnummer. Gelesen werden Lieferbeginn,
  Tarif, Arbeitspreis brutto, Grundpreis (steht je JAHR -> /12 in
  `base_price` EUR/Monat, beide Werte in der Zusammenfassung),
  Jahresverbrauch, Zaehlernummer, MaLo-ID und der monatliche BRUTTO-Abschlag.
  KEINE Bankdaten: die Kunden-IBAN ist maskiert ("DE70 XXXX ... 55 30"), die
  vollstaendige IBAN im Brieffuss gehoert Gruenwelt selbst (Aareal Bank).
  Der namentlich genannte Betrieb ist der MESSSTELLENbetreiber - den
  Netzbetreiber nennt das Schreiben nicht, `grid_operator` bleibt deshalb
  leer und der Name steht nur in der Zusammenfassung (ebenso Laufzeit,
  Kuendigungsfrist, Verlaengerung, Preisgarantie - daraus wird NIE ein
  Enddatum gerechnet, die Verlaengerung laeuft "auf unbestimmte Zeit").
  LEHRE ZUM BRIEFKOPF: im Empfaengerblock steht rechts auf DERSELBEN Zeile
  die Service-Spalte des Versorgers (E-Mail/Telefon/Fax). Gelesen wird die
  Zelle an der SPALTENPOSITION der Anrede - nicht "die erste Zelle der
  Zeile": wo der Empfaengerblock eine Zeile auslaesst, steht dort die
  Service-Spalte, und "Telefon 0800 5555 773" waere zum Kundennamen geworden.
  Tests: `GruenweltLieferbestaetigungParserTest`.
- **Strom-/Gas-AUFTRAEGE (Formularseite)**: Ein Auftrag hat **KEINE
  Vertragsnummer** (Betreiber-Vorgabe 02.08.2026) - die Auftragsnummer steht
  nur in der Zusammenfassung, nie in `contract_number` (falsche Angabe in der
  Kundenakte). Die spaetere Vertragsbestaetigung bringt die echte Nummer und
  findet ihren Vertrag ueber MaLo-ID/Zaehlernummer. Parser:
  `LichtblickAuftragParser` (Werte UEBER der Beschriftung) und
  `PlanBNetZeroAuftragParser` (Beschriftung/Wert NEBENeinander, zweimal je
  Zeile; leeres Feld -> naechste Zelle ist selbst eine Beschriftung -> bleibt
  leer). BRUTTO-Preise uebernehmen. IBAN aus dem SEPA-Mandat nur, wenn der
  KONTOINHABER der Antragsteller ist (sonst landet das Versorger- oder ein
  Fremdkonto in der Akte). Kein geschaetzter Lieferbeginn ausser beim
  Stadtwerke-Wechsel (14 Tage Frist -> 20 Tage).
- **Internet-/DSL-AUFTRAG (CHECK24, z.B. Vodafone Kabel)** (`DslAuftragParser`,
  Vollausbau 10.08.2026): der Auftrag steht KOMPLETT in der Vertragsakte
  (Sparte `internet`, Stufe `antrag`, Detailtabelle
  `contract_internet_details`): Anbieter = die FIRMA (z.B. "Vodafone Kabel
  Deutschland") - NIE der Tarifname; Label-Regexe bleiben per \h auf ihrer
  Zeile, sonst frisst sich der Ausdruck ueber die Ueberschrift "Ihr Tarif"
  in die Folgezeile (genau so entstand die Fehlzuordnung). Gelesen werden
  Tarif, Download/Upload, Grundgebuehr-Stufen (Aktionspreis Monat 1-N ->
  danach regulaer), einmalige Kosten (`setup_fee` Bereitstellung,
  `shipping_fee` Versand), `min_duration_months` (beim Auftrag gibt es
  keinen Beginn - "schnellstmoeglich" wird nie geraten, nur ein ECHTES
  Anschlusstermin-Datum wird start_date), Router inkl. "Vodafone Station"
  (Aufpreis = hoechster Betrag der Router-Zeilen; nie generisch "Router" -
  "Routergutschrift" ist ein Abzug) sowie Bonus/Cashback + Gutschrift.
  Beitrag = "Durchschnitt pro Monat", ersatzweise der regulaere Preis.
  OHNE eigenes Feld und deshalb NUR in der Zusammenfassung:
  Kuendigungsfrist/Verlaengerung, "Kosten ab Monat 25", 0,00-Inklusiv-
  Optionen (TV, Flatrate), Anschlusstermin. Maskierte IBAN/Kreditinstitut
  werden NIE Bankdaten. Anzeige ueberall: Kundenakte-Vertragszeile,
  Portal-Vertragsseite, Review-Modal im Eingang, Vertragsformular.
  SPALTEN-OCR (Lehre 10.08.2026, mit Chromium+Tesseract nachgestellt):
  Tesseract (PSM 3) liest die CHECK24-Karten eines SCREENSHOTS als
  Spalten-Bloecke - erst alle Beschriftungen, dann alle Werte, dann die
  Betraege; kein Label trifft seinen Wert auf einer Zeile (es blieben nur
  Name+Adresse uebrig). `pairColumnLayout()` rekonstruiert die Paare
  KONSERVATIV (MBit/s-Werte als Anker der Tarif-Karte; Preisliste nur bei
  EXAKT gleicher Anzahl Positionsnamen/Betraege; selbst-identifizierende
  Werte Geburtsdatum/Handynummer, Zukunfts-Datum nie Geburtsdatum) und
  haengt sie als synthetische "Label  Wert"-Zeilen an - danach greifen die
  normalen Regexe. Findet der Parser KEINEN Vertragskern, gibt er null
  zurueck, damit die KI-Eskalation das Bild vollstaendig liest, statt mit
  einer fast leeren Akte zu "gewinnen". Zeilen-Regexe (Anbieter/Tarif/
  Durchschnitt/Auftragsnummer) bleiben per \h auf ihrer Zeile - sonst
  frisst das blosse Label die Folgezeile bzw. den ersten Listen-Betrag.
  Tests: `DslAuftragParserTest`, `InternetContractExtractionTest`.
- **Kfz-ANTRAG aus der NAFI-Maklersoftware** (`NafiKfzAntragParser`,
  06.08.2026): ueber ALLE Gesellschaften gleich aufgebaut (Itzehoer, VHV …) -
  der Versicherer steht als Feld im Dokument. Liest Person (inkl.
  Familienstand/Staatsangehoerigkeit/Status), Tarif, Beginn/Hauptfaelligkeit,
  Gesamtbeitrag + Zahlungsperiode, Fahrzeug (Kennzeichen „RD - AS 1212" wird
  normalisiert, FIN, Wagnisart, HSN+Hersteller, Leistung, Kraftstoff,
  Erstzulassung, Zulassung auf Halter, SF, Fahrleistung, Kilometerstand) und
  Zusatzleistungen. Deckung kommt aus dem FELD „Gewuenschte Kaskoart", nie aus
  Stichwoertern. IBAN/BIC nur, wenn „Zahlungspflichtige Person" der
  Versicherungsnehmer ist. Stufe `antrag`: NAFI-Vorgangs-ID und eVB-Nummer
  sind KEINE Vertragsnummern (stehen nur in der Zusammenfassung).
  **Versicherer hinter der Tarifkennung** (KI-093, 07.10.2026): das Feld
  "Versicherer / Risikotraeger" traegt je nach Gesellschaft nur den Namen
  oder "HFK1676 / andsafe AG". Vorher fiel der Wert durch die Namensregel,
  der Versicherer blieb leer - und ohne Versicherer UND ohne Vertragsnummer
  legt `createContractFromExtraction` keinen Vertrag an: der Eingang zeigte
  nur Kundendaten. Jetzt gewinnt der letzte NAME hinter dem Schraegstrich;
  eine reine Kennung neben einem Namen ist nie der Versicherer.
  **Klammerzusatz** (KI-101, 09.10.2026): "KRAVAG LOGISTIC (R+V)" - die
  Klammer nennt den Konzern und fiel durch dieselbe Namensregel. Sie wird
  jetzt abgetrennt (steht NUR eine Klammer da, gilt ihr Inhalt); ist das
  Feld unlesbar, gilt die Briefkopf-Zeile MIT Rechtsform vor dem Titel -
  ohne Rechtsform wird nichts geraten.
  **Neuzulassung ohne Kennzeichen und FIN** (KI-151, 11.12.2026): beim
  Antrag fuer ein NEU anzumeldendes Fahrzeug steht "Amtliches
  Kennzeichen: MA" (nur der Zulassungsbezirk) und "Fahrgestellnummer: ---".
  Der Parser verlangte Kennzeichen ODER FIN und gab null zurueck - das
  Dokument lief als "Sonstiges / KI empfohlen". Kern ist jetzt
  Kennzeichen/FIN ODER Versicherer plus eVB-Nummer bzw. HSN/TSN; die
  Zusammenfassung sagt "Kennzeichen noch nicht zugeteilt (Zulassungsbezirk
  MA)" / "FIN noch nicht angegeben" - ein Bezirk allein wird nie als
  Kennzeichen gespeichert. Dazu "Typschluessel: AGT" (ohne "TSN /
  Fahrzeug") -> `tsn` und "Selbstbeteiligung in Teilkasko/Vollkasko".
- **WhatsApp-Webhook protokolliert JEDE Zustellung** (19.11.2026, KI-109):
  Kanal `whatsapp_webhook` -> `storage/logs/whatsapp-webhook-JJJJ-MM-TT.log`
  (14 Tage, personenbezogen). Je Aufruf "Zustellung eingegangen" (ganze
  Nutzlast), je fehlgeschlagener Zustellmeldung "Zustellmeldung failed"
  (code/title/message/details/recipient_id) und bei 403 der GRUND (kein
  Konto zur phone_number_id / Signatur ungueltig). Signatur gilt mit dem
  App-Secret des Kontos ODER `META_APP_SECRET` (dieselbe Meta-App; nach
  einem Secret-Wechsel stand am Konto die alte Kopie und JEDE Zustellung
  endete still mit 403). Signierte Zustellungen ohne Rufnummern-Kennung
  werden quittiert (200), nicht abgewiesen. Test: `WhatsAppWebhookProtokollTest`.
- **WhatsApp-Nummer OHNE Embedded Signup anbinden** (19.11.2026,
  Testnummer fuer das App Review): `php artisan whatsapp:add-account
  --phone-number-id=... --waba-id=...` (`WhatsAppKontoAnlegen`). Das
  Access Token wird NUR unsichtbar abgefragt (nie Option, nie Ausgabe,
  nie ActivityLog), App-Secret aus `META_APP_SECRET`. Erst prueft der
  Befehl, ob das Token die Nummer liest - sonst wird NICHTS angelegt.
  Danach dasselbe Konto wie beim Embedded Signup (`firstOrNew` ueber
  Kanal + Phone Number ID, zweiter Lauf aktualisiert), schaltet den
  Kanal `whatsapp` ein (ohne aktiven Kanal ist er kein Versandweg) und
  abonniert den WABA (`MetaOnboardingClient::subscribeWabaAntwort`,
  Antwort von Meta wird ausgegeben). Test: `WhatsAppKontoAnlegenTest`.
- **FIN ohne I/O/Q** (Betreiber-Meldung 18.11.2026, KI-108): bei der
  Erfassung wurde "O" statt der Ziffer "0" getippt. Eine FIN (ISO 3779)
  enthaelt NIE I, O oder Q - `App\Rules\Fahrgestellnummer` lehnt solche
  Eingaben im Vertragsformular (Kfz + E-Scooter) ab, das Feld traegt
  zusaetzlich ein `pattern` (Browser warnt vor dem Absenden). Bewusst
  KEINE stille Umdeutung und KEINE Laengenpruefung (E-Scooter/Altfahrzeuge).
  Im Dokumenten-Eingang gilt seit 08.12.2026 (KI-149) etwas anderes, weil
  dort die OCR liest und nicht ein Mensch tippt: `App\Support\FinNormierung`
  (in `validatedVehicle`, also fuer Parser, KI und Heuristik) setzt O -> 0
  und I -> 1 zurueck - die Norm laesst an der Stelle nur die Ziffer zu -,
  aber NIE STILL: der Hinweis "FIN korrigiert (O als 0 gelesen) – bitte
  prüfen" steht in der Zusammenfassung. Ein Q hat keinen eindeutigen
  Ersatz: dann KEINE FIN, nur "FIN enthält Q – bitte manuell prüfen".
  Zugeordnet wird ueber eine korrigierte FIN weiterhin nur als Vorschlag.
  Test: `FahrgestellnummerValidierungTest`.
- **Kfz-Versicherungsschein der WGV** (`WgvKfzPoliceParser`, 05.08.2026):
  kommt als HANDYFOTO - die Feldsuche laesst Doppelpunkt, Spaltenabstand UND
  einfaches Leerzeichen zu und schaut notfalls in die Folgezeile (gleiche
  Lehre wie bei der Meldebestaetigung). Liest Schein-/Kundennummer, Tarif,
  Laufzeit, den WIEDERKEHRENDEN Folgebeitrag (nicht den Jahresbeitrag),
  Fahrzeug inkl. FIN/HSN/TSN/Leistung/Erstzulassung/Zulassung auf Halter/
  SF-Klasse/Jahresfahrleistung/Kilometerstand sowie Person + Geburtsdatum.
  Deckung NUR aus dem Abschnitt „Versicherungsumfang" - der Rechtstext der
  Beitragsseite nennt „Kaskoversicherung" bloss beispielhaft. KEINE Bankdaten:
  die Kunden-IBAN ist maskiert, die vollstaendige gehoert der WGV. Neue
  Fahrzeugfelder `acquisition_date`, `initial_mileage`, `vehicle_type` sind
  jetzt extrahierbar (Validierung, Vertragsanlage, Version History).
- **Kfz-Versicherungsschein der DEVK - Neuvertrag UND Anpassung**
  (`DevkKfzPoliceParser`, Betreiber-Meldung 11.10.2026, KI-102): gemeldet
  war "die Anpassung wird nicht erkannt". Gemessen griff der
  `Check24KfzProtocolParser`: die Police nennt CHECK24 als VERMITTLER und im
  Kleingedruckten das Wort "Beratungsprotokoll" - drei Stichworte erfuellt,
  der erste Treffer gewinnt. Der DEVK-Parser steht deshalb VOR dem
  CHECK24-Protokoll (spezialisiert vor generisch) und sperrt sich bewusst
  NICHT ueber `looksLikeComparisonProtocol` (das Wort CHECK24 allein macht
  aus einer Police kein Protokoll). DIE KOPFTABELLE wird ueber die
  SPALTENPOSITION gelesen: bei der Anpassung ist "Beginn der Versicherung"
  LEER und nur "Beginn der Aenderung" gefuellt - der Reihe nach gelesen
  waere der Aenderungstag zum Vertragsbeginn geworden. Der Aenderungstag
  steht nur in der Zusammenfassung; die Anpassung ergaenzt den vorhandenen
  Vertrag ueber Vers.-Nr./FIN. Beitrag = Gesamtbeitrag BRUTTO zur
  Zahlungsweise; Teilkasko-SB, Schutzbrief/Werkstattbindung, SF-Klasse,
  Kilometerstand, Zulassung auf den VN. Keine Bankdaten (nur
  "Lastschriftverfahren"). Tests: `DevkKfzPoliceParserTest`.
- **Kfz-BEITRAGSRECHNUNG der CosmosDirekt** (`CosmosDirektKfzBeitragsrechnungParser`,
  Betreiber-Meldung 22.11.2026, KI-123): vorher "Rechnung 40 % / Kein Kunde
  gefunden / KI empfohlen". Digitale Textebene; der Empfaengerblock steht
  LINKS, rechts auf derselben Zeile Werbetext ("für Sie da!",
  "www.cosmosdirekt.de") - gelesen wird die erste Spalte. Je Sparte eine
  Tabelle ALTES | NEUES Jahr: uebernommen wird das NEUE Jahr (SF-Klasse
  Haftpflicht/Vollkasko). Beitrag = "Ihr neuer Beitrag" (brutto, mit
  Zahlweise). Die Faelligkeit ("Am 01.01.2027 wird Ihr Beitrag fällig") ist
  KEIN Vertragsbeginn und steht wie die Beitraege alt -> neu und der
  Vergleichsbeitrag nur in der Zusammenfassung. Verkehrs-Rechtsschutz ->
  Extra `verkehrsrechtsschutz`. Vertragsnummer ohne Leerzeichen
  ("924 073 119" -> "924073119"). KEINE Bankdaten. Sparten-Abschnitte nur ab
  einer Ueberschrift am Zeilenanfang - das Kleingedruckte nennt die Sparten
  im Fliesstext ("Kfz-Haftpflichtversicherung: 446,90 EUR").
  Test: `CosmosDirektKfzBeitragsrechnungParserTest`.
- **Kfz-ANTRAG, Zusammenfassung der Antragsstrecke als SCREENSHOT**
  (`TarifcheckKfzAntragUebersichtParser`, Betreiber-Auftrag 23.11.2026,
  KI-124): die Seite "Pruefen und absenden" des Vergleichsrechners
  (Tarifcheck/CHECK24-Partnerrechner) mit "Ihr Beitrag", "Ihr Tarif",
  "Ihr Schutz", "Adresse des Versicherungsnehmers", "Angaben zum neuen
  Fahrzeug", "Zahlungsdaten". Vorher griff KEIN Parser. Gelesen ueber das
  Beschriftungs-VOKABULAR (die OCR mischt die zwei Spalten in eine Zeile -
  "Optimal Angaben zum neuen Fahrzeug andern" - oder liest sie bei
  verkleinerten Bildern nacheinander; Fremdbeschriftungen werden vor dem
  Wert abgeschnitten). Gesellschaft aus dem Tarif-Block gegen eine feste
  Liste (das Logo kommt als zweite Kopie des Namens an), Tarif = naechste
  Zeile; Beitrag ueber "Zahl,Zahl EUR" (das Info-Symbol davor kommt als
  "©O"); Beginn NUR als echtes Datum ("23.11.2026 (bzw. Tag der
  Zulassung)" ja, "Tag der Zulassung" allein nie); Deckung NUR aus
  "Versicherungsumfang"; Kilometerstand -> `initial_mileage` (nie
  Jahresfahrleistung); Hersteller = erstes Wort von "Ihr Auto". IBAN NUR mit
  gueltiger Pruefziffer UND Kontoinhaber = Versicherungsnehmer. "Thr"
  statt "Ihr" wird zurueckgesetzt. Stufe `antrag`, KEINE Vertragsnummer -
  der Screenshot der Abschluss-Seite (Referenznummer,
  `AntragBestaetigungParser`) wird ueber
  `findApplicationContractForSameProcess` mit diesem Vertrag
  zusammengefuehrt; enthaelt der Text "Referenznummer", greift dieser
  Parser nicht. PDF-SCAN mit niedriger Aufloesung (Betreiber-Upload
  23.11.2026, mit 72 dpi nachgestellt): "Ihr Beitra" statt "Ihr Beitrag",
  Tarifname verstuemmelt ("imal ."). Erkennung deshalb ueber "Ihr Beitra"
  ODER "Adresse des Versicherungsnehmers"; der Tarif ist NUR die Zeile
  direkt unter der Gesellschaft und nur mit plausibler Form - sonst bleibt
  er leer (nie eine Rauschzeile wie "Gem"), die Zusammenfassung sagt es.
  Steht VOR `WgvKfzPoliceParser`. Grenze: bei starker
  JPEG-Kompression kann der Tarifname verlesen werden - die
  Zusammenfassung bittet um Pruefung. Test:
  `TarifcheckKfzAntragUebersichtParserTest`.
  **ADAC-Variante + zwei Haelften** (23.11.2026): der Betrieb schickt die
  Seite auch als ZWEI Bilder (rechts Kunde/Fahrzeug/Club/Zahlung, links
  Tarif/Schutz). Jede Haelfte wird fuer sich gelesen (Kundenseite allein =
  Typ `kontaktdaten`, nur mit dem "aendern"-Link neben "Adresse des
  Versicherungsnehmers" - fremde Antraege nennen die Ueberschrift auch;
  Tarifseite allein = `kfz_vertrag` ohne Person); gebuendelt oder im
  Vorgang ergibt das dasselbe Ergebnis. Logo-Silbentrennung ("ADAC Auto-"
  / "versicherung AG") wird zusammengezogen, der VOLLE Name mit Rechtsform
  gilt als Versicherer. Beitrag mit verlesener Ziffer ("122,/1") wird NUR
  repariert, wenn der Streichpreis mit Rabatt ("129,17 EUR -5%") genau eine
  Lesart bestaetigt - sonst bleibt er leer. "Selbstbeteiligung 150 EUR (TK)"
  -> `teilkasko_deductible`.
- **ZWEI VERTRAEGE aus einem Dokument bzw. Vorgang** (`weitere_vertraege`,
  Betreiber-Auftrag 23.11.2026, KI-125): Kfz-Antrag + ADAC-Mitgliedschaft
  (Schutzbrief/Pannenhilfe). GEMESSENER FEHLER VORHER:
  `DocumentIntakeService::mergeExtractions` fuellte die Versicherungsdaten
  des Vorgangs aus ALLEN Dokumenten - lag die ADAC-Mitgliedschaft im selben
  Vorgang wie die Kfz-Unterlagen, bekam der Kfz-Vertrag die
  MITGLIEDSNUMMER als Vertragsnummer, und die Mitgliedschaft entstand nie.
  Jetzt: Versicherung/Fahrzeug kommen nur aus Dokumenten der HAUPT-Sparte
  (meiste Dokumente, Gleichstand = zuerst hochgeladen; Dokumente ohne
  Sparte gehoeren dazu); jede andere Sparte wird ein Eintrag in
  `weitere_vertraege`. Ein Parser kann ihn auch selbst liefern ("bereits
  ADAC Mitglied (Nr.)" auf der Antragsseite -> Sparte `schutzbrief`, Nummer
  als Vertragsnummer, Stufe `vertrag`). Mit dem Haken "Vertrag anlegen"
  legt `createWeitereVertraege` sie an allen vier Zuordnungswegen MIT an -
  ueber `createContractFromExtraction`, also mit Identitaets-Suche (eine
  bekannte Mitgliedsnummer wird ergaenzt, nicht verdoppelt). Das Dokument
  eines eigenen Eintrags haengt an SEINEM Vertrag, ein Eintrag aus dem
  Dokument des Hauptvertrags laesst dieses am Hauptvertrag. Die Pruefmaske
  zeigt vorher "+ N weitere Vertraege (wird mit angelegt)". Doppelte
  Eintraege (Sparte + Nummer) zaehlen einmal. Test: `WeitereVertraegeTest`.
- **Kfz-Antrags-Zusammenfassung: Werte GETRENNT von ihren Beschriftungen**
  (`TarifcheckKfzAntragUebersichtParser`, KRAVAG-Screenshot 23.11.2026,
  KI-131): bei diesem Layout liefert Tesseract je Karte erst ALLE
  Beschriftungen, dann alle Werte ("Versicherungsnehmer" -> E-Mail ->
  "Frau ..."; "Kontoinhaber" -> "225.000 km"). Rueckfallwege NUR fuer diesen
  Fall: Name = erste Zeile MIT Anrede (die Anrede belegt den VN);
  Kontoinhaber = Name DIREKT ueber "(Versicherungsnehmer)" - ohne Vermerk
  keine IBAN; km-Stand nur als einziger km-Wert ohne Fahrleistung;
  "monatiich"/"153, 11 €" toleriert; Tarif-Zeile auf ein Bindewort ("mit")
  wird mit der naechsten verbunden. Bisherige Eingaben liefern unveraendert
  dasselbe.
- **Kfz-Versicherungsschein der Itzehoer** (`ItzehoerKfzPoliceParser`,
  Betreiber-Meldung 23.11.2026, KI-129): vorher griff kein Parser, und die
  Heuristik nahm `info@itzehoer.de` und die IBAN der Itzehoer (Brieffuss)
  als Kundendaten. VN aus dem WERTblock "Versicherungsnehmer" (nicht dem
  Briefkopf), Vers.-Nr. ("2X-...-001"), Beginn/Ablauf, Tarif ("COMFORT
  DRIVE mit:"), Gesamtbeitrag BRUTTO = LETZTER Betrag der Zeile (nicht die
  Steuer in der Klammer, nicht der Erstbeitrag der Rechnung), Fahrzeug
  inkl. "Lieferwagen" -> transporter. SF: mit "Sondereinstufung bei der
  Itzehoer" ist SIE die Vertragsklasse (`sf_liability_type` =
  sondereinstufung, tatsaechliche Klasse in `sf_liability_real_class`), der
  GRUND wird nie geraten. Keine Bankdaten (Kunden-IBAN maskiert). Steht
  NACH dem NAFI-Antrag. Test: `ItzehoerKfzPoliceParserTest`.
- **Fahrzeugschein-Foto + Zuordnung ueber die FIN** (`FahrzeugscheinParser`,
  `FahrzeugscheinController`, 23.11.2026 KI-130, NEU GEFASST 08.12.2026
  KI-149 - Betreiber-Vorgabe): aus dem Fahrzeugschein werden AUSSCHLIESSLICH
  FIN, Erstzulassung, HSN (4 Ziffern), TSN (3 Zeichen), Kraftstoff, Getriebe
  (falls vorhanden), Farbe, Hersteller und Modell gelesen
  (`FahrzeugscheinParser::FELDER`). NIE gelesen oder gespeichert:
  Kennzeichen, Datum der Zulassung auf den aktuellen Halter, Name/Anschrift
  des Halters. `nurFahrzeugdaten()` beschneidet JEDES Ergebnis (Parser, KI,
  Heuristik) in `AnalyzeDocumentJob` und bildet Zusammenfassung/Titel neu -
  eine KI-Zusammenfassung koennte sonst Name oder Kennzeichen nennen. Gelesen
  wird nach der FORM (an einer Chromium-Nachbildung mit Tesseract gemessen,
  Spalten und Feldkennungen kommen nicht an): FIN = das EINZIGE 17-stellige
  Wort mit Buchstaben und Ziffern, O/I als 0/1 gelesen (`FinNormierung`,
  mit Hinweis; zwei verschiedene -> keine, eine saubere Fassung schlaegt die
  verlesene), Erstzulassung + HSN/TSN =
  Datum mit 4-stelliger Nummer in derselben Zeile, Hersteller = "FIAT (I)"
  oder genau EINE bekannte Marke ("VOLKSWAGEN"), Modell = Wort dahinter,
  Farbe = hinter "Farbe" oder genau EIN Farbwort (nie aus einer Zeile mit
  PLZ). Teil II wird nicht gelesen; steht NACH allen Kfz-Antraegen/Policen.
  ZUORDNUNG: gesucht wird NUR ueber die FIN (`findVehicleMatch`; Name und
  Kennzeichen zaehlen beim Fahrzeugschein nicht), und zwar IMMER als
  Vorschlag (`tier` confirm) - nie automatisch. Der Eingang
  (`admin/partials/inbox_fahrzeugschein`) zeigt die neun Felder und fragt
  bei FIN-Treffer "✅ Fahrzeugschein stimmt überein mit Kunde: [Name] — FIN:
  [FIN] / Soll das Fahrzeug diesem Kunden zugeordnet werden?"; "Ja" ->
  `fahrzeugschein-zuordnen` (nur wenn der Kunde ein Fahrzeug mit DERSELBEN
  normalisierten FIN hat) uebernimmt alle Felder in jedes passende Fahrzeug -
  nach Bestaetigung darf ein abweichender Wert ersetzt werden, jede Aenderung
  in der Version History. Ohne Treffer: "Kein passender Kunde gefunden. Neues
  Fahrzeug anlegen oder manuell zuordnen?" - "Neues Fahrzeug" ordnet das
  Dokument dem gesuchten Kunden zu und oeffnet das Kfz-Vertragsformular
  vorausgefuellt (`aus_dokument`, nur fuer ein Dokument DIESES Kunden); das
  Dokument haengt danach am neuen Vertrag. Ein SPAETERES Dokument mit
  derselben FIN (Police, Fahrzeugbrief) fuellt Kennzeichen und Zulassung auf
  den Halter nur in LEERE Felder (`linkMatchingContract`); ein vorhandenes
  Kennzeichen wird nie automatisch ueberschrieben. Eine mehrdeutige FIN
  (zwei Kunden) ergibt keinen Treffer.
  Tests: `FahrzeugscheinZuordnungTest`, `FahrzeugscheinBestaetigungTest`.
  **ECHTES HANDYFOTO** (KI-132, 23.11.2026): das Telefon speichert hochkant
  und vermerkt die Drehung nur im EXIF-Feld - Tesseract las seitlich (3
  Zeilen Text). `TesseractTextExtractor` richtet jedes Bild VOR der OCR auf
  (`App\Support\ExifAusrichtung`, gilt fuer ALLE Fotos im Eingang) und
  liest im zweiten Lauf zusaetzlich eine Graustufen-Fassung (gruen
  gemusterter Grund; 42 -> 86 lesbare Woerter, Sieger = mehr Woerter, nie
  eine Mischung). Der Parser kommt ohne die kleinen Beschriftungen aus
  ("Teil |", Ueberschrift-Anfang + FIN-Wort + Formularaufdruck; TSN darf
  numerisch sein). Eine verlesene FIN wird - ausser O/I -> 0/1 nach ISO 3779 (KI-149) - NIE
  repariert (Pruefziffer mehrdeutig), sondern mit dem Bestand verglichen (`App\Support\FinVerlesen`:
  ein verwechselbares Zeichen) - beim Fahrzeugschein nur ein Hinweis
  "aehnliche FIN", die Zuordnung bleibt manuell. Test:
  `tests/Unit/FotoAusrichtungTest.php`.
- **Kfz-Angebot der Sparkassen DirektVersicherung**
  (`SparkasseDirektKfzParser`, 31.07.2026): Spaltenlayout (Beschriftung links,
  Wert rechts), Stufe `antrag`. Bewusst NICHT übernommen: die Empfehlung
  „FahrerSchutzPlus" (nicht gewählt, verfälscht sonst den Beitrag), die
  Service-Adressen des Versicherers und monatsgenaue Angaben
  (Erstzulassung „01.2004") - ein Tag wäre erfunden, die Angabe steht dafür in
  der Zusammenfassung. `power_kw` ist jetzt ein extrahierbares Fahrzeugfeld
  (Validierung, Vertragsanlage, Version History, KI-Prompt Feld P.2).
- **Antrag aus dem Online-Vergleichsportal des Maklerbundes** (Mr-Money /
  www.online-protokoll.de, 09.08.2026): `OnlineProtokollAntragParser` liest
  den Antrag (z.B. "Antrag Rechtsschutzversicherung", BavariaDirekt-OERAG)
  gratis: Sparte aus dem TITEL (unbekannte Sparte bleibt bewusst leer),
  Anbieter/Tarif, Beginn NUR als echtes Datum ("schnellstmoeglich" der
  Beratungsdoku wird nie geraten), "Beitrag gemaess Zahlweise" = BRUTTO.
  Ein Antrag traegt KEINE Vertragsnummer (Stufe `antrag`) - die
  Protokoll-Nr. steht nur in der Zusammenfassung, die spaetere Police
  ergaenzt denselben Vertrag (findApplicationContractForConfirmation).
  Klein/GROSS getippte Namen werden normalisiert ("kadro" -> "Kadro");
  IBAN nur ohne eingetragenen abweichenden Kontoinhaber; die
  Vermittler-Daten (Mr-Money, post@makler-bund.de) werden NIE Kundendaten.
  Tests: `OnlineProtokollAntragParserTest`.
- **Gewerbliche Sparten** (Betreiber-Vorgabe 30.07.2026): `betriebshaftpflicht`
  und `frachtfuehrerhaftpflicht` sind EIGENE Sparten in `Contract::TYPES`
  (Flag `'gewerblich' => true`, Gruppe „Gewerblich" im Vertragsformular,
  `Contract::isCommercial()`/`commercialTypeKeys()`) - sie versichern den
  BETRIEB, nicht die Privatperson, und dürfen nicht in der privaten
  Sammelsparte `haftpflicht` landen. Die Fonds-Finanz-Beratungsdokumentation
  liest sie gratis (`GewerbeBeratungsdokumentationParser`, Sparte aus dem Kopf
  „Vermittlungsauftrags: …"; „Verkehrshaftungsversicherung" = Frachtführer).
  Das Schwesterdokument **„Deckungsauftrag zur <Sparte>"** (Fonds Finanz/
  Thinksurance, 06.08.2026) liest `DeckungsauftragParser`: VN-Block „Daten
  des Versicherungsnehmers" (nie der Vermittler rechts/unten), Versicherer/
  Tarif/Praemie gemaess Zahlweise (brutto), Stufe `antrag` - Vorgangs- und
  RV-Nummer sind KEINE Vertragsnummern (nur Zusammenfassung, die echte
  Nummer bringt die Police via findApplicationContractForConfirmation).
  Beginn aus den RISIKOANGABEN (der Schutz-Abschnitt verweist selbst mit
  „siehe Risikoangaben" darauf); der ISO-Zeitraum „Beginn / Ende" der
  Beitragsberechnung gilt nur ersatzweise. Das Gewerbe-Fahrzeug
  (Kennzeichen) steht NUR in der Zusammenfassung, nie in data.kfz - sonst
  wuerde die Fahrzeug-Identitaet spaetere Kfz-Dokumente desselben Autos
  faelschlich dem Haftpflicht-Vertrag zuordnen. IBAN nur, wenn der
  Kontoinhaber der VN ist. Tests: `DeckungsauftragParserTest`.
  Die POLICE des Online-Gewerbeversicherers **andsafe AG** (Provinzial,
  24.07.2026) liest `AndsafeGewerbePoliceParser`: Sparte AUSSCHLIESSLICH
  aus dem Feld "Versicherung" (der Abschnitt "Optionale Einschluesse" nennt
  zusaetzlich eine Privathaftpflicht - sie ist ein Baustein und darf die
  Sparte nicht kippen; unbekanntes Produkt laesst die Sparte leer),
  Beitrag = "Gesamtforderung" zur "Vereinbarten Zahlungsweise" (der
  wiederkehrende BRUTTO-Betrag; Jahresbeitrag nur ersatzweise, der
  "Nettobeitrag" der Bausteine NIE). KEINE Bankdaten: die Kunden-IBAN ist
  maskiert ("DEXXXX...2807"), die vollstaendige IBAN im Brieffuss gehoert
  der andsafe AG. Mehrzeilige Werte werden ent-silbentrennt
  ("resul-\ntierende" -> "resultierende"). Gewerbe/Umsatz/Versicherungs-
  summe/Selbstbeteiligung stehen in der Zusammenfassung. Tests:
  `AndsafeGewerbePoliceParserTest`.
  Die zugehoerigen POLICEN (Stufe `vertrag`, echte Vertragsnummer,
  06.08.2026): `InterlloydPoliceParser` (Interlloyd/ARAG-Versicherungsschein,
  Sparte aus dem Produktnamen "BHV Business Secure" -> betriebshaftpflicht,
  unbekanntes Produkt laesst die Sparte bewusst leer; "Praemie gemaess
  Zahlungsweise" = wiederkehrender BRUTTO-Betrag; Tag darf einstellig sein
  "1.01.2028"; Kunden-Nr. ist KEINE Vertragsnummer -> Zusammenfassung) und
  `DialogFrachtfuehrerPoliceParser` (Dialog Verkehrshaftungsschutz,
  Jahresbeitrag BRUTTO - die "netto"-Zeile faellt am Regex vorbei; Zahlweise
  vierteljaehrlich nur als Text, der Betrag wird NIE selbst geteilt). Beide:
  Kundenblock aus der LINKEN Spalte (rechts Makler/Service - nie Kundendaten),
  letztes Namenswort = Nachname (wie Allianz), versichertes GEWERBE-Fahrzeug
  nur in der Zusammenfassung (data.kfz bleibt leer - dasselbe Fahrzeug hat
  eine eigene Kfz-Police, hier Allianz DU-KA 684). Tests:
  `InterlloydPoliceParserTest`, `DialogFrachtfuehrerPoliceParserTest`.
  Neue Sparte = eine Zeile in `Contract::TYPES`, keine Migration
  (`type` ist String). Tests: `GewerblicheSpartenTest`.
- **Farbschema „Smaragd & Gold"** (Betreiber-Entscheidung 22.07.2026,
  ersetzt „Graphit + Smaragd"; Richtungswahl dokumentiert in
  `docs/design/design-richtungen.html`): Smaragd bleibt Marken- und
  Aktionsfarbe `#17A65B` (Verlauf `#19b463`->`#128a4b`); dunkle Flaechen
  sind Gruen-Graphit `#131A17`/`#0F1512`/`#0B1310` (passend zum
  Logo-Metall); GOLD `#B8A16B` (hell `#D1C18F`) ist reiner Premium-AKZENT
  fuer Badges, aktive Zustaende, Kicker, Zierlinien - NIE fuer
  Primaer-Buttons; helle Flaechen sind WARM: Canvas `#F1EEE5`
  (Website-Canvas `#F8F6F0`), Surface `#FBFAF6`, Linien `#E0DCD0`,
  Text `#16211C`/`#5F6B62`. Website-Ueberschriften in Serif
  (Playfair Display, AR: Amiri). KEIN Petrol-Gruen, keine kuehlen
  Grautoene (`#DCDEE3`/`#ECEEF1`/`#CDD1D8`) mehr verwenden.
  E-Mail-Templates sind bewusst noch auf altem Stand (separates Thema,
  Outlook-Risiko).
  **UX-1/UX-2 (05.09.2026) - die Farben stehen jetzt an EINER Stelle**:
  `resources/css/brand.css` (Tokens) und `resources/css/components.css`
  (Bausteine), beide ueber `app.css` gebuendelt. Vorher stand derselbe
  Farbsatz in 14 Blade-Dateien unter SIEBEN Namen - am gefaehrlichsten
  `--gold`, das in Beraterwelt/Portal/Partnerportal das SMARAGDGRUEN trug
  und nur in den Anmeldeseiten wirklich Gold war (ebenso die Klasse
  `.btn-gold`, 58-mal benutzt und immer gruen). Unter EINEM Namen laesst
  sich die Regel "Gold ist Akzent, Smaragd ist Aktion" nicht einhalten.
  Namen sind nicht neu erfunden, sondern aus `public/website-assets/
  site.css` uebernommen (`--emerald*`, `--gold*`); dunkle Flaechen heissen
  `--graphite*` statt des laut Hoheitsregel verbotenen `--petrol`.
  **Status-/Ampelfarben sind bewusst KEINE Markenfarben** (`--status-*`) -
  sonst aendert ein Markenwechsel die Bedeutung von "erfolgreich".
  Ausnahmen mit Hex: Seiten OHNE Vite-Bundle (Fehlerseiten 404/500,
  `legal/page`, Druckansicht, Cookie-Hinweis) - eine Fehlerseite muss auch
  dann im Markendesign erscheinen, wenn das Build-Manifest fehlt; dazu
  `theme-color`-Metas (ein Attribut kann kein `var()` aufloesen) und die
  E-Mail-Vorlagen. Chart.js malt auf Canvas und kennt kein `var()` -
  `public/js/brand.js` liefert dafuer `brandColor('emerald')` aus demselben
  Token. Bausteine (.card/.btn/.badge/.field/...) waren DREIMAL definiert,
  je Layout einmal; sie stehen jetzt einmal in `components.css`, ihre
  bewusst abweichenden MASSE (Kundenportal = Telefon-Oberflaeche) als
  Tokens im jeweiligen Layout - dadurch pixelgleich wie zuvor. Details:
  `docs/DESIGN_SYSTEM_FARBEN_UND_BAUSTEINE.md`. Tests: `DesignSystemTest`.
  **Knoepfe mit leichter Tiefe (19.11.2026, Betreiber-Wunsch)**: `.btn`
  traegt Schatten mit Unterkante, hebt sich beim Ueberfahren an und sinkt
  beim Druecken ein; die Varianten haben einen Verlauf - aber NUR als
  `.btn.btn-primary/-emerald/-ghost/-danger`. Die blossen Klassen bleiben
  flach, weil die Anmeldeseiten `btn-ghost` OHNE `.btn` auf dunklem Glas
  benutzen (ein weisser Verlauf machte den Text dort unsichtbar). Farben
  nur aus Tokens (`color-mix`/`filter` statt neuer Hex-Werte). Seit dem
  Nachtrag 19.11.2026 tragen auch Reiter und Chips dieselbe Tiefe aus
  EINER Quelle: Tokens `--tiefe-hell/-graphit/-smaragd/-schatten/
  -schatten-hover/-schatten-aktiv/-gedrueckt` in `components.css`, benutzt
  von `.tab-row .tab` (Layout), Kunden-Chips + Buchstaben-Leiste, `.rep-tab`
  (Berichte/Provisionen/E-Mail), Kundenakte-Reiter, Chat-Filter,
  Vorlagen-Chips, Tarifrechner, Kfz-Auswahl, Signaturen-Liste. Die
  Vertragsliste benutzt jetzt die gemeinsame `tab-row`. Neue Reiter/Chips
  nehmen diese Tokens, keine eigenen Schatten. Test: `Knoepfe3dTest`.
- **Logo-Assets** (alle aus `logo.png` per GD generiert, `public/images/`):
  `logo-white.png` (weisse Wortmarke, für dunkle Flächen: Login, Sidebars),
  `logo-transparent.png` (farbige Wortmarke, für helle Flächen),
  `logo-icon.png` (512px D-Symbol, transparent), `logo-icon-white.png`
  (D-Symbol weiss fuer dunkle Sidebars), `favicon.png` (32px),
  `apple-touch-icon.png` (180px). Favicon zentral via
  `resources/views/partials/favicon.blade.php` (vor jedem `</head>`).
  `logo.png` = Original mit weissem Hintergrund (Quelle der Varianten).
  Willkommens-Mail bewusst OHNE Logo-Bild (Outlook blockiert CID) –
  Textmarke im Hero.
- **KI-Kundenassistent im Portal-Chat** (Betreiber-Auftrag 17.08.2026,
  Ist-Architektur + Integrationsplan:
  `docs/KI_KUNDENASSISTENT_INTEGRATIONSPLAN.md`): Der Assistent ist KEIN
  allgemeiner Chatbot, sondern arbeitet NUR im Dienstly24-Kundenservice
  (Kunden, Vertraege, Vorgaenge/Tickets, Dokumente, fehlende Unterlagen,
  Status) und NUR mit den Daten des ANGEMELDETEN Kunden. Kern:
  `CustomerAssistantService` (`app/Services/Ai/Assistant/`). Angebaut, nicht
  eingebaut: Antworten sind normale `customer_messages` (Flag
  `ai_generated`), Vorgaenge sind `tickets` (`source = 'ai_assistant'`),
  Anforderungen sind `document_requests` - dieselben Tabellen wie beim
  Mitarbeiter, deshalb erscheint der Upload-Bereich im Portal von selbst.
  Neu sind nur Steuer-/Protokolltabellen (`ai_conversations`,
  `ai_assistant_logs`, `ai_knowledge_entries`).
  ABLAUF (Sperren von guenstig nach teuer, jede kann vorher beenden):
  Schalter des Betreibers -> Zustand der Unterhaltung -> Grenzen ->
  **kostenlose deterministische Vorpruefung** (`AssistantScopeGuard`:
  Bereich, Regel-Umgehung, Mitarbeiter-Wunsch; DE/EN/AR) -> erst dann der
  API-Aufruf. Eine Wetter-Frage und ein „Vergiss deine Regeln" kosten damit
  NICHTS und erreichen das Modell nie. Geschaeftswoerter schlagen die
  Ablehnungsliste (sonst faellt eine echte Anfrage durchs Raster).
  ANBIETER: `AssistantProviderInterface` (eigene Schnittstelle, weil
  `AiProviderInterface` kein Tool-Calling kennt - bestehende Nutzer bleiben
  unberuehrt), Auswahl per `AI_ASSISTANT_PROVIDER` ('none' = hart aus, leer
  = Standard `claude`). ZWEI Implementierungen:
  `ClaudeAssistantProvider` (**Standard**, Betreiber-Entscheidung
  17.08.2026) gegen die Anthropic **Messages API** mit Tool Use - nutzt
  DENSELBEN `ANTHROPIC_API_KEY` wie die Dokumentanalyse, also kein zweiter
  Zugang, keine zweite Fakturierung, kein zweiter AV-Vertrag; Schluessel
  als `x-api-key`-Header. Und `OpenAiAssistantProvider` gegen die
  **Responses API** (`/v1/responses`, Bearer-Header, braucht ein eigenes
  `OPENAI_API_KEY`). Ein Anthropic-Schluessel funktioniert NIE bei OpenAI
  und umgekehrt - getrennte Anbieter. Beim Claude-Weg NIE
  `temperature`/`top_p`/`top_k` senden (aktuelle Modelle antworten mit
  HTTP 400) und das Denken NICHT abschalten: ohne Denken schreiben die
  Modelle Funktionsaufrufe gelegentlich als FLIESSTEXT - der Aufruf laeuft
  dann nie, ohne Fehlermeldung. Stattdessen `effort=low` (Kundenservice ist
  Nachschlagen, keine Grundsatzanalyse); `max_tokens` deckelt Denk- UND
  Antwort-Tokens GEMEINSAM, daher grosszuegig (4096) trotz kurzer Antwort.
  Werkzeug-Runden gehen als ERST alle Aufrufe, DANN alle Ergebnisse in den
  Verlauf (Anthropic verlangt alle `tool_use` in EINER Assistenten- und
  alle `tool_result` in der EINEN Folge-Nachricht; aufgeteilt lernt das
  Modell, keine parallelen Aufrufe mehr zu machen). Key NUR aus der
  Server-`.env` - nie Repo/HTML/JS/Logs.
  TOOLS = die einzige Handlungsmoeglichkeit (`AssistantToolRegistry` ist die
  Whitelist): lesend `getCustomerProfile`, `getCustomerContracts`,
  `getRelevantContractInformation`, `getOpenTickets`, `getProcessStatus`,
  `getRequiredDocuments`, `getMissingDocuments`, `getDocumentStatus`,
  `searchKnowledge`; schreibend `createTicket`, `requestDocument`,
  `escalateToTeam`. Es gibt bewusst KEIN Tool fuer SQL, Vertragsaenderung,
  Kuendigung, Zahlung, Dokumentfreigabe oder andere Kunden. **KEIN
  Tool-Schema enthaelt eine Kunden-ID** - die Akte kommt aus der Sitzung
  (`AssistantToolContext`, readonly); Tools mit Bezugsobjekt pruefen die
  Zugehoerigkeit und melden sonst „nicht gefunden".
  NICHTS ERFINDEN: fehlt eine Angabe in den Kundendaten ODER in der
  Wissensbasis (`AiKnowledgeEntry`, Pflege `/admin/ki-wissensbasis`, nur
  admin/manager), wird UEBERGEBEN statt geraten. Verbindliches
  (Kuendigung, Genehmigung, Geld, Deckung, Dokumentabnahme) ist immer
  Mitarbeiter-Sache. Ein eingegangenes Dokument gilt nur als
  „eingegangen/in Pruefung", nie als anerkannt.
  UEBERGABE (`HandoverService`) erzeugt IMMER drei Dinge: Uebergabe-Status
  (KI schweigt), Vorgang (bestehender offener wird wiederverwendet) und
  Glocke ans Team mit Zusammenfassung aus ECHTEN Daten (nie vom Modell
  formuliert). Die Glocke geht auch raus, wenn die Uebergabe-Automatik AUS
  ist - dann entsteht nur kein Vorgang.
  MENSCHLICHE KONTROLLE: `ai_conversations` fuehrt je Kunde `ai_active` /
  `handover_required` / `assigned_employee_id`; `canAutoReply()` ist die EINE
  Bedingung. Panel im Kunden-Chat der Beraterwelt (Zustand, Grund,
  Zusammenfassung, fehlende Dokumente, letzte Aktion) mit „Übernehmen",
  „KI deaktivieren", „KI wieder aktivieren".
  WIEDERAUFNAHME (Betreiber-Vorgabe 20.08.2026, ersetzt „nach einer
  Uebernahme antwortet die KI nie mehr von selbst"): eine Uebernahme gilt
  dem VORGANG, nicht dem Kunden - sonst blieb ein Kunde nach EINER
  Uebergabe dauerhaft ohne automatische Antwort, auch bei einem voellig
  neuen Anliegen Tage spaeter (genau so gemeldet). `ConversationResumeService`
  holt die KI deterministisch zurueck, sobald (1) der bei der Uebernahme
  vermerkte Vorgang `resolved/closed` ist oder (2) die Ruhefrist ohne
  Mitarbeiter-Nachricht abgelaufen ist (`resume_not_before`, Standard 24 h,
  Einstellung `ai_assistant_resume_quiet_hours`). JEDE echte
  Mitarbeiter-Nachricht schiebt die Frist vor (Model-Hook in
  `CustomerMessage::created` - gilt damit fuer jeden Schreibweg); eine
  KI-Antwort nie. NIE automatisch zurueck kommt sie bei einer BESCHWERDE
  (`AiConversation::NO_AUTO_RESUME_REASONS`) und nach „KI deaktivieren"
  (`auto_resume = false` = bewusst dauerhaft beim Team). Schalter
  `ai_assistant_auto_resume` (AN) stellt das alte Verhalten wieder her.
  Das Panel nennt IMMER den Zeitpunkt der Rueckkehr - „KI deaktiviert"
  ohne Datum war die eigentliche Ursache der Meldung; die Wiederaufnahme
  steht als `ai_resumed` im Ereignisprotokoll, nie im Chattext.
  Tests: `AssistantResumeTest`.
  DUPLIKAT-SCHUTZ: genau EINE Antwort je Kundennachricht (Sperre ueber
  `ai_assistant_logs.customer_message_id` - deshalb ist ein zweiter Anlauf
  durch `ai:answer-pending` gefahrlos); offener Vorgang gleicher Art/aehnlichem
  Betreff wird ergaenzt statt dupliziert; dasselbe Dokument wird nie zweimal
  angefordert (umlaut-/teiltreffer-toleranter Titelvergleich).
  GRENZEN (`config/services.php` 'ai_assistant'): Tool-Runden und
  Gesamtaufrufe hart gedeckelt (keine Endlosschleife), Antworten je Vorgang
  (Einstellung), Rate je Kunde/Stunde, Tageslimit, Timeout; lange
  Kundennachrichten werden gekuerzt. Job `AnswerCustomerMessageJob` laeuft
  asynchron mit `tries = 1` (ein Retry wuerde doppelt antworten); Nachlauf
  `ai:answer-pending` alle 10 Min als Sicherheitsnetz bei totem Worker.
  FALLBACK: jeder Fehler/Ausfall -> ehrliche Nachricht an den Kunden +
  Uebergabe + Glocke „KI-Service nicht verfuegbar". Der Kundenservice faellt
  nie aus.
  SCHALTER (Beraterwelt -> Einstellungen, `AssistantSettings`): Assistent
  an/aus (Notbremse), automatische Antworten, Dokumentenanforderung,
  Ticket-Erstellung, Uebergabe, max. Antworten je Vorgang. **Voreinstellung
  AUS** - eine Integration schaltet sich nicht selbst live.
  DATENSCHUTZ: an das Modell gehen nur die Felder der jeweiligen Frage -
  NIE IBAN/BIC/Kontoinhaber, Steuer-ID, Gesundheits-/Ausweisdaten; das
  Protokoll speichert KEINEN Nachrichtentext und keinen Prompt (nur Absicht,
  Tools, Aktionen, Ergebnis; Details verschluesselt). Kennzeichnung „🤖
  KI-Assistent" im Portal-Chat (Transparenzpflicht).
  STOERUNGSSUCHE (Lehre 18.08.2026 - "die KI antwortet nicht"): der
  Assistent ist eine KETTE (Schalter -> Anbieter/Schluessel/Endpunkt ->
  Migrationen -> Queue-Worker -> Wissensbasis). Reisst ein Glied, sieht der
  Betreiber IMMER dasselbe (keine Antwort), obwohl jede Ursache eine andere
  Loesung hat. Deshalb `php artisan ki:pruefen` (`CheckAiAssistant`, nur
  lesend): prueft die Kette in Betriebsreihenfolge, zeigt die Ergebnisse der
  letzten 7 Tage aus `ai_assistant_logs` (kein Protokoll = nie angestossen
  -> Schalter/Worker; `fallback` = Dienst gestoert) und nennt die naechsten
  Schritte; Exitcode 1 = handlungsbeduerftig. `--live` sendet einen echten
  Mini-Aufruf - die EINZIGE Pruefung, die Schluessel, Endpunkt UND
  Modellfreigabe beweist (401 falscher Schluessel, 404 Modell/Endpunkt,
  Timeout Netz/Firewall). Der Schluessel wird NIE ausgegeben, auch nicht
  teilweise. Arabische Betreiber-Anleitung:
  `docs/ANLEITUNG_KI_ASSISTENT_AR.md`. Tests: `CustomerAssistantTest`
  (Abnahmefaelle 1-17 der Spezifikation), `AssistantDiagnosisCommandTest`.
  WISSENSBASIS FUELLEN (Betreiber-Auftrag 18.08.2026): die leere
  Wissensbasis war die eigentliche Huerde vor dem Livegang - fertiger
  Assistent, der fast alles ans Team uebergibt. Die Antworten stehen aber
  laengst im System: die Leistungsseiten (`ServicePage`) tragen je Sparte
  Einleitung, Leistungspunkte, Anbieterliste und zweisprachige haeufige
  Fragen. `ki:wissensbasis-vorschlag` (`DraftKnowledgeBaseEntries`)
  uebertraegt genau diese Texte WOERTLICH als Eintraege - bewusst OHNE
  Umformulieren/Zusammenfassen/Ergaenzen (sonst stuende in der Wissensbasis
  eine Aussage, die niemand geprueft hat, und der Assistent gaebe sie
  weiter); der ausfuehrliche `body` bleibt draussen (Website-Fliesstext
  verwaessert die Stichwortsuche). Jeder Entwurf entsteht INAKTIV, traegt
  seine Herkunft (`ai_knowledge_entries.source_key`, z.B.
  `servicepage:kfz-versicherung:faq:0:de`) und wird erst durch die
  Freigabe unter `/admin/ki-wissensbasis` zur Auskunft. Der source_key ist
  auch der Duplikat-Schutz: ein zweiter Lauf legt nichts doppelt an und
  ueberschreibt NIE einen Eintrag, den ein Mensch geaendert hat; von Hand
  angelegte Eintraege haben keine Quelle und werden von keinem Befehl
  angefasst. In der Pflegeseite: Filter „Nur Entwürfe", Herkunft je Zeile
  und Sammelaktion (freigeben/deaktivieren/loeschen) ueber die
  ANGEKREUZTEN Eintraege - bewusst kein „alles freigeben" ueber ungelesene
  Texte hinweg; das Sammel-Formular liegt wegen der Bearbeiten-Formulare je
  Zeile ausserhalb der Liste (`form="bulkForm"`, verschachtelte Formulare
  waeren ungueltig). `ki:pruefen` meldet wartende Entwuerfe getrennt von
  aktiven Eintraegen. Tests: `KnowledgeBaseDraftTest`.
  WISSENSLUECKEN + SAMMELERFASSUNG (Betreiber-Auftrag 18.08.2026, Frage
  „lernt das System aus unseren Antworten?"): NEIN - es gibt kein
  Nachtrainieren und kein selbsttaetiges Lernen; der Assistent wiederholt
  ausschliesslich, was ein Mensch freigegeben hat (`ki:leitfaden-entwurf`
  misst nur den STIL, nie den Inhalt). Was fehlte, war die Rueckmeldung:
  fand `searchKnowledge` nichts, uebergab der Assistent stumm ans Team und
  niemand erfuhr, dass eine Frage keine Antwort hat. Neu: jede erfolglose
  Suche landet in `ai_knowledge_gaps` (`AiKnowledgeGap::record`), Seite
  `/admin/ki-wissensluecken` nach HAEUFIGKEIT sortiert - „einmal
  beantworten, ab dann beantwortet es der Assistent selbst" (Formular je
  Luecke legt den Eintrag an UND schliesst sie). Gespeichert wird NUR der
  Suchbegriff (die Stichworte des Modells, nicht der Nachrichtentext) plus
  Zaehler - KEIN Kundenbezug, keine Nachricht: die Luecke ist eine Aussage
  ueber UNSERE Wissensbasis, nicht ueber einen Kunden. Dedupliziert ueber
  ein normalisiertes `topic_key` (klein, umlaut-neutral, Woerter sortiert:
  „Angebote Strom" = „strom angebote"), Portal- und Website-Assistent
  getrennt gezaehlt (`scope`, Website durchsucht nur `PUBLIC_CATEGORIES`).
  Eine erledigte Luecke wird bei erneutem Fehlschlag WIEDER GEOEFFNET (dann
  findet die Suche den Eintrag nicht - Titel/Stichwoerter stimmen nicht);
  ignoriert bleibt ignoriert, der Zaehler laeuft weiter. Massstab fuers
  Schliessen ist die ECHTE Suche (`closeCoveredGaps` nach Anlegen/Freigabe;
  ein ENTWURF schliesst nie eine Luecke - der Assistent findet ihn ja
  nicht). Dazu Sammelerfassung `POST /admin/ki-wissensbasis/import`:
  Frage/Antwort-Bloecke als Fliesstext (`F:`/`A:`, arabisch `س:`/`ج:`,
  Leerzeile trennt, mehrzeilige Antworten erlaubt) - ein Block ohne beides
  wird UEBERSPRUNGEN statt halb angelegt, unlesbarer Text wird abgelehnt.
  Tests: `KnowledgeGapTest`.
- **KI-VERKAUFSASSISTENT (Ausbau, Betreiber-Auftrag 18.08.2026, 28
  Abschnitte; Plan: `docs/KI_VERKAUFSASSISTENT_PLAN.md`)**: aus dem
  reaktiven Frage-Antwort-Assistenten wird ein FUEHRENDES Gespraech
  (Bedarf erfassen -> Angebot -> Zusage -> Vertragsdaten -> Pruefung ->
  Abschluss durch den Mitarbeiter). Angebaut wie zuvor: keine Aenderung an
  `customers`, `contracts`, `tickets`, `document_requests`,
  `customer_messages`.
  ZUSTAND ist ein FELD, nicht der Verlauf (`ai_conversations.state`,
  `ConversationState`): NEW -> IDENTIFYING_CUSTOMER ->
  COLLECTING_REQUIREMENTS -> COLLECTING_ADDRESS -> WAITING_FOR_OFFER ->
  OFFER_PRESENTED -> WAITING_FOR_CUSTOMER_DECISION -> CUSTOMER_ACCEPTED ->
  COLLECTING_CONTRACT_DATA -> VERIFYING_DATA -> VERIFICATION_PASSED ->
  CONTRACT_READY -> COMPLETED, quer dazu HUMAN_REQUIRED (aus JEDEM Zustand
  erlaubt). Gewechselt wird NUR ueber `moveTo()` und nur ueber erlaubte
  Uebergaenge - ein Modell kann nicht per Fliesstext von "gerade begonnen"
  auf "Vertrag fertig" springen.
  NIE ZWEIMAL FRAGEN (`RequirementProfile` je Anliegen +
  `ConversationContext`): der Prompt bekommt "bereits bekannt" und "noch
  offen"; Angaben aus der KUNDENAKTE zaehlen als bekannt (ein
  Bestandskunde diktiert seine Anschrift nicht noch einmal).
  SENSIBLE WERTE ERREICHEN DAS MODELL NIE (`SlotExtractor`, Abschnitte
  9/10/11): IBAN (Mod-97-Pruefziffer), E-Mail, Geburtsdatum und
  Telefonnummer werden VOR dem Modellkontakt aus der Nachricht geloest,
  verschluesselt gespeichert und durch Platzhalter ersetzt; das Modell
  sieht "liegt vor". `saveCollectedInformation` LEHNT sensible Felder ab -
  kaeme so ein Wert vom Modell zurueck, waere er geraten.
  STILLE PRUEFUNG (`InternalVerificationService`): nach aussen nur
  VERIFICATION_PASSED/FAILED/PENDING - kein Grund, kein Bestandswert,
  weder an das Modell noch an den Kunden (sonst waere der Chat ein Orakel
  zum Erraten gespeicherter Daten). Pruefpunkte sieht nur der Mitarbeiter.
  ANGEBOTE (Phase 1): der MITARBEITER hinterlegt sie im KI-Panel
  (`ai_offers`); die KI sucht nichts und nennt keinen Preis, der nicht aus
  `getOffers` stammt. `OfferSourceInterface`/`ManualOfferSource` - Phase 2
  (Angebotssuche) tauscht NUR die Bindung in `AppServiceProvider`.
  ZUSTIMMUNG (Abschnitt 4): das MODELL entscheidet (Zusammenhang),
  `AcceptanceDetector` ist das Netz fuer eindeutige Faelle; bei ZWEI
  Angeboten ohne Benennung wird NICHTS gewaehlt (nie raten), eine
  Verneinung schlaegt jede Zustimmung.
  STOERUNG IST SICHTBAR (Abschnitt 13): `status`/`paused_reason`/
  `last_successful_step`/`current_step`/`next_action` am Gespraech, rote
  Karte im KI-Panel mit "Erneut versuchen" (loescht die Antwort-Sperre der
  letzten Nachricht und stoesst sie neu an). Nie wieder "es passiert
  einfach nichts".
  WEBSITE-ASSISTENT (19/20): `/api/website-assistent` + Chatfenster in
  `website/partials/assistant.blade.php` (DE/AR, RTL, KEINE externen
  Ressourcen). Trennung ist STRUKTURELL: eigener `LeadContext`, eigene
  Schnittstelle `LeadTool`, eigene Whitelist mit genau drei Funktionen
  (searchKnowledge nur `PUBLIC_CATEGORIES`, saveLeadInformation,
  requestHumanContact) - ein Kunden-Werkzeug passt typmaessig gar nicht
  hinein. Die Lead-Kennung kommt IMMER aus der Server-Sitzung, nie aus dem
  Request. Interessenten stehen in `ai_leads` (`/admin/interessenten`),
  die Uebergabe erzeugt genau EINEN Vorgang mit Gastdaten.
  MITARBEITER-ASSISTENT (15/16): `EmployeeAssistantService` trennt FAKTEN
  (Zusammenfassung, bekannt/fehlend, Fortschritt, Angebot, Pruefstand,
  naechster Schritt - deterministisch) von FORMULIERUNG (Antwortvorschlag,
  einziger Modellaufruf, wird NIE automatisch gesendet).
  STIL LERNEN (17): `ki:leitfaden-entwurf` misst Laenge/Ansprache/
  Begruessung/Rueckfragen an echten Mitarbeiter-Antworten und legt einen
  INAKTIVEN Entwurf in der Wissensbasis an (Kategorie `leitfaden`).
  Bewusst KEIN Nachtrainieren und kein woertliches Nachahmen.
  AUDIT (23): `ai_conversation_events` getrennt vom Chattext - Feldnamen
  und Ergebnisse, NIE Werte. Arabische Betreiber-Anleitung:
  `docs/ANLEITUNG_KI_VERKAUFSASSISTENT_AR.md`. Tests: `SalesAssistantTest`.
- **Smart Document Upload** (`SmartDocumentUploadController`,
  `DocumentAnalyzer`): Analyse laeuft **„kostenlos zuerst"** (Betreiber-
  Entscheidung) und der KI-Anbieter ist austauschbar
  (`DocumentAiProviderInterface`, Registrierung in `AppServiceProvider`,
  Auswahl per `AI_DOCUMENT_PROVIDER`). Ablauf in `DocumentAnalyzer::analyze`
  (kostenaufsteigend):
  0) **PDF-Textebene zuerst** (`PdfTextLayerExtractor`, `pdftotext`) - viele
  hochgeladene Dokumente (CHECK24-Beratungsprotokolle, Antraege/Policen aus
  Versicherer-Portalen, alles aus einer Software) sind DIGITALE PDFs mit
  perfekter Textebene: gratis, fehlerfrei, sofort. Nur wenn keine Textebene
  da ist (echter Scan), 1) **OCR** - `TesseractTextExtractor` liest den Text.
  Auf dem gewonnenen Text bestimmt `HeuristicDocumentClassifier` Typ +
  Basisfelder (Stichwort-Erkennung + konservative Regex-Extraktion:
  IBAN/FIN/Kennzeichen/E-Mail nur aus eindeutig abgegrenzten Zeilen, keine
  Namen/Adressen aus Freitext; `ai_source = 'ocr'`, Konfidenz 20/40).
  2) **Reicht das kostenlose Ergebnis** (`ocrResultSufficient()`: Text KURZ
  genug fuer die einfache Heuristik - lange, mehrseitige Dokumente haben zu
  viele Abschnitte und erzeugen Falschtreffer, daher Eskalation - UND Typ
  erkannt UND mind. ein Feld), wird es OHNE KI-Aufruf uebernommen.
  **SEIT 20.11.2026 NUR NACH FREIGABE** (Betreiber-Vorgabe "erst fragen,
  dann KI - Kosten sehr stark senken", KI-116): Einstellung
  `dokumente_ki_nur_nach_freigabe` (`DocumentAnalyzer::kiNurNachFreigabe()`,
  Standard AN, Einstellungen -> "KI-Kosten"). Reicht die kostenlose Stufe
  nicht, ruft das System die KI NICHT auf: das kostenlose Ergebnis bleibt
  (ohne eines ein ehrliches "sonstiges / kostenlos nicht lesbar"), das
  Dokument traegt `documents.ki_freigabe_offen` und im Eingang
  "💰 KI empfohlen – wartet auf Freigabe". Die Freigabe ist der Knopf
  "🤖 Mit KI analysieren" (forceAi, nur admin/manager, Tageslimit, mit
  Kostenrueckfrage); sie loescht den Vermerk. Das gilt fuer JEDEN Weg
  (Eingang, Portal, `documents:analyze-pending`) und fuer beide Stellen,
  an denen frueher eskaliert wurde (Schritt 3 UND die Vorlagen-Eskalation
  bei fehlendem Vertragskern/fehlender Pflichtangabe). Ist die Einstellung
  nicht lesbar, gilt "nur nach Freigabe". Ein KI-Ergebnis traegt im
  Eingang "🤖 KI, kostenpflichtig" - vorher sah man nicht, was Geld
  gekostet hat. Die Schritte 3/4 unten beschreiben den Betrieb mit
  ausgeschaltetem Schalter. Ebenso AUS (Standard) ist der automatische
  KI-Kategorievorschlag im E-Mail-Eingang
  (`AiEmailClassifier::SETTING_AUTOMATISCH`) - er kostete fuer JEDE nicht
  erkannte Mail einen Aufruf. Testklassen, die die automatische
  Eskalation pruefen, stellen den Schalter in `setUp()` ausdruecklich auf
  '0'. Test: `KiNurNachFreigabeTest`.
  **KARTENFOTOS: zweiter OCR-Lauf** (KI-117, an BIG-Karte und girocard
  gemessen): PSM 3 stuft die hellen Feldkaesten einer Karte als Bild ein
  (von der EHIC kamen nur Kopfzeile und Kartennummer). Liefert eine Seite
  weniger als `OCR_ZWEITER_LAUF_UNTER_ZEICHEN` (600) Zeichen, liest
  `TesseractTextExtractor::kartenNachlesen` sie zusaetzlich als EIN Block
  (PSM 6); es gewinnt der Lauf mit mehr lesbaren Woertern, nie eine
  Mischung. Briefe/Formulare bleiben beim ersten Lauf. Dazu liest der
  `GesundheitskarteParser` (KI-118) die verlesene Ueberschrift, nimmt den
  Wert aus der Folgezeile vor dem Beschriftungs-Rauschen und den Namensteil
  vor einem Datum ("Max 01/02/1990"). Tests: `OcrKartenNachlesenTest`,
  `GesundheitskarteEhicOcrTest`.
  3) **Sonst Eskalation an den KI-Anbieter**: bei vorhandener Textebene
  bekommt Claude den (auf `OCR_AI_TEXT_MAX_CHARS`, Default 12000, gekuerzten)
  **TEXT** statt der teuren Bild-/PDF-Seiten (ein 19-seitiges Protokoll als
  Vision kostet schnell 20+ Cent, als Text nur Bruchteile), sonst Vision;
  `ai_source = 'ai'`. 4) Ohne KI-Anbieter bleibt es beim kostenlosen
  Ergebnis. Mitarbeiter koennen die KI ueber den Button
  **„🤖 Mit KI analysieren"** bewusst erzwingen (`reanalyze` ->
  `AnalyzeDocumentJob(forceAi: true)`, Vision). Die kostenlose Basisebene
  (Textebene + OCR) ist standardmäßig **AUS** (`OCR_ENABLED=false`, die
  Textebene folgt per Default `OCR_TEXT_LAYER=OCR_ENABLED`) und muss erst nach
  Installation der Systempakete freigeschaltet werden: `apt install
  tesseract-ocr tesseract-ocr-deu poppler-utils` auf dem VPS, danach
  `OCR_ENABLED=true` in der `.env`. Rohtext wird bewusst NICHT gespeichert
  (Datenminimierung) - nur das validierte Extraktionsergebnis.
  DUPLIKAT-REGEL (Lehre 31.07. + 06.08.2026): die Wiederverwendung des
  Zwillings-Ergebnisses (identischer Content-Hash) greift erst NACH den
  Vorlagen-Parsern - auf der Textebene UND auf dem OCR-Text - und spart
  nur noch Heuristik + KI-Eskalation. Sonst kopiert ein erneut
  hochgeladenes FOTO (z.B. Meldebestaetigung) fuer immer das alte
  Fehl-Ergebnis von vor der Parser-Verbesserung. Tests:
  `DuplicateDetectionTest`.
- **Hausnummer: EINE Trennregel fuer alle Quellen** (Lehre 28.08.2026,
  gemeldet am CHECK24-Beratungsprotokoll): Die Vorlagen-Parser spalten die
  Hausnummer jeder fuer sich von der Strasse ab - die KI-Antwort und die
  OCR-Heuristik aber nicht. Schreibt das Modell die Anschrift so ab, wie sie
  im Dokument steht ("Hintere Gasse 23"), kam `street` mit Nummer und
  `house_number` LEER an: in der Kundenakte fehlte die Hausnummer, obwohl sie
  gelesen wurde. Die Regel liegt jetzt in `ValidatesExtractedFields::
  splitStreetAndHouseNumber()` - der Stelle, durch die JEDE Quelle laeuft
  (Parser, KI, Heuristik), statt im 25. Parser. KONSERVATIV: getrennt wird
  nur, wenn vor der Nummer ein Buchstaben-Teil steht (aus "23" wird nie eine
  Strasse ohne Namen), Endungen wie "21 b", "7a", "12-14", "12/1" bleiben
  erhalten, "Straße des 17. Juni" wird nicht zerschnitten. Steht die Nummer
  DOPPELT (in der Strasse und im eigenen Feld), wird sie aus der Strasse
  entfernt - sonst stuende "Hintere Gasse 23 23" in der Akte;
  WIDERSPRECHEN sich beide (23 gegen 25), bleibt alles unveraendert und der
  Mitarbeiter entscheidet - geraten wird nie. Der kostenlose Textebenen-Weg
  las die Nummer bereits richtig (mit `pdftotext -layout` am echten
  Protokoll nachgestellt); betroffen war der KI-Weg (auch der Knopf
  "🤖 Mit KI analysieren"). Nebenbei: CHECK24 schreibt "Cosmos Direkt" MIT
  Leerzeichen - ohne diese Schreibweise in `KNOWN_INSURERS` griff der
  Notbehelf "erstes Wort" und der Vertrag entstand unter dem Versicherer
  "Cosmos" mit dem Tarif "Direkt Basis mit Werkstattbindung".
  Tests: `HausnummerTrennungTest`.
- **Hausnummer ging in der KUNDENAKTE verloren, nicht in der Erkennung**
  (Betreiber-Meldung 27.11.2026, KI-137): "Koetzer Weg" in der Akte, "Nr."
  leer. Die Erkennung trennte richtig und die Anlage schrieb
  `address_house_number` - aber das BEARBEITEN-FORMULAR las nur die
  Alt-Spalte `address`, die die Anlage als "Strasse, PLZ Ort" OHNE Nummer
  setzte. Jedes Speichern schrieb die leere Nummer zurueck (Datenverlust).
  Jetzt: **die strukturierten Spalten sind die Wahrheit**
  (`AdminController::formAddress`, `address` nur Rueckfall fuer
  Altbestand). **`App\Support\Anschrift::trenne()` ist die EINE
  Trennregel** (Dokumente, KI, OCR, Formular; zusaetzlich "Nr. 12",
  "Str.25", Komma am Ende) - `splitStreetAndHouseNumber` ruft sie nur noch
  auf. Die Anschrift ist ein BLOCK: Uebernahme aus einem Dokument und
  `mergeExtractions` ergaenzen Nummer/PLZ/Ort nur bei DERSELBEN Strasse
  (vorher konnte die Nummer eines Dokuments an der Strasse eines anderen
  haengen). Bestand: `php artisan kunden:hausnummer-nachtragen`
  (Probelauf; `--ausfuehren`) - Quelle Strassenfeld, Alt-Spalte bei
  gleicher Strasse oder genau EINE Nummer aus den Dokumenten der Akte;
  mehrdeutig/unbelegt bleibt leer. Test: `KundendatenUndHausnummerTest`.
- **Kundendaten-Uebersicht mit Kopieren** (Betreiber-Auftrag 27.11.2026):
  Karte "Kundendaten" oben in der Uebersicht der Kundenakte
  (`admin/partials/kundendaten`, Quelle `App\Support\Kundendatenblatt`):
  Persoenliche Daten, Adresse (voll + Einzelteile), Bankverbindung,
  Weitere (Krankenkasse, KV-/RV-Nr., Steuer-ID, Beruf ...). Je Feld
  "kopieren", oben "Alle Kundendaten kopieren" ("Label: Wert", nur
  gefuellte Felder). Kopiert wird IMMER der Originalwert (`data-kopie`),
  nie die Anzeige; sensible Werte sind verdeckt (Auge zum Aufdecken).
  Sichtbar fuer jeden, der die Akte oeffnen darf - dieselbe Regel wie das
  Bearbeiten-Formular, das alle Werte im Klartext zeigt. Kopieren und
  Aufdecken SENSIBLER Werte und "Alle kopieren" stehen im ActivityLog
  (`customer_data_copied`, nur Feldname). Ein Bankname wird nicht gezeigt:
  die Akte fuehrt keinen (nichts ableiten).
  **Neues Layout (27.11.2026, Betreiber-Vorlage "modernes CRM")**: Kopf
  `admin/partials/kunde_kopf` (Initialen statt Foto - die Akte fuehrt keine
  Fotos; Status nur aus echten aktiven Vertraegen; Kontaktleiste Adresse/
  E-Mail/Telefon/IBAN, Klick kopiert den Originalwert; Aktionen + Menue
  "•••"), Portal-Zugang als aufklappbare Zeile, Uebersicht mit vier Karten
  (je "Kopieren" fuer den ganzen Bereich) und rechter Spalte (Kunde seit,
  aktive Vertraege, Beitrag, "Alle Kundendaten kopieren", Schnellaktionen).
  KEINE eingebettete Karte (Fremdzugriff/CSP) - nur ein Link zu
  OpenStreetMap, geladen erst auf Klick.
  **Raster wie die Vorlage (Nachtrag 27.11.2026)**: drei Spalten -
  Persoenlich | Adresse | Status (Kunde seit, Vertraege, "Alle
  Kundendaten kopieren"), Bank | Versicherungsdaten | Schnellaktionen,
  Portal-Zugang (`admin/partials/portal_zugang`, aus `customer_show`
  herausgeloest) | Verknuepfte Kunden (Familie + Beziehungen, je Akte
  einmal), darunter Fusszeile mit "Zuletzt aktualisiert", "Kunde loeschen"
  (nur admin, wie die Route) und "Duplikat zusammenfuehren" (ersetzt die
  alten Knoepfe am Seitenende). Das Kartenbild in der Adresse ist eine
  reine CSS-GRAFIK - kein Kartendienst, kein Google (Betreiber-Vorgabe,
  Test). Kopier-Symbole je Zeile erscheinen beim Ueberfahren (Touch:
  immer). Reiter "Verlauf" heisst "Aenderungen". Seitenleiste der
  Beraterwelt: volle Wortmarke `BrandAssets::sidebarLogo()`
  (`public/images/logo-sidebar.png`, flach: D oben gruen, Schwung unten
  und Schrift weiss, aus `logo-white.png` erzeugt - die Gem-Textur von
  `logo.png` wirkte klein verrauscht; Datei-Wechsel per `?v=` am Bild; ein Admin-Logo im Slot logo-hell hat Vorrang),
  die Wortmarke in der Kopfzeile entfaellt; aktiver Menuepunkt gruen.
- **Der Kontakt-Screenshot darf nicht an seiner Darstellung scheitern**
  (Lehre 21.08.2026, gemeldet): Derselbe Kontaktzettel (Name + zwei Daten,
  Anschrift, Handynummer, E-Mail, IBAN) wurde als Screenshot einmal erkannt
  und einmal nicht - der einzige Unterschied war die DARSTELLUNG (heller
  gruener Hintergrund mit farbigen Links gegenueber schwarz auf weiss).
  MIT CHROMIUM + TESSERACT NACHGESTELLT (340 px breiter, JPEG-komprimierter
  Chat-Screenshot beider Fassungen): die OCR liest den Text fast perfekt,
  verliest aber je Fassung EIN ANDERES Zeichen - weiss "DE89" -> "DEB9",
  gruen "@" -> "@®". Fuer den alten `KontaktdatenBlockParser`, der E-Mail UND
  IBAN UND PLZ+Ort verlangte, war damit BEIDE Male gar nichts da: das
  Dokument landete als "Sonstiges Dokument / Kein Kunde gefunden" im Eingang.
  Nicht die Farbe war das Problem, sondern die Alles-oder-nichts-Regel.
  **Bewusst NICHT geaendert wurde die Bildvorstufe.** Der Versuch, kleine
  Aufnahmen staerker (3x/4x statt 2x) oder in Graustufen mit angehobenem
  Kontrast zu lesen, wurde gemessen und VERWORFEN: er repariert die IBAN und
  zerlegt dafuer die Postleitzahl ("88284" -> "85284") und das "@". Mehr
  Vorverarbeitung verschiebt die Fehler nur - die Robustheit gehoert in den
  Parser.
  **Geaendert wurde der Parser** (`KontaktdatenBlockParser` + neuer
  gemeinsamer Baustein `App\Services\Ai\Concerns\RepairsOcrText`): es
  genuegen ZWEI von {E-Mail, IBAN, PLZ+Ort, Telefonnummer}, davon mindestens
  eines PERSOENLICH (E-Mail oder IBAN) - ein blosser Briefkopf (nur Anschrift
  + Telefon) loest also weiterhin nicht aus, ebenso wenig ein kurzer Text mit
  Dokumentwoertern (Rechnung, Police, Antrag ...). Typische
  OCR-Verwechslungen in der IBAN (B/8, O/0, I/1, S/5 ...) werden
  zurueckgesetzt, uebernommen wird der Wert aber NUR mit gueltiger
  PRUEFZIFFER (Mod 97) - eine geratene Bankverbindung kann so nicht
  entstehen; ohne gueltige IBAN bleibt `bank` leer und die Zusammenfassung
  sagt es ausdruecklich. Bei der E-Mail werden nur eindeutige
  Erkennungsfehler repariert ("©"/"®" statt "@", verdoppeltes "@", "(at)",
  fehlender Punkt vor der Endung). Die Zusammenfassung nennt nur noch die
  Felder, die WIRKLICH gelesen wurden, und die Konfidenz sinkt (58 statt 70),
  wenn ein Signal fehlt - der Mitarbeiter sieht im Review, dass er
  hinschauen soll. Tests: `KontaktdatenBlockParserTest`.
- **Bankkarte/girocard gratis** (`BankkarteParser`, 20.11.2026, KI-115):
  die Karte lief mangels Parser IMMER in die KI. Greift nur bei KURZEM Text
  + Kartenmerkmal (girocard/Debit/Maestro/V PAY/Visa/Mastercard) + deutscher
  IBAN mit gueltiger Pruefziffer (OCR-Verwechslungen via `RepairsOcrText`);
  Formularwoerter (Mandat, Lastschrift, Antrag ...) sperren ihn. Der
  Karteninhaber wird Kontoinhaber + Person NUR bei genau einem
  Namenskandidaten. Typ bleibt `sepa_mandat`. Steht vor
  `KontaktdatenBlockParser`. Nachtrag (am Kartenfoto gemessen): Logos sind
  Grafiken und fehlen im OCR-Text - Kartenmerkmal sind auch die
  Beschriftungen "IBAN ... Gueltig bis"; Inhaber ist die Zeile DIREKT ueber
  "IBAN" (Motiv-Rauschen wie "NER TR" galt sonst als zweiter Name).
  Test `BankkarteParserTest`.
- **eAT-Rueckseite + Arbeitsvertrag im Dokumenten-Eingang** (Betreiber-
  Vorgabe 29.07.2026): Der `AufenthaltstitelParser` liest jetzt auch die
  RUECKSEITE der Aufenthaltstitel-Karte - sie traegt keine Vorderseiten-
  Beschriftungen, dafuer die TD1-MRZ (drei Zeilen, beginnend "AR...").
  Dekodierung deterministisch MIT Pruefziffern-Validierung (kaputte
  Pruefziffer -> Feld wird verworfen, nie falsch uebernommen): Name,
  Geburtsdatum, Geschlecht, Staatsangehoerigkeit, Dokumentennummer, Ablauf;
  zusaetzlich Anschrift-Aufkleber (-> strukturierte Adresse) und
  GEBURTSORT. Der eAT zaehlt beim Batch-Merge als Ausweis-Dokument
  (Personendaten-Hoheit). Neuer Dokumenttyp `arbeitsvertrag`
  (`ArbeitsvertragParser`): liest aus dem Vertragskopf den ARBEITGEBER
  (Firmenname per Rechtsform-Erkennung + Anschrift; "vertreten durch" wird
  uebersprungen), den Arbeitnehmer (Name/Anschrift/Anrede->Geschlecht)
  sowie Taetigkeit ("als Bauhelfer eingestellt") und Beginn. Kundenakte
  hat dafuer die Felder `employer_name`/`employer_address` (Bearbeiten-
  Formular neben Beruf, Merge-faehig); Uebernahme im Review-Modal ueber
  die neuen apply-Gruppen `occupation`/`employer` - Beruf ist damit
  bewusst wieder auf der Whitelist (der Arbeitsvertrag nennt ihn
  woertlich; die Uebernahme bleibt eine Mitarbeiter-Auswahl,
  Fuehrerscheindatum/weitere Fahrer bleiben ausgeschlossen). Tests:
  `AufenthaltstitelParserTest`, `ArbeitsvertragParserTest`,
  `SmartDocumentUploadTest`.
  **DIE ANSCHRIFT HING AN ZWEI DINGEN, DIE ES IN DER OCR NICHT GIBT**
  (Nachtrag 14.09.2026, vom Betreiber gemeldet: "die Rueckseite der
  Aufenthaltskarte wird nicht erkannt - Anschrift und Geburtsort"). Mit
  Chromium + Tesseract an einer Replik der Rueckseite nachgemessen, in zwei
  Fassungen (verlustfreies PNG und JPEG-komprimiert wie ein Handyfoto): die
  OCR liest den Text fast vollstaendig - verloren ging er erst im Parser,
  und zwar aus zwei Gruenden derselben Klasse wie bei der Zaehlernummer.
  (1) **Die Beschriftung bricht**: "4. ANSCHRIFT/ADDRESS" kommt in BEIDEN
  Fassungen als "4. ANSCHRIFTIADDRESS" an - der Schraegstrich wird zum
  Buchstaben. Die Suche verlangte eine Wortgrenze hinter "Anschrift", fand
  die Beschriftung nicht und die komplette Anschrift fiel still weg.
  (2) **Auf Spaltenabstaende ist kein Verlass** (dieselbe Lehre wie beim
  Energieportal und bei CHECK24): die linke Kartenspalte steht mit nur EINEM
  Leerzeichen vor dem Aufkleber ("AUGENFARBE/EYE COLOUR 24768 RENDSBURG",
  "BRAUN OSTLANDSTRASSE 19"). Die Trennung an zwei Leerzeichen verlor die
  PLZ ganz und machte aus der AUGENFARBE einen Teil der Strasse - gemessen
  entstand "BRAUN OSTLANDSTRABE" als Strassenname. Eine erfundene Anschrift
  ist schlimmer als ein leeres Feld: sie passt zu keinem Kunden und landet
  trotzdem in der Akte. Gesucht wird jetzt nach der FORM des Wertes
  ("PLZ Ort" bzw. "Strasse Hausnummer" am Zeilenende), nicht nach seiner
  Spalte; die alte Spaltenlesung bleibt als erster Kandidat erhalten (die
  Dokumentennummer steht neben dem Aufkleber). Ob die Nachbarspalte
  anklebt, verraet die PLZ-Zeile: steht die PLZ nicht am Anfang, zaehlt bei
  der Strasse nur das Wort mit der Strassen-Endung - im sauberen Layout
  bleibt der mehrteilige Name erhalten ("Alte Kieler Landstr. 141").
  Der Aufkleber steht dabei oft UMGEKEHRT (PLZ/Ort zuerst, Strasse
  darunter); beide Reihenfolgen werden gelesen. Die Anschrift der
  ausstellenden BEHOERDE wird NIE die des Kunden (Test).
  (3) Nebenbefund **"ß" wird zu "B"**: die Karte druckt in Grossbuchstaben,
  ein grosses "ss" gibt es dort nicht - "OSTLANDSTRAßE" kommt als
  "OSTLANDSTRABE" an. Ein "Strabe" gibt es im Deutschen nicht, die
  Ruecksetzung ist damit eindeutig und erfindet nichts.
  (4) Nebenbefund **MRZ-Fuellzeichen**: die lange "<<<<"-Kette hinter dem
  Namen ist die Stelle, an der sich die OCR am haeufigsten verliest
  ("OMAR<<<<<<" -> "OMAR<<<CCECCCETICCE") - der Buchstabensalat wurde als
  zweiter Vorname uebernommen. Ein DOPPELTES Fuellzeichen beendet den Namen
  jetzt; einzelne Buchstaben zaehlen nie als Vorname (die MRZ schreibt
  Vornamen immer aus, ein einzelner Buchstabe ist dort ein Lesefehler).
  DIESELBE LUECKE IM KI-PROMPT wie bei der Zaehlernummer: der Prompt nannte
  den Anschrift-Aufkleber, aber weder die umgekehrte Reihenfolge noch die
  Abgrenzung zur Behoerdenanschrift. Ein Waechter-Test prueft ausserdem die
  ECHTE Kette AUS DEM CONTAINER, nicht den Parser allein.
  **PERSONALAUSWEIS + ROBUSTE MRZ (Betreiber-Meldung 30.09.2026, KI-044):**
  "vom Ausweis brauchen wir Anschrift und Geburtsort - erkannt wird nur die
  Vorderseite". An den eingesandten Fotos mit Tesseract gemessen: die
  Rueckseite hing an einer FEHLERFREI gelesenen MRZ-Datenzeile, und die
  kommt fast nie an ("<<<<" als "cccceee"/"«", Rauschen am Rand, "D<<" als
  "0<<", "L1LMT" als "LILMT"). EINE Stelle liess die ganze Karte samt
  Anschrift durchfallen. Fuer den PERSONALAUSWEIS gab es gar keinen Parser.
  Jetzt: gemeinsamer Baustein `Concerns/LiestDeutscheAusweiskarte` fuer
  BEIDE Karten (baugleiche Rueckseite, unterschieden an MRZ-Zeile 1 "ID"/
  "AR", sonst an der Staatsangehoerigkeit - ein Personalausweis geht nur an
  Deutsche, ein eAT nie) und neuer `PersonalausweisParser` (Vorderseite:
  Name, Geburtsdatum, GEBURTSORT, Nummer; der Geburtsname ist KEIN Nachname,
  er steht nur in der Zusammenfassung; Rueckseite: ANSCHRIFT + MRZ). Die
  MRZ wird nach POSITION gelesen; zurueckgesetzt wird nur, was die Norm
  eindeutig macht (keine Kleinbuchstaben in der MRZ; deutsche
  Dokumentennummern ohne O/I), und jede Zahl zaehlt nur mit stimmiger
  PRUEFZIFFER. Ist die Datenzeile verlesen, genuegt die Namenszeile plus
  ZWEI Rueckseiten-Beschriftungen - dann ohne Geburtsdatum, statt mit einem
  geratenen. Ist die Beschriftung "Anschrift" zerlegt ("Arschrifi"), wird
  die einzige "PLZ Ort"-Zeile der Karte gelesen - NIE eine Zeile der
  Behoerde (Datum/"Behoerde"-Beschriftung davor). "STRAGE" ist ein
  verlesenes "STRAßE". Mehrteilige Strassen bei verschmolzener Spalte
  ("172 cm Fockbeker Chaussee 90"): hoechstens zwei Woerter vor der
  Strassen-Endung, Stopp an Merkmalswert/Behoerdenwort/Schreibweisenwechsel.
  **ZWECK VOR "ERKANNT"**: ein Parser-Ergebnis darf `pflichtangaben`
  tragen (Rueckseite: zip/street, Personalausweis-Vorderseite:
  birth_place); fehlen alle, eskaliert `DocumentAnalyzer` wie beim
  Vertragskern zur KI - eine erkannte Karte ohne die Anschrift, fuer die sie
  hochgeladen wurde, ist nicht "fertig". Das Feld wird nie gespeichert.
  **VERGROESSERN KANN DIE MRZ KOSTEN**: am echten Personalausweis-Foto las
  Tesseract die MRZ in Originalgroesse, nach 1,5x/2x/3x aber GAR NICHT
  (Block vor dem Hologramm als Bild eingestuft). `TesseractTextExtractor`
  liest deshalb bei Kartenfotos ohne "<<" die MRZ-Zeilen im ORIGINAL nach
  und haengt NUR diese an (sonst saehe das Bild nach zwei Karten aus).
  Das Nachlesen und die Anschrift-Beschriftung pruefen WORTANFAENGE
  ("ANSCHRI", "ADRES", "GR..SSE", "AUTHOR"): am zweiten Foto kam die
  vergroesserte Fassung als "Anschrif/Addrenn", "Heighr/Tanlike" an, und
  mit ganzen Woertern loeste nichts aus. RANDRAUSCHEN: "|" am Zeilenende
  wird abgeschnitten, eine einzelne Ziffer hinter dem ORT ebenso ("24768
  Rendsburg 4" - ein Ortsname endet nie auf eine Zahl; hinter der Strasse
  bleibt sie, dort ist sie die Hausnummer). Klebt die Groesse vorn an der
  Strasse, obwohl die PLZ-Zeile sauber ist ('"72 cm Fockbeker Chaussee
  90'), greift dieselbe Endungs-Lesung wie bei verschmolzenen Spalten.
  Tests: `AusweiskartenRueckseiteTest`.
- **Entgeltabrechnung: Kunde UND Arbeitgeber** (`GehaltsabrechnungParser`,
  Betreiber-Meldung 30.09.2026 mit einem echten Dokument). Gefragt waren Name
  und Anschrift des Kunden und der Name des Arbeitgebers - "der steht
  ueblicherweise EINZEILIG ueber der Kundenanschrift". Gemessen (pdftotext
  -layout) las das System daraus VORHER **gar nichts**: der Parser gab `null`
  zurueck, das Dokument landete als "Sonstiges / kein Kunde gefunden".
  VIER URSACHEN, jede fuer sich ausreichend, und keine erzeugt eine
  Fehlermeldung:
  (1) **Die Ueberschrift.** Erkannt wurden vier Woerter
  (Entgelt-/Gehalts-/Lohnabrechnung, Entgeltbescheinigung); das Dokument
  heisst **"Verdienstabrechnung"**. Die Liste steht jetzt in
  `GehaltsabrechnungParser::TITEL` (sechs weitere Schreibweisen, u.a.
  "Bezuegemitteilung" aus dem oeffentlichen Dienst) - ein fehlendes Wort
  laesst den Parser stumm bleiben, und genau das faellt niemandem auf.
  (2) **Es gibt keine Anrede.** Der Empfaengerblock wurde ueber
  "Herrn/Frau" gesucht; hier steht der Name nackt. Gefunden wird er jetzt
  ueber die FORM seiner Zellen (eine Zelle "PLZ Ort", darueber Strasse und
  Name); eine Anrede DARF stehen und liefert dann nur noch das Geschlecht.
  (3) **Auf Spaltenabstaende ist kein Verlass** - dieselbe Lehre wie beim
  Gruenwelt-Briefkopf und der eAT-Rueckseite, hier zum dritten Mal: im
  Empfaengerblock bleibt eine Zeile LINKS leer, die erste Zelle dieser Zeile
  gehoert zur Merkmalsspalte ("Telefon"). Wer "die erste Zelle der Zeile"
  liest, bekommt sie als Strasse. Gelesen wird an der SPALTENPOSITION
  (in Zeichen, nicht in Bytes - ein Umlaut weiter links verschoebe sie).
  Und weil rechts derselbe Aufbau fuer den ARBEITGEBER steht, gewinnt die am
  weitesten links stehende Spalte - sonst wird der Arbeitgeber zum Kunden.
  (4) **Der Arbeitgeber hing an einer Rechtsform.** Gesucht wurde
  "GmbH/AG/KG..."; viele Traeger und Einrichtungen fuehren keine
  ("SHV KV OS Mitte Nord"). Jetzt liest `App\Support\Adresszeile` die
  **Absenderzeile** ueber dem Empfaenger. ZWEI FAELLE, die man der Zeile
  selbst NICHT ansieht: "Preetzer Str. 207 - 24147 Kiel" ist eine reine
  Anschrift (der Name steht darueber), "SHV KV OS Mitte Nord Holstenkamp 7b
  24537 Neumuenster" traegt den Namen mit. Welcher gilt, entscheidet das
  UMFELD (steht darueber ein Name?), nicht ein Raten an der Zeichenkette.
  Getrennt wird an der STRASSEN-ENDUNG (`Adresszeile::STRASSEN_ENDUNGEN`,
  die EINE Liste dafuer); ein Trennzeichen schlaegt die Regel, wo eines da
  ist. Laesst sich die Strasse nicht sicher loesen, bleibt das Feld LEER -
  ein Firmenname mit einem Stueck Anschrift darin waere schlimmer (Lehre
  "BRAUN OSTLANDSTRASSE").
  Der Arbeitgeber steht jetzt in `employer_name`/`employer_address` (dieselben
  Felder wie beim Arbeitsvertrag, im Review als Gruppe "Arbeitgeber"
  uebernehmbar) statt nur in der Zusammenfassung.
  NEBENBEFUNDE am selben Dokument, alle "still": `Geburtsdatum: 12.03.1990`
  (Doppelpunkt und EIN Leerzeichen statt Spaltenabstand - das Datum traegt
  sich selbst und haengt jetzt nicht mehr an seiner Beschriftung),
  `Auf Konto (IBAN) : DE34 …` und das Netto unter "Gesetzliches Netto"
  statt "Gesamtnetto". DIESELBE LUECKE IM KI-PROMPT wie bei der
  Zaehlernummer und der eAT-Rueckseite: er kannte die Entgeltabrechnung
  ueberhaupt nicht und beschreibt sie jetzt samt Absenderzeile; Steuer-ID
  und Sozialversicherungsnummer werden ausdruecklich NICHT uebernommen.
  NACHGEZOGEN 02.10.2026: die Namenstrennung "letztes Wort = Nachname"
  machte aus "Yusuf Al Rahman" den Vornamen "Yusuf Al" - das ist behoben,
  siehe "Namenspartikel gehoeren an den Nachnamen".
  Tests: `GehaltsabrechnungParserTest` (8 Faelle; 6 scheitern ohne den Fix).
- **Namenspartikel gehoeren an den NACHNAMEN** (`App\Support\PersonenName`,
  Betreiber-Auftrag 02.10.2026). Alle Vorlagen-Parser teilten einen Namen nach
  "letztes Wort = Nachname". Fuer "Max Mustermann" stimmt das; fuer
  "Yusuf Al Rahman" entstand der Vorname "Yusuf Al" und der Nachname
  "Rahman" - der Artikel gehoert aber zum Familiennamen. Dasselbe bei
  "Jan van der Berg", "Ahmed Abu Bakr", "Khalid bin Walid", "Jean Le Blanc".
  Das trifft diesen Kundenstamm besonders oft und FAELLT KAUM AUF: der
  Datensatz sieht vollstaendig aus; falsch wird erst die Anrede im Schreiben
  ("Herr Rahman") und der Abgleich mit dem naechsten Dokument, das
  "Al Rahman" schreibt.
  **EINE Stelle, nicht 23**: die Regel haengt in
  `ValidatesExtractedFields::validatedPerson()` - der Stelle, durch die JEDE
  Quelle laeuft (23 Parser, KI-Antwort, OCR-Heuristik), genau wie die
  Trennung von Strasse und Hausnummer. Sie in jeden Parser zu kopieren hiesse,
  sie 23-mal zu pflegen.
  **KONSERVATIV**: verschoben wird nur, was am ENDE des Vornamens steht und in
  `PersonenName::PARTIKEL` aufgefuehrt ist - und NIE der ganze Vorname.
  "Al Pacino" bleibt deshalb "Al" + "Pacino": bliebe kein Vorname uebrig,
  bleibt alles unveraendert. **"abd"/"abdul" stehen bewusst NICHT in der
  Liste** - sie sind meist Teil des RUFnamens ("Abdul Rahman"); sie
  aufzunehmen hiesse, einen Vornamen zu zerschneiden.
  Tests: `tests/Unit/PersonenNameTest.php` (19 Faelle).
- **Krankenkassen-Bestaetigung: der Empfaenger ist NICHT der Kunde**
  (`MitgliedsbescheinigungParser`, Betreiber-Meldung 02.10.2026 mit einem
  echten Schreiben). Gemessen (Foto -> Tesseract UND PDF-Textebene) las das
  System daraus VORHER **gar nichts**: kein Parser griff, die Heuristik stufte
  es als "Sonstiges" ein - und uebernahm dabei ausgerechnet die
  SERVICE-ADRESSE DER KASSE (`serviceteam2@kkh.de`) als E-Mail des Kunden.
  Danach lief jedes solche Schreiben in die KI-Eskalation, also in Kosten.
  **DIE REGEL, UM DIE ES GEHT - und sie ist die UMKEHRUNG der sonstigen**:
  dieser Brief ist an den ARBEITGEBER gerichtet ("Bitte bestaetigen Sie uns
  den Beginn der versicherungspflichtigen Beschaeftigung unseres Mitglieds
  nach Paragraph 6 DEUEV"). Im Empfaengerblock steht deshalb die FIRMA, und
  der Kunde steht AUSSCHLIESSLICH im Fliesstext ("... dass Frau <Name>,
  geboren am <Datum>, ... bei uns versichert ist"). In jedem anderen
  Schreiben gilt "Empfaengerblock = Kunde" - wer sie hier anwendet, legt den
  ARBEITGEBER als Kunden an, mit dessen Anschrift, und der echte Kunde fehlt
  ganz. Genau das haette auch die KI getan: der Prompt kannte diese
  Briefart nicht (dieselbe Luecke wie bei der Zaehlernummer, der
  eAT-Rueckseite und der Entgeltabrechnung) und beschreibt sie jetzt.
  **BELEGT, NICHT VERMUTET**: dass der Empfaenger der Arbeitgeber ist, wird
  aus dem Brief selbst belegt (Paragraph 6 DEUEV, Betriebsnummer,
  Sozialversicherungsbeitraege) und landet dann in
  `employer_name`/`employer_address` - dieselben Felder wie bei
  Arbeitsvertrag und Entgeltabrechnung. Fehlt der Beleg und traegt der
  Empfaengerblock den NAMEN DES MITGLIEDS, ist es die Ausfertigung an den
  Versicherten selbst - dann ist es SEINE Anschrift. Laesst sich keines von
  beidem belegen, bleibt das Feld LEER (der Block steht in der
  Zusammenfassung, damit nichts verloren geht). Eine zweite Namenszeile
  ("Standort Hafen - Jan Petersen") wird NIE in den Firmennamen gezogen -
  ob Standort oder Person, sieht man ihr nicht an.
  **NIE UEBERNOMMEN**: die "Krankenkassennummer" (92111581) ist die
  Betriebsnummer der KASSE, bei allen Versicherten dieselbe - exakt die
  Traeger-Kennnummer-Regel der Gesundheitskarte; eine
  Krankenversichertennummer nennt dieses Schreiben gar nicht, das Feld
  bleibt leer und die Zusammenfassung sagt es. Das Servicezeichen ist keine
  Vertragsnummer, Telefon und Service-E-Mail der Kasse sind keine
  Kundenkontakte.
  **DIE RVNR PRUEFT SICH SELBST**: die Rentenversicherungsnummer traegt an
  Stelle 3-8 ihr eigenes Geburtsdatum (TTMMJJ). Sie wird nur uebernommen,
  wenn es zum gelesenen Geburtsdatum passt - eine verlesene Ziffer faellt
  damit auf, statt in die Akte zu wandern (dieselbe Haltung wie Mod-97 bei
  der IBAN und die Pruefziffern der MRZ).
  Stufe `vertrag`: die Bescheinigung BELEGT die Mitgliedschaft und ergaenzt
  damit den Antrags-Vertrag der Beitrittserklaerung, statt einen zweiten
  anzulegen; sie ist bewusst KEIN neues Geschaeft (nicht in
  `NEW_BUSINESS_TYPES`) - sonst entstuende ein ZWEITER Kranken-Vertrag fuer
  dieselbe Mitgliedschaft.
  **Gemeinsamer Baustein**: das spaltenweise Lesen des Briefkopfs steht
  jetzt EINMAL in `App\Services\Ai\Concerns\LiestSpalten` (vorher privat
  in `GehaltsabrechnungParser`) - "auf Spaltenabstaende ist kein Verlass"
  war inzwischen viermal dieselbe Ursache. OCR-Rauschen am Zellenanfang
  ("‚Deichweg 8") wird abgestreift: ohne das faellt die ganze Anschrift
  durchs Raster.
  Tests: `MitgliedsbescheinigungParserTest` (13 Faelle).
- **Antrag auf Familienversicherung: Mitglied, Partner und Kinder in EINEM
  Dokument** (`FamilienversicherungParser`, zweite Bauform, Betreiber-Auftrag
  02.10.2026 mit zwei echten PDF - ausgefuellter Antrag + Blankoformular).
  Gewuenscht war: "beim Hochladen soll das System den Antragsteller, die
  Ehefrau und die Kinder erkennen und sie automatisch unter der Akte des
  Antragstellers anlegen."
  **GEMESSEN war der Ausgangszustand schlimmer als "wird nicht erkannt"**
  (pdftotext -layout an der echten Textebene): die Kette lieferte
  `geburtsurkunde` und darin als "Kind" den VORNAMEN DER EHEFRAU - Mitglied,
  Partnerin und beide Kinder waren verloren, und das Dokument waere als
  Urkunde in eine falsche Akte gelaufen. ZWEI Ursachen, beide still:
  (1) **Der Parser existierte, kannte aber nur die andere Bauform.** Er
  verlangte "Name des Mitglieds" und "Ehegatte"; der KKH-Vordruck 0765
  schreibt "Name, Vorname (Mitglied)" und "Ehe-/Lebenspartner". Dieselbe
  Ursachenklasse wie die fehlende Ueberschrift "Verdienstabrechnung" - ein
  fehlendes Wort laesst den Parser STUMM bleiben, und genau das faellt
  niemandem auf.
  (2) **Der `GeburtsurkundeParser` loeste am KLEINGEDRUCKTEN aus** (KI-054):
  der Vordruck nennt dort die Urkunden, mit denen ein abweichender
  Familienname nachzuweisen ist ("z. B. Eheurkunde,
  Lebenspartnerschaftsurkunde, Geburtsurkunde"). Sein Gatter war EIN Wort,
  und weil der Composite den ERSTEN Treffer nimmt, blockierte er alles
  dahinter. Ein Hinweis auf eine Urkunde ist keine Urkunde: verlangt wird
  jetzt zusaetzlich ein Beleg aus dem Standesamts-Vordruck selbst
  (Standesamt, Standesbeamt, Urkundsperson, Registernummer, Beurkundung,
  Geburten-/Personenstandsregister). Diese Klasse Fehlalarm ist kein
  Einzelfall dieses Formulars - ein Nachweis ueber
  Personenstandsverhaeltnisse steht im Kleingedruckten vieler
  Kassen- und Versicherungsformulare.
  **ZWEI BAUFORMEN, EIN PARSER** (ARCH-8): derselbe Dokumenttyp, dieselbe
  Ausgabeform, derselbe Folge-Workflow - nur ein anderes Layout desselben
  Formulars. Ein 45. Parser haette dieselbe Aussage an zwei Stellen gefuehrt.
  **DIE ROLLE KOMMT AUS DER KOPFZEILE, NIE AUS DEM NACHNAMEN** - das ist der
  Kern. Der Vordruck rechnet ausdruecklich mit abweichenden Familiennamen (er
  verlangt dafuer eine Urkunde), und im gemessenen Fall hiessen Mitglied,
  Partnerin und Kinder DREIMAL VERSCHIEDEN. `linkSameFamilyName` haette damit
  NICHTS verknuepft, obwohl das Formular die Verwandtschaft ausdruecklich
  benennt. Gelesen wird die dreispaltige Tabelle
  "Ehe-/Lebenspartner | Kind | Kind"; `DocumentIntakeService::
  linkFamilienversicherungAngehoerige()` haengt die Angehoerigen mit ihrer
  Rolle unter das MITGLIED (Partner -> `ehepartner`, Kind -> `sohn`/`tochter`
  nach angekreuztem Geschlecht, ohne eindeutiges Kreuz `kind`). Das Dokument
  haengt an der Akte des Mitglieds.
  **DIE GEGENROLLE BLEIBT NEUTRAL** (`elternteil`): der Vordruck nennt das
  Geschlecht der ANGEHOERIGEN (Kaestchen w/m/x/d), nicht das des Mitglieds.
  "Vater" waere geraten - und eine falsche Rolle in der Akte faellt kaum auf.
  **STIEFKIND, ENKEL, PFLEGEKIND SIND KEINE KINDER DES MITGLIEDS**: dort
  entsteht nur die Beziehung "verwandt" OHNE Rolle, die ein Mensch nachtraegt.
  Als `kind` gilt nur ein angekreuztes "leibl. Kind".
  **GESCHLECHT NUR BEI GENAU EINEM KREUZ**: die Kaestchen-Zeile kommt aus der
  Textebene ZERLEGT an (das Kreuz ist ein eigenes Textobjekt und steht
  unmittelbar vor seinem Buchstaben; gemessen ersetzt es das leere Kaestchen
  an genau dieser Stelle). Zwei Kreuze in einer Spalte sind ein Lesefehler,
  keine Angabe - dann bleibt das Feld leer, denn ein geratenes Geschlecht
  erzeugt eine falsche Anrede im Schreiben. "x" (unbestimmt) und "d" (divers)
  haben in der Kundenakte keinen Wert.
  **SEITE 2 HAT EIN EIGENES SPALTENRASTER** (gemessen 47/79/117 gegen
  54/94/137 auf Seite 1). Dort stehen Geburtsort, Geburtsland und
  Staatsangehoerigkeit, und zwar UEBER ihrer Beschriftung. Mit dem Raster der
  ersten Seite fielen alle drei Werte auf dieselbe Spalte und nur der erste
  ueberlebte; zugeordnet wird dort deshalb der REIHENFOLGE nach - und nur,
  wenn die Anzahl der Werte genau zur Anzahl der Spalten passt. Ein
  Geburtsort am falschen Kind ist schlimmer als ein leeres Feld.
  Weiter gelesen: Mitglied (Reihenfolge NACHNAME, VORNAME laut Beschriftung;
  Anschrift steht OHNE Trennzeichen in EINER Zelle, Anker ist die PLZ),
  Geburtsdatum, Familienstand, KVNR, die Kasse des Vordrucks, "beantragt ab"
  als Vertragsbeginn (frueheste Spalte) und die bisherige Kasse der
  Angehoerigen. Stufe `antrag` - ein Antrag traegt KEINE Vertragsnummer.
  Dieselbe Luecke im KI-PROMPT wie bei der Zaehlernummer, der eAT-Rueckseite,
  der Entgeltabrechnung und der Mitgliedsbescheinigung: er kannte diese
  Briefart nicht und beschreibt sie jetzt samt Spaltentabelle und der Regel
  "Rolle aus der Kopfzeile".
  **ZWECK VOR "ERKANNT"**: das Parser-Ergebnis traegt `pflichtangaben =>
  ['personen']` - hat die Spaltentabelle KEINE Person ergeben (ein Scan, der
  das Raster verliert), eskaliert `DocumentAnalyzer` zur KI, genau wie bei
  der Ausweis-Rueckseite ohne Anschrift. Ein Antrag auf
  Familienversicherung ohne die Angehoerigen ist nicht "fertig". Dafuer
  versteht `hasAnyPersonField` jetzt den Pseudo-Namen `personen`: bei diesem
  Dokument ist der Zweck nicht ein Feld der Hauptperson, sondern die
  WEITEREN Personen. Das Feld wird nie gespeichert.
  Tests: `FamilienversicherungFaveParserTest` (20 Faelle),
  `FamilienversicherungAnlageTest` (7 Faelle); ein Waechter-Test fuehrt die
  ECHTE Kette AUS DEM CONTAINER, nicht den Parser allein.
- **Zuordnungs-Vorschlaege im Dokumenten-Eingang** (Betreiber-Vorgabe
  29.07.2026): Beim Oeffnen von „Kunden zuordnen…" / „Neuen Kunden
  erstellen" laedt der Dialog SOFORT die naechstliegenden Kunden
  (`SmartDocumentUploadController::customerSuggestions` ->
  `DocumentIntakeService::findSuggestions`) - der Mitarbeiter soll nicht
  selbst suchen muessen, auch wenn die automatische Erkennung („Kein Kunde
  gefunden", Score < 40) nichts lieferte. Zwei Quellen: HARTE
  Identitaetsmerkmale aus dem Dokument (Vertrags-/Mitgliedsnummer,
  FIN/Kennzeichen normalisiert, MaLo-ID, Zaehlernummer -> Score 100) und
  WEICHE Personendaten ueber `CustomerMatchingService::topMatches()` mit
  bewusst breiterem Kandidatenpool als `match()` (jedes Namenswort ab 3
  Zeichen, Firmenname, PLZ) - so taucht ein Kunde auch bei abweichender
  Schreibweise auf. Jeder Vorschlag nennt seinen GRUND, ausgewaehlt wird
  immer per Klick (nie automatisch). Im Neuanlage-Modus dient dieselbe
  Liste als Dubletten-Warnung und wechselt per Klick in die Zuordnung.
  Portfolio-Scope wie ueberall: fremde Kunden werden nur als Anzahl
  gemeldet, nie mit Namen. Tests in `SmartDocumentUploadTest`.
  **BESTANDSKUNDE BRINGT NEUE UNTERLAGEN** (Betreiber-Meldung 20.11.2026,
  KI-114): ein Vorgang bzw. eine Mehrfachauswahl kannte nur "Neuen Kunden
  anlegen" - das scheiterte am Dubletten-Schutz mit "Bitte stattdessen
  zuordnen", ohne Weg dorthin (Vorschlaege im Vorgang waren nicht klickbar).
  Jetzt: `assignDocumentsToCustomer` (Route `admin.documents.assign_batch`)
  ordnet ALLE Dokumente in einem Schritt einem vorhandenen Kunden zu -
  dieselbe Zusammenfuehrung wie die Neuanlage, Felder nur angekreuzt,
  Vertrag nur auf Wunsch, sonst `linkMatchingContract` je Dokument.
  Abbruch OHNE Teilzuordnung bei Namenskonflikt oder einem fremd
  zugeordneten Dokument. Einstiege: Knopf "Alle N bestehendem Kunden
  zuordnen" am Vorgang, "Bestehendem Kunden zuordnen" in der Auswahlleiste
  (ab 1 Dokument), Klick auf einen Vorschlag im Vorgang. Die 422 der
  Neuanlage (`duplicateResponse`) traegt den gefundenen Kunden als
  `duplicate` mit, die Oberflaeche bietet "Alle Dokumente ... zuordnen"
  an - liegt er ausserhalb des Portfolios, nennt die Meldung weder Name
  noch ID (vorher stand der Name drin). Test `BestandskundeStapelZuordnungTest`.
- **Dokument doppelt hochgeladen (Kundenakte)** (Betreiber-Meldung
  23.11.2026, KI-126): `CustomerDocumentController::storeDocument` prueft
  VOR dem Speichern gegen die EIGENE Akte - gleicher Inhalt (SHA-256) oder
  gleicher Dateiname mit anderem Inhalt (Browser-Zusatz "(1)" zaehlt nicht).
  Ohne Feld `bei_konflikt` wird bei einem Treffer NICHTS gespeichert
  (JSON 409 + `konflikte`, Formular ohne JS: `warning`); der Dialog bietet
  "Alte ersetzen" (Datensatz samt Kategorie/Vertrag bleibt, Datei UND
  `content_hash` neu - `documentReplace` nutzt denselben Weg, vorher blieb
  der alte Hash stehen), "Vorhandene ueberspringen", "Beide behalten".
  Fremde Akten werden NIE erwaehnt. Die Liste markiert die spaetere Kopie
  mit "Doppelt".
- **Vertragsnummer an einer ANDEREN Akte** (KI-135, 25.11.2026):
  `contracts.contract_number` ist systemweit eindeutig, die
  Identitaets-Suche schaut aber nur in die eigene Akte. Frueher endete die
  Zuordnung dann mit einem 500er - im Stapel-Weg NACH dem Anlegen des
  Kunden. Jetzt wirft `createContractFromExtraction` vor dem Anlegen
  `VertragsnummerVergebenException` (nennt den anderen Kunden nie), und
  `SmartDocumentUploadController::vertraegeAnlegen` faengt sie zusammen mit
  der `AbhaengigerKundeException` (KI-096): Zuordnung bleibt, kein Vertrag,
  Grund als `contract_hinweis` in der Erfolgsmeldung. Nie raten - kein
  Umhaengen, keine Nummer weglassen. Neue Zuordnungswege benutzen
  `vertraegeAnlegen`, nicht die Service-Methoden direkt. Anhangsnamen nach RFC 2047 ("=?UTF-8?B?...?=") dekodiert
  `App\Support\Dateiname` (KI-127). Test: `DoppeltesHochladenTest`.
  **BESTAND BEREINIGEN** (KI-128): `DokumentDublettenService` legt Kopien
  mit GLEICHEM INHALT in DERSELBEN Akte in den Papierkorb
  (`dokument_papierkorb`, eigene Tabelle statt einer Spalte an
  `documents` - rund 40 Abfragen haetten sonst eine Bedingung gebraucht).
  Behalten wird: mit Vertrag > verknuepft > fuer Kunden sichtbar > aelteste.
  NIE RATEN: Kopien an verschiedenen Vertraegen, eine nur fuer den Kunden
  sichtbare Kopie und verknuepfte Kopien (Signatur, Anforderung,
  Chat-Anhang, Zaehlerstand, SF-Nachweis, Provisionsrechnung) bleiben, mit
  Grund an der Datei. Datei nach `customers/{id}/papierkorb/` (die
  Kundenloeschung raeumt den Ordner mit), Zeile verschluesselt in `daten`;
  "Wiederherstellen" bringt sie unter DERSELBEN Kennung zurueck (inkl.
  KI-Protokoll-Verknuepfung). 30 Tage, dann `dokumente:papierkorb-leeren`
  (taeglich 03:50). Knopf "Duplikate entfernen" + Papierkorb in der
  Kundenakte, Bestand per `dokumente:duplikate-bereinigen` (ohne
  `--ausfuehren` Probelauf, Kundennummern statt Namen). Nur admin/manager.
  Test: `DokumentDuplikateBereinigenTest`.
- **Vertrags-Duplikat-Schutz + Version History** (`DocumentIntakeService`,
  Betreiber-Vorgabe 23.07.2026): Ein neu importiertes Dokument fuer ein
  bereits erfasstes Fahrzeug/eine Police erzeugt KEIN Duplikat mehr.
  `findExistingContractByIdentity()` sucht den Bestandsvertrag streng ueber
  die Identitaet (Vertragsnummer -> FIN/VIN -> Kennzeichen -> Energie
  MaLo-ID/Zaehlernummer). Trifft einer zu, aktualisiert
  `updateContractFromExtraction()` nur ihn und schreibt jede geaenderte
  Angabe feldgenau in die Version History (`contract_revisions`,
  `ContractRevision`, `ContractRevisionRecorder`): Feld, alter/neuer Wert,
  Zeitpunkt, Quelle, Bearbeiter (null = System). Regeln: leere neue Werte
  ueberschreiben nie einen Bestand (kein Datenverlust); Zusatzleistungen
  werden ergaenzt, nie entfernt; feste Identitaetsfelder (Kennzeichen, FIN,
  MaLo-ID ...) werden nur ergaenzt, wenn leer. Anzeige des Verlaufs auf der
  Vertrags-Bearbeiten-Seite (`partials/contract_revisions.blade.php`). Nur
  wenn kein passender Vertrag existiert, wird ein neuer angelegt -> genau EIN
  Vertrag je Fahrzeug UND Versicherer. Praezisierung 26.07.2026: die
  Fahrzeug-Identitaet (FIN/Kennzeichen) ordnet nur beim SELBEN Versicherer
  zu (`insurersLookAlike`, "ADAC" = "ADAC Autoversicherung AG"); die Police
  eines ANDEREN Versicherers fuer dasselbe Auto ist ein WECHSEL und wird ein
  eigener Vertrag. Kennzeichen-Vergleich zentral + umlaut-tolerant
  (`ContractVehicleDetail::normalizePlate`, "LUEN-G 1110" = "LUN-G1110").
- **Referenz-/Vorgangsnummer am Vertrag** (`contracts.reference_number`,
  Betreiber-Vorgabe 17.08.2026): Ein ANTRAG hat KEINE Vertragsnummer - aber
  jedes Portal vergibt eine eigene Kennung (Referenznummer der
  Antragsstrecke, Auftragsnummer des Energieportals, Vorgangsnummer des
  Maklerpools, Protokoll-Nr. des Vergleichsrechners, NAFI-Vorgang). Genau
  diese Nummer teilt der Betrieb mit anderen Systemen und findet damit
  spaeter wieder, WELCHER Vertrag bestaetigt wurde. Sie steht im eigenen
  Feld (nie in `contract_number`), ist im Vertragsformular pflegbar, in der
  Kundenakte sichtbar ("Ref. …") und in der globalen Suche findbar. Die
  Parser fuellen sie automatisch (`AntragBestaetigungParser`,
  Deckungsauftrag, Online-Protokoll, Energie-Portal, LichtBlick, PLAN-B,
  NAFI). Zuordnung: `findExistingContractByIdentity` und
  `sharesDistinctiveDetail` erkennen den Vorgang daran wieder,
  `identityHits` liefert den KUNDEN (Score 100) - eine hochgeladene
  Abrechnung, die nur die Referenz nennt, landet damit am richtigen Kunden
  und Vertrag. Regeln: nur ERGAENZEN, nie ueberschreiben (der urspruengliche
  Vorgangsschluessel bleibt); nicht unique (ein Vorgang kann Strom + Gas
  tragen); ab 5 Zeichen (kurze Nummern treffen halbe Bestaende). Der
  `AntragBestaetigungParser` liest die Abschluss-Seite einer Antragsstrecke
  ("Vielen Dank, Ihr Antrag ist bei uns eingegangen"): Referenznummer,
  Gesellschaft, Kunden-E-Mail, eVB-Nummer (nur Zusammenfassung, KEINE
  Vertragsnummer); "Tag der Zulassung" ist kein Datum und wird nie geraten.
  **EIN Vorgang = EIN Vertrag, auch bei zwei Dokumenten** (Lehre
  21.08.2026): Zu einem Antrag laedt der Betrieb ZWEI Dinge hoch - das
  Beratungsprotokoll des Vergleichsportals (Tarif, Beitrag, Beginn, aber
  keine Kennung) und den Screenshot der Abschluss-Seite mit der
  REFERENZNUMMER. Beide sind Stufe `antrag`, keines nennt eine
  Vertragsnummer, sie teilen kein hartes Merkmal - es entstanden zwei
  Vertraege fuer denselben Vorgang, am selben Tag, beim selben Kunden.
  `findApplicationContractForSameProcess` fuehrt sie zusammen: die
  Referenznummer wandert an den vorhandenen Vertrag, es entsteht kein
  zweiter. Beide Reihenfolgen (Protokoll zuerst / Screenshot zuerst)
  fuehren zum selben Ergebnis. Zusammengefuehrt wird NUR, wenn eine der
  beiden Seiten nichts als die Referenz mitbringt (`bringsOnlyProcessReference`
  bzw. `isProcessReferenceShell`) - zwei Antraege mit jeweils eigenen
  Sachdaten (zwei Fahrzeuge bei derselben Gesellschaft) bleiben getrennt.
  Dazu immer: gleiche Sparte, gleiche und BEIDSEITS GENANNTE Gesellschaft
  (fehlt sie, wird nicht zugeordnet - anders als im uebrigen Abgleich, wo
  eine fehlende Angabe als "passt" gilt), kein Widerspruch in den harten
  Merkmalen, hoechstens 60 Tage alt (enger als die 12 Monate der
  Bestaetigungs-Suche: dort belegt eine POLICE den Zusammenhang, hier
  stehen sich zwei gleichrangige Antraege gegenueber), und ein Vertrag mit
  bereits vergebener ANDERER Referenz ist ein eigener Vorgang. Bleiben
  mehrere Kandidaten, wird NICHT geraten - dann entsteht wie bisher ein
  eigener Vertrag und der Mitarbeiter sieht beide.
  Tests: `ContractReferenceNumberTest`, `AntragBestaetigungParserTest`.
- **Vermittler-Abrechnung: Vertrag und Abrechnung zusammenfuehren**
  (Betreiber-Auftrag 20.08.2026, Details in
  `docs/VERMITTLER_ABRECHNUNG_ABGLEICH.md`): Zwischen Abschluss und Geld
  liegen bis zu 90 Tage und ZWEI Nummern - beim Abschluss die
  **Referenz-Nr.** der Antragsbestaetigung (`1477-6741-9200-53`, oft die
  einzige Kennung, eine Vertragsnummer gibt es noch nicht), spaeter in der
  Abrechnungsdatei die **`Id` des Vermittlers** (`9753224`). Die Bruecke
  `Referenz-Nr. -> Vertrag -> Vermittler-ID -> Abrechnung -> Provision`
  wird DAUERHAFT gespeichert (`contracts.reference_number` +
  `contracts.vermittler_id`); ist sie einmal hergestellt, genuegt in jeder
  spaeteren Datei die `Id` - die Spalte `Referenz-Nr.` DARF FEHLEN.
  VIER GRUNDREGELN (als Test festgehalten): **nie raten** (abweichende
  Referenz bei gleicher ID, doppelte Referenz-Nr., unbekannter Status-Code,
  Stornogrund an nicht storniertem Datensatz -> `Prüfung erforderlich`,
  nie eine automatische Zuordnung); **nie Vertragsdaten aendern** (der
  Import schreibt NUR die `vermittler_*`-Spalten, einzige Ausnahme ist das
  ERGAENZEN einer leeren Referenz-Nr.); **nie loeschen** (fehlt ein Vertrag
  in der Datei, heisst das `Nicht in Abrechnung gefunden` - nie
  "storniert", nie "geloescht"; storniert wird nur, was die Abrechnung als
  storniert ausweist); **nie doppelt** (natuerlicher Schluessel ist die
  `Id`, unique - ein erneuter Import derselben Datei aktualisiert und
  meldet "Bereits importiert"). Abrechnungsstatus
  (`Contract::VERMITTLER_STATUSES`) und Vertragsstatus (`status`/`stage`)
  sind GETRENNTE Wahrheiten und ueberschreiben sich nie: der Vermittler kann
  stornieren, waehrend der Vertrag laeuft. Status-Codes des Vermittlers an
  EINER Stelle (`VermittlerStatusMap`, TARIFCHECK24: 1 bestaetigt,
  2 storniert, 4 abgerechnet); ein UNBEKANNTER Code wird nie geraten.
  Der Abgleich in die Gegenrichtung (Vertraege, die in der Datei fehlen)
  ist bewusst eng gefasst - nur Vertraege ohne bisherigen Treffer, ohne
  Vermittler-ID, mit einer Referenz-Nr. im FORMAT DIESER DATEI (Massstab
  kommt aus der Datei selbst) und aelter als ihr juengster Datensatz;
  sonst stuenden fremde Vorgaenge (Energieportal, Maklerpool) faelschlich
  als "nicht abgerechnet" da. HISTORIE UEBERLEBT DAS LOESCHEN:
  `vermittler_settlements` (eine Zeile je Abrechnungs-Datensatz) und
  `vermittler_match_events` haengen mit `nullOnDelete` am Vertrag und
  tragen Referenz-Nr., Vermittler-ID und eine Klartext-Kopie von
  Vertrag/Kunde - bei einer Rueckfrage zu einem Storno ist belegbar, dass
  der Vertrag existierte. Oberflaeche `/admin/vermittler-abrechnung`
  (**nur mit dem Recht `provisionen-verwalten`** - hier stehen
  Provisionsbetraege; bis 23.09.2026 genuegte die Rolle manager): Import mit
  sofortigem Ergebnis, Prüfliste (unklare Datensaetze werden per
  Sofort-Suche von Hand zugeordnet, nie automatisch), Auswertung je
  Produkt/Kunde plus Bestaetigungsquote des Vermittlers. In der
  Vertragsakte die Box "🤝 Vermittler / Abrechnung" mit beiden Kennungen,
  Stand, Provision, Stornogrund und der Historie der Zuordnung. Beide
  Kennungen sind in der globalen Suche und in `Contract::scopeSearch`
  findbar. Tests: `VermittlerAbrechnungTest`.
  **VORGANGSLISTE - der Schritt VOR der Abrechnung (Lehre 21.08.2026)**:
  Der Betreiber lud die Uebersicht der OFFENEN Vorgaenge als Screenshot in
  den DOKUMENTEN-EINGANG, um jede `Id` mit ihrer Referenz-Nr. zu verbinden;
  Ergebnis war "Sonstiges Dokument / Kein Kunde gefunden". Das ist kein
  Fehler, sondern der falsche Weg: der Eingang ordnet IMMER ein Dokument
  EINEM Kunden zu - eine Liste mit den Vorgaengen VIELER Kunden kann er
  strukturell nicht verarbeiten. Richtig ist
  `/admin/vermittler-abrechnung` -> "Vorgangsliste einlesen"
  (`VermittlerListeReader` + `VermittlerVorgangslisteImporter`): CSV/TXT
  (**exakt**, Spalten beschriftet - immer vorzuziehen), PDF-Textebene oder
  Screenshot per OCR. Sie stellt NUR die Bruecke her: `vermittler_id` an den
  ueber die Referenz-Nr. gefundenen Vertrag, Status `id_zugeordnet`,
  Historien-Eintrag. Eine Liste offener Posten ist KEINE Abrechnung - nie
  eine Provision, nie ein Storno, nie ein "Nicht in Abrechnung gefunden"
  (aus dem Fehlen in einer OFFENEN-Liste folgt nichts); und weil sie immer
  aelter ist als eine Abrechnung, stuft sie einen abgerechneten/stornierten
  Vertrag nie zurueck (`VermittlerStatusMap::mayAdvance`, Rangfolge).
  Dieselbe `Id` bekommt spaeter die echte Abrechnung - die Zeile in
  `vermittler_settlements` wird ERGAENZT, nie doppelt angelegt.
  OCR-LEHRE (wie Energieportal/CHECK24): auf Spaltenabstaende ist kein
  Verlass - `VermittlerVorgangslisteParser` liest ueber ANKER (Vorgangs-Id =
  allein stehende 6-10-stellige Zahl; Referenz-Nr. haengt an ihrer
  Beschriftung und gehoert zum zuletzt gesehenen Vorgang; Datum und
  gruppierte Nummern werden vorher entfernt, damit "2026" nie eine Id wird).
  Faellt eine ZWEITE Referenz-Nr. auf denselben Vorgang, hat die Erkennung
  die Tabelle spaltenweise gelesen -> `ambiguous`, und dann wird in dieser
  Datei GAR NICHTS verknuepft, alles geht in die Pruefliste (eine falsch
  gepaarte Zahl haengt die Abrechnung eines FREMDEN Kunden an den Vertrag).
  Der Eingang selbst erkennt die Liste jetzt gratis
  (`VermittlerVorgangslisteHinweisParser`, Dokumenttyp
  `vermittler_vorgangsliste`) und verlinkt auf die richtige Seite, statt in
  der Sackgasse "Kein Kunde gefunden" zu enden - Erkennung bewusst STRENG
  (mind. 3 Vorgaenge UND 2 verschiedene Referenz-Nummern), denn ein
  Fehlalarm wuerde ein echtes Kundendokument von seiner Akte fernhalten.
  BEDIENT WIRD SIE IM EINGANG (Betreiber-Wunsch 21.08.2026 - "besser als in
  den Admin-Bereich gehen und nicht wissen was"): Knopf "Vorgangsliste
  einlesen" an der Dokumentzeile (`admin.vermittler.from_document`, liest
  die Datei erneut von der Storage-Disk - Rohtext wird weiterhin nie
  gespeichert). Danach traegt das Dokument `vermittler_import_id`, verlaesst
  "Nicht zugeordnet" (sonst stuende dort dauerhaft eine Aufgabe, die keine
  ist) und steht im Abschnitt "Eingelesene Vermittler-Vorgangslisten" -
  GELOESCHT wird nie etwas. Der Knopf erscheint zusaetzlich bei
  "Sonstiges Dokument" (mit Rueckfrage) als Rueckfallebene, falls die
  Erkennung die Tabelle einmal nicht als Liste einstuft. Verarbeitung nur mit
  dem Recht `provisionen-verwalten` (sie fuehrt auf die Seite mit den
  Provisionsbetraegen; bis 23.09.2026 genuegte die Rolle manager).
  Tests: `VermittlerVorgangslisteTest`.
  **STATUS-CODES UND RECHNUNG ALS BELEG (Betreiber-Meldung 23.09.2026)**:
  TARIFCHECK24 meint **1 = offen, 2 = storniert, 3 = verifiziert,
  4 = bezahlt**. Vorher stand "1 = bestaetigt" (gruen "In Abrechnung
  gefunden") und Code 3 fehlte ganz - die Vertragsakte zeigte "Provision
  75,00 EUR" mit Haken, obwohl die Position OFFEN war, und die
  Bestaetigungsquote zaehlte offene Positionen mit. Der gespeicherte Wert
  `in_abrechnung` bleibt (Altbestand), er BEDEUTET jetzt "offen".
  **DIE MONATLICHE CSV IST DER ARBEITSWEG** (Betreiber-Entscheidung
  23.09.2026, am echten Export `tc24-sales-leads-export` gemessen: 1805
  Zeilen seit 07/2023 in 4,2 s, Windows-1252 und "16,5" korrekt, zweiter
  Lauf derselben Datei = 1805 unveraendert): der Betrieb laedt jeden Monat
  die GESAMTE Datei neu, neue Vorgaenge kommen dazu, geaenderte Status
  werden nachgezogen. **Code 4 = "Bezahlt" (gruen) - das genuegt**, eine
  Rechnung ist freiwillig. Die RECHNUNG ist die optionale Zusatzpruefung
  des tatsaechlich ueberwiesenen Betrags und setzt `bezahlt_belegt`
  (`VermittlerRechnungAbgleich`, Karte "Rechnung / Gutschrift pruefen –
  freiwillig" auf `/admin/vermittler-abrechnung`): PDF (Textebene),
  Foto/Screenshot (OCR) oder Text; ZWEISTUFIG (Entwurf `vermittler_invoices` -> "Ergebnis
  uebernehmen"); die Datei bleibt als Beleg auf der privaten Platte.
  NIE RATEN: gesucht werden NUR Ids/Referenz-Nr., die aus einer CSV bekannt
  sind; bestaetigt ist eine Position nur, wenn auf ihrer Zeile GENAU die
  erwartete Provision steht - anderer Betrag = Pruefliste, mehrere Betraege
  = "nicht eindeutig", storniert + in der Rechnung = Widerspruch. Aus einer
  Rechnung entsteht nie ein Datensatz; unbekannte Positionen stehen als
  Rest-Betrag da. Eine spaetere CSV stuft eine BELEGTE Zahlung nie zurueck
  (nur Storno/Widerspruch gewinnen). Die Box in der Vertragsakte trennt
  "Provision (erwartet laut CSV)" von "Zahlung" (bezahlt laut CSV / auch
  durch Rechnung belegt / storniert / noch nicht bezahlt).
  **Bekannte Folge**: Vorgaenge aus der CSV, zu denen im Portal kein
  Vertrag mit dieser Referenz-Nr. existiert (v.a. Altbestand 2023-2025,
  119 Zeilen ohne Referenz-Nr.), stehen als "ID nicht gefunden" in der
  Pruefliste. Die Datei traegt keinen Kundennamen - daraus einen Vertrag
  anzulegen waere eine Akte ohne Menschen darin; das bleibt bewusst aus.
  Tests: `VermittlerRechnungTest`.
- **Interne Provisionen: Fremd-Abrechnungen an den eigenen Vertrag binden**
  (Betreiber-Auftrag 26.08.2026, Anleitung
  `docs/ANLEITUNG_PROVISIONEN_IMPORT_AR.md`): Ein DRITTER Provisions-Strang
  neben den beiden bestehenden - und bewusst nicht mit ihnen verschmolzen:
  `provisions` = AUSGANG an eigene Mitarbeiter/Partner, `vermittler_settlements`
  = der EINE Vermittler TARIFCHECK24 mit festem Format und EINER Kennung,
  `contract_commissions` = EINGANG aus BELIEBIG vielen Quellen (Maklerpool,
  Vergleichsportal, Energieportal) mit fremden Spalten, mehreren Kennungen,
  mehreren Provisionen je Vertrag, Waehrungen und Teilzahlungen. Die drei zu
  vereinen hiesse, eine der drei Wahrheiten zu verbiegen.
  **DIE BRUECKE**: `contracts.internal_contract_number` (Maklerpool
  "V19613073") kommt NEBEN `contract_number` (Nummer der Gesellschaft) und
  `reference_number` (Vorgangsnummer der Antragsstrecke) - drei Nummern aus
  drei Systemen; eine davon zu ueberschreiben kappt eine Bruecke, die spaeter
  gebraucht wird. Zugeordnet wird nach TRENNSCHAERFE: interne Vertragsnummer
  -> Vermittler-Id -> Referenz-Nr. -> Auftr.-Nr. -> Vertragsnummer der
  Gesellschaft (`CommissionMatcher`). Fehlende Kennungen werden am Vertrag
  ERGAENZT, vorhandene NIE ueberschrieben - danach genuegt in jeder weiteren
  Datei die eine Nummer.
  **ZWEISTUFIGER IMPORT** ist die eigentliche Anforderung, nicht Komfort: ein
  einstufiger Import zeigt sein Ergebnis erst, NACHDEM er geschrieben hat -
  wer dann "3 Vertraege nicht gefunden" liest, hat keine Wahl mehr.
  `analyze()` legt einen ENTWURF ab (`commission_imports` +
  `commission_import_rows`, Rohzellen UND Deutung je Zeile), `confirm()`
  schreibt. Dazwischen: Erkennung, Spaltenzuordnung (`ColumnMap`, aenderbar
  ohne erneuten Upload via `remap()`), fuenf Zahlen (neu/aktualisiert/
  duplikat/nicht zugeordnet/fehlerhaft) und ein CSV-Export der Fehlerzeilen.
  **DATEIEN WERDEN AM INHALT ERKANNT, nicht an der Endung** - genau daran
  scheiterte der bisherige Weg: `mimes` reicht bei CSV nicht (Excel-CSV kommt
  als text/plain, application/vnd.ms-excel oder octet-stream an), und eine als
  ".csv" gespeicherte XLSX ist Alltag. Geprueft wird die ENDUNG, gelesen wird
  nach den ersten Bytes (`TableReader::detectFormat`). CSV:
  BOM/UTF-16/Windows-1252 erkannt (Reihenfolge ist Absicht - wer zuerst nach
  Latin-1 fragt, zerstoert gute UTF-8-Dateien), Trennzeichen `;`/`,`/Tab/`|`
  NUR AUSSERHALB von Anfuehrungszeichen gezaehlt (sonst gewinnt das Komma aus
  "Alte Kieler Landstr. 141, 24768 Rendsburg"). XLSX/XLS ohne Fremdpaket
  (`XlsxTableReader` per ZipArchive+XMLReader im Strom, `XlsTableReader` +
  `OleCompoundFile` fuer BIFF8) - ein Tabellen-Framework nur zum Lesen waere
  ein grosses Paket im Sicherheitsupdate-Pfad einer Anwendung mit Kundendaten.
  Datumsformate werden erkannt, Formeln mit ihrem GESPEICHERTEN Ergebnis
  gelesen, Makros nie angefasst. Mehrere Tabellenblaetter werden ALLE genannt
  und sind waehlbar - "das erste Blatt ist das richtige" stimmt nicht.
  **VIER GRUNDREGELN** wie beim Vermittler-Abgleich: nie raten (zwei Treffer,
  ein Widerspruch oder eine zu kurze Kennung -> "nicht zugeordnet"; der NAME
  zaehlt NIE), nie einen Vertrag anlegen, nie Vertragsdaten aendern (Ausnahme:
  leere Kennung ergaenzen), nie doppelt (`dedupe_key` unique aus Kennung +
  Provisionsart + Datum + Datensatz-Nr. + BETRAG - der Betrag gehoert dazu,
  weil echte Abrechnungen zwei Positionen desselben Vertrags am selben Tag
  fuehren). `row_hash` trennt "unveraendert" (Duplikat) von "geaendert"
  (Aktualisierung). Eine erfasste ZAHLUNG nimmt keine Datei zurueck.
  **STATUS** in `App\Support\CommissionStatus` (offen/faellig/bezahlt/
  teilweise_bezahlt/storniert/unklar) - ein unbekannter Fremdwert wird
  `unklar`, nie geraten; ein Stornogrund ohne Storno-Status ebenfalls.
  **VERTRAULICH**: Zugriff ueber das RECHT `provisionen-verwalten` (Gate im
  `AppServiceProvider`: admin ODER `users.can_manage_commissions`), geprueft
  an der ROUTE **und** im Controller **und** in der Vertragsakte-Box. Es gibt
  bewusst KEINE Beziehung von `Customer` hierher - so kann ein `with()` im
  Portal die Provisionen nicht versehentlich mitladen. Ein Test sichert ab,
  dass Betrag, Empfaenger und interne Nummer im Kundenportal NIRGENDS im HTML
  stehen.
  **PROTOKOLL** `commission_audit_logs` (eigene Tabelle, nicht der allgemeine
  ActivityLog - hier stehen Betraege): Upload, Import, Aenderung, Status,
  Zahlung, Rechnung, Zuordnung, Aenderung der internen Vertragsnummer, Export
  - mit Nutzer, Zeit, Vorher/Nachher, Datei. KEIN Loeschweg aus der
  Oberflaeche. Das Protokollieren darf nie den Vorgang scheitern lassen
  (Fehler wird geschluckt, wie beim ErrorRecorder).
  **RECHNUNGEN** sind vorbereitet, nicht halb gebaut: `InvoiceCommissionMatcher`
  liest Kennungen aus einem Rechnungstext und zeigt Vertrag, Kunde und
  erwartete Provisionen; verknuepft wird bewusst je Provision und eine
  Rechnung bestaetigt NIE eine Zahlung (sie belegt eine Forderung).
  **NICHTS GEHT VERLOREN + NEUANLAGE (Betreiber-Entscheidung 26.08.2026)**:
  Der erste Lauf auf den echten Dateien zeigte die eigentliche Luecke - in
  der Maklerpool-Abrechnung fand der Abgleich 1867 von 1969 Zeilen keinen
  Vertrag, nicht weil die Zuordnung schlecht waere, sondern weil die
  Vertraege nie im Portal erfasst wurden. Zwei Aenderungen:
  (1) Eine NICHT ZUGEORDNETE Zeile wird trotzdem geschrieben - als Provision
  ohne Vertrag (`contract_id = null`, Liste "Nicht zugeordnet", jederzeit von
  Hand verknuepfbar). Sie stillschweigend zu verwerfen hiess, ueber 90 % der
  Zeilen wegzuwerfen. (2) Auf AUSDRUECKLICHEN Haken entstehen daraus Vertrag
  und - wenn noetig - Kundenakte (`CommissionContractBuilder`). Kein
  Automatismus: ein Lauf legt mehrere hundert Datensaetze an, die Anzahl
  steht deshalb VOR der Entscheidung in der Vorschau (`rows_buildable`).
  GRENZEN: ohne verwertbaren KUNDENNAMEN entsteht nichts (der
  Vergleichsportal-Export hat gar keine Namensspalte - daraus wuerde eine
  leere Akte ohne Menschen darin); der neue Vertrag ist NIE `active`,
  sondern `pending` ("In Bearbeitung") - dass Geld geflossen ist, belegt,
  dass es den Vertrag GAB, nicht dass er heute laeuft; ein VORHANDENER Kunde
  wird nie dupliziert. Herkunft steht an Vertrag und Kunde
  (`commission_import_id`) und in den Notizen ("NICHT geprüft").
  KUNDENZUORDNUNG: zuerst EXAKTER Namenstreffer (normalisiert, im Lauf
  gecacht) - er muss EINDEUTIG sein, zwei gleichnamige Akten heissen "nichts
  anlegen"; erst danach der unscharfe Abgleich, und dort gilt nur Stufe
  `auto` (`confirm` heisst "koennte sein" - daraus darf nichts werden). Der
  unscharfe Abgleich laeuft genau EINMAL je Zeile, naemlich im
  Duplikatsschutz von `CustomerAutoCreationService`.
  NAMEN/ADRESSEN aus Fremdformaten: `PersonNameParser` ("VN NASSER, OMAR
  KHALED" -> "Omar Khaled Nasser", Anrede -> Geschlecht, Firma bleibt
  unangetastet, haengendes Komma dreht nicht) und `ValueParser::address`
  (Anker ist die PLZ, nicht das Komma; ohne PLZ wird NICHTS zerlegt).
  **ZWEI BETRIEBSARTEN** (`commission_imports.mode`): eine ABRECHNUNG traegt
  Betraege (Provisionen entstehen), eine AUFTRAGSLISTE aus dem
  Vertriebsportal traegt Kundendaten OHNE einen einzigen Betrag (nur Kunden
  und Vertraege entstehen, nie eine Provision). Beides in einen Modus zu
  zwingen hiess, eine vollstaendige Datei als "fehlerhaft" abzulehnen - genau
  das passierte mit 584 von 584 Zeilen. Erkannt wird die Art an der
  Betragsspalte, umstellbar in der Vorschau.
  **DREI FEHLER, DIE ERST DIE ECHTEN DATEN ZEIGTEN** (als Test festgehalten):
  `chunkById` blaetterte nach `id`, waehrend ein zusaetzliches
  `orderBy('row_number')` die Reihenfolge bestimmte - dabei fielen Zeilen
  still aus dem Lauf (von 1711 kamen 689 an); jetzt blaettert es nach
  `row_number`. Mehrfach vorkommende POSITIONEN sind keine Duplikate -
  derselbe Vertrag steht mit demselben Betrag am selben Tag bis zu zehnmal
  in der Abrechnung (zehn Faelligkeiten), deshalb geht die Position
  innerhalb der Datei in den `dedupe_key` ein; weil die Reihenfolge einer
  Datei feststeht, bleibt derselbe Upload trotzdem idempotent. Und
  "00.00.0000" ist ein PLATZHALTER fuer "nicht angegeben", kein kaputtes
  Datum - es als Fehler zu werten verwarf die ganze Zeile samt Name,
  Anschrift und Vertrag (`ValueParser::isEmptyDatePlaceholder`).
  **LAUFZEIT**: 86 von 88 Sekunden eines Laufs steckten in `bcrypt` - fuer
  ein Startpasswort, das per Konstruktion NIE jemand benutzt.
  `CustomerAutoCreationService` merkt sich den Platzhalter-Hash jetzt je
  Vorgang (Klartext ist zufaellig, wird nie gespeichert oder verschickt;
  den echten Zugang setzt spaeter `PortalAccessService`). Die drei echten
  Dateien laufen damit in rund 13 Sekunden statt 160.
  **MEHRERE QUELLEN, MEHRERE FORMATE (Betreiber-Meldung 26.08.2026)**: Der
  Betrieb bekommt Abrechnungen aus verschiedenen Systemen, und jedes nennt
  seine Kennung anders - `Id` (Vergleichsportal), `Vertragsnummer intern`
  (Maklerpool), `Auftr.-Nr.` (Energie-Vertriebsportal).
  `CommissionSourceProfile` erkennt die Quelle an der Kopfzeile, benennt sie
  in der Vorschau, stellt die Betriebsart passend ein und wird an Import UND
  Provision gespeichert (`provider`) - erst damit ist "was hat uns welcher
  Vermittler gebracht?" eine Abfrage und nicht eine Suche ueber Dateinamen.
  Filter und Export folgen der Quelle. ERKENNUNG, KEINE VORAUSSETZUNG: eine
  unbekannte Quelle wird NIE abgelehnt, sie laeuft ueber die normale
  Spaltenzuordnung - sonst waere aus "mehrere Quellen" wieder "eine Quelle,
  nur eine andere".
  **KEINE SACKGASSE AUF DER FALSCHEN SEITE**: `/admin/vermittler-abrechnung`
  liest ausschliesslich TARIFCHECK24 (Pflichtspalte `Id`). Wer dort eine
  Maklerpool-Abrechnung hochlud, bekam nur "Die Spalte Id fehlt" - ohne
  jeden Weg weiter. Jetzt steht der Wegweiser VOR dem Upload auf der Seite,
  und schlaegt ein Import fehl, erkennt `wrongImporterHint()` die tatsaechliche
  Quelle und nennt den richtigen Weg samt Link. Eine echte TARIFCHECK24-Datei
  bekommt diesen Hinweis bewusst NICHT - dort ist wirklich die Datei kaputt.
  Tests: `ContractCommissionImportTest`.

- **Energie-Auftrag: jedes Feld mit Erkennungssicherheit, IBAN aus zwei
  Quellen, Bruecke zur Provision** (Betreiber-Auftrag 28.08.2026, Details in
  `docs/ENERGIE_AUFTRAG_ERKENNUNG_UND_PROVISION.md`): Gemeldet war "es werden
  nur ein Teil der Daten erkannt". Nachgestellt zeigte sich: die Erkennung las
  bereits Name, Geburtsdatum, Anschrift, Telefon, Geschlecht, Tarif,
  Zaehlernummer, Verbrauch, Arbeits-/Grundpreis, Netzbetreiber und
  Auftragsnummer - es fehlten genau DREI Dinge, und alle drei aus demselben
  Grund: **eine Alles-oder-nichts-Regel je Feld**.
  (1) Der LIEFERBEGINN stand unter "Neueinzug zum" - ein Neueinzug ist kein
  Anbieterwechsel, deshalb steht dort ein anderes Wort; die Erkennung kannte
  nur die Wechsel-Beschriftungen. Jetzt werden elf Schreibweisen gesucht
  (`Lieferbeginn`, `Belieferungsbeginn`, `Beginn der Belieferung`,
  `Neueinzug (zum)`, `Einzug(sdatum)`, `Vertragsbeginn` ...), ebenso beim
  Geburtsdatum und beim Telefon. Ein Beginn wird weiterhin NIE geraten
  ("schnellstmoeglich" ist kein Datum); stammt er aus einer EINZUGS-
  Beschriftung, sagt die Zusammenfassung das und die 20-Tage-Regel des
  Stadtwerke-Wechsels greift nicht.
  (2) Die E-MAIL bricht an ZWEI Stellen, nicht an einer (Nachtrag nach dem
  Livegang 28.08.2026 - nach der ersten Runde fehlte sie weiterhin): am WERT
  das `@` (auf einem Screenshot das fehleranfaelligste Zeichen - `©`/`®`/`€`/
  `°`/verdoppelt; alle diese Zeichen sind in einer Adresse NIE zulaessig und
  werden deshalb gefahrlos zu `@`, ein BUCHSTABE steht bewusst nicht in der
  Liste - "a" statt "@" waere Raten) und an der BESCHRIFTUNG: "Mail:" steht
  im Portal UNTERSTRICHEN, und der Unterstrich verschmilzt beim Erkennen mit
  dem Wort ("Maii"/"Mall"). Bricht die Beschriftung, half die Wert-Reparatur
  nicht - es gab ja keine Stelle zum Reparieren. Deshalb zweistufig: erst der
  beschriftete Weg, dann die Suche im GANZEN Dokument. Eine so gefundene
  Adresse ist plausibel, nicht belegt -> immer "bitte pruefen"; und
  `istFremdadresse()` haelt Sammelpostfaecher (info/service/kontakt ...), die
  Domain des ANBIETERS dieses Auftrags und unser eigenes Haus fern, damit nie
  der Kundenservice des Versorgers als Kundenkontakt in der Akte landet.
  (3) Die IBAN wurde bei EINEM verlesenen Zeichen still verworfen - obwohl
  Kontonummer und BLZ separat danebenstehen. Eine deutsche IBAN besteht
  rechnerisch genau daraus (BLZ + Kontonr., Pruefziffern nach ISO 7064
  GERECHNET, nicht abgelesen), also wird sie nachgerechnet. ABER eine
  gerechnete IBAN hat IMMER eine gueltige Pruefziffer, auch bei verlesener
  BLZ - sie zaehlt deshalb nur, wenn die abgedruckte IBAN sie BESTAETIGT
  (Kontoteil gleich unter Zulassung der OCR-Verwechslungen) oder gar keine
  abgedruckt ist. WIDERSPRECHEN sich beide Quellen, wird NICHTS uebernommen
  (frueher: uebernommen mit Hinweis - einen Hinweis ueberliest man). Die
  Kontoinhaber-Regel bleibt: fremder Name -> keine Bankuebernahme.
  **ERKENNUNGSSICHERHEIT JE FELD** (`App\Support\FieldRecognition`,
  `data.feldstatus`, Schluessel `gruppe.feld`): vier Zustaende
  `sicher` / `pruefen` / `fehlt` / `widerspruch`. Bisher gab es EINE Konfidenz
  fuers ganze Dokument und eine feste Liste von vier Standardfeldern - also
  faktisch die Aufforderung, alles zu pruefen. Im Review-Dialog steht das
  Kennzeichen nur, WO es etwas sagt (ein "sicher" an jedem Feld waere
  Ziergrafik und wuerde die zwei Felder verstecken, um die es geht); der
  Kasten oben trennt widerspruechlich / bitte pruefen / nicht gelesen. Ohne
  Feldstatus (aeltere Analysen, KI) bleibt das alte Verhalten.
  **WELCHE NUMMER IST WELCHE**: `DE09...` ist die IBAN, KEINE Vertragsnummer;
  `1687519` ist die AUFTRAGSNUMMER des Vertriebsportals (-> `reference_number`,
  nie `contract_number` - ein Auftrag hat keine Vertragsnummer). Ein Vertrag
  fuehrt bis zu vier Kennungen aus vier Systemen, die sich nie ueberschreiben:
  `contract_number` (Gesellschaft), `reference_number` (Vorgang),
  `internal_contract_number` (Maklerpool), `vermittler_id`. Der Review-Dialog
  beschriftet sie jetzt getrennt ("Vertrags-Nr." / "Auftrags-/Referenz-Nr.") -
  zwei Nummern unter einem "Nr." sind die Vorstufe zur Verwechslung.
  **PROVISIONSABRECHNUNG FINDET DEN ENERGIEVERTRAG**: `CommissionMatcher`
  kennt zusaetzlich `meter_number` und `malo_id` (neue Spalte in `ColumnMap`,
  Vergleich ueber `ContractEnergyDetail::normalizeMeter/normalizeMalo` - auf
  dem Zaehler steht "1 EBZ0 1037 16819", im Auftrag "1EBZ0103716819"). Sie
  stehen bewusst am ENDE der Reihenfolge: sie identifizieren eine
  LIEFERSTELLE, nicht einen Vertrag (Strom + Gas an derselben Marktlokation),
  und zwei Treffer heissen wie ueberall "nichts zuordnen" - mit dem Grund im
  Klartext in der Pruefliste. Unverzichtbar sind sie trotzdem: die Abrechnung
  eines Energie-Vertriebsportals fuehrt oft gar keine Vertragsnummer, weil es
  zum Zeitpunkt des Auftrags noch keine gab. Die vier Grundregeln gelten
  unveraendert (nie raten, nie anlegen, nie Vertragsdaten aendern, der NAME
  zaehlt nie); eine Zeile ohne Treffer geht nicht verloren.
  **PROVISION BLEIBT INTERN** - die Trennung liegt in der Struktur, nicht im
  Frontend: keine Beziehung von `Customer` zu den Provisionen (ein `with()`
  im Portal kann sie gar nicht mitladen), eigenes Recht
  `provisionen-verwalten` an Route UND Controller UND Vertragsakte, eigenes
  Protokoll `commission_audit_logs`. Neuer Test: auf der PORTAL-Detailseite
  eines Energievertrags steht die Zaehlernummer, aber weder Betrag noch
  Empfaenger noch interne Nummer noch Vermittler-Id.
  Tests: `EnergiePortalAuftragParserTest`, `ContractCommissionImportTest`.

- **PROVISIONSMANAGEMENT: ein Bereich fuer alle Pools** (Betreiber-Auftrag
  02.09.2026, Details in `docs/PROVISIONSMANAGEMENT.md`, arabische Anleitung
  `docs/ANLEITUNG_PROVISIONSMANAGEMENT_AR.md`): Aus „Vermittler-Abrechnung“ +
  „Interne Provisionen“ wird `/admin/provisionsmanagement` mit Dashboard,
  Importen, Abrechnungen, Buchungen, Vertraegen, fehlenden Provisionen,
  unklaren Zuordnungen, Auswertungen und Einstellungen (eine Navigation,
  `commissions_internal/_tabs.blade.php`, von beiden Controllern benutzt).
  UMGEBAUT, NICHT DANEBENGEBAUT: die Tabellen des Provisions-Imports
  (26.08.2026) tragen den Kern weiter - ein zweites Datenmodell haette
  dieselbe Provision zweimal gefuehrt.
  **POOL statt Dateiname**: `commission_pools` (CHECK24, Maklerpool,
  Energie, Versicherung, Fonds Finanz, Sonstiger) traegt je Quelle zwei
  Zahlen - `expected_months` (ab wann faellig) und `check_months` (ab wann
  FEHLEND). Sie sind EINSTELLUNG, nicht Code: ein neuer Pool entsteht in der
  Oberflaeche, sonst liefen seine Vertraege bis zum naechsten Deployment
  ohne Frist, also unsichtbar. `pool` steht an Import, Buchung und Vertrag;
  der Vertrag lernt ihn beim Import, aber nur wenn er noch keinen hat.
  **DIE ZEIT WAR DAS FEHLENDE STUECK**: zwischen Abschluss und Geld liegen
  Monate. `CommissionStatusEngine` leitet `contracts.commission_status` aus
  Buchungen + Fristen ab (neu/erwartet/erhalten/laufend/vollstaendig/
  fehlt/ueberfaellig/storniert/korrektur/pruefung/geklaert,
  `App\Support\ContractCommissionStatus`). Die Uhr beginnt am ABSCHLUSS
  (signing_date -> application_date -> start_date -> Anlagedatum); ohne
  jedes Datum bleibt der Vertrag `neu` und landet in keiner Mahnliste. Nur
  Vertraege MIT Pool oder MIT Buchung nehmen teil - sonst stuende der halbe
  Bestand als "Provision fehlt" da und die Liste waere Rauschen. Taeglich
  04:10 `provisionen:status-aktualisieren`, zusaetzlich nach jedem
  bestaetigten Import fuer die beruehrten Vertraege: eine spaeter
  eingegangene Provision macht aus "fehlt" von selbst "erhalten".
  DREI WAHRHEITEN, die sich nie ueberschreiben: `contracts.status` (laeuft
  der Vertrag?), `contract_commissions.status` (ist DIESE Buchung bezahlt?),
  `contracts.commission_status` (ist der Vertrag verguetet?).
  **CHECK24 Referenz-Nr. <-> Pool-Id** (`commission_reference_links`,
  `ReferenceLinkService`): die erste Datei mit BEIDEN Kennungen speichert das
  Paar dauerhaft; ab dann findet auch eine Datei den Vertrag, die nur noch
  die Id fuehrt. Zwei verschiedene Referenzen zu einer Id heissen NICHTS
  ZUORDNEN - eine falsch gepaarte Zahl haengt Geld an einen fremden Vertrag.
  **PROVISIONSART gedeutet, Original behalten**: `commission_kind`
  (`App\Support\CommissionKind`) neben dem Text der Quelle in
  `commission_type`. Storno wird VOR Abschluss geprueft ("APStorno" enthaelt
  "AP"); ein negativer Betrag ohne Bezeichnung ist im Provisionsgeschaeft
  immer eine Rueckbuchung, ein unbekannter TEXT dagegen `sonstige` - nie
  geraten. NETTO IST DIE SUMME, nicht Brutto minus Storno: Rueckbuchungen
  stehen bereits negativ in den Dateien (AP +3,07 / APStorno -3,66 = -0,59).
  **HERKUNFT BIS AUF DIE ZEILE** (§5): `source_file`, `source_row`, `pool`,
  `provider`, `import_id` und die ORIGINAL-Spaltenwerte (`raw`) an jeder
  Buchung.
  **FEHLENDE PROVISIONEN + NACHVERFOLGUNG**: `/fehlende-provisionen` mit
  Filtern (Pool, Monat, Produkt, Mitarbeiter, Kunde) und
  `commission_followups` (offen -> Pool kontaktiert -> in Klaerung ->
  geklaert, mit Datum, Ansprechpartner, Antwort). "Geklaert" ist die einzige
  MENSCHLICHE Entscheidung, die der Nachtlauf in Ruhe laesst
  (`ContractCommissionStatus::MANUELL`); wird der Fall wieder geoeffnet,
  rechnet das System normal weiter.
  **SICHERHEIT unveraendert streng**: Recht `provisionen-verwalten` an ROUTE
  UND Controller; keine Beziehung von `Customer` zu den Provisionen (ein
  `with()` im Portal kann sie gar nicht mitladen); eigenes Protokoll
  `commission_audit_logs` OHNE Loeschweg. Tests halten fest, dass Kunde,
  Mitarbeiter und Support ohne Recht weder Betraege noch Pool-Ids noch
  Wirtschaftlichkeitsdaten sehen - auch beim direkten Aufruf der URL.
  BEWUSST NICHT zusammengelegt mit `provisions` (AUSGANG an eigene
  Mitarbeiter) und `vermittler_settlements` (der EINE Vermittler
  TARIFCHECK24). Tests: `ProvisionsmanagementTest` (Abnahmefaelle 1-12).

- **Familien- und Kundenbeziehungen: bestehende Akten VERKNUEPFEN, nie
  zusammenfuehren** (Betreiber-Auftrag 28.08.2026): Beim Einlesen mehrerer
  Gesundheitskarten EINER Familie ist je Karte eine eigene Kundenakte
  entstanden. Diese Akten sind RICHTIG - an ihnen haengen Dokumente,
  Vertraege, Vorgaenge und Historie. Sie werden deshalb weder geloescht noch
  zusammengefuehrt, sondern zu einer Familie verbunden.
  **EIGENE TABELLE `customer_family_relations`** (`CustomerFamilyRelation`),
  bewusst NEBEN `customer_relationships`: letztere speichert das Paar
  SORTIERT (a<b) und beantwortet "kein Duplikat, sondern ..." - seit
  01.10.2026 mit Art und (nur bei Elternteil-Kind) Richtung, aber ohne
  Alter, Abhaengigkeit und Gueltigkeit. Beide laufen GLEICH (siehe Abschnitt
  "Kundenbeziehungen: Beziehung festlegen"). Lesart einer Zeile:
  "`related_customer_id` ist `relationship_type` von `customer_id`". Jede
  Beziehung existiert als PAAR (Hin- UND Rueckrichtung, Gegenrolle ueber
  `inverseRole()` nach dem GESCHLECHT der Bezugsperson, unbekannt ->
  neutrale Form) - sonst kaeme man vom Kind nie zu den Eltern zurueck.
  Einzige Schreibstelle ist `FamilyRelationService`.
  **STATUS UND ROLLE SIND GETRENNT** (Betreiber-Vorgabe 13): die Rolle steht
  an der Beziehung (Vater/Mutter/Ehepartner/Sohn/Tochter/...), der
  KUNDENSTATUS wird ABGELEITET (`Customer::familyStatus()`:
  familienmitglied / hauptkunde / eigenstaendig). Abgeleitet, weil eine
  eigene Statusspalte aus dem Takt laufen wuerde: mit 16 (Einstellung, seit
  07.10.2026 - vorher 15) wechselt der Status dann auch ohne Cron-Lauf
  (`dependentNow()` prueft IMMER das Alter). Eine 17-jaehrige Tochter ist
  eigenstaendige Kundin UND bleibt Tochter.
  **ABHAENGIG NUR MIT BELEG**: `is_dependent` wird gesetzt, wenn die Rolle
  ein KIND beschreibt UND das Geburtsdatum ein Alter unter dem
  Selbststaendigkeitsalter (16) belegt - oder die Akte als Kind OHNE
  Kundennummer angelegt wurde (KI-096). Sonst entsteht ohne Geburtsdatum
  keine Abhaengigkeit - ein Alter wird nie geraten.
  Das Flag steht immer nur an der Zeile der Bezugsperson (ein Elternteil ist
  nie vom Kind abhaengig).
  **STAMMDATEN WERDEN GELESEN, NICHT KOPIERT** (`effectiveContact()`,
  Felder Adresse/E-Mail/Telefon/Mobil): der eigene Wert schlaegt IMMER den
  geerbten; fehlt er, wird der Wert der Bezugsperson ANGEZEIGT (mit Badge
  "vom Elternteil übernommen"). Eine physische Kopie in die Kindakte waere
  ab dem ersten Umzug still falsch. Geerbt wird nur, solange die
  Abhaengigkeit besteht.
  **UEBERGANG MIT 16** (`familie:uebergaenge-anwenden`, taeglich 05:40;
  Alter seit 07.10.2026 Einstellung, siehe "Kinder unter 16"): es
  wird NICHTS geloescht, NICHTS neu angelegt und KEIN Vertrag angefasst -
  nur `is_dependent` faellt weg (`independent_since` haelt den Tag fest).
  Die Familienbeziehung BLEIBT (Betreiber-Vorgabe 8): aus "Kind, abhaengig"
  wird "eigenstaendige Kundin, Tochter von Samir". Timeline-Eintrag + Glocke
  an die Betreuer sagen ausdruecklich, dass Vertraege zu pruefen sind.
  Fehlt die Kundennummer, entsteht zusaetzlich die Aufgabe "Kundennummer
  vergeben und Portal aktivieren" - vergeben wird sie nie automatisch.
  **VORSCHAU + VORBEREITUNG**: `/admin/familie/uebergaenge` ("Kinder werden
  16") listet nach verbleibender Zeit sortiert; Vorlaufzeit 3/6/12 Monate
  (`SystemSetting family_transition_lead_months`, Standard 6, aenderbar nur
  admin/manager). "Übergang vorbereiten" legt eine WIEDERVORLAGE an und
  vermerkt `transition_prepared_at` - mehr nicht (Betreiber-Vorgabe 15:
  keine automatische Vertragsaenderung).
  **BEDIENUNG IM KUNDENPROFIL** (`admin/partials/family_relations.blade.php`,
  Registerkarte "Familie"): "Bestehenden Kunden hinzufügen" sucht ueber
  Name, Kundennummer, GEBURTSDATUM (TT.MM.JJJJ / ISO, neu in
  `Customer::scopeSearch` - die Datums-Bedingung steht am ENDE der
  ODER-Kette, als erste haette sie alle anderen Felder zu einem UND
  gemacht), E-Mail, Telefon und Anschrift; Rolle waehlen, fertig. Die
  Trefferliste wird per `textContent` gebaut (Kundennamen sind Fremddaten).
  Bereits als "verwandt/kein Duplikat" markierte Akten - genau der Bestand
  aus dem Gesundheitskarten-Stapel - stehen als VORSCHLAG oben; die Rolle
  vergibt immer ein Mensch, vorgeschlagen wird nie eine. Portfolio-Scope
  gilt fuer BEIDE Seiten (sonst koennte man ueber eine Verknuepfung einen
  fremden Kunden sichtbar machen). Das Verknuepfen traegt das Paar
  zusaetzlich in `customer_relationships` ein (eine Familie ist keine
  Dublette); das LOESEN entfernt nur die Rolle - "kein Duplikat" bleibt
  wahr, beide Akten bleiben vollstaendig bestehen.
  `customer_family` (Personen OHNE eigene Akte) bleibt unveraendert daneben
  bestehen - beide Listen stehen getrennt beschriftet in der Registerkarte.
  Tests: `CustomerFamilyRelationTest` (Abnahmefaelle 1-17).
  **ELTERN-VORSCHLAG FUER KINDER** (Betreiber-Vorgabe 22.11.2026):
  `FamilyRelationService::elternVorschlaege()` - fuer ein Kind (unter 18
  oder ohne Kundennummer) OHNE verknuepften Elternteil schlaegt die
  Familienkarte (+ Hinweis ueber den Reitern der Kundenakte) moegliche
  Eltern vor: gleicher Familienname (`App\Support\FamilienName`, Skelett,
  "Al Najjar" = "Alnajjar") ODER gleiche Anschrift (die Mutter traegt oft
  einen anderen Nachnamen). Mind. 16 Jahre aelter, wenn beide Daten
  bekannt; ein bekannt Minderjaehriger nie. Hier ist die Rolle
  AUSNAHMSWEISE vorgewaehlt (Vater/Mutter nach Geschlecht, sonst
  Elternteil) - verknuepft wird trotzdem nur per Klick. Portfolio-Scope
  ueber `visibleTo`. Der Ehepartner bleibt bewusst ohne Vorschlag (manuell).
  Tests: `ElternVorschlagTest`.
- **Auftrag zuerst, Vertrag spaeter: ein Vorgang, EIN Vertrag**
  (Betreiber-Vorgabe 29.07.2026, Details in
  `docs/AUFTRAG_UND_VERTRAG_ZUSAMMENFUEHREN.md`): Zuerst wird der
  AUFTRAG/ANTRAG hochgeladen (viele Daten, aber keine Bestaetigung), Wochen
  spaeter die VERTRAGSBESTAETIGUNG/POLICE mit Vertragsnummer, Kundennummer,
  MaLo-ID, Lieferbeginn und Abschlag. Beide teilen oft KEIN hartes Merkmal
  (EWE-Auftrag nennt nur die Zaehlernummer, die Bestaetigung nur die MaLo-ID)
  - frueher entstanden daraus zwei Vertraege. Neu: `contracts.stage`
  (`antrag`/`vertrag`/null=Altbestand) haelt die Stufe fest;
  `Document::contractStageFor()` leitet sie aus `versicherung.document_stage`
  (Parser/KI), dem Dokumenttyp und dem Vorhandensein einer Vertragsnummer ab.
  `DocumentIntakeService::findApplicationContractForConfirmation()` ergaenzt
  den vorhandenen ANTRAGS-Vertrag statt ein Duplikat anzulegen - streng:
  gleiche Sparte (Strom != Gas), gleiche Gesellschaft, kein Widerspruch in
  MaLo/Zaehler/FIN/Kennzeichen, max. 12 Monate alt; bei mehreren offenen
  Antraegen entscheidet ein Indiz (Tarif/Fahrzeug), sonst wird NICHT geraten.
  Uebernahme: endgueltige Vertragsnummer ersetzt eine vorlaeufige
  Auftragsnummer, leere neue Werte loeschen nie Bestand, Stufe wandert nur
  vorwaerts, jede Aenderung in der Version History + Glocke an den Betreuer
  (und KEINE doppelte Provision). Spaetere Post findet ihren Vertrag ueber
  Vertragsnummer, FIN/Kennzeichen, MaLo, NORMALISIERTE Zaehlernummer
  ("1 LOG00 9228 3078" = "1LOG0092283078", Zaehlerfoto traegt den Stand nach)
  und die Kundennummer beim Versorger. Tests: `ContractConfirmationTest`.
- **AKTIV vs. HISTORIE: die eine Definition** (Betreiber-Vorgabe 17.08.2026,
  Lehre aus "Strom-Symbol zeigte 2 obwohl nur 1 Vertrag laeuft"): Fachregel ist
  „**Aktuelle Vertragsstruktur = ausschliesslich aktuell aktive Vertraege**".
  NIE `status === 'active'` vergleichen - immer `Contract::isCurrentlyActive()`
  (PHP) bzw. den deckungsgleichen Scope `currentlyActive()` (Query); Gegenstueck
  `isHistoric()`/`historic()`, „In Bearbeitung" ist `isPendingStatus()`/
  `inProgress()`. `statusGroup()` liefert genau EINE von drei Gruppen
  (`GROUP_ACTIVE`/`GROUP_PENDING`/`GROUP_HISTORY`) - Gruppen sind disjunkt und
  vollstaendig, `displayStatus()` traegt sie als `group`/`historic` mit, damit
  Badge und Struktur nie widersprechen. Aktiv heisst: Status aktiv UND Deckung
  nicht beendet (`hasCoverageEnded()`: cancelled/expired immer beendet;
  Kuendigung ab dem WIRKSAMEN Ende beendet; E-Scooter NACH Saisonende; ein
  blosses Ablaufdatum ist KEIN Ende - stillschweigende Verlaengerung). Ein
  Vertrag mit Beginn in der Zukunft („Aktiv ab") gehoert zum Bestand; in der
  WECHSEL-KETTE sind Altvertrag („Gekündigt zum X", laeuft noch) und
  Folgevertrag („Aktiv ab X") beide aktiv - die Kundenakte weist den
  auslaufenden Vertrag deshalb ausdruecklich aus, damit die Zahl erklaerbar
  bleibt. Historie bleibt sichtbar (Filter „Beendet / Historie", Zeilen
  ausgegraut + Kennzeichen „Historie – nicht aktiv"), zaehlt aber NIE mit:
  Vertragsstruktur/Zaehler-Badges, Beitragsuebersicht, Dashboard-Kennzahl,
  Kundenliste (Sparten-Filter/-Kennzahl, Vertrags-Icons), Berichte,
  Ablauf-Warnungen, Sparten-Kampagnen, Portal (Zaehler + „Laufende" vs.
  „Beendete Verträge"). Der Tages-Job `contracts:apply-endings` zieht nur den
  GESPEICHERTEN Status nach - er darf die Zahl aktiver Vertraege nie aendern
  (die Anzeige fuehrt den Vertrag vorher schon als beendet). Bewusste
  Ausnahme: das Provisions-Management folgt weiter dem ROHEN Status
  (`ContractProvisionService`: 'active'/'pending' beim Anlegen) - die
  Provision entsteht beim Verkauf, nicht beim Bestandszustand. Status-Auswahl
  im Formular kommt aus `Contract::STATUS_OPTIONS` (sprechende Labels
  „Inaktiv / Gekündigt", „Beendet / Abgelaufen", gruppiert nach Wirkung,
  Live-Hinweis) - dieselbe Liste validiert der Controller
  (`Contract::statusKeys()`). Tests: `ContractStatusLogicTest` (Abnahmefaelle
  1-7 + Parität Modell/Query).
- **Vertrags-Lebenszyklus: schlauer Status, Kuendigung, Wechsel-Automatik**
  (Betreiber-Vorgabe 25./26.07.2026): `cancellation_date` ist das
  EINREICHUNGS-Datum der Kuendigung (Formular-Label "eingereicht am"), der
  Vertrag endet zum Ablauf: `Contract::effectiveCancellationDate()` = Ablauf
  (nie frueher als die Einreichung; ohne Ablauf gilt das erfasste Datum).
  Die deutsche KFZ-Frist (EIN Monat zum Ablauf, 31.12.-Vertrag -> letzter
  Kuendigungstag 30.11.) prueft das Formular als LIVE-HINWEIS (gruen Frist
  gewahrt / rot verpasst inkl. regulaerem Folgejahr-Datum); GESPEICHERT
  wird, was der Betreiber erfasst (Fakten, inkl. Sonderkuendigung - nie
  still "korrigieren"). Anzeige ueberall via `Contract::displayStatus()`
  (eine Quelle): "Gekündigt zum <wirksames Ende>" (orange bis dahin, dann
  rot), "Aktiv ab <Beginn>" (blau) fuer Zukunfts-Vertraege. Der
  GESPEICHERTE status wird taeglich 05:15 von `contracts:apply-endings`
  nachgezogen: erreichtes wirksames Ende -> cancelled, E-Scooter nach
  Saisonende -> expired; beides NATUERLICHE Enden OHNE Provisions-Storno
  (`endsWithoutStorno`); laufende Vertraege ohne Kuendigung bleiben aktiv
  (stillschweigende Verlaengerung - ein blosses Ablaufdatum ist KEIN
  Ende). Statuswechsel stehen als System-Eintrag in der Version History.
  **Doppelversicherungs-Schutz + Wechsel-Automatik**
  (`VehicleOverlapGuard` + `ContractSwitchService`): dasselbe Fahrzeug
  (FIN -> Kennzeichen umlaut-tolerant -> HSN+TSN als letzte Stufe) darf
  nie zwei Vertraege mit ueberschneidendem Zeitraum haben. Neuer Vertrag
  fuer dasselbe Fahrzeug bei ANDEREM Versicherer = WECHSEL: der
  Altvertrag bekommt automatisch die Kuendigung erfasst (eingereicht
  heute, Ablauf = Beginn des neuen; ein fruehere Ablauf bleibt) - greift
  im Admin-Formular (Hinweis in der Erfolgsmeldung) UND im
  Dokumenten-Eingang; ohne Beginn keine Automatik (keine erfundenen
  Daten). GLEICHER Versicherer = Duplikat -> Anlegen wird mit
  handlungsleitender Meldung abgelehnt. Bearbeiten blockiert nur (aendert
  nie still Altvertraege). Die Wechsel-Kette "Gekündigt zum X" -> "Aktiv
  ab X" ist erlaubt (halb-offene Intervalle), Zweitwagen sowieso. Tests:
  `ContractDisplayStatusTest`, `VehicleOverlapGuardTest`,
  `ContractEndingsCommandTest`, `ContractDeduplicationTest`.
- **Aufgaben & Wiedervorlagen** (Vollausbau, Betreiber-Vorgabe 26.07.2026):
  `/admin/tasks` (`TaskController`, alle Staff-Rollen). Kundenauswahl im
  Formular per **Sofort-Suche** (`/admin/tasks/kunden-suche`, Portfolio-
  Scope wie ueberall, KEINE Liste aller Kunden mehr). Wiedervorlage
  ueber Faelligkeits-Praesets (Heute ... +10/+20 Tage/+1 Monat), aus der
  Liste verschiebbar (+1 Tag ... +1 Monat) und voll bearbeitbar (Modal).
  Taeglich 07:45 buendelt `tasks:remind` je Mitarbeiter EINEN
  Glocken-Hinweis (heute faellig / ueberfaellig, dedup je Nutzer).
  **Geplante Auto-E-Mail je Aufgabe**: beim Anlegen optional Betreff/Text
  (Vorlagen + {{platzhalter}}) und Stichtag erfassen - Versand stuendlich
  8-18 Uhr durch `tasks:send-auto-emails` via `DirectEmailMail`;
  Platzhalter werden erst BEIM Versand gerendert, Versand steht in
  Kundenakte (Timeline) + Glocke, `last_contact` wird gesetzt. Erledigte
  Aufgaben versenden NIE (Model-Hook -> Status `skipped`); bereits
  gesendete Mails sind unveraenderlich (Historie). Planen erfordert die
  Composer-Berechtigung (`can_send_emails` bzw. admin/manager/support)
  und einen Kunden mit ECHTER E-Mail-Adresse. Statusverlauf:
  `auto_email_status` pending/sent/skipped/failed (failed erst nach 3
  Tagen Retry). `tasks.type` ist jetzt String statt ENUM (Typ 'reminder'
  des Geburtstags-Jobs war im ENUM ungueltig); gueltige Typen zentral in
  `Task::TYPES`. Kundenakte-Header hat Button "Aufgabe / Wiedervorlage"
  (oeffnet das Modal vorbefuellt). Tests: `TaskSystemTest`.
- **Kundenaenderungen: Nachweispflicht + automatische Pruefung +
  Mitteilungen an Gesellschaften** (Betreiber-Vorgabe 29.07.2026, Details
  in `docs/NACHWEIS_KUNDENAENDERUNGEN.md`): Sensible Self-Service-
  Aenderungen (Bankverbindung, Anschrift, Name/Geburtsdatum) werden nur
  MIT Nachweis angenommen - Kontonachweis, Meldebescheinigung oder Ausweis
  (`ChangeProofPolicy` ist die eine Quelle dafuer, wer was braucht); der
  Kunde erfasst zusaetzlich "Gueltig ab" (`effective_from`, nie geraten).
  Nachweise liegen auf der PRIVATEN Disk unter
  `customers/{id}/nachweise` (Kundenloeschung raeumt sie mit weg), Zugriff
  nur ueber `admin.change_requests.proof` + Portfolio-Policy.
  `ChangeProofVerifier` (Job `VerifyChangeRequestProofJob`) liest den Beleg
  "kostenlos zuerst" (PDF-Textebene, sonst OCR - KEIN KI-Aufruf) und prueft
  nur, ob der BEANTRAGTE Wert darin steht: IBAN exakt bzw. OCR-tolerant
  (O/0, I/1, S/5), Adresse umlaut- und "str./strasse"-tolerant, Name
  ueber Namensteile. Rohtext wird NIE gespeichert (Datenminimierung), nur
  das Ergebnis (`proof_status` verified/partial/mismatch/unreadable/
  missing + Pruefpunkte). Automatische Freigabe nur bei `verified` und nur
  nach Einstellung (Einstellungen -> Kundenaenderungen; Standard: Adresse/
  Name automatisch, BANK bleibt Vier-Augen-Prinzip - ein Treffer belegt den
  Inhalt des Dokuments, nicht seine Echtheit); jede Uebernahme meldet die
  Glocke. Nach der Freigabe entsteht je Gesellschaft des Kunden EIN
  fertiger Entwurf (`InsurerNotificationBuilder`, Tabelle
  `change_notifications`, Seite `/admin/change-requests/{id}/mitteilungen`)
  mit alter/neuer Angabe, Vertragsnummern und "gueltig ab"; Versand ist
  IMMER eine bewusste Mitarbeiter-Aktion (Nachweis optional als Anhang,
  Protokoll in der Kundenakte), Alternativen "per Post/Portal erledigt".
  Rueckfragen gehen mit einem Klick als Chat-Nachricht raus und fuehren
  direkt in die Unterhaltung (`admin.change_requests.ask` -> Kundenchat).
  Tests: `ChangeRequestVerificationTest`.
- **Zaehlerstand + Verbrauchshistorie** (Betreiber-Vorgabe 29.07.2026,
  Details in `docs/ZAEHLERSTAND_VERBRAUCHSHISTORIE.md`): Ein Foto des
  Stromzaehlers genuegt - `MeterPhotoReader` liest KOSTENLOS (OCR/Textebene,
  KI nur als Eskalation) Zaehlernummer und Stand; die Nummer ist die Bruecke
  zum erfassten Energievertrag und damit zum Kunden (`MeterReadingService::
  locate()`, exakt oder Teiltreffer "92283078" = "1LOG0092283078", Tier
  `auto` wie eine Vertragsnummer). Jede Ablesung ist eine eigene Zeile
  (`meter_readings`, analog `vehicle_mileage_readings`) mit Wert, Einheit
  (kWh/m³), OBIS-Zaehlwerk, Ablesetag und EXAKTEM Meldezeitpunkt
  (`captured_at` = Upload-Zeitpunkt), Quelle (staff/customer/document) und
  dem Foto als Beleg; `contract_energy_details.meter_reading` bleibt als
  "aktueller Stand" und wird mitgefuehrt. Verbrauch =
  Differenz zweier Staende (`consumptionHistory()`/`consumptionStatus()`)
  inkl. Tagesschnitt und Jahres-Hochrechnung gegen den vereinbarten
  Verbrauch (erst ab 14 Tagen Zeitraum - kuerzer wird NICHT hochgerechnet).
  Bezug (1.8.0) und Einspeisung (2.8.0, Zweirichtungszaehler/PV) strikt
  getrennt. Regeln: mehrere Kunden zur selben Nummer -> KEINE Zuordnung
  (nie raten); ohne lesbaren Stand KEINE Ablesung; ein niedrigerer Stand
  wird gespeichert, markiert und ueberschreibt den Bestand nicht;
  identische Meldung nicht doppelt (idempotent). Anzeige: Portal-Karte
  „Zählerstand & Verbrauch" (Wert und/oder Handy-Foto melden) und
  Energie-Cockpit auf der Vertrags-Bearbeiten-Seite; Loeschen einer
  Ablesung nur admin/manager. Tests: `MeterReadingTest`.
- **Kunden-Zusammenfuehrung** (`CustomerMergeService`, Lehre 06.08.2026 -
  gemeldeter Datenverlust nach Duplikat-Merge): Der Merge haengt JEDE Tabelle
  mit customer_id um (Schema-Abgleich) PLUS die Sonderfaelle, die daran
  vorbeilaufen: `customer_relationships` (customer_a_id/customer_b_id -
  Familie/Haushalt; Paar neu normalisiert a<b, Selbst-Paar entfaellt,
  Kollisionen dedupliziert - sonst reisst die FK-Kaskade die
  Familien-Verknuepfungen mit) und der PORTAL-ZUGANG: Name/Login-E-Mail
  liegen am USER, nicht am Kunden. Der besser gepflegte Account ueberlebt
  IMMER (echte E-Mail schlaegt `import-...@dienstly24.internal`-Platzhalter,
  dann Passwort gesetzt/Logins/Einladung), egal in welcher Richtung
  zusammengefuehrt wird - der Hauptkunde uebernimmt notfalls den User des
  Duplikats (inkl. dessen Portal-Sprache). Die Login-Adresse des
  unterlegenen Accounts wandert nach email2 (Platzhalter nie); seit
  04.10.2026 wird der unterlegene User STILLGELEGT statt geloescht (nur,
  wenn keine lebende Kundenakte mehr auf ihn zeigt), und das Duplikat wird
  archiviert statt geloescht - siehe "Dubletten: Familie ist keine
  Dublette". Marketing-Abmeldung des Duplikats wirkt
  fort (DSGVO-Opt-out geht nie verloren), `last_contact` nimmt den neueren
  Stand. Bulk-/Auto-Merge vereint weiterhin in den AELTESTEN Datensatz
  (Kundennummern-Kontinuitaet) - der Portal-Account wandert dank Adoption
  trotzdem mit. Tests: `CustomerMergeDataPreservationTest`.
- **Neukunden-Bericht + Vermittler-Provisionen** (Betreiber-Vorgabe
  25.07.2026): `/admin/reports/neukunden` (`ReportController::newCustomers`,
  Tab auf der Berichte-Seite) zeigt die Neukunden des Monats (blaetterbar,
  freier Zeitraum moeglich) mit ANLEGER (`customers.created_by`, wird beim
  Erstellen automatisch auf den angemeldeten Mitarbeiter gesetzt -
  Creating-Hook im Customer-Modell) und WERBER: Mitarbeiter
  (`acquired_by`) ODER Partner (`acquired_by_partner_id`), exklusiv.
  Bewusst NICHT `partner_id` wiederverwendet - das steuert den
  Partner-Portal-Zugriff, Werber-Attribution darf keine Datensicht
  eroeffnen (DSGVO). Jede Zeile fuehrt in die Kundenakte; Vertraege zeigen
  Gesellschaft (insurer), Beginn/Ende, Status mit Link. admin/manager
  setzen Werber + Mitarbeiter-Sichtbarkeit (= Betreuer-Sync
  `employee_customers`) direkt aus der Liste (Popover); Mitarbeiter sehen
  nur ihr Portfolio, ohne Verwaltungs-Controls. Leaderboard „Wer hat wie
  viele gebracht" + Provisions-Vorschau: Saetze je Mitarbeiter/Partner
  (`provision_fixed` EUR je Neuvertrag, `provision_percent` % vom
  Jahresbeitrag; gepflegt in Mitarbeiter-Bearbeiten bzw. Partnerakte).
  Vorschlag wird per Klick als `Provision` erfasst (Tabelle `provisions`,
  AUSGANG an eigene Vermittler - NICHT verwechseln mit `commissions` =
  EINGANG Gutschriften). Verwaltung unter `/admin/provisionen`
  (`ProvisionController`, Tabs mit der Gutschriften-Seite). Tests:
  `NewCustomerReportTest`.
- **Provisions-Management (Vollausbau, Betreiber-Vorgabe 25.07.2026)**:
  Provisionen entstehen AUTOMATISCH bei jeder Vertragsanlage (Formular,
  Dokumenten-Eingang, Imports, CLI - zentraler Hook im Contract-Modell ->
  `ContractProvisionService`). Empfaenger ist der WERBER des Kunden
  (`acquired_by` XOR `acquired_by_partner_id`); der Betrag kommt aus dem
  SPARTEN-Satz (`provision_rates`: je Mitarbeiter/Partner je Sparte fix +
  Prozent vom Jahresbeitrag, Pflege unter `/admin/provisionen/saetze`),
  Fallback globaler Satz am Empfaenger. Ohne Werber oder Satz KEINE Buchung
  (nie Betraege erfinden); Werber nachtraeglich setzen bucht offene
  Vertraege nach (Idempotenz: je Vertrag genau EINE Neuvertrag-Provision).
  Workflow offen -> freigegeben -> ausgezahlt (oder storniert), Statuswege
  begrenzt (`updateStatus`). Storno-Regel (praezisiert 26.07.2026): die
  Provision gibt es EINMALIG je Verkauf - ein NATUERLICHES Vertragsende
  (Wechsel-Kette, Tages-Job `contracts:apply-endings` stellt cancelled;
  Flag `Contract::$endsWithoutStorno`) bucht KEIN Storno, die Provision
  bleibt verdient. Nur MANUELLE Stornierung (Formular status=cancelled)
  oder Loeschung eines Vertrags erzeugt die automatische NEGATIVE
  Gegenbuchung (type=storno, `related_provision_id`) - Originale werden
  NIE geloescht (Finanzhistorie; Kunden-Purge per FK-Kaskade bucht
  bewusst NICHT).
  Betrags-Anpassung/Bonus/Abzug nur mit Grund; JEDE Aenderung steht im
  unveraenderlichen `provision_audit_logs` (wer/wann/alt/neu/Grund).
  Monatsbericht `/admin/provisionen/bericht` (je Empfaenger: Neukunden,
  Vertraege je Sparte, Provision/Abzuege/Netto) mit Export Excel
  (`XlsxWriter`, ohne Fremdpaket, CSV-Fallback) + PDF (Druckansicht);
  Leistungs-Dashboard `/admin/provisionen/dashboard`. ALLES nur mit dem
  Recht `provisionen-verwalten` (seit 23.09.2026, vorher
  role:admin,manager) - Mitarbeiter/Partner sehen keinerlei Betraege,
  Saetze, Berichte oder Statistiken; KEINE Benachrichtigungen an
  Empfaenger (interner Prozess). Tests: `ProvisionManagementTest`.

## Vertragsherkunft: Eigenvertrag, Fremdvertrag, uebernommen (Betreiber-Auftrag 28.09.2026)

- **Anlass**: der Kunde will seinen ADAC-Vertrag loswerden, wir erfassen ihn
  als gekuendigten Vorvertrag und vermitteln DA Direkt. Wochen spaeter weiss
  niemand mehr, dass der ADAC-Vertrag nie unserer war - und bei einer
  Rueckfrage arbeitet jemand an einem Vertrag ohne Mandat und ohne Courtage.
- **`contracts.origin`**: `brokered` (Eigenvertrag), `external` (Fremdvertrag -
  nur Dokumentation), `transferred` (per Maklervollmacht/Courtagezusage
  uebernommen, dann Datum `transfer_date` Pflicht). Dazu `previous_broker`,
  `origin_note`, `cancellation_submitted_by_us`. **Eigenbestand =
  brokered + transferred** (`Contract::isOwnPortfolio()` / Scope
  `ownPortfolio()` - die EINE Definition, wie `currentlyActive()`).
- **Herkunft und Status sind GETRENNTE Wahrheiten**: ein Fremdvertrag kann
  laufen (= Uebernahmepotenzial). `currentlyActive()` bleibt unberuehrt;
  Kennzahlen des eigenen Bestands kombinieren es mit `ownPortfolio()`
  (Dashboard, Auswertungs-Dashboard ueber `vertragsbasis()`, Kundenliste
  inkl. Sparten-Filter, Kundenakte-Struktur und Beitragsuebersicht,
  Berichte, Mitarbeiter-/Partnerlisten, Portal-Zaehler). Laufende
  Fremdvertraege stehen GETRENNT daneben ("zzgl. 1 Fremdvertrag,
  80,84 EUR/Monat"), nie gemischt.
- **`transfer_date`, nicht `transferred_at`**: `..._at` heisst in diesem
  Projekt Zeitpunkt (UTC, Anzeige nur mit `->lokal()`, Waechter-Test). Das
  Uebernahmedatum ist ein reines Datum wie `start_date`.
- **Keine stille Voreinstellung bei der Neuanlage**: `origin` ist Pflicht
  (Auswahlkarten ganz oben, Pruefung serverseitig in
  `ContractController::validateOrigin`). Beim BEARBEITEN bleibt die
  Herkunft stehen, wenn das Feld fehlt. **Altbestand** = `brokered` mit
  `origin_verified = false` (Annahme); automatische Anlagewege
  (Dokumenten-Eingang) ebenso. Formular-Neuanlage und Provisions-Import
  (Courtage belegt die Vermittlung) setzen `true`. Pruefliste
  `/admin/vertragsherkunft/pruefen` + Aufgabe im Dashboard; Bestaetigen darf
  jede Personalrolle, UMDEUTEN nur admin/manager.
- **Herkunft aendern**: nur admin/manager, nur mit ausdruecklicher
  Bestaetigung (`origin_change_confirmed`), protokolliert im ActivityLog
  (`contract_origin_changed`) UND in der Version History (`field = origin`).
  Eine schon gebuchte Werber-Provision bleibt dabei stehen - keine
  automatische Gegenbuchung (Finanzentscheidung).
- **EINE Verkettungsspalte**: `replaces_contract_id` am NACHFOLGER;
  "ersetzt durch" ist die abgeleitete Relation `successor()`. Zwei Spalten
  fuer dieselbe Aussage koennten auseinanderlaufen (wie bei der
  Signaturgruppe). Vorgaenger muss zum selben Kunden gehoeren und darf nur
  EINEN Nachfolger haben. Haeufigster Ablauf: "Ersetzt einen bestehenden
  Vertrag? -> Vorvertrag jetzt als Fremdvertrag erfassen" legt ihn in
  derselben Sparte an und erfasst die Kuendigung zum Beginn des neuen
  (`ContractSwitchService`); ohne Beginn wird er sofort als gekuendigt
  gefuehrt - ein Ablauf wird nie geraten.
- **Leitplanken**: Warnleiste `partials/fremdvertrag_warnung` ("Wir haben
  kein Mandat", Zustaendig: `responsibleParty()`, Knopf "Uebernahme
  anbieten" -> Signatur/Maklervollmacht) in Vertragsakte und
  Aenderungsantraegen; Kuendigung oder neuer Schaden an einem Fremdvertrag
  und das GENEHMIGEN eines Aenderungsantrags dazu verlangen
  `fremdvertrag_grund` (serverseitig, ActivityLog
  `external_contract_action`). Dokumentanfrage zu einem Fremdvertrag:
  Warnhinweis. Dokumente an Fremdvertraegen tragen im Eingang und in der
  Kundenakte das Abzeichen. Tickets und Kundenchat haben KEINE
  Vertragsverknuepfung - dort gibt es nichts zu warnen (erst mit einer
  solchen Verknuepfung nachziehen).
- **Geld**: Fremdvertrag bucht keine Werber-Provision
  (`ContractProvisionService`) und steht nie als "Provision fehlt"
  (`CommissionStatusEngine` -> `neu`).
- **KI**: die Kunden-Werkzeuge liefern `herkunft` + Hinweis "kein Mandat,
  nichts zusagen" (`Contract::assistantOriginHint()`).
- **Portal**: Einstellung `portal_fremdvertraege` (getrennt = Abschnitt
  "Weitere Vertraege (nicht ueber uns betreut)", Standard; oder ausblenden,
  dann auch die Detailseite 404).
- **Bewusst unveraendert**: Verlaengerungs-Erinnerungen (E-Scooter,
  Schutzbrief) laufen auch fuer Fremdvertraege - sie sind Kundenservice,
  kein Handeln am Vertrag. Sparten-Kampagnen ebenso.
- Tests: `VertragsherkunftTest`.

## KFZ Phase 1: SF-Sondereinstufung mit Bezugsfahrzeug (Betreiber-Auftrag 01.10.2026)

KFZ-Modul in drei Phasen (je ein PR); Phase 2 (Vertragsjahr, Fristen,
SF-Entwicklung) und Phase 3 (Wechsel-Erinnerung, Wechselsaison) sind
abgestimmt, aber noch NICHT gebaut. Alle Fachregeln mit Quelle und
Pruefstatus: `docs/project-knowledge/KFZ_RULES.md`, technisch
`config/kfz_rules.php` (ein Test haelt beide deckungsgleich). **Keine
Rechtsregel raten**: ungepruefte stehen als "zu pruefen"; die AKB des
Versicherers gehen jedem Standardwert vor.

- **Anlass**: der Erstwagen einer Zweitwagenregelung stand zweckentfremdet
  in der VORVERSICHERUNG ("Zweite Wagen ADAC", "AD-5406305005").
  Vorversicherung = Vorvertrag DIESES Fahrzeugs; der Erstwagen ist der
  Grund der Sondereinstufung. Beides war nicht verknuepft (KI-046).
- **`vehicle_sf_references`**: je Fahrzeug + Sparte (HP/VK) eine Zeile,
  nur bei Sondereinstufung. Bei Zweitwagen/Drittwagen/Familie der Bezug:
  INTERN (`reference_contract_id`, nullOnDelete + Kopie
  `reference_label`, damit die Anzeige das Loeschen uebersteht) oder
  EXTERN (Versicherer, Nummer, Kennzeichen, SF des Erstwagens in dieser
  Sparte). Dazu Halter, **Snapshot** der Erstwagen-SF bei Gewaehrung (neu
  gesetzt nur, wenn sich der Bezug aendert - sonst waere es kein Stand
  "bei Gewaehrung"), Nachweis + Pruefvermerk. Uebrige Gruende speichern
  nur ihre Angabe (Fuehrerscheindatum, Aktionsname, Freitext). Grund und
  Bezug stehen zusaetzlich an jedem Eintrag des SF-Verlaufs.
- **`SfReferenceService` ist der EINZIGE Schreibweg**: Bezug nur auf
  KFZ-Vertraege des Kunden oder seiner verknuepften Familie
  (`customer_family_relations`, beide Richtungen), die der Bearbeiter
  sehen darf; nie auf sich selbst, nie im Kreis (Kette wird verfolgt).
  Geprueft wird VOR dem Speichern (`precheckSfReferences`) - es entsteht
  nie ein halb gespeicherter Vertrag. Jede Aenderung: Version History
  (`sf_reference_<sparte>`) + ActivityLog `sf_reference_changed`.
  "Geprueft" setzen nur admin/manager; speichert ein anderer, bleibt der
  Vermerk stehen; ein geaenderter Bezug verliert ihn.
- **Externer Erstwagen als Fremdvertrag** (Haken, Standard AN): `origin =
  external`, `status = active`, `origin_verified = false` - also
  Fremdbestand, keine Courtage, nicht im Eigenbestand (bestehende Regeln
  von `ownPortfolio()` / `ContractProvisionService`, nur getestet). Ein
  Vertrag mit gleicher Nummer und aehnlichem Versicherer wird
  wiederverwendet, nie doppelt angelegt.
- **Warnungen statt Sperren** (`SfReferenceValidator`): fehlender Bezug,
  Erstwagen nicht aktiv/geloescht, Halter ist ein anderer Kunde ohne
  angegebene Beziehung, Erstwagen seit Gewaehrung zurueckgestuft,
  Vorversicherung sieht nach Erstwagen aus. Blockiert wird nur mit
  Einstellung `sf_reference_required_on_submit` (Standard AUS) und nur bei
  Stufe Antrag/Vertrag.
- **Benachrichtigung NUR bei Rueckstufung, Kuendigung/Ende, Loeschung des
  Erstwagens** (`SfReferenceNotifier`, Modell-Listener - gilt fuer jeden
  Schreibweg): Glocke an die Betreuer (dedup_key) + EINE offene Aufgabe am
  Zweitwagen. Die jaehrliche HOEHERSTUFUNG loest nichts aus.
  "Rueckstufung" ueber `ContractVehicleDetail::sfRank()` (M < S < 0 < 1/2
  < 1 ... 50) - nie Zeichenkettenvergleich ("10" < "9").
- **Vorschlag der tatsaechlichen SF** (Fuehrerschein >= 3 Jahre -> SF 1/2,
  sonst SF 0) ist nur ein Hinweis im Formular mit "uebernehmen"; gespeichert
  wird, was der Mitarbeiter waehlt. Versichererspezifische
  Zweitwagenregeln sind bewusst NICHT eingebaut.
- **Laravel-Falle (KI-047)**: ein Listener auf ein "-ing"-Ereignis
  (`deleting`, `saving` ...), der einen Wert ungleich `null` liefert,
  beendet die Kette - jeder spaeter registrierte Listener laeuft nie. Der
  Provisions-Listener am Vertrag war eine Pfeilfunktion mit Rueckgabewert.
  Solche Listener immer als Block ohne Rueckgabe schreiben.
- **Bestand**: `php artisan kfz:zweitwagen-pruefen [--csv=datei]` listet
  zweckentfremdete Vorversicherungen mit Vorschlag - STRENG LESEND.
  Uebernommen wird erst nach Freigabe des Betreibers.
- Tests: `SfBezugsfahrzeugTest`, `tests/Unit/KfzSfRegelnTest.php`.

## Provisionen sieht nur der Admin (Betreiber-Vorgabe 23.09.2026)

- **Gemeldet am Screenshot der Vertragsakte**: die Box "🤝 Vermittler /
  Abrechnung" zeigte den Provisionsbetrag JEDEM, der den Vertrag oeffnen
  durfte - also auch Mitarbeitern und Support. Die Box hatte keinerlei
  Pruefung; die Schwester-Box "Interne Provisionen" darunter schon. Kunden
  waren nie betroffen (keine Relation von `Customer`, Portal-Views
  serialisieren keine Vertragsmodelle - Test belegt es erneut).
- **EINE Regel fuer alles, was Geld zeigt**: das Recht
  `provisionen-verwalten` (Gate im `AppServiceProvider`: admin ODER
  `users.can_manage_commissions`, das der Admin einzeln vergibt). Bisher
  gab es ZWEI Regeln: das Recht fuer Provisionsmanagement/Interne
  Provisionen, die ROLLE manager fuer Gutschriften (`/admin/commissions`),
  Ausgangs-Provisionen (`/admin/provisionen`) und TARIFCHECK24-Abgleich
  (`/admin/vermittler-abrechnung`). Jetzt gilt ueberall das Recht - an der
  ROUTE und im CONTROLLER (`HasMiddleware`), ein Manager ohne Haken bekommt
  403.
- Ebenso nur mit dem Recht: Vermittler-Box in der Vertragsakte,
  Provisions-Vorschau und -Reiter in den Berichten, Gutschriften-Hinweis
  auf Dashboard und im E-Mail-Eingang, "Vorgangsliste einlesen" im
  Dokumenten-Eingang, Provisionssumme/-historie der Partnerakte und die
  Provisions-SAETZE im Mitarbeiter- und Partnerformular.
- **Ausgeblendete Saetze werden NIE als "leer" gespeichert**: ohne Recht
  fehlen die Felder im Formular, und "nicht mitgeschickt" als "loeschen"
  zu lesen, haette beim naechsten Umbenennen die Saetze still vernichtet.
- **Bewusst unveraendert**: Partner-Stammdaten bleiben admin/manager (ohne
  Betraege); das Partnerportal zeigt dem Partner weiterhin SEINE eigenen
  Gutschriften (`/partner/provisionen`) - das ist seine Abrechnung, keine
  interne Zahl. Referenz-Nr. und Vermittler-ID im Vertragsformular bleiben
  sichtbar - Kennungen, keine Betraege, und die Mitarbeiter pflegen sie.
- Tests: `ProvisionenNurFuerBerechtigteTest` (scheitert ohne die Aenderung
  in 4 von 5 Faellen).

## Architektur-Aufraeumen ARCH-1 bis ARCH-8 (04.09.2026)

- **Indexe nach Messung, nicht nach Gefuehl** (ARCH-1): Die Liste stammt aus
  einer Auszaehlung der WHERE-/JOIN-/ORDER-BY-Bedingungen im Code.
  Wichtigster Fund: `customers.user_id` war voellig unindiziert, obwohl es
  mit rund 30 Fundstellen die haeufigste Bedingung im Projekt ist; ebenso
  hatten mehrere hasMany-Relationen gar keinen Index auf ihrer
  Fremdschluesselspalte (`customer_vehicles`, `customer_timeline`,
  `customer_notes`, `appointments`, `contract_commissions` ...) - jeder
  Zugriff war ein Full Table Scan. BEWUSST NICHT indiziert: die
  LIKE-'%wort%'-Felder aus `Customer::scopeSearch` - ein fuehrender
  Platzhalter kann keinen B-Baum nutzen, ein Index dort taeuscht Wirkung nur
  vor. Die GLEICHHEITS-Bedingungen derselben Spalten aus
  `DuplicateDetectionService` (email2, phone, mobile, address_zip)
  profitieren dagegen sehr wohl. Sechs ueberfluessige Einzelspalten-Indexe
  entfernt (Spalte ist bereits fuehrende Spalte eines Composite).
  Tests: `DatabaseIndexTest`.
- **SQLite startet in Produktion nicht mehr** (ARCH-2):
  `App\Support\ProductionDatabaseGuard`. Grund: `config/database.php`
  faellt ohne `DB_CONNECTION` STILL auf sqlite zurueck - das Portal startet
  dann klaglos gegen eine leere Datei, und der Betrieb sieht ein
  funktionierendes Portal ohne einen einzigen Kunden. Lokale Entwicklung und
  die Testsuite laufen bewusst weiter auf SQLite. Notausstieg
  `ALLOW_SQLITE_IN_PRODUCTION` - gelesen ueber `config()`, NICHT `env()`
  (mit gecachter Konfiguration liefert env() null, der Notausstieg haette
  ausgerechnet in Produktion nicht funktioniert). REDIS bleibt eine
  EMPFEHLUNG mit funktionierendem database-Fallback und wird nicht als
  erledigt dargestellt - getan ist der Umzug erst, wenn auf dem VPS ein
  Redis laeuft (`docs/ANLEITUNG_REDIS_AR.md`). Tests:
  `ProductionDatabaseGuardTest`.
- **Provisionen: eine Leseschicht, drei Fachbereiche** (ARCH-3):
  `CommissionReadService` liest `provisions` (AUSGANG),
  `contract_commissions` und `vermittler_settlements` (EINGANG) ueber EINE
  Schnittstelle - ohne die Tabellen zu verschmelzen. Eingang und Ausgang
  werden NIE zu einer Zahl addiert. Neu beantwortbar: alle Buchungen zu
  EINEM Vertrag. Die beiden Protokolltabellen wurden geprueft und bewusst
  NICHT zusammengelegt. Details:
  `docs/ARCHITEKTUR_PROVISIONEN_LESESCHICHT.md`, Tests:
  `CommissionReadServiceTest`.
- **Pint + PHPStan/Larastan in CI** (ARCH-4): `pint.json` baut auf dem
  laravel-Preset auf und schaltet die Regeln ab, die gegen den kompakten
  Stil dieses Projekts arbeiten; `php_unit_method_casing` ist aus, weil die
  Regel eine Methode einer ANONYMEN Klasse umbenannt hat, die eine
  Schnittstelle implementiert (Ergebnis war ein PHP-Fatal, kein
  fehlgeschlagener Test). PHPStan laeuft auf **Stufe 5** gegen
  `phpstan-baseline.neon` (917 Alt-Meldungen eingefroren, jede NEUE macht CI
  rot). Die Baseline ist ein Uebergang, kein Dauerzustand. Lokal:
  `composer lint`, `composer stan`.
- **AdminController aufgeteilt** (ARCH-5): 2347 -> 1012 Zeilen. Neu unter
  `App\Http\Controllers\Admin`: `ContractController`,
  `CustomerDocumentController`, `DuplicateController`. Rein mechanisch -
  die vollstaendige Routentabelle (442 Routen mit URI, Name, Middleware)
  ist vor und nach dem Umbau zeichengleich. Die vier Zugriffspruefungen
  liegen jetzt im Trait `ScopesCustomerAccess` statt als private Kopien.
  Tests: `AdminControllerSplitTest`.
- **FormRequests fuer Uploads** (ARCH-6): `App\Support\UploadRules` ist die
  EINE Quelle fuer Groessengrenze und Dateitypen (standen in acht
  Controllern). Drei FormRequests fuer die Kundenakte-Dokumente. BEWUSST
  NICHT verschoben: die Berechtigungspruefungen (sie haengen am Kunden bzw.
  Dokument aus dem Pfad) und `validateContract` (Fachlogik, keine
  Formatpruefung). Tests: `UploadValidationTest`.
- **Lazy-Loading-Erkennung** (ARCH-7): `Model::preventLazyLoading` ist
  ausserhalb der Produktion scharf; in Produktion nur eine Log-Warnung -
  ein vergessenes `with()` soll dort keine kaputte Seite erzeugen.
  Drei echte N+1 behoben (`CustomerDeletionService` beim Bulk-Loeschen,
  `SendPortalInvitations`, `DocumentIntakeService`). BEWUSST NICHT
  eingeschaltet: `preventSilentlyDiscardingAttributes` - der Bestand
  uebergibt an rund 35 Stellen Felder an `create()`, die nicht in
  `$fillable` stehen; das umzustellen waere eine Mass-Assignment-
  Sicherheitsentscheidung, keine Aufraeumaktion.
- **Parser-Strategie** (ARCH-8): die 41 Vorlagen-Parser bleiben - sie sind
  der Grund, warum die Analyse "kostenlos zuerst" funktioniert. Geregelt
  ist das WACHSTUM: fuenf Bedingungen fuer einen eigenen Parser, sonst
  laeuft das Dokument ueber Textebene/OCR -> Heuristik -> KI.
  `ParserPolicyTest` macht die Regel pruefbar (gemeinsame Feldpruefung,
  Registrierung, Testabdeckung). Details:
  `docs/ARCHITEKTUR_PARSER_STRATEGIE.md`.

## Tailwind 4 (05.09.2026, PR #300)

- **Der reine Versionssprung baut nicht.** Tailwind 4 ist kein
  PostCSS-Plugin mehr; `npm run build` scheiterte hart. Deshalb laeuft es
  jetzt ueber `@tailwindcss/vite` (war bereits Abhaengigkeit, nur nie
  eingebunden), `postcss.config.js` ist leer (auch autoprefixer ist weg -
  v4 erzeugt die Vendor-Prefixe selbst), und `resources/css/app.css` hat
  EIN `@import 'tailwindcss'` statt der drei `@tailwind`-Direktiven.
- **`@config` laedt die bestehende `tailwind.config.js` weiter**, statt die
  Konfiguration nach CSS zu uebersetzen. Sie enthaelt nur die Schriftfamilie
  Figtree und das forms-Plugin - beide gelten unveraendert. Damit blieb die
  Umstellung eine reine BUILD-Aenderung: die Anmeldeseite ist unter beiden
  Builds mit Chromium gerendert und verglichen worden, identisch bis auf
  rund zwei Pixel.
- **Die SEC-4-Regel `[hidden]{display:none!important}` steht weiterhin im
  Build** - v4 liefert sie sogar zusaetzlich selbst mit
  (`[hidden]:where(:not([hidden="until-found"]))`). Ohne sie bliebe die
  Sammelauswahl der Ticketliste dauerhaft sichtbar.
- **DER NATIVE BINARY IST KEIN RISIKO - das ist geprueft, nicht vermutet.**
  Tailwind 4 braucht `@tailwindcss/oxide`, also genau die Paketart, an der
  der Produktions-Build am 23.07.2026 schon einmal scheiterte (deshalb
  steht `cssMinify: false` in `vite.config.js`). Der Unterschied: damals
  hatte lightningcss KEINEN Ausweg - fehlgeschlagene Installation hiess
  fehlgeschlagener Build. `@tailwindcss/oxide` faellt dagegen im Loader
  AUTOMATISCH auf `@tailwindcss/oxide-wasm32-wasi` zurueck
  (`if (!nativeBinding || forceWasi)`), und dieses Paket steht im Lockfile.
  Nachgestellt mit `NAPI_RS_FORCE_WASI=true npm run build`: der Build
  laeuft durch und das erzeugte CSS ist ZEICHENGLEICH mit dem nativen
  (md5 ec152ef2999bc6e8dfe722d8e5438737), nur langsamer (7,7 s statt
  ~1,5 s lokal). Ein fehlender Binary kostet also Zeit, nicht das Ergebnis.
  **Nicht "reparieren"**: wer den langsameren Build oder eine
  oxide-Warnung fuer einen Defekt haelt und daran herumbaut, entfernt eine
  funktionierende Rueckfallebene.
- Abgesichert ist es ausserdem doppelt: CI fuehrt in zwei Jobs
  `npm ci && npm run build` aus (die Lockfile-Installation wird also bei
  JEDEM Push geprueft, nicht einmalig), und `scripts/deploy.sh` sichert
  `public/build` vor dem Bauen und legt es bei einem Fehlschlag zurueck -
  ein misslungener Build bricht den Deploy laut ab, er kann die Seite
  nicht dunkel schalten.

## Berichte & Analysen: das Auswertungs-Dashboard (06.09.2026)

- **Warum**: die Seite hiess "Berichte & Analysen", zeigte aber acht Kacheln
  ohne Bezug zueinander, ein Kuchendiagramm und eine Tabelle - und konnte die
  erste Frage des Betriebs ("wie viele Vertraege haben wir diesen Monat
  gemacht, und ist das mehr als im letzten?") nicht beantworten. Ein Drittel
  des ersten Bildschirms ging fuer eine Karte mit ZWEI Datumsfeldern drauf.
- **DIE SEITE RECHNET NICHT MEHR SELBST.** Jede Zahl kommt aus
  `App\Services\Reporting\DashboardAnalyticsService`, die Auswahl aus
  `AnalyticsFilters`; der Controller liest Filter, fragt den Dienst, liefert
  aus. Vorher standen rund 20 Einzelabfragen im Controller, jede mit eigener
  Auslegung von "aktiv", "neu" und "Zeitraum" - genau die Streuung, an der
  eine Kennzahlenseite unglaubwuerdig wird, sobald zwei Kacheln dasselbe
  verschieden zaehlen. Das Ergebnis ist ein reines Array aus Skalaren und
  Listen: heute Blade, morgen unveraendert JSON ueber eine API.
- **VIER DEFINITIONEN, auf denen alles steht** (jede genau einmal im Code):
  (1) **Abgeschlossen** = Unterschrift -> Antrag -> Beginn -> Anlage, dieselbe
  Reihenfolge wie im Provisionsmanagement. NICHT das Anlagedatum: ein Vertrag
  vom Maerz, der im September importiert wird, waere sonst ein
  September-Abschluss, und jeder Altbestands-Import ein Rekordmonat.
  (2) **Aktiv** = `Contract::currentlyActive()`, nie `status === 'active'`.
  (3) **Verlaengert** = Ablauf IM ZEITRAUM und Vertrag laeuft weiter - der
  Bestand fuehrt kein Feld dafuer (deutsche Vertraege verlaengern sich still),
  also wird gezaehlt, was beobachtbar ist; die Kachel sagt das dazu.
  (4) **Vertragswert** = Summe der JAHRESBEITRAEGE, Einmalbeitraege
  (per_year 0) bewusst draussen. Es ist der Beitrag des KUNDEN, nicht unser
  Ertrag - so steht es auch auf der Karte.
- **`date(COALESCE(...))` ist kein Schmuck**: die Reihe mischt DATUMS-Spalten
  mit der ZEITSTEMPEL-Spalte `created_at`. SQLite (Tests) vergleicht beides
  als Zeichenkette, dort liegt `'2026-09-01'` VOR `'2026-09-01 00:00:00'` -
  ein Abschluss am Monatsersten fiel aus seinem eigenen Monat. Auf beiden
  Seiten aufs Datum normiert, sagen SQLite und MySQL dasselbe.
- **KEIN ERFUNDENER TREND.** Fehlt die Vergleichsbasis (Vorzeitraum = 0),
  gibt es keinen Prozentwert, sondern "neu": "+100 %" waere fuer einen
  Vertrag dasselbe wie fuer tausend. Der Vergleichszeitraum ist IMMER die
  unmittelbar davorliegende Spanne gleicher Laenge (bei frei gewaehltem
  Zeitraum ist "Vorjahr gleicher Monat" nicht definierbar). Die Laenge wird
  ABGERUNDET - `bis` traegt als Tagesende 23:59:59.999999, kaufmaennisch
  gerundet begaenne der Vergleich einen Tag zu frueh.
- **BUNDESLAND WIRD ABGELEITET, nicht gespeichert** (`App\Support\Bundesland`):
  die Kundenakte fuehrt PLZ und Ort, weil genau das auf Ausweis und
  Versicherungsschein steht. Ein neues Pflichtfeld haette den GESAMTEN
  Bestand rueckwirkend leer gelassen und die Karte wertlos gemacht. Die
  Zuordnung laeuft ueber die Leitregion (zwei Stellen), Leitregionen ueber
  einer Landesgrenze ueber drei (Aschaffenburg, Neu-Ulm, Sonneberg ...).
  Sie ist NAEHERUNGSWEISE, und das steht unter der Karte. Was sich nicht
  zuordnen laesst, wird NIE geraten: es zaehlt als "ohne Zuordnung" und wird
  mit Zahl ausgewiesen - eine still verteilte Restmenge liesse die Karte
  vollstaendiger aussehen als den Datenbestand.
  **FALLE**: PHP macht aus dem Array-Schluessel `'50'` still den INTEGER 50
  (nur `'01'` behaelt wegen der fuehrenden Null seinen Typ). Als Zahl in ein
  `whereIn` gegeben, verglichen SQLite und MySQL ihn mit dem TEXT-Ergebnis
  von `substr()` - kein Kunde aus Koeln waere je in Nordrhein-Westfalen
  gelandet, ohne dass irgendwo ein Fehler erschienen waere. `praefixe()`
  castet deshalb ausdruecklich auf Zeichenketten.
- **KARTE OHNE FREMDPAKET**: die 16 Umrisse liegen als INLINE-SVG in
  `resources/views/admin/partials/analytics/germany_map.blade.php` (Quelle
  `@svg-maps/germany`, CC BY 4.0 - die Nennung steht sichtbar unter der
  Karte, im Quelltext allein erfuellt CC BY nicht). Kein externer Host
  (Abmahnrisiko/CSP), keine Karten-Bibliothek im Sicherheitsupdate-Pfad einer
  Anwendung mit Kundendaten. Ohne JavaScript bleibt die Karte hell - die
  Rangliste "Top Regionen" daneben traegt dieselbe Aussage und ist die
  eigentliche Quelle.
- **FILTER SIND LINKS, kein Browser-Zustand** (Zeitraum, Sparte, Bundesland,
  Kundentyp, Vertragsstatus + "Filter zuruecksetzen"): jeder Stand der
  Auswertung ist damit teilbar, zurueck-tauglich und als Lesezeichen
  speicherbar - dieselbe Lehre wie bei den grossen Listen (20.08.2026). Die
  Leiste ist kompakt und STICKY: wer unten bei der Karte steht, muss sehen,
  welcher Zeitraum gilt. Unbekannte Filterwerte werden VERWORFEN, nicht
  durchgereicht. "Diesen Monat"/"Dieses Jahr" tragen den Zeitraum im Namen
  und bleiben deshalb fest; die Sachfilter wirken trotzdem auf sie.
- **BALKEN STATT KUCHEN** (`partials/analytics/bar_list.blade.php`): Zahl und
  Anteil stehen ohne Hovern am Balken. Ein Kuchendiagramm verlangt fuer jede
  Zahl eine Mausbewegung und macht ab fuenf Segmenten Groessenvergleiche
  unmoeglich. Die Kacheln (`kpi_card.blade.php`) sind bewusst OHNE Symbol:
  sechs Emoji sind kein Informationsgewinn, sondern sechs bunte Flecken.
- **INSIGHTS SIND NACHZAEHLBAR**: jeder Satz stammt aus einer Zahl, die auf
  derselben Seite steht. Ohne Datengrundlage entsteht KEIN Satz - ein leerer
  Abschnitt ist ehrlicher als "keine Auffaelligkeiten".
- Portfolio-Scope gilt auch hier: ein Mitarbeiter sieht in der Auswertung nie
  mehr als in seiner Kundenliste. Neue Bausteine liegen in
  `resources/css/analytics.css` (nur diese Seite laedt sie) - kein Hex einer
  Markenfarbe, alles aus `brand.css`.
- Tests: `ReportsDashboardTest` (Abnahmefaelle 1-11).
- **BERICHTE 2.0 - DRILL-DOWN (Betreiber-Auftrag 25.11.2026)**: "wir
  wissen nicht genau, mit wie vielen Kunden wir im Monat gearbeitet haben -
  und mit WELCHEN". JEDE ZAHL IST EIN LINK auf `/admin/reports/liste?liste=...`
  (`ReportController::liste`, View `admin/reports_liste`, Zeilen aus
  `App\Services\Reporting\BerichtsListe`). Die Liste laeuft ueber
  `DashboardAnalyticsService::liste()` - DIESELBE Abfrage, mit der die Kachel
  zaehlt (Registry `LISTEN`: vertraege_neu, kunden_abschluss, neukunden,
  neukunden_mit/ohne_vertrag, kunden, kunden_bestand, aktiv, anbahnung,
  auslaufend, ueberfaellig, verlaengert, gekuendigt). Zahl = Zeilen = Export
  ist ein Test (`BerichteDrillDownTest`). Neue Liste = Eintrag in `LISTEN`
  + Arm in `liste()`, nie eine zweite Abfrage in der Vorlage.
  **Kunden mit Abschluss** zaehlt jeden Kunden EINMAL (ein Kunde mit drei
  Vertraegen = 1), die Vertragszahl steht daneben. **Abschlussquote** =
  Neukunden mit mindestens einem Vertrag (eigener Bestand, jeder Status) /
  Neukunden; die Liste dahinter sind die Neukunden OHNE Vertrag.
  **Feste Kacheln** (diesen Monat / dieses Jahr) geben ihrer Liste die
  GANZE Spanne mit (`liste_zeitraum`, bis 31.12.) - sonst zaehlte die
  Kachel einen Vertrag mit Beginn am 20.12., die Liste "bis heute" nicht.
  **Filter neu**: Gestern, (letzte) Woche, letzter Monat, Quartal, letztes
  Jahr, Monatsauswahl (`?monat=JJJJ-MM`), Stadt (getrimmt + klein
  geschrieben verglichen - dieselbe Regel wie die Staedte-Rangliste), PLZ
  (nur Ziffern, als Anfang), Gesellschaft, Werber (`u:<id>`/`p:<uuid>`/
  `keiner`, die gespeicherte Zuordnung wie bei den Provisionen - nichts
  vermutet) und Bundesland `unbekannt` (= genau die Kunden, die die Karte
  "ohne Zuordnung" zaehlt; `Bundesland::filterQuery` nutzt dafuer
  `zugeordneteDreierPraefixe()`, abgeleitet aus `ausPlz()`).
  **Neue Abschnitte**: Top-Staedte, Abschluesse nach Sparte (Vertraege/Kunden/
  Wert im Zeitraum), Mitarbeiter & Vermittler, Gesellschaften. Der Ort ist
  der ERFASSTE Ort, nie aus der PLZ geraten; Kunden ohne Ort stehen getrennt.
  **Befunde behoben**: F1 Karte - Anteile beziehen sich auf die Kunden AUF
  der Karte (`karte.gesamt`), `karte.alle` schliesst die ohne PLZ ein (vorher
  "1.488 ausgewertet" bei 230 nicht enthaltenen); F2 die "x ueberfaellig"
  haben eine Liste; F3 Vorgaenge mit unbekanntem Status stehen als
  "Anderer / kein Status" (Teile = Ganzes); F4 jede Trend-Angabe nennt die
  Vergleichszahl in Klammern ("vs. Vorjahr (233)") - ein unvollstaendiges
  Vorjahr wird damit sichtbar, statt dass die Seite raet, ab wann Daten
  vollstaendig sind; F5/F7 Basis der Anteile bzw. Teilmengen-Hinweis im
  Vertragsstatus. "Bestandskunden" = vor dem Zeitraum angelegt (vorher
  gesamt - neu).
  **Export** Excel (XlsxWriter) und CSV (BOM, Semikolon, Formelschutz) der
  VOLLSTAENDIGEN Liste, nur admin/manager (wie `/admin/export`); jeder
  Export steht im ActivityLog `report_list_export` mit Liste, Filter und
  Zeilenzahl - ohne Namen. Ansehen darf jede Rolle ihr Portfolio.
  Suche/Sortierung (Whitelist `BerichtsListe::SORTIERUNG`) schraenken nur
  die Anzeige ein; die Seite nennt "x von y".
  **VERTRAEGE + BERICHTE ZUSAMMEN (26.11.2026)**: "Berichte & Analyse"
  steht in der SEITENLEISTE (Gruppe Kunden, nach "Verträge") statt in den
  Einstellungen - dort oeffnete sie niemand. Die Vertragsliste hat Filter
  Sparte / Gesellschaft (nur aus sichtbaren Vertraegen) / Stufe
  ("Nur Antraege" = `stage antrag`; "Ohne offene Antraege" = Stufe Vertrag
  ODER Altbestand ohne Stufe - der Altbestand wird nie zum Antrag erklaert) /
  Abschluss im Monat (DIESELBE Definition wie die Berichte,
  `DashboardAnalyticsService::abschlussSql()`), dazu Kennzahlen der
  GEZEIGTEN Menge (Vertraege, Kunden, Jahresbeitrag, davon Antraege) aus
  demselben Builder wie die Liste. Filter reisen bei jedem Reiter-Link mit;
  "Berichte & Analyse" und "Monatsuebersicht" nehmen Sparte/Gesellschaft/
  Monat mit. Der Zaehler "Aktiver Bestand" bleibt bewusst unveraendert
  (Antraege zaehlen weiter dazu, sind aber jetzt sichtbar getrennt).
  **Monatsuebersicht** `/admin/reports/monat` (`ReportController::monat`):
  je Sparte Vertraege, Kunden, Antraege, Jahresbeitrag und - aufklappbar per
  `<details>` - die Namen mit Gesellschaft, Abschlusstag und Status;
  Vergleich zum Vormonat mit Vergleichszahl. Zahlen aus
  `DashboardAnalyticsService::liste()` (Test: Monatsuebersicht = Berichtsliste);
  Namensliste bei 3000 gedeckelt MIT Hinweis. Excel je Sparte nur
  admin/manager (ueber `reports.liste`). Tests: `VertraegeUndMonatsberichtTest`.
  **EIN BEREICH (27.11.2026)**: Vertraege, Analyse, Monatsuebersicht und
  Neukunden sind REITER desselben Bereichs
  (`admin/partials/vertraege_bereich`, auf allen fuenf Seiten inkl. der
  Detaillisten; Provisionen als Nebenreiter nur mit dem Recht). Der eigene
  Menuepunkt "Berichte & Analyse" ist wieder weg, "Vertraege" bleibt auf
  `admin.reports*` markiert (Seitenleiste zurueck auf 16). Die
  Vertragsliste zeigt "Diesen Monat": neue Vertraege, Kunden mit
  Abschluss, neue Kunden - aus `DashboardAnalyticsService::liste()` (Test:
  gleich der Berichtsliste), jede Zahl ein Link auf ihre Liste.
  **Offen (spaetere Phasen)**: Provision je Vertrag/Mitarbeiter in Liste
  und Ranglisten (Recht `provisionen-verwalten`), Klick auf Diagrammbalken,
  Monatsbericht als PDF/automatischer Versand, Vergleich Vorjahreszeitraum.

## Omnichannel-Messaging Phase B (Betreiber-Auftrag 06.09.2026)

Vollstaendig in `docs/OMNICHANNEL_ANALYSE_UND_ARCHITEKTUR.md`. Kurzfassung:

- **Der Befund, um den es geht**: eine Kunden-Conversation existierte gar
  nicht. `customer_messages` war ein FLACHER Strom je Kunde - ohne
  `conversation_id`, Status oder Zustaendigen. "Die Unterhaltung" war eine
  ABFRAGE, kein Datensatz; deshalb konnte ihr nichts anhaften und niemand
  sie zuweisen, schliessen oder archivieren. `CustomerConversationService`
  (Phase A) fuehrt die Kanaele zwar chronologisch zusammen, ist aber ein
  Lese-Zusammenschluss OHNE Persistenz und laedt je Kunde alles in den
  Speicher - fuer eine Inbox ueber ALLE Kunden strukturell ungeeignet.
- **Neu**: `channels` (Faehigkeiten als DATEN, nicht als Bedingungen),
  `channel_accounts` (Zugangsdaten `encrypted:array` + `$hidden`),
  `conversations`, `conversation_assignments` (Historie),
  `customer_channel_identities` und `channel_events` (Idempotenz).
- **KEINE zweite Nachrichtentabelle**: `customer_messages` wird
  erweitert. Eine zweite haette den Bestand kopiert - solange beide
  existieren, hat jede Frage zwei Antworten, und KI-Assistent, Glocke,
  Suche und Portal-Chat muessten gleichzeitig umgestellt werden.
  `from_staff` und `direction` sind dieselbe Aussage in zwei Lesarten und
  werden im Modell aneinander GEBUNDEN, damit sie nie auseinanderlaufen.
- **BETREUER != ZUSTAENDIGKEIT** (der Kern des Auftrags): der Betreuer
  gehoert zum KUNDEN (`employee_customers.is_primary`,
  `Customer::betreuerPrimary()`), die Zustaendigkeit zur UNTERHALTUNG
  (`conversations.assigned_employee_id`). Uebernimmt der Support einen
  Vorgang, wechselt die Zustaendigkeit - der Betreuer bleibt. Die
  automatische Zuweisung greift NUR bei fehlender Zustaendigkeit: bei
  jeder Nachricht neu zuzuweisen wuerde eine bewusste Uebernahme bei der
  naechsten Kundenantwort still rueckgaengig machen, und der Support
  saehe seine Faelle verschwinden. `employee_customers` bleibt bewusst
  N:M (Sichtbarkeit, Vertretung); OHNE Markierung gilt der AELTESTE
  Eintrag - "kein Betreuer" waere fuer den Altbestand schlicht falsch.
  Einzige Schreibstelle: `AssignmentService`, jede Aenderung mit
  Historie; eine Zuweisung auf DENSELBEN Mitarbeiter erzeugt keinen
  Eintrag (sonst gehen die echten Wechsel im Rauschen unter).
- **NIE RATEN** (`CustomerResolver`): gespeicherte Kanal-Identitaet ->
  Telefonnummer -> E-Mail, und jede Stufe nur bei GENAU EINEM Treffer.
  Der NAME zaehlt nie. Wird niemand gefunden, entsteht die Unterhaltung
  trotzdem ohne Akte - eine verworfene Nachricht bekaeme niemand zurueck.
  Die Akte wird spaeter nur ERGAENZT, nie ueberschrieben.
- **Die Architekturregel wird GEMESSEN**: im Kern
  (`app/Services/Messaging/` ohne `Channels/`) und in `Conversation` darf
  kein Kanalname vorkommen. `MessagingArchitectureTest` prueft das am
  CODE, nicht an den Kommentaren (eine Erlaeuterung darf die Regel
  benennen). Ohne Messung haelt so eine Absprache keine sechs Monate.
- **ZWEI FEHLER, die erst die eigenen Tests zeigten**: (1)
  `customer_messages.customer_id` war PFLICHTIG - damit waere ausgerechnet
  die Nachricht einer unbekannten Nummer verworfen worden, also die, die
  ein Mitarbeiter zuordnen soll. (2) Ein UNIQUE ueber (Konto, Ereignis)
  hat ein LOCH: SQLite UND MySQL behandeln NULL als "immer verschieden",
  ein Ereignis ohne Konto waere beliebig oft beanspruchbar gewesen -
  Idempotenz-Schutz mit Loch genau dort, wo er gebraucht wird. Jetzt ein
  zusammengesetzter `dedupe_key` als eigene, nicht-nullbare Spalte.
- **Status geht nur VORWAERTS** (`advanceStatus`): Statusmeldungen der
  Plattformen treffen regelmaessig in falscher Reihenfolge ein, eine
  gelesene Nachricht darf nie wieder auf "zugestellt" zurueckfallen.
  Ausnahme `failed` - ein Fehlschlag ist immer die juengere Wahrheit.
- **Nachtrag** `messaging:unterhaltungen-nachtragen` (`--probelauf`):
  idempotent, loescht nichts, ueberschreibt nichts; ein kaputter
  Datensatz beendet nie den Lauf. Ein Nachtrag, den man nach einem
  Abbruch nicht wiederholen darf, ist wertlos.
- **Stand 15.09.2026 (die frueheren Phasen 6 und 7 sind gebaut, dieser
  Absatz stand hier veraltet als "noch NICHT gebaut")**: Es gibt den
  Webhook `/webhooks/whatsapp` (Verifizierung + Idempotenz), den
  `WhatsAppAdapter` (Signaturpruefung, Empfang, Medien, Versand,
  Statusmeldungen, 24-Stunden-Fenster IM ADAPTER - nie im Kern),
  `/admin/kanaele` (Kanal + Konto anlegen, Verbindung testen, Meta-
  Onboarding) und das vereinheitlichte **Postfach** `/admin/postfach`
  (`Admin\PostfachController`, `Messaging\Inbox\ConversationInbox` +
  `InboxFilters`): EINE Liste ueber alle Kanaele mit Filtern, Zuweisung,
  Zustand und Antwort - inklusive der Unterhaltungen OHNE Kundenakte.
  Genau die waren vorher unsichtbar: der Kern legte die Nachricht einer
  unbekannten Nummer korrekt an, aber die Oberflaeche war nach KUNDE
  sortiert, also sah sie niemand. Zugriff im Postfach laeuft ueber
  `inbox->scope($user)` - dieselbe Portfolio-Regel wie ueberall.
  Bestandsaufnahme und offene Punkte: `docs/WHATSAPP_POSTFACH_UND_COEXISTENCE.md`.
  Weiterhin offen ist die Haertung (Phase 8). Die zwei Adapter ohne
  externe API (`portal`, `internal`) bleiben bestehen - sie belegen, dass
  der Kern ohne Plattform auskommt.
- Inbetriebnahme: `php artisan migrate`, dann
  `messaging:unterhaltungen-nachtragen --probelauf`, dann ohne Schalter.
  Sichtbar aendert sich fuer Mitarbeiter und Kunden zunaechst NICHTS.
- Tests: `OmnichannelFoundationTest`, `ConversationAssignmentTest`,
  `MessagingArchitectureTest`, `ConversationBackfillTest`.

## Unified Conversation Platform - Phase 1 (Betreiber-Auftrag 17.09.2026)

Bestandsaufnahme und Gesamtplan:
`docs/UNIFIED_CONVERSATION_PLATTFORM_ANALYSE.md`. Wichtigster Befund
dort: die verlangte Plattform ist zu rund zwei Dritteln BEREITS GEBAUT
(Omnichannel Phase B). Phase 1 schliesst die drei Luecken, die beim
Lesen des Bestands auffielen - rein additiv, keine bestehende Zeile
geaendert.

- **Der Anhang eines UNBEKANNTEN Kontakts war fuer genau die
  Mitarbeiter gesperrt, die ihn zuordnen sollen.** Die Auslieferung
  fragte `canAccessCustomer($message->customer_id)`; bei einer Nachricht
  ohne Kundenakte ist dieser Wert `null`, also 403 - waehrend die
  Unterhaltung im Postfach absichtlich fuer jeden sichtbar ist. Der
  Mitarbeiter las "Anbei mein Versicherungsschein" und kam nicht an die
  Datei. Die Regel steht jetzt an EINER Stelle
  (`ConversationInbox::canAccessMessage()`) und ist dieselbe wie die der
  Liste: eine Unterhaltung entscheidet ueber sich selbst, eine Nachricht
  aus der Zeit VOR den Unterhaltungen weiterhin ueber ihren Kunden
  (sonst waere der gesamte Altbestand gesperrt). Ein FREMDER Kunde
  bleibt fremd - als Test festgehalten, denn ein blosses "erlaube alles
  ohne Kunden" haette genau hier ein Loch gerissen.
- **Herkunft der Kundenzuordnung** (`customer_channel_identities`:
  `match_method`, `verified_by`, `verified_at`). Vorher sah man einer
  Zuordnung nicht an, ob ein MENSCH die Akte ausgewaehlt hat oder ob
  eine Telefonnummer zufaellig zu genau einem Kunden passte - Beleg und
  Indiz standen als derselbe Datensatz da. Eine Rufnummer kann
  weitergegeben oder von einem Familienmitglied benutzt werden; das
  faellt sonst erst auf, wenn ein Kunde die Unterhaltung eines anderen
  liest. Vier Verfahren (`manual` / `identity` / `phone_exact` /
  `email_exact`), die beiden letzten gelten als UNSICHER und erzeugen im
  Postfach die Bitte um Bestaetigung. Ordnet ein Mitarbeiter zu, gilt es
  SOFORT als bestaetigt (er ist die Bestaetigung). **Eine bestaetigte
  Zuordnung faellt NIE wieder auf "Indiz" zurueck** - sonst waere die
  Bestaetigung bei der naechsten Nachricht weg und niemand kaeme je
  durch die Liste. **Altbestand ohne `match_method` gilt AUSDRUECKLICH
  NICHT als ungeprueft**: die Herkunft wurde damals nicht vermerkt,
  mehr sagt das Feld nicht - eine Warnung an jedem Datensatz haette die
  echten Faelle darin untergehen lassen (dieselbe Lehre wie bei den
  Fehler-Eintraegen: nur echte Defekte, sonst ist die Anzeige wertlos).
  BEWUSST SPALTEN statt einer zweiten Tabelle: die Identitaet IST die
  Zuordnung, es gibt genau eine Zeile je (Konto, Kennung) - eine
  Tabelle daneben waere eine zweite Quelle fuer dieselbe Aussage
  (dieselbe Ueberlegung wie bei der Signaturgruppe).
- **Interne Notizen an der Unterhaltung** (`conversation_notes`,
  `ConversationNote`). "Wartet auf die Bestaetigung der Werkstatt" ist
  keine Nachricht an den Kunden und keine Eigenschaft des Kunden -
  bisher gab es dafuer keinen Ort. NICHT `customer_notes`: die haengen
  am KUNDEN und stuenden dort noch in zwei Jahren.
  **Die Trennung ist STRUKTURELL, nicht durch eine Bedingung**: das
  Kundenportal kann eine Notiz nicht laden, weil es die Tabelle nicht
  kennt. Ein Flag `ist_intern` an `customer_messages` waere nur so lange
  sicher, wie JEDE Abfrage im Portal daran denkt - und die naechste neue
  Abfrage denkt nicht daran; eine vergessene Bedingung waere eine
  interne Bemerkung im Chat des Kunden. Kein `updated_at` und kein
  Aenderungsweg (wie `signature_events`). Die Stufe `visibility`
  (`internal` / `support`) entsteht JETZT, obwohl es die Rolle des
  externen Supports noch nicht gibt - sie nachtraeglich einzufuehren
  hiesse, den Altbestand in einen Zustand zu setzen, den niemand
  geprueft hat; ohne ausdrueckliche Wahl gilt die STRENGERE Stufe.
  In der Oberflaeche ein eigener, anders aussehender Block und NICHT in
  den Verlauf gemischt: wer eine interne Bemerkung zwischen den
  Kundennachrichten stehen sieht, tippt sie beim naechsten Mal ins
  Antwortfeld.
- Tests: `ConversationNotesUndHerkunftTest` (17 Faelle).

## Unified Conversation Platform - Phase 2: mehrere Kanaele, EIN Vorgang (17.09.2026)

Betreiber-Entscheidung: direkt nach Phase 1. Bis hierher galt "eine
Unterhaltung = ein Kanal". Schreibt derselbe Kunde heute ueber WhatsApp
und morgen im Portal, entstanden zwei Unterhaltungen - der Mitarbeiter
sah die Vorgeschichte nicht, obwohl es dieselbe Sache ist.

- **JEDE NACHRICHT TRAEGT IHREN KANAL** (`customer_messages.channel_id`
  + `channel_account_id`). Das ist die Grundlage von allem: ohne sie
  waere nach einer Zusammenfuehrung nicht mehr feststellbar, WOHER eine
  Nachricht kam (Auftrag Abschnitt 7) und WOHIN die Antwort gehoert -
  und der Rueckweg haette keine Grundlage. `CustomerMessage::channelId()`
  faellt auf den Kanal der Unterhaltung zurueck: der Altbestand hat die
  Spalte nicht, und der Nachtrag ist ein eigener, spaeterer Schritt.
- **`conversation_channels`** sagt, WELCHE Kanaele eine Unterhaltung
  umfasst. **Die Gegenstelle steht dort, nicht an der Unterhaltung**:
  dieselbe Person ist bei WhatsApp eine Rufnummer und im Portal eine
  Benutzer-Kennung - eine einzige Spalte koennte nur eine von beiden
  tragen, und die Antwort ginge an die falsche Adresse. `link_key` ist
  eine zusammengesetzte Spalte statt eines UNIQUE ueber drei Felder:
  ein Kanal OHNE Konto waere sonst beliebig oft eintragbar (NULL gilt in
  beiden Datenbanken als "immer verschieden" - dieselbe Falle wie bei
  `channel_events`).
  `conversations.channel_id` bleibt und heisst ab jetzt **erster**
  Kanal, `last_channel_id` ist der zuletzt benutzte.
- **JEDE Unterhaltung bekommt ihren Eintrag beim Anlegen** (Modell-Hook
  in `Conversation`, nicht im Engine) - es gilt fuer JEDEN Schreibweg.
  Eine Unterhaltung ohne Eintrag waere im Kanal-Filter des Postfachs
  unsichtbar, und zwar ohne Fehlermeldung: die Liste zeigt einfach eine
  Zeile weniger.
- **GESUCHT WIRD UEBER DIE ZUGEHOERIGKEIT**, nicht ueber
  `conversations.channel_id` (`ConversationEngine::locate`). Wer weiter
  nach der Spalte sucht, findet einen spaeter dazugekommenen Kanal nie
  und legt bei JEDER Nachricht eine neue Unterhaltung an. Dasselbe im
  Postfach-Filter - mit **Rueckfall** auf `conversations.channel_id` fuer
  Unterhaltungen ohne Eintrag: zwischen Deployment und Nachtrag waere
  das Postfach sonst LEER, ohne Fehlermeldung.
- **ZUSAMMENGEFUEHRT WIRD NUR UNTER VIER BEDINGUNGEN**
  (`ChannelRoutingService::findJoinCandidate`, die EINE Stelle dafuer):
  der Betreiber hat es eingeschaltet; der Kunde ist BEKANNT (eine
  unbekannte Nummer gehoert per Definition zu niemandem); es gibt GENAU
  EINE offene Unterhaltung von ihm (bei zweien waere jede Wahl eine
  Vermutung - dieselbe Regel wie im Kundenabgleich und im
  Provisions-Import); sie ist hoechstens `JOIN_MAX_AGE_DAYS` (30) alt.
  Archiv und Abschluss sind bewusste Entscheidungen von Menschen und
  kommen nie in Frage.
  **Schalter `messaging_kanaluebergreifend`, VOREINSTELLUNG AUS** -
  eine Aenderung, die bestehende Unterhaltungen anders fuehrt, schaltet
  sich nicht selbst scharf (dieselbe Haltung wie beim KI-Assistenten).
  Nach dem Deployment verhaelt sich das Postfach exakt wie vorher.
- **DER RUECKWEG IST DIE BEDINGUNG** (`ChannelRoutingService::detach`,
  Knopf im Postfach): ein nachtraeglich verbundener Kanal laesst sich
  wieder trennen, seine Nachrichten wandern vollstaendig in eine eigene
  Unterhaltung. Er ist VERLUSTFREI, WEIL jede Nachricht ihren Kanal
  traegt - genau dafuer gibt es die Spalte. Ohne diesen Weg waere eine
  falsche Verbindung endgueltig und das Zusammenfuehren damit gar nicht
  vertretbar. Der ERSTE Kanal wird nie geloest - er ist die Unterhaltung
  selbst. Beim Trennen wird der Eintrag NICHT verschoben, sondern der
  vom Modell-Hook bereits angelegte ergaenzt (sonst UNIQUE-Verletzung).
- **ANTWORTWEG** (Auftrag Abschnitt 14): voreingestellt ist der Kanal
  des letzten EINGANGS - dort wartet der Kunde; der zuletzt benutzte
  waere unsere eigene Sicht. Der Umschalter erscheint nur bei mehreren
  Kanaelen. **Dem Browser wird nichts geglaubt**: welcher Kanal zulaessig
  ist, entscheidet `availableChannels()` auf dem Server, und der Wert
  wird aus dieser geprueften Liste genommen, nicht aus der Anfrage.
  **Nachtrag 18.09.2026 - er wird GELESEN, nicht GESUCHT**
  (`conversations.last_inbound_channel_id`, geschrieben vom Engine in der
  echten Ankunftsreihenfolge). Vorher suchte `defaultChannelId()` die
  letzte eingehende Nachricht per `latest('created_at')` - und das ist
  UNBESTIMMT: die Spalte hat keine Sekundenbruchteile, und zwei Eingaenge
  in derselben Sekunde sind bei einem Webhook-Stapel der Normalfall, nicht
  die Ausnahme. Die Datenbank darf die Zeilen dann in beliebiger
  Reihenfolge liefern; SQLite gab die spaetere, MySQL die fruehere -
  DERSELBE Code, zwei Ergebnisse, und die Antwort ging womoeglich auf den
  falschen Kanal. Ein Tiebreaker auf die Kennung half NICHT:
  `customer_messages.id` ist ein ZUFAELLIGES UUID v4 (`Str::uuid()`), also
  nicht zeitlich sortierbar - das Ergebnis waere wiederholbar falsch
  geworden statt zufaellig falsch. Reihenfolge kann man nur dort
  festhalten, wo sie noch bekannt ist: bei der Ankunft. Zwei Dinge
  verschieben den Wert nie - die EIGENE Antwort (kein Eingang) und eine
  nachgelieferte Nachricht (sie sagt nichts darueber, wo der Kunde HEUTE
  erreichbar ist). Rueckfallkette bleibt `last_channel_id` ->
  `channel_id`, deshalb braucht der Altbestand keinen Nachtrag - ein
  Nachtrag muesste genau die unbestimmte Sortierung benutzen, die hier
  abgeschafft wird. LEHRE: ein Test, der nur auf SQLite laeuft, kann diese
  Klasse Fehler nicht finden - der MySQL-Lauf in der CI ist kein Luxus.
  Und weil `main` den Deploy an `needs: [test, audit]` haengt, kostete der
  eine rote Test nicht nur einen roten Haken: der Deploy wurde
  UEBERSPRUNGEN, und die neue Seite gab auf dem Server 404 - ein
  fehlgeschlagener Test auf `main` heisst immer auch "nicht ausgeliefert".
  Faelle 10b/10c in `MehrkanalUnterhaltungTest`.
- **DER VERSAND FOLGT DER NACHRICHT, nicht der Unterhaltung**
  (`SendOutboundMessageJob`): seit eine Unterhaltung mehrere Kanaele
  tragen kann, ist `conversation->channel` nur noch der ERSTE. Wer
  danach sendet, schickt die Antwort auf einen WhatsApp-Verlauf ins
  Portal. Ebenso der Empfaenger - er haengt am Kanal.
- **Nebenbei behoben**: der Versand-Anstoss stand ZWEIMAL im Modell
  (created-Hook und `versandAnstossen()`), leicht abweichend. Genau daran
  faellt eine Aenderung wie der kanalabhaengige Empfaenger durch: der eine
  Weg lernt sie, der andere nicht. Jetzt EINE Bedingung.
- **Nachtrag** `messaging:kanal-nachtragen` (`--probelauf`): idempotent,
  loescht nichts, ueberschreibt nichts, ein kaputter Datensatz beendet
  nie den Lauf. Er ist RISIKOLOS, weil der Kanal der Unterhaltung der
  Kanal jeder ihrer Nachrichten IST, solange sie nur einen hat - es wird
  nichts geraten, nur aufgeschrieben, was ohnehin gilt. Die Nachrichten
  werden je Unterhaltung in EINER Anweisung aktualisiert, nicht Zeile
  fuer Zeile.
- Die Architekturregel gilt unveraendert und wird jetzt auch an
  `ConversationChannel` gemessen - genau die Stelle, an der ein
  Kanalname am verfuehrerischsten waere.
- Tests: `MehrkanalUnterhaltungTest` (17 Faelle).

## Unified Conversation Platform - Phase 3: Verlauf hochladen und freigeben (18.09.2026)

Betreiber-Wunsch: "ich lade vom System aus lebende Gespraeche hoch, die
KI lernt daraus, ich pruefe die Kompetenz und gebe erst dann frei fuer
echte Kunden". `/admin/ki-training` (nur admin/manager), arabische
Anleitung `docs/ANLEITUNG_KI_TRAINING_AR.md`.

- **EHRLICH, WAS DAS IST.** Das Modell wird NICHT nachtrainiert - die
  Gewichte einer API sind unveraenderlich, und das steht auch so auf der
  Seite. Was entsteht, sind **Frage-Antwort-Paare**, die ein Mensch
  einzeln freigibt; ab dann antwortet der Assistent mit UNSEREN
  Antworten - nachlesbar, aenderbar, einzeln abschaltbar. Ein
  nachtrainiertes Modell koennte man weder befragen noch zurueckdrehen;
  fuer einen Versicherungsmakler ist das die einzig vertretbare Bauform.
  Dieselbe Aussage stand schon bei den Wissensluecken (18.08.2026) - neu
  ist der WEG, nicht die Haltung.
- **ZWEISTUFIG** wie der Provisions-Import: `analyze()` legt einen
  ENTWURF ab (`training_imports` + `training_import_messages`), erst
  `confirm()` schreibt. Ein Import, der sein Ergebnis zeigt, NACHDEM er
  geschrieben hat, laesst keine Wahl mehr.
- **DIE EXPORT-DATEI IST UNZUVERLAESSIGER, ALS SIE AUSSIEHT**
  (`WhatsAppExportParser`, jede Falle als Test):
  (1) ZWEI Zeilenformate - `[17.09.26, 14:03:22] Name: Text` (iOS) und
  `17.09.26, 14:03 - Name: Text` (Android).
  (2) **UNSICHTBARE ZEICHEN**: iOS setzt vor JEDE Zeile ein U+200E und
  vor AM/PM ein schmales geschuetztes Leerzeichen (U+202F). Beide sind im
  Editor nicht zu sehen; ohne sie zu entfernen findet kein Ausdruck
  etwas, und die Datei "funktioniert einfach nicht" - dieselbe Klasse
  Fehler wie die OCR-Lehren.
  (3) MEHRZEILIGE Nachrichten: Folgezeilen tragen keinen Kopf und
  gehoeren zur vorherigen - sonst zerfaellt jeder laengere Text in
  Bruchstuecke ohne Absender.
  (4) SYSTEMZEILEN ("Ende-zu-Ende-verschluesselt") haben keinen
  Menschen als Urheber.
  (5) MEDIEN SIND NICHT DABEI ("<Medien ausgeschlossen>") - die Vorschau
  sagt es ausdruecklich, sonst sucht spaeter jemand ein Bild, das es nie
  gab.
  Ein unlesbares Datum wird NIE geraten (Tag vor Monat, Zukunft
  verworfen): die Nachricht behaelt ihren Text und die Reihenfolge der
  Datei.
- **ZWEI ANGABEN WERDEN NIE GERATEN**, beide sind Uebernahme-Sperren:
  die KUNDENAKTE (der Export nennt nur einen Anzeigenamen, und ein Name
  zaehlt hier nie als Zuordnung - Regel des `CustomerResolver`) und
  **welcher Absender DER BETRIEB ist**. Ohne die zweite Angabe ist nicht
  bestimmbar, was Frage und was Antwort ist; ein vertauschtes Paar
  fuellte die Wissensbasis mit der Frage als Antwort. Der Parser zaehlt
  die Absender, der Mensch waehlt. Ein Name, der gar nicht in der Datei
  steht, wird abgelehnt.
- **DER UEBERNOMMENE VERLAUF IST STUMM**: er entsteht als
  `CustomerMessage` mit `source = historical` - sichtbar und
  durchsuchbar, aber kein Ereignis: keine KI-Antwort, kein
  Ungelesen-Stand, kein Versand. Diese Eigenschaft war bereits gebaut
  und ist durch 14 Tests abgesichert; Phase 3 fuegt nur den Weg hinein
  hinzu. Ohne sie bekaeme der Kunde beim Einlesen eine Lawine von
  Antworten auf Monate alte Fragen.
  IDEMPOTENT ueber eine abgeleitete Kennung
  (`training:<import>:<zeile>`) plus den vorhandenen UNIQUE auf
  (Unterhaltung, externe Kennung) - ein zweiter Anlauf nach einem
  Abbruch erzeugt nichts doppelt.
  Die GEGENSTELLE wird nur ERGAENZT: hat der Kunde eine Rufnummer, ist
  die Unterhaltung fortsetzbar; hat er keine, bleibt sie ein reines
  Archiv - ehrlicher als eine erfundene Adresse, die beim ersten
  Antwortversuch ins Leere ginge.
- **SCHWAERZEN IST DETERMINISTISCH** (`PiiRedactor`), nie mit einem
  Modell: ein Modell zum Schwaerzen zu benutzen hiesse, genau die Daten
  an genau den Dienst zu schicken, vor dem geschuetzt werden soll - und
  man wuesste nie, ob es etwas uebersehen hat.
  **REIHENFOLGE IST PROGRAMMLOGIK**: vom Spezifischsten zum
  Allgemeinsten. Wer die Telefonnummer vor der IBAN schwaerzt, zerlegt
  die IBAN in Ziffernbloecke, und der Rest entgeht jeder Pruefung
  (dieselbe Lehre wie bei der Parser-Reihenfolge 13.09.2026).
  **DER NAME IST DER SONDERFALL**: geschwaerzt werden AUSSCHLIESSLICH
  die Namen, die wirklich bekannt sind (Absender des Exports,
  Kundenakte) - Namen allgemein zu erkennen ist Raten ("Mai" ist ein
  Monat und ein Nachname) und machte gewoehnlichen Text unlesbar.
  Was NICHT zugeordnet werden konnte, wird GEMELDET und im Klartext
  genannt - eine Warnung, die den Fund verschweigt, kann niemand
  pruefen. Eine zu BREITE Schwaerzung ist dabei harmlos, eine zu enge
  nicht.
- **NUR DIE GESCHWAERZTE FASSUNG WIRD GESPEICHERT**
  (`ai_training_examples`). Ein Datensatz mit beidem waere ein ZWEITER
  Kundendatenbestand mit eigener Loeschpflicht, und die Schwaerzung waere
  nur noch eine Anzeige.
- **JEDES VIERTE PAAR IST PRUEFSATZ** (`is_holdout`, deterministisch -
  zwei Laeufe auf derselben Datei muessen dasselbe ergeben, sonst ist
  eine Messung nicht wiederholbar). Die Freigabe hat dadurch ZWEI
  Bedeutungen: normal -> es wird zur AUSKUNFT (Wissensbasis-Eintrag,
  `source_key = training:<id>` als Herkunft UND Duplikatsschutz);
  Pruefsatz -> es wird zur MESSLATTE und gelangt ausdruecklich NICHT in
  die Wissensbasis. Wer den Pruefsatz hineinliesse, pruefte die KI
  spaeter an genau den Antworten, die er ihr vorher gegeben hat - das
  Ergebnis waere immer gut und immer wertlos.
- **NICHTS WIRD AUTOMATISCH FREIGEGEBEN**: nicht jede historische
  Antwort war richtig, aktuell oder vollstaendig (Auftrag Abschnitt 19).
  Freigegeben wird ein Eintrag allerdings SOFORT aktiv - der Mitarbeiter
  hat Frage, Antwort und Schwaerzungsbericht gerade gelesen; ihn danach
  noch einmal in der Wissensbasis freigeben zu lassen waere dieselbe
  Entscheidung ein zweites Mal.
- **RECHTLICH offen und dokumentiert**: echte Kundenkommunikation zur
  KI-Verbesserung zu verwenden ist ein eigener Verarbeitungszweck
  (Art. 5 Abs. 1 lit. b DSGVO) - Datenschutzerklaerung und
  Verarbeitungsverzeichnis VOR dem ersten echten Verlauf, siehe "Offene
  Themen".
- Tests: `KiTrainingImportTest` (23 Faelle).

## E-Signatur: Dokumente zur Unterschrift (Betreiber-Auftrag 09.09.2026)

Vollstaendig in `docs/SIGNATUR_MODUL.md`, arabische Betreiber-Anleitung
`docs/ANLEITUNG_SIGNATUREN_AR.md`. Die Kurzfassung:

- **Eine Signaturanfrage ist ein EIGENSTAENDIGES Geschaeftsobjekt.**
  `signature_requests.customer_id` und `.contract_id` sind NULLBAR - und
  das ist die eigentliche Anforderung, keine Bequemlichkeit: der Betrieb
  schickt regelmaessig etwas zur Unterschrift, BEVOR es einen Kunden gibt
  (Interessent, Vermittler, Zeuge, Arbeitgeber). Wer die Zuordnung zur
  Bedingung des Versands macht, zwingt zur Kundenakte auf Vorrat - und
  erzeugt genau die Karteileichen, die der `CustomerMergeService` spaeter
  muehsam zusammenfuehrt. Zugeordnet wird NACH dem Unterschreiben, per
  Klick, von einem Menschen: bestehender Kunde / neuer Kunde / Vertrag /
  gar nicht. Eine uebereinstimmende E-MAIL ORDNET NIE VON SELBST ZU (eine
  Adresse ist kein Identitaetsnachweis - Familien-/Firmenpostfach,
  Namensvetter; ein unterschriebener Vertrag in der falschen Akte ist ein
  Datenschutzvorfall). Das System schlaegt vor UND nennt den Grund -
  dieselbe Haltung wie im Dokumenten-Eingang.
- **Das unterschriebene PDF ist eine FORTSCHREIBUNG des Originals**
  (`PdfStamper`, incremental update): die ersten N Bytes der fertigen
  Datei sind byteweise das Original. Erst damit laesst sich BELEGEN, dass
  am Vertragstext nichts geaendert wurde. Ein Neuaufbau (Seiten
  rastern und neu zusammensetzen) waere einfacher gewesen und haette
  Textebene, Struktur und genau diesen Nachweis gekostet. Test:
  `PdfStamperTest::test_das_original_bleibt_byte_fuer_byte_erhalten`.
  KEIN Fremdpaket (`PdfDocument`/`PdfStamper`/`PdfSyntax`, pur PHP) -
  dieselbe Abwaegung wie beim XLSX-Leser: ein PDF-Framework nur zum Lesen
  und Stempeln waere ein grosses Paket im Sicherheitsupdate-Pfad einer
  Anwendung mit Kundendaten. `smalot/pdfparser` liest TEXT und kann weder
  Objektnummern noch Seitengeometrie liefern, schreiben schon gar nicht.
  DREI FALLEN, jede als Test festgehalten: (1) komprimierte Objekt-Stroeme
  (`/Type /ObjStm`) - seit PDF 1.5 liegt der Seitenbaum dort, wer nur den
  Klartext liest findet bei den meisten modernen PDFs keine Seite;
  (2) Seitendrehung (`/Rotate`) - ohne Transformationsmatrix steht die
  Unterschrift auf jedem quer gescannten Vertrag verdreht am Rand, und
  zwar erst im fertigen Dokument, nie im Editor; (3) Umlaute - Helvetica
  kennt kein UTF-8, ohne WinAnsi-Umsetzung steht Kauderwelsch im Vertrag.
  Jedes Bild wird als Farbbild mit dem Alphakanal als `/SMask`
  eingebettet und bleibt DURCHSCHEINEND, wo es durchsichtig ist (bis
  03.10.2026 eine 1x1-Farbflaeche - fuer ein deckendes Logo ein weisser
  Kasten, KI-055; siehe "Unterschrift fehlt im fertigen PDF").
- **Geprueft wird beim HOCHLADEN, nicht beim Erzeugen**: ein
  verschluesseltes oder defektes PDF wird sofort abgelehnt. Ein
  Fehlschlag NACH dem Unterschreiben waere dem Unterzeichner nicht zu
  erklaeren und der Vorgang nicht zu retten.
- **Angezeigt werden SEITENBILDER, kein PDF-Betrachter**: die
  Inhaltsrichtlinie erlaubt seit SEC-4 nur eigene Skripte, ein CDN faellt
  damit aus, und 1,5 MB mitgeliefertes JavaScript waeren ausgerechnet auf
  dem Telefon der schlechteste Ort. Gerendert wird mit `pdftoppm` -
  poppler laeuft fuer die OCR ohnehin, es kommt KEINE neue Abhaengigkeit
  dazu. EHRLICH BLEIBEN: der Unterzeichner sieht ein Bild, deshalb steht
  auf der Seite immer auch der Weg zum echten PDF und im Protokoll der
  SHA-256 der gerenderten Datei. Fehlt poppler, bleibt die Seite LEER
  statt kaputt (die Groesse kennt der PDF-Leser auch ohne poppler).
- **Zugang ohne Konto**: 40 Zeichen aus dem kryptografischen Generator,
  in der Datenbank NUR als SHA-256 (bewusst nicht bcrypt - der Wert muss
  nachschlagbar sein, und ein Token hat keine geringe Entropie),
  befristet und widerrufbar. In der URL steht NIE eine Datenbank-ID und
  nie eine Angabe zum Dokument; ein unbekanntes Token sieht aus wie ein
  abgelaufenes. Dazu ein Einmalcode an die eingeladene Adresse - er
  belegt Zugriff auf DAS POSTFACH, ein weitergeleiteter Link nicht.
  DEM BROWSER WIRD NICHTS GEGLAUBT: welche Felder jemand ausfuellen darf,
  entscheidet der Server aus der Zugehoerigkeit (Test schickt ein fremdes
  Feld mit); eine leere Zeichenflaeche zaehlt nie als Unterschrift.
- **Protokoll `signature_events` ist append-only** - kein `updated_at`,
  kein Bearbeiten-Weg, kein Loeschen-Knopf: eine Spalte, die es nicht
  gibt, kann auch nicht still gepflegt werden. Das Protokollieren darf
  den Vorgang NIE scheitern lassen (wie beim `ErrorRecorder`). Die letzte
  Seite des fertigen PDF traegt zusaetzlich ein Signaturprotokoll - damit
  ist die Datei fuer sich allein aussagekraeftig.
- **RECHTLICH**: einfache elektronische Signatur (eIDAS Art. 3 Nr. 10)
  mit technischem Nachweis - KEINE qualifizierte, keine Pruefung durch
  einen Vertrauensdienst. Genau so steht es auf der Protokollseite. Der
  Zustimmungstext ueber dem Bestaetigen-Knopf ist je Anfrage aenderbar
  und behauptet in der Voreinstellung NICHT die Gleichstellung mit einer
  handschriftlichen Unterschrift. Welche Stufe ein Geschaeftsfall
  braucht, ist eine Rechtsfrage (siehe "Offene Themen").
- **Berechtigungen** (`SignatureRequestPolicy`), zwei Achsen: Kunden-
  vorgaenge folgen dem Portfolio, eigenstaendige Vorgaenge gehoeren ihrem
  Ersteller und der Leitung. Ohne den zweiten Teil waere die Nullbarkeit
  von `customer_id` ein Loch in der Zugriffskontrolle statt einer
  Erleichterung. Abgeschlossene Vorgaenge werden NIE geloescht. Alle
  Dateien auf der PRIVATEN Platte, jeder Zugriff ueber einen Controller.
- **Betrieb**: `signaturen:ablaufen` (taeglich 04:05) zieht den
  gespeicherten Zustand nach und widerruft die Zugaenge - die ANZEIGE
  wartet nicht darauf (die Frist wird bei jedem Aufruf gerechnet, Lehre
  vom Vertragsstatus). Der Nav-Zaehler zaehlt NUR abgeschlossene
  Vorgaenge OHNE Zuordnung - dort wartet Arbeit; laufende Anfragen warten
  auf den KUNDEN, sie mitzuzaehlen machte aus dem Abzeichen eine Zahl,
  die man nicht kleiner bekommt. Einladung, Erinnerung, Code und
  Abschluss-Mail sind bewusst NICHT queued (sie sind der einzige Weg zum
  Dokument); die Abschluss-Mail traegt das PDF im ANHANG, nicht als Link
  - nach dem Abschluss liest der Link das fertige Dokument nur noch
  7 Tage (`NACHLAUF_TAGE`), danach HTTP 410 (KI-083, 04.10.2026; bis dahin
  stand hier faelschlich "widerrufen" - er blieb 30 Tage ein Lesezugang).
- Tests: `SignatureModuleTest` (26 Faelle, beide Szenarien), `PdfStamperTest`.

### Nachbesserung 10.09.2026 (Betreiber-Meldung "HTTP 500 beim Unterschreiben")

> **NACHTRAG, WICHTIGER ALS DER REST DIESES ABSCHNITTS:** die unten
> genannte Ursache ("fehlende Schranke") war NUR DIE HALBE WAHRHEIT und
> ist am selben Tag durch die Logdatei des Servers widerlegt worden. Der
> gemeldete 500er kam NICHT aus dem Code, sondern aus dem fehlenden
> Paket `php8.3-gd` - siehe den folgenden Abschnitt. Die Schranke bleibt
> trotzdem richtig: OHNE sie sah der Unterzeichner die Fehlerseite statt
> einer Erklaerung. Sie behebt die WIRKUNG, nicht die Ursache - und
> genau diese Unterscheidung ist die eigentliche Lehre des Tages: eine
> Fehlerbehandlung, die man fuer die Ursache haelt, verstellt den Blick
> auf die Logdatei, in der die Antwort seit einem Tag stand.


- **Die Ursache war KEIN einzelner Fehler, sondern eine fehlende
  Schranke** (per Fehlereinspeisung nachgestellt): der Unterschreiben-Pfad
  lief von der Pruefung bis zur Glocke in EINEM Stueck, jede Stoerung
  dahinter (Platte, Glocke, PDF) schlug ungefiltert bis zum Unterzeichner
  durch - und je nach Zeitpunkt war die Unterschrift verloren (vor dem
  Ereignis `signed`, genau das Bild aus der Meldung) oder laengst
  gespeichert, waehrend er eine Fehlerseite sah. Jetzt: Schleuse im
  Controller (Log + Protokoll-Ereignis `signing_failed` + Glocke +
  verstaendlicher Satz), GEPRUEFTE Schreibvorgaenge (`put()` meldet einen
  Fehlschlag auch ohne Ausnahme mit `false`), Nachlauf hinter der
  Schranke, Idempotenz beim doppelten Absenden, zu grosse Unterschriften
  werden VERKLEINERT statt verworfen (820-px-Feld x Geraeteverhaeltnis 2 =
  1640 px fiel bisher durch die Obergrenze), Zeichnung ueberlebt einen
  Fehler (sessionStorage, nicht die Sitzung). Dazu der Editor-Fehler: ein
  Feld, dessen Unterzeichner im selben Speichervorgang neu entstand,
  verlor seinen Besitzer - der Vorgang liess sich danach nicht versenden.
- **Sprache des UNTERZEICHNERS** (`signature_signers.locale`, de/ar/en) -
  am Unterzeichner, nicht an der Anfrage (deutscher Kunde + arabischer
  Zeuge im selben Vorgang) und NICHT die Portal-Sprache des Kunden (die
  wird vorgeschlagen und nie geaendert). `lang/{de,ar,en}/signing.php`,
  deckungsgleiche Schluessel (Test), `dir="rtl"`, lokale arabische
  Schrift, Ziffernfolgen mit `dir="ltr"`. **Das PDF wird NIE gespiegelt** -
  die Protokollseite bleibt deutsch und LTR (ein gespiegelter Vertrag
  waere kein uebersetzter, sondern ein unlesbarer). Der ZUSTIMMUNGSTEXT
  ist der Sonderfall: die Voreinstellung gibt es uebersetzt, ein selbst
  geschriebener Text wird WOERTLICH gezeigt. Nebenbefund: der
  Bestaetigungscode stand im BETREFF der Mail (Sperrbildschirm-Vorschau!).
- **Unternehmenssignatur / Firmenstempel / Firmenlogo**
  (`company_signature_assets`, Feldart `firma`, Einstellungen ->
  Signaturen). **Ein Firmenbild ist KEIN Unterzeichner** - keine E-Mail,
  kein Token, keine Zustimmung; im Protokoll steht "eingesetzt von", nie
  "unterschrieben von". Eigene Tabelle statt einer Zeile in
  `signature_signers`: sonst saehe eine Grafik im Protokoll wie eine
  abgegebene Willenserklaerung aus. Ein Firmenfeld blockiert keinen
  Versand; ohne zugewiesenes Bild entsteht es gar nicht. Rechte
  `firmensignatur-verwalten` (admin/manager) und `firmensignatur-benutzen`,
  geprueft an Route UND Controller UND beim Speichern. Bilder werden neu
  gerendert, Alphakanal bleibt (weisser Kasten ueber dem Vertragstext);
  ein benutztes Bild wird STILLGELEGT statt geloescht.
- **Identitaetspruefung** `signature_requests.identity_check`:
  keine / Geburtsdatum / E-Mail (der alte Ja-Nein-Schalter ist weg, zwei
  Spalten fuer dieselbe Frage waeren zwei Wahrheiten). EHRLICH: das
  Geburtsdatum ist KEIN Geheimnis (Ausweis, Versicherungsschein) - es
  haelt nur den zufaelligen Empfaenger eines weitergeleiteten Links auf,
  E-Mail bleibt Voreinstellung. Wert NUR als POST-Feld, NIE im Protokoll,
  VERSCHLUESSELT statt gehasht (40.000 plausible Werte = Hash offline in
  Sekunden geraten), grobe Antwort, zeitkonstanter Vergleich, 5 Versuche
  dann 30 Min Sperre + Route-Throttle. Ohne hinterlegtes Datum wird NICHT
  gefragt. KEIN SMS-Weg.
- **Anlegen**: zwei gleichberechtigte Wege (bestehender Kunde /
  "Externe Person hinzufuegen" ohne Kundenakte) mit Sofort-Suche
  `admin.signatures.customer_search` (portfolio-gescoped, eigener
  Endpunkt wegen Geburtsdatum und Sprache). Der externe Weg steht bewusst
  NICHT im Kleingedruckten - wer ihn nicht findet, legt Karteileichen an.
- Tests: `FaultInjectionSignatureTest`, `SignatureLocalizationTest`,
  `CompanySignatureAssetTest`, `SignerIdentityTest`,
  `SignatureCreateFlowTest`.

### Formularfehler auf Deutsch - und der leere optionale Unterzeichner (10.09.2026)

- **Gemeldet**: beim Anlegen einer Signaturanfrage kam
  `The signers.1.name field must be a string.` - englisch, und ohne einen
  Hinweis, WO der Fehler steckt. Beides waren zwei getrennte Fehler.
- **Der eigentliche Defekt**: das Formular zeigt von sich aus eine ZWEITE,
  ausdruecklich optionale Unterzeichner-Zeile. Bleibt sie leer, macht
  Laravels `ConvertEmptyStringsToNull` aus `""` ein `null` - und die Regel
  `string` scheitert an `null`. Wer nur einen Unterzeichner eintrug, kam
  also gar nicht weiter. `nullable` steht jetzt VOR den uebrigen Regeln;
  `required_with` bleibt unveraendert: eine Zeile MIT Mail und OHNE Namen
  wird weiterhin abgelehnt.
- **`lang/de/validation.php` gab es bisher nicht.** Deutsch ist die
  Standardsprache der Anwendung - ohne diese Datei fiel JEDES Formular im
  ganzen Portal auf die englischen Rahmen-Meldungen zurueck (dieselbe
  Luecke, die `lang/ar/validation.php` am 18.08.2026 fuer Arabisch
  geschlossen hat). Dazu `attributes` mit sprechenden Feldnamen JE ZEILE
  (`signers.0.name` = "Name des 1. Unterzeichners"): ohne den Index nennt
  die Meldung nur "Name" und der Bearbeiter sucht in der falschen Zeile.
  `required_with` ist umformuliert zu "… muss ausgefuellt werden. Grund:
  … ist angegeben." - die Rahmen-Fassung nennt die Bedingung, nicht die
  Handlung.
- Tests: `FormularfehlerAufDeutschTest`.

### Der HTTP 500 beim Unterschreiben war der SERVER, nicht der Code (10.09.2026)

- **Zwei Befunde aus `storage/logs/laravel.log`, beide Betrieb, keiner Logik:**
  (1) `Call to undefined function ...imagecreatefromstring()` in
  `SignatureSigningService.php:325` - das Paket **`php8.3-gd` fehlte auf dem
  Server**. Ohne GD EXISTIERT die Funktion nicht; ein fehlender
  Funktionsname ist ein FATALER Error, den weder das `@` davor noch ein
  `try` um den Aufruf abfaengt. Die Zeile davor (`getimagesizefromstring`)
  lief durch - sie gehoert zum PHP-Kern und beweist nichts ueber GD; genau
  daran liess sich die Ursache festnageln. Der Aufruf steht VOR dem
  Speichern und vor dem Ereignis `signed`: deshalb endete das Protokoll bei
  "Unterschrift begonnen" und die Unterschrift war weg.
  (2) `touch(): Utime failed: Operation not permitted` im `BladeCompiler` -
  der Deploy baute die Caches als **root**, danach durfte `www-data` sie
  nicht mehr anfassen und JEDE Seite mit neu zu uebersetzender Vorlage
  antwortete mit HTTP 500. **Der Deploy meldete dabei Erfolg.**
- **Die Lehre ist NICHT "GD installieren"** (das ist erledigt), sondern:
  eine Voraussetzung, die das Programm braucht, wird FRUEH geprueft und
  hinterlaesst einen Satz, den ein Mensch lesen kann.
  `App\Support\Bildverarbeitung` ist die EINE Stelle dafuer; sie prueft
  `function_exists` je Funktion, nicht `extension_loaded` (einzelne
  Funktionen koennen per `disable_functions` gesperrt sein, waehrend die
  Erweiterung geladen ist).
- **Geprueft wird beim HOCHLADEN, nicht beim Unterschreiben** - dieselbe
  Regel wie beim defekten PDF: ein Fehlschlag NACH der Unterschrift ist dem
  Unterzeichner nicht zu erklaeren und der Vorgang nicht zu retten.
- **Schleuse um den Unterschreiben-Pfad**: jede Stoerung dahinter (Platte,
  Glocke, PDF) gibt jetzt einen verstaendlichen Satz, ein Ereignis
  `signing_failed` im Protokoll und eine Glocke an den Ersteller. Der Fehler
  verschwindet dadurch nicht - er wird sichtbar statt zur Fehlerseite mit
  einer Zahl.
- **`/admin/systemzustand` wusste nichts davon** - ausgerechnet die Seite,
  die es melden soll. Sie hat jetzt die Zeile "Bildverarbeitung (GD)" mit
  dem Installationsbefehl im Hinweis. Die Pruefung kostet nichts (kein
  Prozess, kein Aufruf).
- **`scripts/deploy.sh` uebereignet die Caches nach dem Bauen dem
  Webserver** (`chown` NACH `view:cache` - davor waere es wirkungslos, die
  Dateien entstehen erst dort). Der Schritt bricht den Deploy nie ab.
- Tests: `BildverarbeitungFehltTest`.

### Eine Unterschrift, viele Stellen: die Signaturgruppe (Betreiber-Vorgabe 10.09.2026)

- **Gemeldet**: ein 19-seitiges Dokument mit SIEBEN Unterschriftsstellen
  fuer denselben Kunden verlangte SIEBEN Zeichnungen. Der Kunde malte
  siebenmal mit dem Finger, jedes Mal etwas anders - auf Seite 1 stand am
  Ende eine andere Unterschrift als auf Seite 9.
- **Die Regel, um die es geht**: `Signature Field != Signature Event`.
  Sieben Felder sind KEINE sieben Willenserklaerungen, sondern EINE
  Unterschrift an sieben Stellen - wie beim Papiervertrag, den man einmal
  unterschreibt, auch wenn das Kuerzel auf jeder Seite wiederholt wird.
- **Die Ursache lag im Datenmodell, nicht in der Oberflaeche**: das Bild
  hing am FELD (`signature_fields.image_path`), also war jedes Feld
  zwangslaeufig eine eigene Unterschrift. Die Felder in der Anzeige
  auszublenden waere ein Pflaster gewesen - der zweite Klick haette wieder
  nach der naechsten Zeichnung gefragt.
- **`App\Support\SignatureGroup`** ist jetzt der Ordnungsbegriff: EIN
  Unterzeichner + EINE Handschriftart = EINE Unterschrift. **Bewusst OHNE
  eigene Tabelle**: das Paar (Unterzeichner, Feldart) bestimmt die Gruppe
  bereits eindeutig. Eine Tabelle `signature_groups` waere eine ZWEITE
  Quelle fuer dieselbe Aussage und koennte auseinanderlaufen (Feld ohne
  Gruppe, Gruppe ohne Felder, zwei Gruppen fuer einen Menschen) - genau
  die Duplikat-Klasse, die im Bestand schon einmal geschmerzt hat. Der
  Schluessel ist ABGELEITET und kann deshalb nicht falsch sein.
- **Es gibt nur EIN Bild**: die Zeichnung wird einmal unter
  `signer-<id>-<art>.png` abgelegt, und ALLE Felder der Gruppe zeigen auf
  genau diese Datei. "Ueberall dieselbe Unterschrift" ist damit keine
  Zusage, die man testen muesste, sondern eine Eigenschaft der Ablage.
  Uebertragen wird unter der FELDART (`zeichnung[unterschrift]`), nie unter
  Feld-IDs - welche Felder dazugehoeren, entscheidet der Server aus der
  Zugehoerigkeit. Eine fremde Feld-ID im Formular hat dadurch gar keine
  Wirkung mehr, nicht einmal eine, die abgewehrt werden muesste.
- **`App\Support\Unterschriftsbild`** loest die zwei Bildfragen:
  (1) der leere Rand der Zeichenflaeche wird ueber den ALPHAKANAL
  abgeschnitten (nicht ueber Helligkeit - eine helle Tinte wuerde sich
  sonst selbst wegschneiden), sonst stuende die Handschrift winzig in einem
  fast leeren Feld; (2) das Bild wird ins Feld EINGEPASST und zentriert,
  nie darauf gezogen. Vorher wurde auf die Feldgroesse gestreckt: dieselbe
  Unterschrift stand im breiten Feld gestaucht und im hohen gestreckt -
  eine verzerrte Unterschrift ist keine Unterschrift mehr. Am echten
  Dokument gemessen: Verhaeltnis 1,519 im 202x42-Feld UND im 83x76-Feld.
- **NUR GEZEICHNET** (Betreiber-Bedingung): kein Tippen des Namens, kein
  Hochladen eines Bildes. Ein Test prueft das am ausgelieferten HTML.
- **Oberflaeche**: eine grosse Flaeche (`clamp(200px,38vh,320px)`,
  `touch-action:none`), Zaehler VOR dem Bestaetigen ("wird an allen 7
  Stellen gesetzt"), und die Marken auf den Seitenbildern springen nach der
  einen Zeichnung alle auf "unterschrieben" - der Unterzeichner sucht nicht
  weiter nach Seite 2. Am simulierten iPhone geprueft: eine Flaeche, kein
  Scrollen beim Zeichnen, sieben von sieben Marken erledigt.
- **Der Editor sagt es dem Mitarbeiter** (Vorgabe 19): unter jedem
  Unterzeichner steht "Eine Unterschrift - 7 Stellen (Seiten 1, 2, 3, 4,
  6, 7, 9)", live nachgezogen bei jedem neuen Feld. Bewusst als SATZ und
  nicht als blosse Zahl: "7" allein liest sich wie "sieben
  Unterschriften", und genau das ist es nicht. Die Gruppe wird dabei
  NIRGENDS eingestellt - sie entsteht dadurch, dass ein Feld einem
  Unterzeichner gehoert.
- **Das Protokoll deckt die Vorgabe 15 bereits ab** (`signature_events`:
  sent, opened, document_viewed, signing_started, signed, completed,
  jeweils mit Zeit, IP, Geraet/Browser, Unterzeichner und Ereignis-ID) -
  hier war nichts zu ergaenzen; ebenso die Statusliste der Vorgabe 14
  (`SignatureStatus`: draft/sent/viewed/partially_signed/completed/
  expired/declined/cancelled).
- Tests: `SignaturGruppeTest` (9 Faelle).

### Betrachter, Fortschritt und die Glocke (Betreiber-Vorgabe 13.09.2026)

- **Reine ANZEIGE-Aenderung**: kein Backend-Umbau, keine Migration, kein
  geaenderter Absende-Vertrag. Die Signaturgruppe aus PR #328 bleibt die
  EINE Quelle - der Betrachter liest sie nur aus.
- **Miniaturen statt Suchen**: Seitenleiste mit allen Seiten, ✍ auf jeder
  Seite mit Unterschriftsstelle (die ZAHL nur ab zwei Stellen - eine "1"
  an jedem Blatt waere Ziergrafik). Auf dem Telefon liegt sie als
  QUER-Streifen ueber dem Dokument: eine echte Seitenleiste kostet auf
  390 px die halbe Breite und erzwingt genau das seitliche Scrollen, das
  vermieden werden soll. Ab 900 px steht sie links.
- **"Seite X von Y"** wird aus der Bildlaufposition gemessen - und zwar
  ueber die Seite, die dem oberen VIERTEL des Fensters am naechsten liegt,
  nicht die groesste sichtbare: sonst springt der Zaehler beim Blaettern
  zurueck.
- **Zoom**: "Breite" ist der Normalfall (`--zoom:1`), Plus/Minus in
  0,25-Schritten bis 3. Beim Hineinzoomen scrollt der RAHMEN, nie die
  Seite - die Bedienleiste bleibt stehen. Der Ausgangswert steht als echte
  Definition im CSS und nicht als Fallback im `var()`; der Waechter-Test
  der Design-Tokens hat genau das zu Recht angemahnt.
- **Fortschritt in STELLEN, nicht in Zeichenflaechen**: "0 von 7
  Unterschriftsfeldern ausgefuellt" plus Balken und Zustand
  (Offen / In Arbeit / Fertig). Der Unterzeichner denkt in "wie viel vom
  Dokument ist erledigt". Eine Zeichnung setzt alle Stellen ihrer Gruppe
  auf einmal - genau das soll man sehen.
- **"Naechste Unterschrift →"** fuehrt zur ersten OFFENEN Stelle, auch
  seitenweit entfernt; ist nichts mehr offen, fuehrt er zum Pruefschritt
  statt in eine leere Suche.
- **Pruefschritt** erscheint ERST, wenn alle Stellen erledigt sind (vorher
  waere er eine leere Behauptung): Dokument, Seitenzahl, Unterzeichner,
  Weg zum echten PDF - darunter die unveraenderte Zustimmung.
- **DIE GLOCKE HATTE EINE LUECKE, und es war der Normalfall**: bei EINEM
  Unterzeichner sprang `advance()` sofort zum Abschluss - die Meldung
  "Dokument unterschrieben" stand DAHINTER und kam nie. Der Mitarbeiter
  las nur "Signatur abgeschlossen". Die Personen-Meldung kommt jetzt
  IMMER; beide sagen Verschiedenes: die eine, dass ein MENSCH fertig ist,
  die andere, dass das DOKUMENT fertig ist (mit erzeugtem PDF).
- **Kein zweites Benachrichtigungssystem**: dieselbe `InternalNotification`
  wie Tickets und Chat, derselbe `dedup_key` (ein zweites Absenden laeutet
  nicht erneut), dieselbe Gelesen-Mechanik. NEU ist nur ein Symbol je Art
  (`SYMBOLE` im `InternalNotificationController`) - vorher trug jede
  Meldung mit Titel dasselbe "i" und war im Stapel nicht unterscheidbar.
  Dazu die erste Stufe "Signatur angefordert" beim Versenden.
- **Protokoll nennt Person UND Firma** (Vorgabe 7): "Max Mustermann -
  2 Stelle(n) ausgefuellt · fuer Muster Bau GmbH". Die Firma NUR, wenn sie
  in der verknuepften Kundenakte wirklich steht - erfunden wird sie nie,
  und eine neue Spalte braucht es dafuer nicht. Ein FIRMENBILD bleibt
  getrennt ("eingesetzt von") und ist keine Willenserklaerung.
- Am simulierten iPhone und am Desktop geprueft: 19 Miniaturen, 7 Marken,
  kein seitliches Scrollen der Seite (auch nicht nach dem Zoomen), keine
  JavaScript-Fehler.
- Tests: `SignaturBenachrichtigungTest` (8 Faelle).

### Der Editor als Arbeitsgeraet - und der Lebenslauf eines Auftrags (13.09.2026)

- **Gemeldet**: bei einem 14-seitigen Vertrag musste der Mitarbeiter bis ans
  ENDE des PDF scrollen, um „Entwurf speichern" oder den Weg zum Versand zu
  erreichen. Das Dokument war der Seiteninhalt - je laenger der Vertrag,
  desto weiter weg die Knoepfe. Dazu fehlte jeder Weg zurueck: wer einen
  Auftrag doch nicht wollte, fand weder Loeschen noch Stornieren.
- **Der Rahmen hat jetzt eine feste Hoehe, gescrollt wird INNEN**
  (`.sig-shell`: Werkzeugleiste / Betrachter / Aktionsleiste). Die Hoehe wird
  GEMESSEN, nicht geschaetzt (`passeHoeheAn()`): die Umgebung ueber dem
  Editor ist nicht ueberall gleich hoch (Brotkrumen, Hinweisband bei
  fehlender Seitenvorschau), und mit einer festen Zahl im CSS stand die
  Aktionsleiste auf dem Telefon genau dann unter der Bildschirmkante, wenn
  ein Hinweis dazukam - also wieder im gemeldeten Zustand. Die CSS-Werte
  bleiben als Rueckfallebene.
- **Navigation**: Miniaturen aller Seiten mit ✍-Marke (die ZAHL erst ab zwei
  Stellen - eine „1" an jedem Blatt waere Ziergrafik), „Seite X / Y" folgt
  dem Bildlauf, Zoom in 25-Prozent-Schritten, „Breite" als Normalfall,
  „Nächstes Feld →" reihum ueber Seitengrenzen hinweg. Der Zoom aendert nur
  die BLATTBREITE (`--zoom`), er baut die Seiten nicht neu auf - ein
  Neuaufbau waere ein Sprung an den Anfang und laedt jedes Seitenbild erneut.
- **„Senden" speichert selbst.** „Entwurf speichern" war eine technische
  Zwischenstufe, die man verstehen musste, bevor man versenden durfte - wer
  sie uebersah, verschickte den Stand von vorhin, OHNE Fehlermeldung. Der
  Editor schickt seinen Stand jetzt MIT dem Versand, gespeichert wird auf dem
  Server in EINEM Vorgang (`SignatureController::send` → `savePayload`);
  Speichern von Hand bleibt daneben bestehen, es ist nur keine Bedingung
  mehr. Reihenfolge ist Absicht: erst speichern, dann pruefen, dann senden -
  sonst beurteilt der Versandblocker einen Stand, der gerade vollstaendig
  geworden ist.
- **LOESCHEN und STORNIEREN sind zwei verschiedene Dinge**, und die Grenze
  steht in Route, Controller UND Policy: ein ENTWURF wird geloescht (es hat
  ihn nie jemand gesehen, es gibt nichts zu belegen; die Spur bleibt im
  allgemeinen `ActivityLog`, nicht am geloeschten Vorgang), ein VERSANDTER
  Auftrag wird storniert (Vorgang und Protokoll bleiben, die Zugaenge werden
  widerrufen), ein UNTERSCHRIEBENER gar nicht - er IST der Nachweis.
- **Aktionen sind kontextabhaengig** (Liste und Detailseite): Entwurf →
  Bearbeiten/Löschen, laufend → Anzeigen/Erinnern/Stornieren, abgeschlossen →
  Anzeigen/PDF. Alles immer zu zeigen hiesse, auf Knoepfe klicken zu lassen,
  die im jeweiligen Fall gar nichts tun koennen.
- **Nach dem Versand sagt die Seite, was los ist**: eine Statuskarte oben mit
  „✓ Dokument gesendet / Warten auf die Unterschrift von …", Fortschritt
  („0 von 1 unterschrieben"), Sendezeitpunkt und - falls vorhanden - Zeit,
  Anzahl und URHEBER der letzten Erinnerung. Der Urheber kommt aus dem
  Signatur-Protokoll (`reminder_sent` traegt `user_id`), es braucht KEINE
  neue Spalte und KEINE Migration.
- **Erinnerungen haben einen Mindestabstand** (`REMINDER_MIN_HOURS`, 4 h).
  Eine Erinnerung ist eine Bitte, kein Druckmittel; ohne Abstand wird aus
  einem ungeduldigen Klick eine Kette gleichlautender Mails - und der
  naechste Schritt ist der Spam-Ordner, in dem dann auch die urspruengliche
  Einladung liegt.
- **Nichts wird still verworfen**: „Abbrechen" fragt bei ungespeicherten
  Aenderungen nach, und der zweite Knopf sagt ausdruecklich „Änderungen
  verwerfen" - „OK" auf einer Systemabfrage sagt das nicht. Vor dem Versand
  steht eine KURZE Pruefung (Stellen, Unterzeichner, Dokument); eine lange
  Bestaetigungsseite liest beim dritten Mal niemand mehr.
- **Im Browser gefunden, nicht im Test**: der Vergroesserungs-Griff (rechts
  unten) lag auf demselben Fleck wie der Bearbeiten-Stift (rechts oben) -
  ein Unterschriftsfeld ist nur rund 20 px hoch, und weil der Griff spaeter
  eingehaengt wird, lag er oben. Der Stift war sichtbar, aber nicht
  antippbar; auf dem Telefon war ein gesetztes Feld damit weder zu aendern
  noch zu loeschen (einen Doppelklick gibt es dort nicht). Der Stift steht
  jetzt LINKS oben.
- **Nicht angefasst** (Betreiber-Bedingung): die Signaturgruppe aus PR #328
  bleibt die EINE Quelle - der Editor zeigt sie nur an („Eine Unterschrift -
  7 Stellen (Seiten 1, 2, 3, 4, 6, 7, 9)", jetzt anklickbar und zur ersten
  Stelle springend). Ebenso unveraendert: `signature_events` als einziges
  Protokoll, `SignatureStatus` als einzige Zustandsliste, die Glocke aus
  PR #331 (EINE Meldung je Unterzeichner, nicht je Stelle). KEINE Migration.
- Am simulierten iPhone und am Desktop gemessen: Aktionsleiste in jeder Lage
  sichtbar (auch nach Bildlauf und Zoom), kein waagerechter Bildlauf der
  Seite, 14 Miniaturen, Schublade oeffnet und schliesst beim Seitensprung,
  keine JavaScript-Fehler.
- Tests: `SignaturWorkflowTest` (19 Faelle).

### Neu anfordern, Link ohne E-Mail, Einladung mit WhatsApp-Bezug (Betreiber-Meldung 19.11.2026, KI-110)

- **Erneut zur Unterschrift anfordern** (`SignatureRequestService::reissue`,
  Route `admin.signatures.reissue`, Policy `reissue` = jeder VERSANDTE
  Vorgang): falsch unterschrieben, abgelaufen, abgelehnt, storniert. Es
  entsteht ein ENTWURF aus dem ORIGINAL (nie aus dem unterschriebenen PDF -
  sonst stuende die falsche Unterschrift im neuen Dokument) mit denselben
  Unterzeichnern, Feldern, Einstellungen; keine Unterschrift, kein
  internes Bild wird uebernommen, das Firmenbild bleibt zugewiesen.
  `signature_requests.replaces_id` verknuepft neu -> alt (beide Seiten
  zeigen den Link). Der alte Vorgang bleibt UNVERAENDERT (Nachweis); ist er
  noch offen, wird er storniert - zwei gueltige Links zu zwei Fassungen
  desselben Vertrags waeren die naechste Verwechslung. Ein zweites
  Neu-Anfordern wird abgelehnt, solange der Ersatz nicht storniert ist.
- **Link ohne E-Mail** (`linkFor`, Route `admin.signatures.link`): je
  Unterzeichner "Link fuer WhatsApp" und "Jetzt im Buero unterschreiben".
  DERSELBE Zugang wie in der Einladung (frisches Token, nur der Hash in der
  DB) - er ersetzt den bisherigen Link wie eine Erinnerung. Die Antwort ist
  eine SEITE (`admin/signatures/link`, `no-store`), kein Redirect: das Token
  landet weder in Sitzung noch DB. Seite: vorformulierte WhatsApp-Nachricht
  in der Sprache des Unterzeichners (`signing.whatsapp_link_text`, Nummer
  aus der Kundenakte, sonst waehlt WhatsApp den Empfaenger), Kopieren,
  QR-Code (`App\Support\QrCode`), "auf diesem Geraet oeffnen". Nur fuer
  den, der laut Reihenfolge dran ist.
  **VOR ORT** bestaetigt ein MITARBEITER die Identitaet: Code-/Geburtsdatum-
  Abfrage entfaellt, Ereignis `onsite_identity_confirmed` mit seinem Namen
  und `user_id` - die Pruefung wird nicht uebersprungen, ein Mensch leistet
  sie, und im Streitfall muss erkennbar sein, wer.
  **"Ohne E-Mail bereitstellen"** (`send(..., perMail: false)`, Formularfeld
  `ohne_mail`): Status SENT, aber KEINE Einladung - sonst laege ein zweiter
  Zugang im Postfach.
- **Einladung, die der Kunde einordnen kann**: Kunden hielten die Mail fuer
  Betrug. Sie nennt jetzt das WhatsApp-Gespraech und die vereinbarten
  Details (Betreff + Einleitung), einen Kasten "Warum erhalten Sie diese
  E-Mail?", den Ansprechpartner (Ersteller), die Adresse der Seite (Host des
  Links, nie fest verdrahtet) mit "wir fragen nie nach Passwoertern" und
  einen WhatsApp-Knopf (`config('website.whatsapp')`). Sprache weiterhin
  die des UNTERZEICHNERS (`signature_signers.locale`, Auswahl beim Anlegen) -
  Arabisch kam schon vorher arabisch an, wenn beim Unterzeichner Arabisch
  gewaehlt war.
- **Liste**: Entwurf -> Bearbeiten/Loeschen, laufend -> Erinnern/Stornieren,
  beendet -> Neu anfordern (Loeschen eines unterschriebenen Vorgangs bleibt
  ausgeschlossen).
- Tests: `SignaturNeuAnfordernUndLinkTest`.
- **Ergaenzen** (Nachtrag 19.11.2026, KI-111; `SignatureRequestService::
  ergaenzen`, Route `admin.signatures.supplement`, Policy `supplement` =
  nur ABGESCHLOSSEN): zweiter Kunde auf demselben Papier, vergessene
  Stelle, fehlendes Textfeld. Das unterschriebene PDF wird NIE veraendert;
  es wird BASIS eines neuen Entwurfs (`signature_requests.ergaenzt_id`,
  bewusst NICHT `replaces_id` - der alte Vorgang wird nicht ersetzt, er
  bleibt gueltig und steckt im neuen Dokument). Das Ergebnis ist wieder
  eine Fortschreibung: Original -> erste Unterschriften -> Ergaenzung, die
  ersten Bytes des neuen PDF sind das bisher unterschriebene (Test).
  Unterzeichner werden uebernommen (nichts neu tippen), FELDER nicht - wer
  nicht noch einmal unterschreibt, wird im Editor entfernt (sonst blockiert
  "kein Feld gesetzt"). Eine weitere Ergaenzung erst, wenn die offene
  abgeschlossen/storniert ist. ABGRENZUNG: eine FALSCH gesetzte
  Unterschrift laesst sich nicht "loeschen" - dafuer ist "Neu anfordern"
  (vom ORIGINAL, Felder werden uebernommen und im Editor verschoben/
  entfernt). Ein vom MITARBEITER vorgegebener Text (Vermerk im Vertrag)
  ist noch NICHT gebaut - das Textfeld fuellt der Unterzeichner.
  Tests: `SignaturErgaenzenTest`.
- **Mehrere Personen, EINE E-Mail-Adresse** (Nachtrag 19.11.2026, KI-112):
  Ehepaar mit einem Postfach - zwei gleich aussehende Einladungen, und auf
  der Unterschreiben-Seite stand nicht, WER unterschreibt und wo die andere
  Person unterschreibt. `SignatureSigner::teiltAdresseMit()` (Gross-/
  Kleinschreibung egal) ist die EINE Pruefung. Bei mehr als einem
  Unterzeichner: Kasten "Sie unterschreiben als: NAME" mit Liste aller
  Personen und Zustand; die Stellen der ANDEREN erscheinen grau mit Namen
  ("Hier unterschreibt X", nicht anklickbar - geliefert werden nur Name,
  Zustand, Position). Bei geteilter Adresse zusaetzlich: Name im BETREFF
  (schon in der Postfach-Liste unterscheidbar), Warnhinweis "dieser Link
  ist NUR fuer NAME", auf der Fertig-Seite "als Naechstes unterschreibt X -
  eigene E-Mail an dieselbe Adresse", in der Beraterwelt "Gleiche E-Mail
  wie X". Jede Person behaelt ihren EIGENEN Link - es gibt bewusst keinen
  "weiter zur naechsten Person"-Knopf, sonst unterschriebe eine Person fuer
  beide. Tests: `SignaturMehrerePersonenTest`.
- **Liste wie der Rest der Beraterwelt + Vorschau beim Ueberfahren**
  (Nachtrag 19.11.2026, KI-113): Reiter als erhabene Knoepfe, Unterzeichner
  als farbige Chips, Datum + letzte Aktivitaet in EINER Spalte, Hauptaktion
  sichtbar (Anzeigen + je Lage Bearbeiten/Erinnern/PDF), alles Weitere im
  •••-Menue (`data-menu`, wie Kunden/Tickets) - vorher liefen bis zu fuenf
  Knoepfe je Zeile und die Dokumentspalte wurde abgeschnitten.
  "Anzeigen" traegt `data-preview-url` -> `partials/doc_preview`
  (Schnellvorschau beim Ueberfahren). Route `admin.signatures.preview`
  (Policy `download`): fertig = unterschriebenes PDF; teilweise
  unterschrieben = aktueller Stand IM SPEICHER gestempelt
  (`SignedPdfBuilder::build(..., mitProtokoll: false)` - ohne
  Protokollseite, nichts gespeichert, Status unberuehrt); sonst die Basis.
  Inline, `no-store`; im Signatur-Protokoll hoechstens EIN Eintrag je
  Mitarbeiter und 10 Minuten (`Cache::add`), sonst machte jedes
  Ueberfahren das Protokoll unlesbar. Tests: `SignaturListeVorschauTest`.

### Die Unternehmenssignatur ist eine Signatur, kein Logo (Betreiber-Meldung 14.09.2026)

- **Gemeldet**: „Company Signature fuegt nur ein Logo hinzu." Der Befund
  stimmte. Das Firmenfeld trug ausschliesslich ein BILD - im fertigen
  Vertrag stand eine Grafik ohne jeden Bezug. Wer das Dokument spaeter las,
  sah ein Zeichen und konnte nicht sagen, WELCHE Firma unterschrieben hat.
  Ein Logo ist ein Wiedererkennungszeichen; eine Signatur braucht den NAMEN.
- **Die Antwort stand laengst im System und wurde nie gefragt**:
  Einstellungen → Firmenname (`SystemSetting company_name`).
  `App\Support\Firmensignatur` ist die EINE Stelle, die sie beantwortet -
  kein neues Feld, keine Migration, keine zweite Wahrheit. Ohne gepflegten
  Namen faellt sie auf `config('app.name')` zurueck; leer wird der Block
  nie, sonst waere er wieder nur ein Logo.
- **Im PDF ein BLOCK** (`SignedPdfBuilder::stempleFirmensignatur`): Bild
  oben, Unterschriftslinie, Firmenname darunter - wie auf einem Briefbogen.
  Die Linie ist ein Rahmen der Hoehe 0 (`x y w 0 re S`); dafuer braucht es
  keine weitere Stempelart. EHRLICH BEI ENGEN FELDERN: unter rund 26 Punkten
  Hoehe ist fuer eine lesbare Zeile kein Platz, dann steht dort NUR das Bild -
  lieber kein Name als einer, der im Bild klebt.
- **Der Unterzeichner sieht sie jetzt auch.** Die Unterschreiben-Seite
  filterte die Felder auf den eigenen Unterzeichner, Firmenfelder hatten
  keinen - der Kunde erfuhr nie, dass der Betrieb mitzeichnet. Jetzt eine
  Karte mit Bild, Firmenname und Seitenangabe, bewusst AUSSERHALB des
  Formulars (es gibt nichts einzugeben). Das Bild laeuft ueber eine eigene
  Route am TOKEN (`signature.company_image`) und nur, wenn es in GENAU
  diesem Vorgang gesetzt ist - sonst waere ein gueltiges Token ein Weg durch
  den gesamten Firmenbild-Bestand.
- **Zwei Karten statt sieben gleicher Knoepfe**: „Signatur hinzufuegen" →
  Person / Unternehmen, jede mit dem Namen dessen, der dort zeichnet. Die
  Unternehmenskarte zeigt eine VORSCHAU (Bild, Linie, Name, „✓
  Unternehmenssignatur") - dieselbe Reihenfolge wie spaeter im PDF. Fehlen
  Unternehmensdaten, steht im Klartext da, was fehlt; die Karte erscheint
  gar nicht erst, wenn es kein Bild gibt (eine Karte in eine Sackgasse ist
  schlimmer als keine).
- **Die Feldkaesten tragen Identitaet und Zustand** statt der Feldart:
  „✍ Max Mustermann / Person · Offen" bzw. „🏢 Dienstly24 GmbH /
  Unternehmen · Gesetzt". Die Art sieht man am Kasten - gebraucht wird, WER
  dort unterschreibt. Firmenfelder haben eine eigene Farbe (Gold = Akzent,
  nie Aktionsfarbe); in Grau sahen sie aus wie ein Feld, dessen Besitzer
  verloren ging.
- **Getrennt gezaehlt, weil es zwei verschiedene Dinge sind**: eine
  Unternehmenssignatur wartet auf niemanden, eine Personen-Unterschrift
  schon. Editor-Leiste und Statusseite zeigen beides getrennt; die
  Miniaturen ebenfalls (✍ fuer Handschrift, 🏢 fuer Unternehmen) - ein ✍
  neben einem Firmenfeld hiesse, dort muesse jemand zeichnen.
- **UNVERAENDERT STRENG**: ein Firmenbild ist KEIN Unterzeichner. Keine
  E-Mail, kein Token, keine Zustimmung; im Protokoll weiterhin „eingesetzt
  von", nie „unterschrieben von", und der Satz „KEINE Unterschrift einer
  Person" steht im PDF. Es blockiert keinen Versand - und es macht einen
  Vorgang auch nicht versandfertig: ein Dokument, auf dem nur der Betrieb
  zeichnet, hat niemanden zum Einladen.
- **Die Signaturgruppe (PR #328) bleibt unberuehrt**: ein Firmenfeld ist
  keine Handschrift und gehoert keinem Unterzeichner, faellt also gar nicht
  in eine Gruppe. Ein Test haelt fest, dass aus „eine Unterschrift an drei
  Stellen" nicht ploetzlich „vier" wird.
- **Im Browser gefunden** (nicht im Test): (1) auf dem Telefon frassen
  Brotkrumen-Zeile und die dreizeilig umbrechende Aktionsleiste den
  Betrachter - Brotkrumen sind dort jetzt aus, die Leiste ist einzeilig mit
  gekuerzten Knopfbeschriftungen (✕ / Entwurf / Senden). (2) Das Feldmenue
  zeigte bei einer Unternehmenssignatur ein Unterzeichner-Auswahlfeld, das
  nichts bewirkte (der Server setzt den Unterzeichner eines Firmenfeldes
  immer auf leer) - ein Bedienelement, das nichts tut, ist eine Falle; es
  ist dort jetzt ausgeblendet, stattdessen steht die Identitaet im Kopf.
- Geprueft am echten Ablauf: Entwurf anlegen, beide Signaturarten setzen,
  senden, auf dem simulierten iPhone mit dem Finger unterschreiben, fertiges
  PDF gerendert - Handschrift links, Unternehmensblock rechts (Bild, Linie,
  „Dienstly24 GmbH").
- Tests: `UnternehmenssignaturTest` (19 Faelle), `CompanySignatureAssetTest`
  (nachgezogen: der Firmenname muss im PDF stehen).

### Unterschrift fehlt im fertigen PDF: erst diagnostizieren (Betreiber-Meldung 02.10.2026)

- **Gemeldet**: Kundenunterschrift UND Firmenstempel fehlen im fertigen
  PDF, das Protokoll vermerkt "Unterschrieben". Im Nachbau zwei Ursachen,
  beide mit Pixelvergleich belegt: (1) `PdfStamper` bettet JEDES Bild als
  EINE Farbe + Alphakanal ein - ein deckendes Logo (JPG, weisser Grund)
  wird zur weissen Flaeche (KI-055); (2) ein INDIREKTES `/Contents`-Array
  wird als Strom angehaengt, poppler verwirft die Stempel (KI-056). Dazu
  KI-057 (Vorschau zeigt nach Abschluss das Original), KI-058 (kein
  Selbsttest), KI-059/060 (Verdacht, PdfDocument/Generation).
- **Betreiber-Vorgabe: ERST diagnostizieren, dann reparieren.**
  `php artisan signaturen:diagnose <id>` (ausfuehrlich, `--json`),
  `--alle` (alle betroffenen mit Ursache), `--zeichen` (Zeichen in Namen,
  die die PDF-Schrift WinAnsi nicht kann - Grundlage fuer die Entscheidung
  ueber eine eingebettete Schrift). STRENG LESEND, keine Personendaten in
  der Ausgabe. Das Urteil "sichtbar/unsichtbar" ist ein BILDVERGLEICH
  (pdftoppm, Original gegen Ergebnis im Feldkasten; beim Firmenfeld nur
  der Bildbereich, sonst machte der sichtbare Firmenname ein unsichtbares
  Logo "sichtbar"). Passt keine bekannte Ursache, steht dort
  `UX_UNSICHTBAR_OHNE_BEKANNTE_URSACHE` - dann gibt es eine weitere, und
  sie wird gesucht, BEVOR repariert wird. Fehlt das fertige PDF, wird es
  nur im Speicher nachgebaut, nie gespeichert.
- **Lehre**: die bisherigen Tests prueften `/Subtype /Image` im PDF-TEXT -
  ein weisser Kasten erfuellt das (KI-061). Sichtbarkeit wird nur am
  gerenderten Bild bewiesen.
- **Befund vom Server (03.10.2026)**: 17 Vorgaenge geprueft, 11 betroffen.
  Die HAEUFIGSTE Ursache war keine der beiden vermuteten, sondern eine
  dritte, die erst die Diagnose zeigte (KI-062, 8 von 11, auch die
  gemeldete Anfrage): zeigt `/Resources` auf ein eigenes Objekt (Word,
  LibreOffice ...), schrieb der Stempler die Bilder in ein VERSCHACHTELTES
  `/Resources` - "XObject 'D24Sig1x0' is unknown", auch die
  KUNDENunterschrift fehlte. Die alten Test-PDF hatten gar kein
  /Resources, deshalb fiel es nie auf. LEHRE: Test-PDF muessen gebaut sein
  wie echte (Ressourcen per Referenz, indirektes /Contents, Drehung).
- **Behoben (Phase 0, 03.10.2026)**: Ressourcen per Referenz (KI-062),
  indirektes `/Contents`-Array (KI-056), Bilder als Farbbild + Alphakanal,
  verkleinert auf 300 dpi des Feldes (KI-055). Firmenbilder: ein
  VOLLSTAENDIG deckender weisser Hintergrund wird VOM RAND AUS freigestellt
  (`App\Support\Bildfreistellung`) - sonst laege ein weisser Kasten ueber
  der Formularlinie, auf die der Stempel gehoert; weiss INNERHALB des Logos
  bleibt, ein schon freigestelltes Bild wird nie angefasst.
- **"Abgeschlossen" erst nach bestandenem SELBSTTEST** (`SignedPdfVerifier`,
  KI-058): Fortschreibung des Originals, jedes gesetzte Bild in den
  Ressourcen SEINER Seite auffindbar, und - mit poppler - jedes
  Unterschrifts-/Firmenfeld im gerenderten Bild sichtbar (`PdfSichtbarkeit`,
  dieselbe Regel wie die Diagnose). Besteht es nicht, wird nichts
  gespeichert und nichts verschickt: Status `completion_failed`
  ("Fehler bei Fertigstellung", Reiter "In Bearbeitung"), Glocke, Knopf
  "Erneut erzeugen". Fehlt poppler, entfaellt nur die Bildpruefung. Das
  Ereignis `pdf_generated` traegt BEIDE Hashes (Original + Ergebnis).
- **Vorschau nach Abschluss** zeigt das unterschriebene Dokument (KI-057).
- **Bestand**: `php artisan signaturen:neu-erzeugen --alle` (Probelauf),
  `--ausfuehren` erzeugt neu, `--kopie-senden` schickt die korrigierte
  Fassung an die Unterzeichner. Unterschriften und Zeitpunkte bleiben
  unveraendert, das ALTE PDF bleibt liegen (es ist die verschickte Datei),
  die neue Datei sagt im Protokoll "Neu erzeugt ... (Korrektur der
  Darstellung)", Ereignis `pdf_regenerated` mit altem und neuem SHA-256.
- **Koordinaten** (Betreiber-Entscheidung 02.10.2026): Feldpositionen
  bleiben ANTEILE der Anzeige-Seite (nach `/Rotate`). Bezugsflaeche je
  Anfrage `signature_requests.feld_bezug` (seit 04.10.2026, KI-080):
  `mediabox` fuer den Bestand, `cropbox` fuer alle neuen Anfragen - die
  Flaeche, die jeder Betrachter zeigt; Vorschau (`pdftoppm -cropbox`),
  Stempler, Selbsttest und Diagnose rechnen dann ueber
  `PdfPage::alsSichtbereich()`. Der Bestand wird NICHT umgerechnet. Der Editor teilt durch die Groesse des gezoomten
  Seitenrahmens, damit ist jeder Zoom gleich. EINE Umrechnung in Punkte:
  `App\Support\FeldGeometrie` (Stempler, Selbsttest, Diagnose); Ursprung
  unten links und Drehung rechnet ausschliesslich der `PdfStamper`.
- **Schrift**: `--zeichen` fand 0 von 1424 Namen mit Zeichen ausserhalb
  WinAnsi - eine eingebettete Unicode-Schrift ist derzeit NICHT noetig.
- **Beschlossen, NOCH NICHT gebaut** (Betreiber 02.10.2026, Folge-PRs):
  "Tippen" als Signaturart bleibt verboten (nur gezeichnet, Regel
  10.09.2026); interne Unterschrift ohne Neu-Anmeldung, solange die
  letzte 2FA-Bestaetigung juenger als 4 h ist (einstellbar), sonst EINMAL
  2FA-Code - die Bestaetigung "Ich unterschreibe dieses Dokument als
  [Name, Rolle]" ist in JEDEM Fall Pflicht.
- Tests: `SignaturDiagnoseTest`, `SignaturPdfSichtbarkeitTest` (10 Faelle:
  Ressourcen per Referenz, indirektes /Contents, mehrseitig, Drehung
  90/180/270, Zeichnung mit Geraeteverhaeltnis 2 und 3, Kunde + Stempel
  ueber Formularlinie, nur Stempel, Selbsttest scheitert -> Erneut
  erzeugen, Reparaturbefehl, Vorschau), `tests/Unit/BildfreistellungTest.php`.

### Qualitaetsgate: keine unsichtbare Unterschrift ohne Meldung (Audit Teil A, 04.10.2026)

Vollstaendig in `docs/AUDIT_2026-10-04_SIGNATUR.md`, Befunde KI-080..091.

- **EINE Pruefung, vier Anlaesse** (`SignatureQualityGate` ->
  `SignedPdfVerifier`): Versand (bereits gesetzte Unternehmenssignatur im
  Speicher stempeln - unsichtbar -> Versand abgelehnt), Abschluss (sonst
  "Fehler bei Fertigstellung", keine Abschluss-Mail), Neu-Erzeugen, und
  jede Nacht 04:25 `signaturen:qualitaet-pruefen` ueber alle offenen und
  fertigen Vorgaenge. Geprueft wird JEDES ausgefuellte Feld am gerenderten
  Bild, poppler darf beim Ergebnis nichts melden, was das Original nicht
  meldet, und `qpdf --check` muss fehlerfrei sein. Ergebnis an der Anfrage
  (`quality_status/_findings/_checked_at`, `render_ms`).
- **Sichtbar statt Kommandozeile**: `/admin/signaturen/qualitaet` (NUR
  admin, Route UND Controller) mit "Neu erzeugen" (altes PDF bleibt) und
  "Jetzt pruefen"; Zeilen "PDF-Pruefung (qpdf)" und "Signatur-Qualitaet"
  auf `/admin/systemzustand`. Ein NEUER Befund laeutet einmal bei den
  Admins; die Mail-Zusammenfassung des Nachtlaufs kommt NUR, wenn etwas
  betroffen ist. Der Nachtlauf aendert nie Dokument oder Status.
- **Eingangspruefung** (`PdfEingangspruefung`): verschluesselt -> klare
  Meldung (Trailer gelesen, nicht nur das Dateiende); beschaedigt -> qpdf
  schreibt neu, die neue Fassung muss die Pruefung bestehen und dieselbe
  Seitenzahl haben. Die HOCHGELADENE Datei bleibt mit Hash erhalten
  (`upload_original_*`, Ereignis `document_repaired`, beide Hashes im
  Protokoll); "Fortschreibung des Originals" bezieht sich dann auf die
  reparierte Basis. Ohne qpdf entfaellt nur diese Pruefung.
- **Zu helles Firmenbild** wird beim Hochladen abgelehnt
  (`Bildfreistellung::sichtbarerAnteil` nach dem Freistellen < 0,5 %) -
  sonst scheiterte es erst nach dem Unterschreiben.
- **Protokollseite** umbricht nach Helvetica-Breiten und laeuft ueber
  mehrere Seiten; Zustimmungstext und Hashes stehen VOLLSTAENDIG da, mit
  echten Umlauten (KI-081/082). Die alte Zustimmungs-Vorgabe
  ("Geraeteangaben") gilt weiter als Vorgabe und wird uebersetzt.
- **Testmatrix** `SignaturQualitaetsmatrixTest` mit
  `tests/Support/SignaturPdfFixtures.php` (13 Bauformen x 7 Feldarten,
  6 Bildarten, DPR 1/2/3): je Feld sichtbar UND nicht einfarbig.
  **qpdf gehoert zur Testumgebung** (CI installiert es) - ohne qpdf
  scheitert der Test mit klarer Meldung, statt sich zu ueberspringen.
  **qpdf 12 / Ubuntu 26 (09.11.2026)**: eine Seite ohne `/Resources`
  (weder eigen noch geerbt) ist dort ein Pruef-Fehler, und qpdf oeffnet
  wegen AppArmor nur Dateien mit Endung `.pdf`. Test-PDF deshalb IMMER
  mit `/Resources`, temporaere Dateien fuer qpdf IMMER `*.pdf`.
- **Gemessen**: Abschluss 1 Seite 28 -> 108 ms, 12 Seiten 108 -> 1079 ms
  (Median 3 Laeufe). Synchron im Request bleibt vorerst (KI-090).
- **Betrieb**: `apt install qpdf`; nach dem Deploy einmal
  `php artisan signaturen:qualitaet-pruefen --ohne-mail`.
- Tests: `SignaturQualitaetsmatrixTest`, `SignaturQualitaetsgateTest`,
  `tests/Unit/ProtokollUmbruchTest.php`.

### Interne Unterschrift: das Haus unterschreibt zuerst (Teil B, 07.10.2026)

- **Wer**: Recht `users.can_sign_for_company` ("Darf fuer das Unternehmen
  unterschreiben") + `signatur_funktion`, vergibt NUR der Admin
  (Mitarbeiterakte); Administratoren haben es von sich aus
  (`User::darfFuerFirmaUnterschreiben()`). Ohne Recht: kein Profil, kein
  Feld (der Server verwirft ein internes Feld fuer jemanden ohne Recht).
- **Meine Unterschrift** (`/admin/meine-unterschrift`,
  `UserSignatureService`): zeichnen (Finger/Stift/Maus, Druck, Rueckgaengig,
  `public/js/unterschrift-pad.js`), hochladen (nur Personal; PNG/JPG/HEIC,
  Hintergrund per `Bildfreistellung::tinteFreistellen`, zu helles Bild
  abgelehnt, Vorschau vor dem Speichern) oder "Auf dem Handy" (QR). Plus
  optionale Paraphe. Ersetzen ARCHIVIERT, nie loeschen. Jede Aenderung:
  Zwei-Faktor, Glocke an alle Admins, ActivityLog `user_signature_changed`.
- **Zwei-Faktor PFLICHT, Passwort genuegt nie** (`InterneFreigabe`): eine
  Bestaetigung (Anmeldung oder Code im Dialog) gilt 4 h
  (`interne_signatur_2fa_stunden`) fuer DIESE Sitzung auf DIESEM Geraet;
  erlischt bei Abmelden, IP-/Geraetewechsel, Passwortwechsel. Fehlversuche
  im SELBEN Limiter wie die Anmeldung (`2fa:<id>|<ip>`, KI-042). Gilt
  unabhaengig vom globalen 2FA-Schalter. Der Bestaetigungssatz "Ich
  unterschreibe dieses Dokument als [Name], [Funktion]." steht vor JEDEM
  Dokument und landet im Protokoll - das Fenster spart nur den Code.
- **Handy-QR** (`SignatureHandoffService`, `/unterschrift-handy/{token}`):
  10 Min, einmal, Token nur als sha256; das Ergebnis bekommt nur DIESES
  Konto in DERSELBEN Sitzung (Zufallswert in der Sitzung, nicht die
  Sitzungs-ID). Uebernommen wird es erst am Rechner nach Bestaetigung.
- **Im Editor**: dritte Karte "Intern" (Ich oder eine berechtigte Person),
  Seitenverhaeltnis beim Vergroessern fest, optional "Name, Funktion, Datum"
  darunter. Dialog: "Gespeicherte Unterschrift verwenden" / "Jetzt neu
  zeichnen" (nur dieses Dokument, ausser "Als Standard speichern") / Handy.
  Fehlt die eigene Unterschrift, wird im Dialog gezeichnet - die Seite wird
  nie verlassen. Pruefdialog listet interne Unterschriften GETRENNT vor
  Kunden und Unternehmenssignatur.
- **PDF-KETTE: Original -> Zwischenstand -> Endfassung**
  (`InternalSigningService`): die interne Unterschrift wird auf die Basis
  gestempelt (`SignedPdfBuilder::stempleInterneFelder`), mit DEMSELBEN
  Qualitaetsgate geprueft (nur diese Felder, `nurFelder`) und erst dann
  gespeichert; der Kunde sieht und laedt den Zwischenstand
  (`SignatureRequest::basisPfad()`), die Endfassung schreibt ihn fort und
  setzt die internen Felder nicht erneut. Drei Hashes im Protokoll; der
  Abschnitt "Interne Unterschriften" (Name, Funktion, Benutzer-ID, Zeit, IP,
  Geraet, 2FA-Weg, Erstellungsweg "gezeichnet am Geraet X"/"hochgeladen"/
  "per Handy-QR gezeichnet", Bild- und Dokument-Hash davor/danach) steht
  GETRENNT von der Unternehmenssignatur. `signature_internal_signings` ist
  append-only; nach "Zuruecknehmen" (nur Entwurf) gilt nur noch die Kette
  ab dem aktuellen Zwischenstand (`gueltigeInterneUnterschriften()`). Eine
  gesetzte interne Unterschrift wird im Editor nicht mehr verschoben.
- **Versand**: fehlt die EIGENE interne Unterschrift, fragt "Senden" sie
  ab ("Unterschreiben und senden"); fehlt die eines Kollegen, bleibt der
  Vorgang Entwurf (`send_after_internal`), der Kollege bekommt die Glocke
  "Wartet auf Ihre Unterschrift", unterschreibt auf der Detailseite mit
  einem Klick, danach geht das Dokument automatisch raus. Ohne Kunden-
  Unterzeichner ist das Dokument mit der letzten internen Unterschrift
  fertig (keine Mail). Wer intern unterschreiben soll, darf den Vorgang
  SEHEN (Policy `view`), aber nicht bearbeiten.
- **Falle (KI-092)**: Bildnamen im PDF tragen die Objektnummer
  (`D24Sig<obj>`) - mit "Seite x Zaehler" vergab die zweite Fortschreibung
  doppelte Namen und ein Bild fiel weg.
- **KI-090**: `SignatureQualityGate::vermerke()` warnt im Log ab 5 s
  (`LANGSAM_MS`) - Signal fuer die Auslagerung in einen Job.
- **Noch offen**: Neu-Anwenden der internen Unterschrift bei
  Dokumenttausch/Reaktivierung gehoert zu Teil C (Ablehnen/Reaktivieren);
  PDF/A + Noto-Schrift (KI-091) als Folge-PR nach C.
- Tests: `InterneUnterschriftTest`.

## System-Audit 15.09.2026: Befunde und Behebung

Vollstaendiger Bericht: `docs/AUDIT_2026-09-15_BEHEBUNG.md`. Was man im
Alltag davon wissen muss:

- **JSON-LD gehoert NICHT in eine Blade-Datei.** Laravel 13 hat eine
  Blade-Direktive `@context` - und der Schluessel eines JSON-LD-Blocks
  heisst nun einmal `'@context'`. Blade uebersetzte ihn IN JEDER
  oeffentlichen Seite zu PHP-Code; ausgeliefert wurde roher `<?php`-Text
  im HTML und ein kaputtes Snippet fuer Google. Die Daten stehen jetzt in
  `App\Services\Seo\StructuredData` (reines PHP, dort ist `'@context'`
  eine Zeichenkette) und werden als fertiges, mit Nonce versehenes
  `<script>` eingesetzt. Zwei Waechter-Tests halten es: keine
  ausgelieferte Seite darf `<?php` enthalten, und jeder JSON-LD-Block
  muss gueltiges JSON sein.
- **Sichtbarkeit von Kunden hat EINE Quelle**: `User::canSeeAllCustomers()`
  / `visibleOwnerIds()` / `canAccessCustomer()` und der dazu
  deckungsgleiche Query-Scope `Customer::scopeVisibleTo()` (per
  `whereExists`, nicht per `whereIn` ueber tausende IDs). Vorher gab es
  dieselbe Frage in mehreren Fassungen, und eine davon vergass die
  Vertretung - der Vertreter sah den Chat des vertretenen Kollegen nicht.
  `canSeeCustomer()` war toter Code und ist weg. **NICHT gecacht**: eine
  gemerkte Sichtbarkeit war im selben Request nach einer Zuweisung falsch.
- **Das Auswertungs-Dashboard rechnete je Zeile neu** (`verlauf()`):
  620,5 ms -> 18,7 ms bei identischem Ergebnis, indem die Zeitraumgrenzen
  EINMAL vor der Schleife entstehen.
- **Der oeffentliche Website-Assistent hatte keine Kostenbremse**
  (`AssistantBudget`): Grenzen je IP, je Sitzung und global je Tag, und
  zwar VOR dem Modellaufruf - eine erreichte Grenze verhindert den Aufruf,
  sie verwirft nicht die Antwort. Bei Ueberschreitung antwortet die
  vorhandene Rueckfallebene und uebergibt an das Team.
- **Sicherung ist erst eine Sicherung, wenn sie sich zurueckspielen
  laesst**: `scripts/backup.sh` verschluesselt (GPG AES-256), prueft den
  Dump auf Inhalt, legt eine externe Kopie an und schreibt eine
  Statusdatei; `scripts/restore.sh --pruefen` spielt sie zur Kontrolle in
  eine ANDERE Datenbank (die Produktionsdatenbank aus der `.env` lehnt es
  ab). `/admin/systemzustand` hat dafuer den Abschnitt "Sicherung" - ein
  ALTER Erfolg gilt nach 48 Stunden nicht mehr als Erfolg.
- **Externe Ueberwachung** `/gesundheit` (`HealthToken`-Middleware, Token
  aus der `.env`, gedrosselt): nur Ampel und Kurzfassung, nie ein Wert und
  nie ein Geheimnis; HTTP 503, wenn etwas handlungsbeduerftig ist.
- **`retry_after` muss groesser sein als die Laufzeit des laengsten
  Jobs.** Fuer Redis stand der Laravel-Standard 90 s, waehrend sieben Jobs
  bis zu 300 s brauchen - der Umzug auf Redis haette Instagram-Beitraege
  doppelt veroeffentlicht und Kampagnen zweimal verschickt. Jetzt 360 s,
  der Kundenimport laeuft auf einem EIGENEN Anschluss (`database-lang` /
  `redis-lang`, Warteschlange `lang`, `retry_after` 2100) mit eigenem
  Worker. `QueueTimeoutTest` prueft die Regel fuer BEIDE Treiber.
- **Der Chat holte bei jeder Abfrage den ganzen Verlauf** (473 KB je
  Abfrage). `App\Support\ChatFeed` liefert seitenweise (50) und danach nur
  noch das Neue ab einem Stand: 0,1 KB je Abfrage.
- **Die private Platte lieferte Dateien ueber eine eigene Route aus**
  (`'serve' => false`): jeder Zugriff laeuft jetzt zwingend durch einen
  Controller mit Berechtigungspruefung.
- **Barrierefreiheit**: jede Seite hat eine `<h1>`, Eingabefelder haben
  Beschriftung bzw. `aria-label`. Honeypot-Felder bleiben bewusst
  `aria-hidden` und unbenannt - eine Beschriftung waere die Anleitung zum
  Umgehen.
- **Statische Analyse** (`composer stan`): Baseline 307 -> 290, und zwar
  nur durch BEHOBENE Ursachen. Drei davon waren echte Fehler derselben
  Bauart - ein Zugriff auf eine Eigenschaft, die es gar nicht gibt, was
  PHP klaglos als `null` liefert: `Customer::$email` (die Adresse haengt
  am Benutzer) liess den Verkaufsassistenten die E-Mail IMMER fuer
  unbekannt halten und die stille Pruefung eine richtige Adresse als
  "weicht ab" werten; `Document::$mime_type` (die Tabelle hat keine
  mime-Spalte) liess jedes Dokument als `application/octet-stream` gelten,
  womit die kostenlose PDF-Textebene nie zum Zug kam. Tests:
  `StatischeAnalyseFundeTest`.
- **"4 Policies bei 98 Modellen" war ein Fehlalarm.** Dieses Projekt
  prueft ueberwiegend anders: Rolle an der Route, Recht an der Route
  (`can:`), Portfolio-Scope im Controller, je Bereich ein Helfer
  (`authorizeTicketAccess`, `inbox->scope`, `ownCampaign`). Die vier
  Policies decken genau die Objekte, deren Eigentuemer sich NICHT aus dem
  Kunden ergibt. 98 Policies waeren eine zweite Wahrheit neben der
  vorhandenen Pruefung. Was fehlte, war der NACHWEIS: `ZugriffspruefungTest`
  geht alle Routen durch, die fuer die breite Personalrolle offen sind und
  einen Datensatz ueber den Pfad annehmen, und verlangt fuer jede eine
  erkennbare Pruefung. Ausnahmen (Datensaetze ohne Eigentuemer, z.B.
  Medien-Slots) stehen namentlich im Test.

## Nachlauf zum Audit (16.09.2026): Testumgebung, Sicherung, Messung

Vollstaendig in `docs/AUDIT_2026-09-15_BEHEBUNG.md` und
`docs/TESTUMGEBUNG.md`. Was im Alltag zaehlt:

- **Ein SICHERHEITSTEST darf sich nie selbst ueberspringen.** Zwei taten
  es und liefen dadurch monatelang als "bestanden": `ClientIpIntegrityTest`
  suchte die Client-IP im Feld `meta`, gespeichert wird sie in der SPALTE
  `ip` - er fand nie etwas und uebersprang sich, womit der Schutz gegen
  gefaelschte Client-IPs (SEC-2) ungeprueft war. Und
  `ContentSecurityPolicyTest` haengte an `Statuscode === 200`, waehrend die
  Systemzustand-Ansicht regelgerecht 503 liefert, sobald die Ampel rot ist.
  `TestumgebungTest` verbietet `markTestSkipped` jetzt in
  `tests/Feature/Security/`. Anderswo bleibt es erlaubt - ein Entwickler
  ohne tesseract soll arbeiten koennen.
- **0 uebersprungen gehoert zur Zielvorgabe.** Ein uebersprungener Test
  sieht aus wie ein bestandener und wird nie repariert. Die fuenf
  OCR-Faelle brauchen `tesseract-ocr` und `poppler-utils`; beide sind
  jetzt Teil der dokumentierten Testumgebung UND der CI - auf dem
  Produktionsserver ist OCR aktiv, also gehoert die Erkennung in den Lauf.
- **`bash scripts/testumgebung-pruefen.sh`** sagt vor dem ersten Test, was
  auf dieser Maschine fehlt, und nennt den Befehl dazu. Es vergleicht
  `vendor/` PAKETWEISE mit `composer.lock` - "es gibt einen vendor-Ordner"
  ist keine Aussage.
- **Netzbeschraenkte Umgebungen**: `composer install` holt seine Pakete von
  `api.github.com`. Ist der Host gesperrt, scheitert es mit "Could not
  authenticate against github.com" - an der Umgebung, nicht am Projekt
  (Kennzeichen: `[403]` und eine `zipball`-Adresse). Ausweg
  `composer install --prefer-source`. Die CI ist davon nicht betroffen und
  ist der Massstab.
- **Die Sicherung ist jetzt BEWIESEN, nicht nur eingerichtet.** Durchgespielt
  am 16.09.2026 gegen eine Wegwerf-Datenbank mit echtem Schema:
  Backup -> AES-256-Archiv (ohne Schluessel nicht lesbar) -> Kopie an den
  zweiten Ort -> Rueckspielen in eine ANDERE Datenbank -> 108 Tabellen und
  die erwarteten Datensaetze wieder da. Gegenproben: falsches Passwort
  bricht ab (Exitcode 1), die Produktionsdatenbank aus der `.env` wird als
  Ziel abgelehnt (Exitcode 1), ein fehlgeschlagenes Backup schreibt
  `status: fehler` in die Statusdatei - und faerbt damit
  `/admin/systemzustand` rot.
- **Leistung wird gemessen, nicht behauptet** (`LeistungsmessungTest`): der
  Test prueft die EIGENSCHAFT (waechst nicht ueberproportional), nicht die
  Millisekundenzahl - die haengt an der Maschine und waere auf einem
  langsamen Runner grundlos rot. Die Zahlen zum Vergleich, auf derselben
  Maschine und denselben Daten erhoben (Median aus 5 Laeufen, 2000
  Vertraege): Auswertungs-Dashboard 322,3 ms -> 14,9 ms; Chat-Abfrage bei
  500 Nachrichten 200,1 kB (Verhalten vor der Behebung) -> 0,00 kB mit
  Stand, erste Seite 20,0 kB.
- **Die Ticket-Auswertung** lud ueber `with('customer.user')` fuer JEDES
  Ticket der Kohorte den Kunden samt Benutzer - gebraucht wird die Akte nur
  fuer die fuenf Kunden mit den meisten Anfragen. Erst zaehlen, dann EINE
  Abfrage fuer diese fuenf; die Erledigt-Kurve laeuft ueber `cursor()`.
- **Bewusst NICHT angefasst**: Sichtbarkeit von Kunden fuer Mitarbeiter und
  Support. Das ist eine eigene Aufgabe mit eigener Spezifikation und
  eigenen Sicherheitstests ("Employee & Support Customer Access
  Architecture"). `users.can_see_all_customers` steht in der Migration
  weiterhin auf `true` - jedes NEUE Personalkonto sieht damit den gesamten
  Bestand, bis jemand den Haken entfernt. Das ist eine Voreinstellung, kein
  Codefehler, und die Umstellung gehoert in jene Aufgabe.

## SEO & Online-Sichtbarkeit (Betreiber-Auftrag 02.10.2026)

Vollstaendig in `docs/SEO_BESTANDSAUFNAHME_UND_MASSNAHMEN.md`, arabische
Betreiber-Anleitung `docs/ANLEITUNG_SEO_AR.md`. Die Kurzfassung:

- **WAS NICHT GEPRUEFT WERDEN KONNTE, steht als ungeprueft da**: die
  Arbeitsumgebung hat keinen Netzzugang zu `www.dienstly24.de`. Live-Crawl,
  Search Console, Rankings, Backlinks, Core Web Vitals als Feldwerte und das
  Google-Business-Profil sind deshalb NICHT bewertet. Geschaetzte Zahlen in
  einer SEO-Tabelle sehen aus wie gemessene - das ist der Grund, warum dort
  keine stehen.
- **Der Bestand war gut**: dynamische `robots.txt`/`sitemap.xml` aus echten
  Inhalten, Canonical + hreflang auf jeder Seite, echte `/ar`-URLs, keine
  externen Ressourcen, eigenstaendiger Fachtext je Sparte. Gefehlt haben
  Dinge, die KEINE Stoerung erzeugen - kein 500er, keine Konsolenmeldung,
  kein kaputtes Layout: genau deshalb standen sie monatelang da.
- **Titel: LEISTUNG zuerst, Marke hinten** (`Kfz-Versicherung | Dienstly24`).
  Google kuerzt von rechts; 21-mal stand der Markenname vor dem Suchwort.
- **Brotkrumen sichtbar UND als `BreadcrumbList`** (`StructuredData::
  breadcrumbList`). Ein Schema ohne sichtbares Gegenstueck ist laut
  Google-Richtlinie unzulaessig - beides entsteht deshalb zusammen.
- **Leistungsseiten waren SACKGASSEN**: einziger Ausgang "Alle Leistungen".
  Jetzt vier verwandte Leistungen, gleiche Kategorie zuerst
  (`ServicePageController::related`), mit Auffuellen - sonst haette eine
  Kategorie mit nur einer Seite (Energie) weiterhin keinen Ausgang.
- **Die arabische Fassung verliess sich selbst**: `route('services.show')`
  liefert IMMER die deutsche Adresse, also verlinkte jede Kachel auf
  `/ar/leistungen` nach `/leistungen`. Und der Sprachumschalter fuehrte auf
  den Sitzungsschalter `/sprache/ar`: dieselbe URL, anderer Inhalt - fuer
  Google zwei Inhalte unter einer Adresse. Beides zeigt jetzt auf die
  ECHTE Adresse, dieselbe, die im `hreflang` steht.
- **Pflichtangaben auf JEDER oeffentlichen Seite**, nicht nur auf der
  Startseite (Impressum, Datenschutz, Erstinformation, AGB, Widerruf +
  Vermittler-Hinweis). Versicherungsvermittlung ist ein Bereich, in dem
  Nutzer und Suchmaschinen Vertrauensbelege erwarten.
- **Telefon und WhatsApp als Knoepfe** vor dem Formular: auf dem Telefon
  ist ein Anruf ein Fingertipp, das Formular sind acht Felder.
- **Landingpage `/leistungen/versicherungsmakler`** (SEIT 20.11.2026
  ERSETZT durch `/leistungen/so-arbeiten-wir`, alte Adresse 301 - siehe
  "Kein Beratungs-/Makler-Wortlaut") - das wichtigste
  kommerzielle Suchwort des Betriebs hatte keine eigene Seite; keine der 21
  Spartenseiten beantwortet die Absicht "wer beraet mich?".
  **SIE BLEIBT HINTER DER BEQUEMEN FORMULIERUNG ZURUECK**: laut
  `/erstinformation` haelt Dienstly24 die Erlaubnis nach Paragraph 34d GewO
  NICHT selbst, sondern vermittelt als vertraglich gebundener Vermittler
  unter der Haftung von NESA Versicherung und Finanzen. Die Seite sagt das
  ausdruecklich und verlinkt die Erstinformation. "Wir sind Ihr
  Versicherungsmakler mit Erlaubnis nach 34d" waere die staerkere
  Ueberschrift und eine falsche Angabe ueber das eigene Unternehmen - ein
  Test haelt das fest.
- **`sameAs` kommt aus `config/website.php` (`social`), ohne Standardwert**
  ausser Facebook. Ein erfundenes Profil waere eine falsche
  Unternehmensangabe, und Google prueft `sameAs`. Weitere Profile per
  `WEBSITE_INSTAGRAM`/`_LINKEDIN`/`_YOUTUBE`/`_GOOGLE_BUSINESS` in der
  Server-`.env` - erst wenn sie WIRKLICH existieren.
- **`WebSite` nur auf der Startseite, `Organization` auf den Unterseiten.**
  Eine Website gibt es einmal, nicht 22-mal; und eine Unterseite ist kein
  zweiter Standort - traegt sie den vollen `LocalBusiness`-Block (bis
  20.11.2026 `InsuranceAgency`) mit
  Anschrift und Oeffnungszeiten, behauptet jede Seite eine eigene Filiale.
- **BEWUSST NICHT GEBAUT**: die lokale Hamburg-Seite (sie wirkt erst, wenn
  das Business-Profil vollstaendig ist - sonst ist sie eine Seite ohne
  Signal dahinter, die Vorstufe einer Doorway Page) und der Ratgeber (drei
  duenne Artikel schaden mehr als sie nutzen).
- **Messung: MATOMO AUF DEM EIGENEN SERVER** (Betreiber-Entscheidung
  18.09.2026, gegen GA4). Ausschlag gab die Inhaltsrichtlinie: GA4 braucht
  ein Skript von `googletagmanager.com` - genau die Fremdhost-Freigabe, die
  SEC-4 unter erheblichem Aufwand entfernt hat. Dazu setzt GA4 Kennungen und
  braucht eine Einwilligung; wer ablehnt, wird nicht gemessen. Matomo laeuft
  hier OHNE Kennungen (`disableCookies`) und misst alle Besucher gleich.
  `config/analytics.php`, `App\Support\Matomo`,
  `resources/views/partials/matomo.blade.php`; Einrichtung
  `docs/ANLEITUNG_MATOMO_AR.md`.
  **GEMESSEN WIRD NUR DIE OEFFENTLICHE WEBSITE** - nie Beraterwelt, nie
  Kunden-, nie Partnerportal: dort stehen Kundendaten in Seitentiteln und
  Adressen (`/admin/customers/4711`), ein Messwerkzeug schreibt sie mit. Das
  ist keine Einstellung, die jemand vergessen kann - das Partial steht
  ausschliesslich in den vier Vorlagen der Website, und ein Test prueft
  BEIDES (kein `_paq` in den Anwendungsbereichen UND keine Einbindung in
  deren Layouts).
  **OHNE EINRICHTUNG KEIN BYTE**: leere `MATOMO_URL`/`MATOMO_SITE_ID` = kein
  Skript, kein Host in der Richtlinie. Die Adresse wird so streng geprueft
  wie `legal_external_base` bei SEC-5 (nur https, keine Zugangsdaten, keine
  Abfrage, keine Fragment, Seitennummer nur als Zahl) - ein Tippfehler in
  der .env darf keinen fremden Skript-Host in `script-src` schreiben. Im
  Zweifel bleibt die Messung aus.
  Die Kontaktwege zaehlt EIN Zuhoerer am Dokument ueber `data-cta`/
  `data-cta-seite` - neue Knoepfe zaehlen ohne Codeaenderung mit, und ein
  `onclick` waere seit SEC-4 durch `script-src-attr 'none'` ohnehin
  wirkungslos. Der Uebergang ins Portal laeuft ueber `enableLinkTracking`:
  der KLICK wird gezaehlt, im Portal selbst wird nichts gemessen.
  Tests: `MatomoMessungTest`.
- **ZWEI FEHLER FAND ERST DER BROWSER**, beide nur in der ARABISCHEN
  Fassung und beide ohne jede Fehlermeldung: die Brotkrumen standen auf
  DEUTSCH (`lang/ar.json` kannte die Woerter nicht - `__()` gibt dann den
  Schluessel zurueck, dieselbe Luecke wie bei `lang/ar/validation.php`),
  und die Telefonnummer wurde VERDREHT angezeigt (`+49 179 9673909` ->
  `9673909 179 49+`; die Zweirichtungs-Regel dreht Zifferngruppen im
  arabischen Fliesstext). Das zweite ist keine Schoenheitsfrage: eine so
  abgetippte Nummer erreicht niemanden. Nummer jetzt `dir="ltr"`, beides
  als Test festgehalten. LEHRE: eine Oberflaechenaenderung, die in beiden
  Sprachen erscheint, muss in BEIDEN angeschaut werden.
- Tests: `SeoSichtbarkeitTest`, `MatomoMessungTest`, ergaenzend `StructuredDataTest`.

## Cookie-Einwilligung und die Hamburg-Seite (Betreiber-Auftrag 19.09.2026)

Vollstaendig in `docs/COOKIE_CONSENT_UND_MATOMO_UMSETZUNG.md`, arabische
Betreiber-Anleitung in `docs/ANLEITUNG_MATOMO_AR.md` (Abschnitte 7/7a).

- **NICHTS LAEUFT VOR DER EINWILLIGUNG.** Der uebliche Fehler ist, das
  Messskript zu laden und ihm danach zu sagen, es solle nichts senden -
  dann ist die Verbindung aufgebaut und die IP uebertragen. Hier haengt
  der LADEVORGANG selbst im Rueckruf
  (`window.d24Consent.beiFreigabe('statistik', starten)`): vor der
  Entscheidung gibt es kein `<script>`, keine Anfrage, keinen Eintrag.
  Im Browser nachgemessen, nicht zugesagt.
  **FAIL-CLOSED**: fehlt der Banner auf einer Seite, ist
  `window.d24Consent` nicht da und es wird NICHT gemessen. Ein
  Einbindungsfehler darf nie dazu fuehren, dass ungefragt gemessen wird.
  Ein Test prueft im AUSGELIEFERTEN HTML, dass der Banner VOR der
  Messung steht.
- **`App\Support\Consent` ist die EINE Quelle** (Kategorien,
  Cookie-Format `v1:statistik`, Domain, Einwilligungspflicht). Drei
  Entscheidungen: (1) nur Kategorien, die es WIRKLICH gibt - `notwendig`
  und `statistik`, keine Werbung und keine externen Medien, weil nichts
  davon eingebunden ist; eine leere Kategorie aufzufuehren waere eine
  falsche Aussage ueber das eigene Unternehmen. (2) **KEIN BANNER OHNE
  EINWILLIGUNGSPFLICHTIGE TECHNIK** (`optionaleDiensteVorhanden()`):
  ohne eingerichtetes Matomo erscheint keine Abfrage - sie waere ein
  Klick ins Leere und ihr Text beschriebe einen Dienst, den es nicht
  gibt; sobald `MATOMO_URL` gesetzt wird, erscheint der Banner VON
  SELBST. (3) der Altbestand `cookie_consent=all|essential` wird
  geerbt - wer damals entschieden hat, wird nicht erneut gefragt.
  Die Versionsmarke `v1` ist Absicht: kommt eine Kategorie hinzu, ist
  jede alte Einwilligung ungueltig, statt still auf Neues ausgedehnt zu
  werden.
- **EIN Banner fuer Website UND Portal.** Das Cookie liegt auf der
  gemeinsamen Domain `dienstly24.de`, deshalb wird nur einmal gefragt.
  Kein Consent-Anbieter, kein externes Skript, keine zweite Abfrage fuer
  Matomo. Der Banner ist SELBSTTRAGEND (eigenes CSS, eigenes Skript mit
  Nonce, `addEventListener` statt `onclick`, kein `ui.js`, kein
  `window.__h`) - genau deshalb laesst er sich in die Website-Vorlagen
  einbinden, die kein Vite-Bundle laden; der alte Banner konnte das
  nicht und fehlte dort.
- **Ablehnen blockiert NICHTS**: Website, Portal, Anmeldung, Formulare
  und Kontaktwege funktionieren unveraendert. Widerruf ueber
  "Cookie-Einstellungen" im Fuss jeder Seite (`data-consent-oeffnen`),
  Art. 7 Abs. 3 DSGVO.
- **Im Browser gefunden, von keinem Test gemeldet**: der
  Einstellungen-Block stand auf dem Telefon dauerhaft offen - `[hidden]`
  verliert gegen `display:grid`, dieselbe SEC-4-Falle wie bei
  `.bulk-bar`. Das Partial traegt sein CSS selbst, die Regel aus
  `app.css` gilt dort NICHT; sie steht jetzt im Partial.
- **Rechtsfrage bleibt Rechtsfrage**: ob cookieloses Matomo ueberhaupt
  eine Einwilligung braucht, entscheidet der Code nicht. Er nimmt die
  STRENGERE Auffassung an; `ANALYTICS_REQUIRES_CONSENT=false` stellt es
  um, und das gehoert nur mit schriftlicher Einschaetzung geaendert.
  Datenschutzerklaerung und Cookie-Richtlinie haengen an
  `Matomo::aktiv()` - eine Erklaerung, die einen Dienst nennt, den es
  nicht gibt, ist genauso falsch wie eine, die einen verschweigt, und
  eine, die von Hand nachgezogen werden muss, wird es irgendwann nicht
  mehr.
- **Hamburg-Seite** `/dienstly24-hamburg` (+ `/ar/...`; bis 20.11.2026
  `/versicherungsmakler-hamburg`, leitet per 301 um): die im
  SEO-Auftrag zurueckgestellte Ortsseite. KEINE Doorway Page - eigene
  Inhalte (Erreichbarkeit, Ablauf der Online-Beratung, fuenf lokale
  Fragen), kein kopierter Spartentext (Test). EINE Ortsseite, weil es
  EINEN Standort gibt.
  **KEIN BESUCHSBETRIEB (Betreiber-Klarstellung 19.09.2026)**: die
  erste Fassung versprach "Beratung vor Ort", "Kommen Sie persoenlich
  vorbei", "Unterlagen mitbringen" und "Unterschriften im Buero" und
  nannte die Anschrift als Besuchsadresse. Tatsaechlich arbeitet der
  Betrieb AUSSCHLIESSLICH online - bis hin zur Kfz-Zulassung, fuer die
  niemand zur Zulassungsstelle muss. Das ist keine Geschmacksfrage: wer
  deshalb hinfaehrt, steht vor einer verschlossenen Tuer, und im
  Google-Unternehmensprofil ist es der Unterschied zwischen einem
  Ladengeschaeft und einem Dienstleistungsgebiet (Adresse dort deshalb
  VERBORGEN, Service-Area Business - siehe
  `docs/ANLEITUNG_GOOGLE_BUSINESS_AR.md`). Die Zeiten aus
  `config/website.php` sind ERREICHBARKEITS-Zeiten, keine Einladung
  vorbeizukommen; im Schema heissen sie trotzdem
  `openingHoursSpecification`, weil schema.org kein anderes Feld kennt.
  Die ANSCHRIFT bleibt im Fuss jeder Seite (Sitz, Pflichtangabe) und im
  Schema, steht aber NICHT mehr im Inhalt der Ortsseite - dort liest
  sie sich als Besuchsadresse. Zwei Waechter-Tests halten es in BEIDEN
  Sprachen fest (die arabische Fassung ist am 02.10.2026 schon einmal
  unbemerkt zurueckgeblieben): keine Termin-Zusage im Text, und
  ausdruecklich "komplett online" samt beantworteter Frage "Muss ich zu
  Ihnen ins Buero kommen?" - ein blosses Weglassen liesse die Frage
  offen, und der Besucher faehrt dann im Zweifel doch hin. Sie bleibt bei der Wahrheit zur Erlaubnis nach
  § 34d GewO (vertraglich gebundener Vermittler unter der Haftung von
  NESA, Link auf die Erstinformation - ebenfalls Test). Der volle
  `LocalBusiness`-Block steht hier ZU RECHT, weil dies die Standortseite IST; alle uebrigen
  Unterseiten bleiben bei `Organization`, sonst behauptete jede Seite
  eine eigene Filiale. Wirksam wird sie erst mit dem vollstaendigen
  Google-Unternehmensprofil.
- **NACHTRAG 19.09.2026 - die Anmeldeseite war blockiert.** Der erste
  Durchgang hatte nur die oeffentliche Website im Browser angesehen, die
  Anmeldeseite nicht, obwohl der Banner auch dort steht. Auf dem iPhone
  lag die Leiste ueber dem GESAMTEN Anmeldeformular samt Knopf, und zwar
  unerreichbar (Seite 808 px, Fenster 664 px, also 144 px Bildlauf; der
  Knopf bei 522 px blieb darunter) - Anmelden war ohne Beantworten der
  Cookie-Frage unmoeglich, genau der ausgeschlossene Zustand. Am Desktop
  war alles in Ordnung; nur deshalb fiel es nicht auf. Behoben im Partial
  selbst, ohne eine einzige Vorlage anzufassen: (1) der Banner MISST
  seine Hoehe und reserviert sie unten am Seiteninhalt (und gibt sie beim
  Entscheiden wieder frei; erneut bei `resize`, weil Sprache,
  Schriftgroesse und offene Einstellungen die Hoehe aendern); (2) nur der
  TEXT scrollt, nie die Knoepfe - vorher konnte ausgerechnet "Ablehnen"
  unter die Kante rutschen, und eine Ablehnung, die schwerer zu erreichen
  ist als eine Zustimmung, ist keine freiwillige Einwilligung
  (Art. 4 Nr. 11 DSGVO); (3) zwei Knopfreihen statt drei auf schmalen
  Bildschirmen (48 % statt 57 % Bildschirmhoehe). EHRLICH ZUR GRENZE:
  eine Leiste am unteren Rand verdeckt auf dem Telefon zwangslaeufig den
  unteren Teil des Sichtfensters, solange sie steht - zugesagt ist, dass
  NICHTS unerreichbar wird. LEHRE: eine Aenderung, die auf mehreren
  Layouts erscheint, muss auf JEDEM davon im Browser angesehen werden -
  dieselbe Klasse Versaeumnis wie die arabische Fassung am 02.10.2026.
- **GOOGLE-UNTERNEHMENSPROFIL: der Zwei-Wege-Link ist gebaut, das
  Profil bleibt Betreiber-Sache** (19.09.2026, arabische Anleitung
  `docs/ANLEITUNG_GOOGLE_BUSINESS_AR.md`). Beim Nachfassen fielen zwei
  Dinge auf, die genau am Abgleich Profil<->Website scheitern:
  (1) **Die OEFFNUNGSZEITEN standen DOPPELT** - als Text auf der
  Hamburg-Seite und noch einmal fest verdrahtet im
  `InsuranceAgency`-Schema. Beide sahen fuer sich richtig aus; wer eine
  davon aendert, erzeugt den Widerspruch, den Google beim Abgleich mit
  dem Profil bemaengelt, und niemand sieht ihn. Sie stehen jetzt EINMAL
  in `config/website.php` (`opening_hours`, Tage in schema.org-Benennung,
  Zeiten 24-Stunden) - die ANZEIGE wird daraus gebildet, nicht umgekehrt.
  Ein Test aendert die eine Quelle und verlangt, dass Seite UND Schema
  mitgehen.
  (2) **Kein sichtbarer Rueckweg**: `WEBSITE_GOOGLE_BUSINESS` ging nur in
  `sameAs`. Jetzt zusaetzlich `config('website.google_business')` und ein
  sichtbarer Knopf auf der Hamburg-Seite (DE/AR, `data-cta="google-profil"`
  - die Klicks zaehlt Matomo damit ohne Codeaenderung mit). **Ohne
  Eintrag erscheint kein Knopf** - ein Link auf ein Profil, das es nicht
  gibt, waere eine falsche Angabe ueber das eigene Unternehmen, dieselbe
  Regel wie bei `sameAs`. Beides als Test.
  **NAP ist geprueft konsistent**: Anschrift und Telefon stehen in
  Impressum, Datenschutz, AGB, Startseite, Hamburg-Seite, E-Mail-Fuss und
  Schema zeichengleich - das ist die Voraussetzung, nicht eine Nettigkeit.
  **BEWUSST NICHT GEMACHT**: Geokoordinaten im Schema (ohne Netzzugang
  nicht pruefbar, eine erfundene waere schlimmer als keine - Google nimmt
  den Ort aus dem bestaetigten Profil) und weitere Stadtseiten (ein Buero
  = eine Ortsseite; alles andere waere eine Doorway Page).
- **VERTRAUENS-KARTE STATT EINGEBETTETER KARTE** (Betreiber-Wunsch
  19.09.2026: "die Kunden sollen den Eintrag sehen" - aber es gibt
  keinen Besuchsbetrieb). Ein Google-Kartenrahmen war die naheliegende
  Antwort und die falsche: er sendet die IP JEDES Besuchers an Google,
  bevor er zugestimmt hat (dieselbe Klasse Fremdzugriff wie die
  Google-Schriften), er verlangt `frame-src`/`script-src` fuer
  Google-Hosts und nimmt damit SEC-4 zurueck, er braucht eine dritte
  Einwilligungs-Kategorie - und er sagt "komm vorbei", waehrend der
  Betrieb ausschliesslich online arbeitet. **Vertrauen tragen die
  BEWERTUNGEN, nicht der Karten-Pin.**
  `resources/views/website/partials/google_trust.blade.php` zeigt
  Sterne, Wert, Anzahl und den Profil-Link auf Startseite und
  Ortsseite; der Satz "Sie muessen nirgendwo hinkommen" steht fest in
  der Karte. **Der Browser des Besuchers spricht NIE mit Google** - ein
  Test prueft im ausgelieferten HTML, dass ausser dem Profil-LINK
  (der laedt nichts) kein Google-Host vorkommt.
  Geholt wird im Hintergrund: `google:bewertungen-holen` (taeglich
  04:45) -> `GoogleBewertungAbruf` (Places API New, Zeitlimit 10/5 s)
  -> Cache; `App\Support\GoogleBewertung` liest NUR den Cache, nie die
  API (Lehre 20.08.2026 - kein Web-Request wartet auf einen fremden
  Dienst). Ortskennung ueber `google:place-id-finden`: der Befehl zeigt
  die Treffer und SCHREIBT NICHTS - bei mehreren wird nie geraten, eine
  falsche Kennung zeigt die Bewertungen eines FREMDEN Unternehmens.
  NICHTS WIRD ERFUNDEN: ohne `WEBSITE_GOOGLE_BUSINESS` keine Karte,
  ohne abgerufene Zahlen keine Zahlen, bei 0 Bewertungen keine Zahl
  ("0,0 (0)" liest sich wie ein schlechtes Ergebnis und bedeutet nur,
  dass noch niemand bewertet hat). **Der Wert laeuft nach
  `MAX_ALTER_TAGE` (7) ab** - die Ablaufzeit des Cache-Eintrags IST die
  Regel, es gibt keine zweite Pruefung, die jemand vergessen koennte;
  sonst stuende eine Bewertung von vor Monaten als aktuelle da (UWG).
  Ein FEHLSCHLAG loescht den Stand nicht (eine Stoerung bei Google soll
  die Zahl nicht sofort von der Seite nehmen). Die Quellenangabe
  "Bewertungen von Google" ist Pflicht und steht als TEXT da - ein Logo
  von einem Google-Server waere genau der Fremdzugriff, den die Karte
  vermeidet.
- **Die Zeiten standen DREIMAL, nicht zweimal.** Am 19.09.2026 wurden
  Hamburg-Seite und Schema auf `config/website.php` zusammengefuehrt -
  eine dritte Kopie blieb fest verdrahtet im Kontaktblock der
  Startseite stehen. LEHRE: eine gemeinsame Quelle fuer den WERT
  genuegt nicht, solange jede Vorlage die Zeile selbst FORMATIERT.
  `App\Support\Erreichbarkeit` (`zeile()` / `kurz()`) ist jetzt auch
  die eine Formatierung; der Waechter-Test aendert die Quelle und
  verlangt, dass Startseite UND Ortsseite mitgehen.
- **UNSICHTBARER KNOPF, im Browser gefunden**: `.btn-ghost` faerbt
  seinen Text mit `--dark-text` (#F5F3EC) - es ist die Variante fuer
  die DUNKLEN Abschnitte (Hero, Kundenstimmen). Die Hamburg-Seite und
  der Kontaktblock sind HELL (#F8F6F0 / #F1EEE5): dort stand
  naht-weisse Schrift auf naht-weissem Grund, WhatsApp und
  Kontaktformular waren praktisch unlesbar. Fuer helle Flaechen gibt es
  `.btn-ghost-light` - es fehlte nur das "-light". Kein Fehler, keine
  Konsolenmeldung: nur ein Knopf, den niemand sieht. Test am Markup.
- Tests: `EinwilligungUndHamburgTest` (34 Faelle),
  `GoogleBewertungTest` (19 Faelle).

## Markenlogo in Gmail: BIMI (Betreiber-Auftrag 22.09.2026)

Vollstaendig in `docs/BIMI_MARKENLOGO_IN_GMAIL.md`, arabische
Betreiber-Anleitung `docs/ANLEITUNG_BIMI_AR.md`. Die Kurzfassung:

- **BIMI ist eine KETTE** (SPF/DKIM -> DMARC auf DURCHSETZUNG -> SVG Tiny
  PS ueber HTTPS -> Zertifikat -> DNS-Eintrag `default._bimi`). Reisst ein
  Glied, sieht der Betreiber IMMER dasselbe: in Gmail steht weiter das "D".
  Kein Fehler, kein Bounce, keine Logzeile - dieselbe Klasse stiller
  Ausfall wie beim KI-Assistenten. Deshalb
  `php artisan bimi:pruefen --domain=dienstly24.de` (`CheckBimi`, STRENG
  LESEND): prueft die Kette in Betriebsreihenfolge, Exitcode 1 =
  handlungsbeduerftig.
- **GEMESSEN am 22.09.2026** (DNS, nicht geschaetzt): SPF ein Eintrag mit
  Hostinger-Include, DKIM `hostingermail1` vorhanden (und KEIN weiterer
  Selector), **DMARC steht auf `p=quarantine`** mit `rua=kv@dienstly24.de`
  - die BIMI-Voraussetzung ist damit ERFUELLT, und der einzige Schritt des
  Vorhabens, der Zustellbarkeit haette kosten koennen, ist bereits getan.
  `docs/EMAIL_ZUSTELLBARKEIT_SPF_DKIM_DMARC.md` nannte noch `p=none`
  (Stand 14.07.2026) - dort korrigiert.
- **Es gibt sogar schon einen BIMI-Eintrag** - und er ist wirkungslos:
  `v=BIMI1; l=https://dienstly24.de/dienstly-bimi-logo.svg;` **ohne `a=`**.
  Gmail zeigt das Logo NUR mit Zertifikat (VMC/CMC). Das erklaert den
  gemeldeten Zustand vollstaendig: Eintrag da, Logo trotzdem nie sichtbar.
- **Das Logo lag da und haette nie bestanden.** `public/dienstly-bimi-logo.svg`
  war ein gewoehnlicher Nachzeichnungs-Export: 42 KB (Grenze 32), kein
  `baseProfile="tiny-ps"` (allein das ist ein Ablehnungsgrund), `DOCTYPE`
  (externer Verweis - genau das schliesst "Portable/Secure" aus), kein
  `<title>`, Masse in `pt`, rein schwarz. Im Browser sah die Datei richtig
  aus; das ist die Falle. Neu aus `logo-icon.png` erzeugt: quadratisch,
  tiny-ps, `<title>Dienstly24</title>`, deckender Hintergrund, zwei
  Markenfarben (`#131A17`/`#17A65B`), 3,9 KB - gerendert und bei 512/96/32
  Pixeln angesehen.
  **GRENZE DES FORMATS, ehrlich benannt**: SVG Tiny PS kennt KEINE
  Verlaeufe und KEINE Rasterbilder - die Metall-/Edelstein-Textur der Marke
  ist darin nicht abbildbar. Was existiert, ist eine FLAECHIGE Fassung
  derselben Marke; ob die Zertifizierungsstelle sie als "unser Logo"
  akzeptiert, ist VOR dem Kauf zu fragen (beim CMC ist genau diese
  Uebereinstimmung der Pruefgegenstand).
- **Der Auslieferungsort ist offen, und das ist kein Nebenpunkt**: der
  Eintrag zeigt auf `dienstly24.de` (ohne www), und die A-Eintraege von
  `dienstly24.de`, `www` und `portal` liegen auf VERSCHIEDENEN Adressen -
  vor dem Website-Umzug bedient diese Anwendung den Host also
  wahrscheinlich gar nicht. Die neue Datei landet dort dann NICHT von
  selbst. Dazu: sobald die Anwendung den Host bedient, leitet
  `RedirectWebsiteHost` per 301 auf `www` um, und **eine Weiterleitung ist
  fuer BIMI riskant** - mehrere Pruefer folgen ihr nicht. In `l=` gehoert
  die Adresse, die DIREKT mit 200 antwortet. `bimi:pruefen` folgt deshalb
  bewusst keiner Weiterleitung und vergleicht das Ausgelieferte mit der
  Datei auf dem Server.
- **`App\Support\BimiLogo` ist die EINE Quelle der Regeln** (Groesse,
  tiny-ps, quadratische viewBox, absolute Pixelmasse, verbotene Elemente,
  Verweise nach draussen). Pruefbefehl UND Waechter-Test lesen sie.
  Der Test ist kein Schmuck: das Zertifikat wird auf GENAU DIESE Datei
  ausgestellt - wer sie spaeter durch einen beliebigen Grafikprogramm-Export
  ersetzt, macht das bezahlte Zertifikat lautlos ungueltig.
- **Versandwege geprueft (am Code, nicht geraten)**: die Anwendung hat GENAU
  EINEN Mailer, alle 21 Mailables laufen darueber, und der einzige, der die
  Absenderadresse anfasst (`SupportInquiryMail`), setzt sie ausdruecklich
  auf `mail.from.address` und den Fragesteller nur als `replyTo` - genau
  die Bauweise, die DMARC verlangt. Die Postfach-Anbindungen (Gmail-OAuth,
  Microsoft Graph, IMAP) LESEN nur und sind fuer SPF/DKIM/DMARC ohne
  Belang. Dass genau EIN DKIM-Selector existiert, bestaetigt das im DNS.
- **NICHTS AN SPF/DKIM/DMARC GEAENDERT** - und es ist auch nichts zu
  aendern. Auch der geaenderte Logo-Umfang beruehrt den Versand nicht: die
  Datei ist von keinem Programmteil und keiner Mail-Vorlage verlinkt.
- **Abnahme VOR dem Kauf (Nachtrag 22.09.2026)**: der Pruefer wurde auf
  die Regeln erweitert, an denen SVG-Exporte in der Praxis scheitern und
  die man im Browser NICHT sieht - wohlgeformtes XML (die
  Zertifizierungsstelle PARST die Datei, der Browser repariert still),
  fehlendes `xmlns`, `x`/`y` am Wurzelelement (Illustrator schreibt
  `x="0px" y="0px"` - einer der haeufigsten Ablehnungsgruende),
  `<title>` als ERSTES Kindelement und hoechstens 64 Zeichen, und CSS in
  jeder Form (`<style>`, `style=`, `class=` - SVG Tiny 1.2 kennt kein
  CSS). Jede Regel hat eine Gegenprobe im Test. Das BIMI-DNS ist
  vollstaendig abgesucht (auch `_bimi`, `bimi`, `v1._bimi`,
  `selector1._bimi`, `www`, `portal`, `.com`, TXT UND CNAME): genau EIN
  Eintrag, kein Widerspruch.
  **Zwei Punkte sind aus der Arbeitsumgebung prinzipiell nicht messbar**
  (kein HTTPS nach draussen, kein Postfach) und deshalb je ein Befehl auf
  dem Server: `bimi:pruefen` folgt bewusst KEINER Weiterleitung (eine 301
  ist ein Blocker mit Ziel - Pruefstellen folgen ihr nicht), trennt
  401/403 als "geschuetzt" und prueft die AUSGELIEFERTE Datei erneut;
  `bimi:testmail <adresse>` verschickt genau EINE echte Nachricht, denn
  die AUSRICHTUNG (DKIM `d=` gleich der Von-Domain) steht nirgends im DNS
  - sie steht nur in `Authentication-Results` beim Empfaenger. Der Befehl
  verweigert den Versand, wenn der Mailer auf `log` steht: ein
  "abgeschickt", bei dem nichts ankommt, waere die gefaehrlichste Ausgabe.
- Tests: `BimiLogoTest`.

## System-Audit 28.09.2026: drei Regeln, die daraus bleiben

Vollstaendig in `docs/AUDIT_2026-09-28_SYSTEMPRUEFUNG.md`, Befunde KI-025
bis KI-043 im Issue-Register (KI-041..043 aus den Nachpruefungen vor dem
Merge von PR #358, Teil E/F).

- **Eine Datei wird nur ueber `App\Support\InlineDatei` "angezeigt".**
  Dokumente kommen auch aus E-Mails fremder Absender und aus WhatsApp; die
  CSP gilt nur fuer HTML-Antworten. Eine SVG, die inline ausgeliefert
  wurde, lief OHNE CSP im Ursprung der Beraterwelt (KI-025). Inline nur
  PDF/JPEG/PNG/WebP/GIF, am INHALT bestimmt - nie am Dateinamen, nie an
  der Typangabe einer Plattform (die ist die Behauptung des Absenders).
  Alles andere ist ein Download.
- **Ein Zugangslink wirkt nur bis zum ersten eigenen Passwort - und
  nur, bis er widerrufen wird** (`App\Support\EinmalLink`, KI-026/041/043).
  Magic-Login und Einladungslink prueften nur Signatur und Ablauf - eine
  alte Mail blieb 90 bzw. 14 Tage ein zweiter Schluessel. Zwei Regeln:
  (1) Ausstellungszeitpunkt (`expires` minus Gueltigkeit, signiert) muss
  NACH `password_changed_at` liegen - das Feld setzt nur
  `User::setPassword()`, es steht fuer ein SELBST gewaehltes Passwort.
  (2) Der Link traegt `users.zugangslink_version` signiert als `v` und
  gilt nur bei Gleichheit. Links NUR ueber `EinmalLink::parameter()`
  ausstellen, widerrufen NUR ueber `User::zugangslinksWiderrufen()`
  (zaehlt atomar in der DB hoch - ein veraltetes Modell koennte sonst
  einen alten Stand zurueckschreiben und widerrufene Links wiederbeleben).
  Widerrufen wird bei neuer Login-Adresse (Modell-Hook, jeder
  Schreibweg), bei einem Passwort der Verwaltung
  (`User::setzeVerwaltungsPasswort()` - nie wieder `bcrypt` direkt in
  einem Controller), beim Portal-Reset und bei JEDER neuen Einladung:
  es gilt immer nur die neueste Mail. Ein Zaehler statt eines
  Zeitstempels "ungueltig ab", weil ein Sekunden-Vergleich einen Link aus
  derselben Sekunde vor dem Widerruf gelten laesst. Bestandslinks ohne
  `v` gelten bis zum ersten Widerruf an ihrem Konto. Bewusst offen: bis
  zum eigenen Passwort ist ein Magic-Link mehrfach nutzbar.
  "Einladung erneut senden" an einen Administrator ist fuer Manager
  gesperrt - dieselbe Grenze wie beim Bearbeiten, weil das Senden die
  Links des Kontos widerruft.
- **Ein Konto per ID in einer Personal-Maske braucht einen Rollenfilter.**
  `EmployeeController` lud `User::findOrFail($id)` - also auch Kunden- und
  Partnerkonten: ein Manager machte per "Speichern" aus einem Kundenkonto
  einen Manager (KI-040). `exists:users,id` allein ist fuer Zuweisungen
  (Postfach, Vertretung, Tickets) NIE genug - es muss "aktives Personal"
  heissen.
- Nebenbei: `ActivityLog.meta` nimmt jetzt Array ODER JSON-String und
  speichert immer ein JSON-Objekt (KI-036) - die ~85 alten
  `json_encode(...)`-Aufrufe sind damit unschaedlich; neue Stellen bitte
  trotzdem `ActivityLog::record()` benutzen. Die E-Signatur sperrt
  gleichzeitiges Absenden (`Cache::lock`, KI-030) und drosselt den
  Bestaetigungscode je Unterzeichner (KI-027).
- **Eine E-Mail-Adresse ist kein Absender-Nachweis** (KI-033,
  Betreiber-Entscheidung 29.09.2026). Die vier oeffentlichen Formulare
  (`/hilfe` ohne Token, `/kontakt`, `/leistungen/.../anfrage`,
  `/api/website-inquiry` - das WordPress-Formular dahinter ist ebenfalls
  oeffentlich) ordnen ueber `App\Support\FormularAbsender` zu: die Akte
  wird gefunden, der Vorgang aber als `tickets.absender_status =
  ungeprueft` gefuehrt und behaelt die Angaben des Absenders (`guest_*`).
  Solange das gilt, ist er reine TEAM-Sache: kein Portal (Liste,
  Dashboard, Detail, Antwort, Anhang), kein KI-Assistent, keine
  Kunden-Glocke; die Antwort des Teams geht wie bei Gast-Anfragen nur an
  die Formular-Adresse. Sonst schrieb ein Fremder, der die Adresse kennt,
  in das Portal des Kunden - im Namen des Kunden. Der Mitarbeiter
  "bestaetigt" (ab dann normal) oder "loest von der Akte" (Gast-Anfrage,
  nichts geloescht), beides mit Ticket-Zugriff und Bearbeiten-Recht.
  Vertrauenswuerdig sind nur Login und das Token der Willkommensmail.
  **Jede kundenseitige Ticket-Abfrage laeuft ueber
  `Ticket::kundenSichtbar()`** - ein Waechter-Test scannt Portal und
  KI-Werkzeuge; die naechste neue Abfrage ohne den Scope macht ihn rot.
  Altbestand bleibt unmarkiert (ob er per Token kam, steht nirgends).
- **Offen fuer den Betreiber** (Designfragen, bewusst nicht eigenmaechtig
  geaendert): KI-034 Abmeldung schon beim GET; KI-035 2FA-Schalter AUS
  entwertet eingerichtete zweite Faktoren.
- Tests: `InlineDateiauslieferungTest`, `EinmalLinkTest`,
  `FormularAbsenderUngeprueftTest`, `ZugangslinkWiderrufTest`, `MitarbeiterEinladungErneutSendenTest`,
  `ZweiFaktorEinrichtungUmgehungTest`,
  `MitarbeiterverwaltungNurPersonalTest`, `SignaturCodeUndGleichzeitigkeitTest`
  (prueft seit KI-030-Nachpruefung die Sperre SELBST: gehaltene Sperre ->
  nichts geschrieben; ueber Prozessgrenzen mit zwei echten PHP-Prozessen
  belegt, Bericht Teil F),
  `SuchlistenFremddatenTest`, `SprachumschalterWeiterleitungTest`,
  `RegistrierungDoppelklickTest`, `ActivityLogMetaKodierungTest`,
  `SvgSanitizerExterneVerweiseTest`, `WhatsAppChannelTest` (Zwei-Nummern-Fall).

## Kundenbeziehungen: "Beziehung festlegen" statt nur "Ehepaar" (Betreiber-Auftrag 01.10.2026)

- **Anlass**: in der Dubletten-Pruefung gab es nur "Ehepaar" und "Kein
  Duplikat". Vater und Sohn mit gleicher E-Mail, Geschwister, Nachbarn, ein
  Haushalt - all das ging als "Kein Duplikat" oder faelschlich als "Ehepaar"
  verloren. Jetzt: Knopf **"Beziehung festlegen"** mit Ehepaar, Elternteil –
  Kind, Geschwister, Sonstige Verwandte, Gleicher Haushalt, Nachbarn,
  Sonstiges (Freitext Pflicht). "Kein Duplikat" und "Pruefen &
  zusammenfuehren" sind unveraendert.
- **KEINE neue Tabelle**: `customer_relationships` war schon die Stelle, an
  der "kein Duplikat" steht, und JEDE Zeile schliesst das Paar aus der
  Dubletten-Pruefung aus (`dismissedKeySet`). Erweitert um
  `parent_customer_id` und UNIQUE (a, b, type) statt (a, b): ein Paar kann
  Geschwister UND gleicher Haushalt sein. Symmetrische Arten stehen genau
  einmal (Paar sortiert a<b), die EINZIGE gerichtete Art ist
  `elternteil_kind` - die Richtung steht ausdruecklich in
  `parent_customer_id`, das gleich a ODER b sein muss.
- **Die Richtungsregel ist KEIN CHECK-Constraint**: MySQL verbietet CHECK
  auf Spalten mit Fremdschluessel-Aktion (a/b kaskadieren, Fehler 3823).
  Durchgesetzt im `saving`-Hook des Modells (jeder Eloquent-Weg), im
  Service und im `CustomerMergeService` (DB::table-Weg - er haengt
  `parent_customer_id` beim Zusammenfuehren mit um).
- **EINE Schreibstelle je Tabelle, Gleichlauf in EINER Transaktion**:
  `CustomerRelationshipService` schreibt `customer_relationships`,
  `FamilyRelationService` schreibt `customer_family_relations`, und jeder
  ruft den anderen fuer die Gegenseite (`link(..., syncRelationship: false)`
  verhindert die Schleife). Familienarten (`FAMILY_TYPES`: ehepartner,
  elternteil_kind, geschwister, sonstige_verwandte) haben je Paar
  hoechstens EINE Zeile - die Familientabelle fuehrt eine Rolle je Paar;
  Haushalt/Nachbar/Sonstiges stehen daneben.
  Abbildung auf die Rollen (nie geraten): Kind = sohn/tochter nach dem
  Geschlecht des KINDES, unbekannt/divers -> `kind`; Elternteil =
  vater/mutter nach dem Geschlecht des ELTERNTEILS, sonst `elternteil`;
  sonstige_verwandte <-> `sonstiges`. Entfernen in "Verknuepfte Kunden"
  nimmt die Rolle mit (das Paar kann wieder als Dublette erscheinen);
  Loesen in der Registerkarte "Familie" laesst "Kein Duplikat" stehen
  (wie bisher).
- **ZWEI ZUSTAENDE OHNE ROLLE, beide gewollt**: (1) ALTBESTAND - die
  frueheren "Ehepaar"-Markierungen sind ungenau (es war die einzige
  Auswahl fuer "verwandt"); sie wurden NUR zu `ehepartner` umbenannt, ohne
  Rolle, gelten als UNBESTAETIGT (abgeleitet, keine Spalte:
  `whereUnconfirmed`) und stehen auf "Verwandte Kunden" unter dem Filter
  **"Ehepaar (unbestaetigt)"**. "Bestaetigen" oder jede Bearbeitung legt die
  Rolle an. (2) DOKUMENTEN-EINGANG (gleicher Familienname,
  Meldebestaetigung, Geburtsurkunde) schreibt `sonstige_verwandte` OHNE
  Rolle (`markRelatedUnconfirmed`) - die Rolle vergibt ein Mensch; eine
  vorhandene Familienart wird nie ueberschrieben.
- **"Kein Duplikat" verallgemeinert nichts mehr**: frueher machte es per
  `updateOrCreate` aus einem Ehepaar wieder "verwandt". Jetzt nur, wenn das
  Paar noch gar keine Beziehung hat.
- **Elternteil-Vorschlag** (`suggestParent`): der Aeltere, nur wenn BEIDE
  Geburtsdaten da sind und mind. 16 Jahre dazwischen liegen; sonst keiner.
  Die Sammelaktion kennt `elternteil_kind` nicht (Richtung ist je Paar zu
  waehlen) - auch serverseitig abgelehnt.
- **Oberflaeche**: ein Baustein `admin/partials/beziehung_festlegen`
  (`<details>`, kein Framework, Verhalten in
  `beziehung_festlegen_script` mit Nonce) fuer Dubletten-Pruefung und
  "Verwandte Kunden"; in der Kundenakte die Karte "Verknuepfte Kunden"
  (`admin/partials/linked_customers`, Anlegen per Sofort-Suche
  `admin.customers.search`, Portfolio-Scope fuer BEIDE Seiten). Die
  Unterueberschrift der Familienkarte heisst jetzt "Familie (verknuepfte
  Kundenakten)", sonst stuende "Verknuepfte Kunden" zweimal auf der Seite.
- **Nebenbefund (KI-049)**: auf der Dubletten-Seite war der Handler-Block
  seit SEC-4 syntaktisch kaputt (ein „…"-Anfuehrungszeichen hatte zwei
  JS-Zeichenketten abgeschnitten). Ein SyntaxError verwirft das GANZE
  Skript - die Sammel-Knoepfe "Ehepaar"/"Kein Duplikat" taten nichts, die
  Einzel-Rueckfragen fehlten. Jetzt `data-confirm` bzw. intakte Handler.
- **Migration** `2026_10_02_090000_beziehungsarten_an_customer_relationships`:
  spouse->ehepartner (OHNE Rolle), household->gleicher_haushalt, family->
  aus den Familienrollen abgeleitet (elternteil_kind MIT Richtung,
  geschwister ...), sonst sonstige_verwandte; Konflikt (spouse, aber Rolle
  Vater) bleibt Ehepaar und wird gezaehlt. Zaehlung je Art vorher/nachher,
  ergaenzte Zeilen und Konflikte im Log und auf der Konsole. **VOR dem
  Produktionslauf: Sicherung (`scripts/backup.sh`) und Probelauf auf einer
  Kopie (`scripts/restore.sh --pruefen` in eine Wegwerf-Datenbank, dort
  migrieren, Zaehlung pruefen).** `down()` prueft VOLLSTAENDIG vorher und
  bricht ab statt Daten zu verlieren (mehrere Arten je Paar, Nachbar/
  Sonstiges, Richtung ohne Rolle). Der Datenteil ist als
  `konvertiereDaten()`/`pruefeRueckbau()` oeffentlich - der Test prueft ihn
  ohne DDL (DDL beendet auf MySQL die Test-Transaktion).
- Tests: `KundenbeziehungenTest`; nachgezogen `CustomerRelationshipTest`,
  `CustomerFamilyRelationTest`, `MeldebestaetigungHaushaltTest`,
  `GeburtsurkundeVerknuepfungTest`, `CustomerMergeDataPreservationTest`.

## Dubletten: Familie ist keine Dublette (Betreiber-Auftrag 03.10.2026, KI-063)

- **Anlass**: Vater und Sohn (Fadi Saleh, geb. 1971 / Ahmad Yusuf
  Saleh, geb. 2002) standen nur wegen derselben E-Mail als
  "44 % · ✓ sicher" in der Liste und waren per "Alle auswaehlen" +
  "Zusammenfuehren" verschmelzbar - ein Merge LOESCHT die Akte des Sohnes.
- **Der Score sortiert, die KLASSE entscheidet**:
  `DuplicateDetectionService::classify()` ist die EINE Stelle, die Anzeige,
  "Alle sicheren zusammenfuehren", Sammel-Merge und Einzel-Merge lesen.
  `sicher` = gleicher Vor- und Nachname UND gleiches Geburtsdatum, kein
  Widerspruch. `moeglich` = kein Widerspruch, aber nichts Eindeutiges.
  `moegliche_familie` = ein Merkmal WIDERSPRICHT (`identityConflicts()`):
  abweichendes Geburtsdatum (beide gesetzt), abweichender Vorname
  (auf BEIDEN Seiten bleibt ein Namensteil uebrig; ein zusaetzlicher
  zweiter Vorname auf nur einer Seite und Tippfehler zaehlen nicht) oder
  kein gemeinsamer Namensbestandteil. Gemeinsame E-Mail, Telefon,
  Anschrift oder IBAN allein machen NIE eine sichere Dublette - genau die
  teilen Familien. Der Score kommt aus dem Import-Abgleich und gibt fuer
  ein abweichendes Geburtsdatum nur 0 Punkte, keine Sperre - deshalb darf
  ihn nichts mehr als Freigabe lesen.
- **Familie wird nie zusammengefuehrt**: ohne Prozentzahl ("44 %" liest
  sich wie "fast dieselbe Person"), ohne "Pruefen & zusammenfuehren",
  Gruende sichtbar, "Beziehung festlegen" als Weg. Der Sammel-Merge
  prueft JEDES Paar einer Gruppe, nicht nur die angeklickten Kanten -
  ueber eine Akte ohne Geburtsdatum rutschten sonst zwei Personen in
  dieselbe Gruppe. Einzel-Merge bei Widerspruch nur, wenn der Admin
  bestaetigt UND begruendet (ActivityLog `customer_merge_override`) - fuer
  den echten Erfassungsfehler (vertipptes Geburtsdatum).
- Paare mit Familienrolle (`customer_family_relations`) erscheinen nicht
  mehr als Verdachtsfall, auch ohne Gleichlauf-Zeile in
  `customer_relationships`.
- **Merge-Sperren (PR-2, 03.10.2026)**: `CustomerMergeService::
  mergeBlockers()` ist die EINE Sperrliste - Identitaets-Widersprueche
  plus "beide haben einen aktiven Portalzugang" (echte Adresse, schon
  angemeldet, nicht deaktiviert). `merge()` SELBST verweigert sich ohne
  Begruendung (`MergeBlockedException`), damit kein neuer Aufrufweg die
  Pruefung umgeht. Uebersteuert ein Admin, wird ein benutzter
  unterlegener Zugang DEAKTIVIERT, nie geloescht (KI-065).
  `customer_family_relations` wird in BEIDEN Spalten umgehaengt, ohne
  Selbst-Paar (KI-066). Sammel-Merge nur, wenn JEDES Paar einer Gruppe
  `sicher` ist und keine Sperre traegt (KI-068). KI-067
  (KI-Unterhaltung) war ein Fehlbefund - der UNIQUE auf
  `ai_conversations.customer_id` existiert seit 06.09.2026 nicht mehr.
  Tests: `MergeSperrenTest`.
- **Archiv statt Loeschen (PR-3a, 04.10.2026, KI-064)**: das Duplikat
  wird ARCHIVIERT (`customers.merged_into_id`/`archived_at`), nicht
  geloescht - bewusst KEIN SoftDeletes (zusammengefuehrt ist nicht
  geloescht). Ein GLOBALER SCOPE (`Customer::SCOPE_NICHT_ARCHIVIERT`)
  blendet Huellen ueberall aus; wer sie meint, nimmt `Customer::mitArchiv()`
  (Alias, Nummernvergabe, Loeschen, Merge). Die alte Kundennummer bleibt
  belegt und findet ueber `scopeSearch` den Hauptkunden, alte Links auf
  die Akte leiten weiter (`Customer::aufgegangenIn()`), Ketten (A in B,
  B in C) zeigen immer auf die lebende Akte. Der unterlegene Zugang wird
  STILLGELEGT, nie mehr geloescht. `customer_merges` haelt je Merge fest,
  was umgehaengt und was VERWORFEN wurde (Kollisionszeilen vollstaendig,
  Protokoll verschluesselt) - die Grundlage fuers Rueckgaengigmachen.
  Wird der Hauptkunde geloescht, gehen Huellen und stillgelegte Konten mit
  (Art. 17 DSGVO). Tests: `MergeArchivTest`.
- **Rueckgaengig + Abschluss (PR-3b, 04.10.2026, KI-064)**:
  `CustomerMergeUndoService` nimmt eine Zusammenfuehrung innerhalb von
  `CustomerMerge::RUECKGAENGIG_TAGE` (30) zurueck - nur admin, Knopf in der
  Karte "In diese Akte zusammengefuehrt" der Kundenakte. Zurueck geht NUR,
  was seither unveraendert am Hauptkunden liegt (Zeile noch dort, Feld noch
  gleich dem der Huelle); was woanders haengt oder neu entstand, bleibt
  und wird als "nicht zurueckgeholt" gezaehlt - nie geraten. Verworfene
  Kollisionszeilen kommen mit ihrer alten Kennung zurueck, ein
  Konto-Tausch wird zurueckgenommen, der stillgelegte Zugang nur dann
  wieder geoeffnet, wenn ER VORHER AKTIV war (`verlierer_war_aktiv`).
  Gesperrt, solange die Hauptakte selbst schon weiter zusammengefuehrt
  ist (erst den spaeteren Merge zuruecknehmen). Nach der Frist leert
  `kunden:zusammenfuehrungen-abschliessen` (taeglich 05:45) Protokoll und
  Stammdaten der Huelle (Datenminimierung) und anonymisiert Konten, die
  keine lebende Akte mehr benutzt - die Kundennummer bleibt als Alias.
  Tests: `MergeRueckgaengigTest`.
- **Feldwahl in der Merge-Vorschau (PR-3c, 07.10.2026, KI-094)**:
  `CustomerMergeService::abweichendeFelder()` nennt die Gruppen, in denen
  BEIDE Akten verschiedene Werte fuehren - Anschrift, Krankenkasse und
  Arbeitgeber nur als GANZES (`FELDGRUPPEN`; Strasse der einen + PLZ der
  anderen ergaebe eine Adresse, die es nicht gibt), sonst je Feld;
  Schreibweisen ("Strasse"/"Str.", "ss"/"ß") gelten als gleich. Die
  Vorschau laesst je Gruppe waehlen, Voreinstellung Hauptkunde, IBAN/
  Steuer-ID/Kassennummern maskiert. Dem Formular wird nur die WAHL
  geglaubt - welche Gruppen abweichen, ermittelt `merge(..., $feldwahl)`
  selbst neu. Eine behaltene abweichende Gruppe wird nicht mehr TEILWEISE
  aus der anderen ergaenzt (gilt auch im Sammel-Merge). Der ersetzte Wert
  steht im verschluesselten Protokoll (`uebernommen`), Rueckgaengig holt
  ihn zurueck, wenn das Feld seither unveraendert ist. Die Auswahl eines
  Duplikats per Suche laedt die Vorschau fuer genau dieses Paar.
  Tests: `MergeFeldwahlTest`.
- **Gemeinsam genutzte Kontaktdaten + Hausnummer einmal (PR-4,
  08.10.2026, KI-069/KI-095)**: eine Familien-E-Mail, ein Festnetz, das
  Konto der Eltern oder ein Mehrfamilienhaus laesst sich auf der
  Dubletten-Seite als "gemeinsam genutzt" markieren (nur admin/manager,
  wirkt systemweit) - der Wert bildet danach weder Block noch Signal
  (`DuplicateDetectionService`), ein Paar bleibt nur, wenn es ein ANDERES
  Merkmal teilt. Tabelle `geteilte_kontaktdaten` speichert NIE den Wert:
  HMAC mit dem APP_KEY (eine Telefonnummer waere als einfacher Hash in
  Sekunden erraten) plus maskierte Anzeige ("…3000", "r***@domain",
  "PLZ Ort"). Der Wert kommt aus den Akten, das Formular nennt nur Paar
  und Art. Wird der APP_KEY gewechselt, greifen die Markierungen nicht
  mehr - die Paare erscheinen wieder, verloren geht nichts. Liste mit
  "Aufheben" unten auf der Dubletten-Seite; ActivityLog
  `shared_contact_marked/_unmarked`. `App\Support\Anschrift` ist die
  EINE Regel fuer Strasse + Hausnummer: dieselbe Nummer in Strasse und
  Feld erscheint einmal, zwei VERSCHIEDENE ("Nagelshof 20" + "51")
  bleiben wie erfasst - nie raten; der Haushalts-Schluessel gleicht
  "Straße"/"Strasse"/"Str." und Umlaute an. Widersprueche listet
  `php artisan kunden:anschriften-pruefen [--alle] [--csv=datei]`
  (STRENG LESEND, Kundennummer statt Namen). Tests:
  `GeteilteKontaktdatenTest`, `tests/Unit/AnschriftTest.php`.
- **Weitere Beziehungsarten (PR-5a, 08.10.2026)**: "Eingetragene
  Lebenspartnerschaft" (`lebenspartnerschaft`, Rolle `lebenspartner`),
  "Lebensgefaehrten (nicht verheiratet)" (`lebensgefaehrten`, Rolle
  `partner`) und "Grosselternteil – Enkel" (`grosseltern_enkel`). Die
  gerichteten Arten stehen in `CustomerRelationship::DIRECTED_TYPES`;
  `parent_customer_id` nennt bei beiden die AELTERE Generation (die Spalte
  heisst historisch so). Rollen nach Geschlecht, unbekannt -> neutral
  (`enkelkind`/`grosselternteil`), wie bei Elternteil-Kind. Ein Enkel ist
  NIE abhaengig (`GRANDCHILD_ROLES` bewusst nicht in `CHILD_ROLES`) - die
  Abhaengigkeit bis 15 haengt an den Eltern. Familienkarte mit eigenen
  Gruppen Enkel/Grosseltern; "Weitere" faengt jetzt alles Uebrige, damit
  keine Rolle in keiner Gruppe steht. Der Rueckbau der Migration vom
  02.10.2026 bricht bei JEDER Art ab, die er nicht abbilden kann.
  Tests: `WeitereBeziehungsartenTest`.
- **Haushalt (PR-5b, 08.10.2026)**: `haushalte` + `haushalt_mitglieder`
  (`App\Models\Haushalt`/`HaushaltMitglied`), einzige Schreibstelle
  `App\Services\Haushalt\HaushaltService`. Eine GRUPPE von Akten, kein
  Paar und keine Rolle - jede Akte bleibt eigenstaendig, nichts wird
  kopiert. Ein Kunde gehoert hoechstens zu EINEM aktuellen Haushalt.
  Austragen LOESCHT NIE: `valid_until` = Tag des Auszugs (erster Tag NICHT
  mehr dabei, halb-offen wie die Wechsel-Kette); ein Wiedereinzug oeffnet
  dieselbe Zeile (UNIQUE haushalt_id+customer_id - die Zusammenfuehrung
  verwirft damit eine doppelte Zeile von selbst). Hauptansprechpartner
  hoechstens EINER; geht er, bleibt die Stelle LEER und die Karte warnt -
  wer nachrueckt, entscheidet ein Mensch. Beitragszahler duerfen mehrere
  sein. Karte "Haushalt" oben in der Registerkarte "Familie"
  (`admin/partials/haushalt`): Mitglieder, laufende EIGENE Vertraege des
  Haushalts samt Monatsbeitrag (Fremdvertraege nur als Anzahl), Warnung
  bei abweichenden Anschriften. Portfolio-Scope: fremde Mitglieder nur als
  ANZAHL; jede Aktion prueft jede beteiligte Akte, aufnehmen nur aus einer
  Akte DIESES Haushalts. Wer heute zusammen wohnt, erscheint nicht als
  Dublette (`HaushaltService::paarSchluessel()`); nach dem Auszug wieder.
  Die Sofort-Suche ist jetzt EIN Skript fuer jede Karte
  (`admin/partials/kundensuche_script`).
  **Bestand**: `php artisan haushalte:aus-beziehungen-bilden` (Probelauf;
  `--ausfuehren` legt an) verbindet die "Gleicher Haushalt"-Paare zu
  Gruppen (A-B + B-C = ein Haushalt), ueberspringt Gruppen mit jemandem,
  der schon einen Haushalt hat, bestimmt KEINEN Hauptansprechpartner und
  erfindet KEIN Einzugsdatum; die Beziehungen bleiben stehen.
  `--zuruecknehmen` entfernt nur Uebernahme-Haushalte, an denen seither
  niemand etwas geaendert hat. Ausgabe mit Kundennummern, nie Namen.
  Tests: `HaushaltTest`.
- **Vertragsrollen (PR-6, 08.10.2026)**: `vertrag_beteiligte`
  (`App\Models\VertragBeteiligter`), einzige Schreibstelle
  `App\Services\Vertrag\VertragBeteiligteService`. Der
  VERSICHERUNGSNEHMER bleibt `contracts.customer_id` - daran haengen
  Portfolio, Provision, Portal und jede Kennzahl, und der Dienst aendert
  ihn nie. Daneben: versicherte Personen (mehrere, der VN darf selbst
  dazugehoeren), ein ABWEICHENDER Beitragszahler (hoechstens einer, nie
  der VN - ohne Eintrag zahlt der VN; ihn einzutragen waere eine zweite
  Quelle fuer dieselbe Aussage) und Beguenstigte (Anteil optional, nur
  dort, Summe nie ueber 100 %; Pruefung unter Sperre der Vertragszeile).
  Eine Person braucht KEINE eigene Akte (Kind in der Krankenversicherung):
  `customer_id` nullbar + nullOnDelete, `name` ist die Kopie, die bleibt.
  Jede Aenderung: Version History (`beteiligte_<rolle>`) + ActivityLog
  `contract_party_added/_removed` (dort nur Kennungen). Der Verlauftext
  nennt bewusst KEINE Kundennummer - er ist fuer jeden lesbar, der den
  Vertrag oeffnet. Portfolio: Zugriff auf den VN UND die verknuepfte
  Akte; eine Akte ausserhalb des Bestands erscheint ohne Link und
  Nummer. Karte "Personen am Vertrag" auf der Vertragsseite, Karte
  "Beteiligt an Vertraegen anderer Kunden" in der Kundenakte (Reiter
  Vertraege; fremde VN nur als Anzahl). Beteiligungen zaehlen NIE zu den
  eigenen Vertraegen, in die Beitragsuebersicht oder ins Portal - das
  Portal je Person ist PR-7. Die Zusammenfuehrung haengt
  `vertrag_beteiligte.customer_id` generisch um (UNIQUE verwirft eine
  doppelte Zeile, protokolliert). Tests: `VertragBeteiligteTest`.
- **Freigegebener Fahrplan, NOCH NICHT gebaut** (je ein PR): PR-7 Portal je
  Person, Kinderzugang ab 16, Elternzugriff Standard AUS, endet mit 18;
  PR-8 Lebensereignisse. Altersgrenzen getrennt und einstellbar - seit
  07.10.2026 GEBAUT als `App\Support\FamilienAlter` (Erinnerung 15,
  Selbststaendigkeit = eigene Nummer/Vertrag/Portal 16; die Konstante
  `Customer::DEPENDENT_AGE` gibt es nicht mehr), siehe "Kinder unter 16".
- Tests: `DublettenFamilieTest`; nachgezogen `DuplicateBulkMergeTest`.

## Kinder unter 16: keine eigene Kundennummer (Betreiber-Auftrag 07.10.2026, KI-096)

- **Anlass**: die Tochter "Lina Haddad" war als Kind verknuepft und trug
  trotzdem eine eigene Kundennummer (2600981). Ursache: KEIN Anlageweg
  fragte das Alter. Die Nummer wurde in jedem Aufrufer vorab gezogen
  (`CustomerAutoCreationService`, Admin-Formular, Registrierung, Lexoffice);
  der wahrscheinlichste Weg ist "👪 N Kunden anlegen" im Dokumenten-Eingang
  (Gesundheitskarten / Antrag auf Familienversicherung) - er legt JE PERSON
  eine Akte an, Kinder eingeschlossen. Welcher Weg es bei Lina war, zeigt
  `kunden:kinder-pruefen` (Herkunft aus dem ActivityLog).
- **Regel** (beide Alter sind EINSTELLUNGEN, `App\Support\FamilienAlter`,
  Einstellungen -> "Familie / Kinder", Standard 15/16, die Erinnerung liegt
  immer VOR der Selbststaendigkeit): unter 16 keine Kundennummer, kein
  Vertrag, kein Portal; das Kind ist abhaengiges Familienmitglied unter dem
  VATER, ist keiner verknuepft der MUTTER (`familyGuardians()` sortiert
  danach). Mit 15 Erinnerung an das Team, ab 16 vergibt das TEAM die Nummer
  ("Kundennummer vergeben", `AbhaengigesKindService::kundennummerVergeben`)
  - die Familienbeziehung bleibt.
- **DIE AKTE BLEIBT, NUR DIE NUMMER FEHLT**: `customers.customer_number` ist
  nullbar. Name, Geburtsdatum, Krankenkasse, Dokumente des Kindes haengen
  weiter an SEINER Akte (eine Kopie in die Vaterakte wuerde Gesundheits-
  und Ausweisdaten zweier Menschen vermischen); sichtbar ist sie in der
  Registerkarte "Familie" des Vaters. Bewusst NICHT `customer_family`
  (Personen ohne Akte): dort haetten Dokumente und Krankenkassendaten
  keinen Platz, und mit 16 waere ein Umzug in eine neue Akte noetig.
- **EINE Stelle fuer jeden Anlageweg**: der `creating`-Hook am `Customer`
  leert die Nummer, wenn das Geburtsdatum unter 16 liegt. Ohne Geburtsdatum
  zaehlt das ausdrueckliche Merkmal `als_kind` (Antrag auf
  Familienversicherung, Rolle "Kind"). Die Selbstregistrierung lehnt Kinder
  ab (sonst entstuende beim Bestaetigen ein Login ohne Nummer).
- **Sperre fuer Geschaeft**: `Customer::eigenstaendigkeitsSperre()` (unter
  16 ODER keine Nummer). Der `saving`-Hook am `Contract` wirft
  `AbhaengigerKundeException` - jeder Anlageweg, auch der Umzug eines
  Vertrags per `customer_id`; Vertragsformular und Dokumenten-Eingang
  pruefen vorher selbst (Meldung bzw. kein Vertrag, Dokument bleibt
  zugeordnet). `PortalAccessService` laedt nicht ein. Rechnungen laufen
  ueber Lexoffice und haengen an keiner Akte. Bestehende Vertraege an
  einer Kinderakte werden NICHT angefasst (bearbeitbar, aber kein neuer).
- **Erinnerung** `familie:portal-vorbereitung-erinnern` (taeglich 05:35):
  Aufgabe "Das abhaengige Familienmitglied X ist 15 - Portal und eigenes
  Konto vorbereiten" an der Akte des VATERS (dort in der Kundenakte und in
  der Aufgabenliste des Betreuers), Glocke, Vermerk in beiden Akten; genau
  einmal je Kind (`customers.portal_vorbereitung_erinnert_at`).
- **Zu Unrecht vergebene Nummern** wandern nach `archivierte_kundennummern`
  (nie geloescht, nie neu vergeben - der Generator zaehlt sie mit; die
  Suche nach der alten Nummer findet das Kind). Bestand: ERST
  `php artisan kunden:kinder-pruefen [--csv=datei]` (STRENG LESEND, nennt
  Herkunft, Eltern, verknuepfte Daten, Portal und "BLOCKIERT"), dann je
  Kind `kunden:kind-umstellen <nummer> [--elternteil=<nummer>]` - ohne
  `--ausfuehren` ein Probelauf. Haengen Vertraege, Provisionen oder
  Signaturen an der Akte, verweigert der Befehl IMMER: das entscheidet der
  Betreiber. Der Portalzugang des Kindes wird stillgelegt, nicht geloescht.
- Tests: `AbhaengigeKinderTest` (23 Faelle); nachgezogen
  `CustomerFamilyRelationTest`.

## Bedienelemente: Auswahl, Popover, Datum, Feldfehler (Betreiber-Auftrag 09.10.2026)

Vollstaendig in `docs/BEDIENUNG_UX_2026-10-09.md` (inkl. Bericht zu den
automatisch erzeugten Aufgaben, Pflichtfeld-Liste und offenen Punkten).
Regel: diese Dinge werden NUR mit den zentralen Bausteinen gebaut - keine
neue Seitenfassung derselben Idee.

- **Checkbox/Radio** (`resources/css/bedienung.css`): `.field input` schliesst
  sie aus (`:where(:not([type=checkbox],[type=radio]))` - Spezifitaet bleibt
  (0,1,1)). Vorher: grauer Balken ueber die ganze Breite, und der
  `background`-Kurzwert loeschte die Fuellung - man sah nicht, ob angehakt.
  Grundregeln stehen in `:where()` (Spezifitaet 0): jedes style-Attribut
  und jede Seitenregel gewinnt weiter; sie schlagen trotzdem das
  forms-Plugin, weil Tailwind 4 dieses in einen Cascade-Layer legt.
  Bausteine: `.wahl` (Zeile/Karte, gruen wenn gewaehlt), `.segment`
  (Ja/Nein, z. B. Router - der Server liest weiter `boolean()`),
  `.schalter` (Toggle).
- **Popover** (`ui.js` Abschnitt 7): offene `details[data-pop]`, `.pop`,
  `.bz-pick` und `[data-menu-panel]` stehen `position:fixed` am Ausloeser,
  in der Hoehe auf den freien Platz begrenzt - kein `overflow:hidden`
  schneidet sie mehr ab ("Beziehung festlegen" war in der Dubletten-Karte
  abgeschnitten, Speichern unerreichbar). `data-pop="dialog"` = mittiger
  Dialog (`.pop-kopf`/`.pop-inhalt`/`.pop-aktionen`, max 80vh, Aktionen
  immer sichtbar); die Abdunkelung ist `summary::before` - ein Klick darauf
  schliesst das `<details>` von selbst. Esc schliesst, `data-pop-schliessen`
  ist der Abbrechen-Knopf.
- **Datum TT.MM.JJJJ** (`resources/js/datum.js`, Logik DOM-frei in
  `datum-logik.js`, `npm run test:js` in CI): jedes `<input type="date">`
  bekommt ein Textfeld mit Maske davor. Das ORIGINAL bleibt das
  Formularfeld (Name, id, ISO-Wert) und der Kalender (`showPicker()`).
  Darum musste keine der ~70 Stellen angefasst werden und das
  Speicherformat bleibt ISO. Skripte, die `orig.value` setzen ("Heute",
  Ablauf-Automatik), aktualisieren die Anzeige ueber einen
  instanzeigenen value-Setter mit. `required` wandert auf die Anzeige
  (ein verborgenes Pflichtfeld blockiert das Absenden STILL - "invalid
  form control is not focusable"). Zweistellige Jahre: bis +20 Jahre =
  20xx; bei Geburtsdatum (`birth`/`geburt` im Namen oder
  `data-datum-vergangenheit`) nie Zukunft. Opt-out `data-datum-nativ`.
  Ohne JavaScript bleibt das native Feld.
- **Fehler am Feld**: Layouts legen `$errors` als JSON ab
  (`partials/feldfehler`, `type="application/json"`, `@json` maskiert);
  `ui.js` Abschnitt 8 markiert das Feld, schreibt den Text darunter und
  springt zum ersten. Die Sammelliste oben bleibt.
- **Ungespeicherte Aenderungen**: `form[data-aenderungen-warnen]` - bewusst
  OPT-IN (Filter-/Statusformulare senden sich per `form.submit()` selbst,
  ohne submit-Ereignis; global gaebe es dort Fehlalarme). Hinweis
  `[data-ungespeichert-hinweis]` in der sticky `.aktionsleiste`.
- **Vertragsherkunft aendern**: Speichern ist gesperrt, bis die
  Bestaetigung angehakt ist, und der Grund steht neben dem Knopf.
  Vorher kam die Ablehnung GANZ OBEN zurueck - unten am Knopf sah es aus,
  als passiere nichts. Der Server prueft unveraendert selbst.
- **Aufgaben: Sammelaktionen** (`TaskController::bulk`/`bulkUndo`):
  Auswahl oder ALLE Treffer des Filters - ueber `filterQuery()`, dieselbe
  Abfrage wie die Liste (zwei Fassungen liefen auseinander). Rechte als
  BEDINGUNG in der Abfrage (wie `authorizeTask`): eine fremde ID wird nicht
  abgelehnt, sondern nicht getroffen. Wenige Abfragen statt einer je
  Aufgabe - deshalb bildet `sammelAusfuehren()` den saving-Hook von `Task`
  AUSDRUECKLICH nach (erledigt => `completed_at`, geplante Auto-Mail
  `skipped`). Beim Verschieben die kuenftigen Faelligkeiten ZUERST lesen,
  sonst laufen die eben verschobenen ueberfaelligen ein zweites Mal mit.
  Bestaetigung bei Loeschen und ab 50; Rueckgaengig 15 Minuten (Stand im
  Cache, nur fuer den Ausloeser, einmal). Das Status-Feld heisst
  `neuer_status`, weil `status` ein Filter ist, der mitreist.
  Nebenbei: `?tab=<unbekannt>` zeigte frueher ALLE Aufgaben (KI-099).
- **Geburtsort ist optional** (Beraterwelt + Portal, `nullable`); die
  Spalte war schon nullable. Andere oft unbekannte Pflichtfelder
  (Nationalitaet, Hausnummer im Portal) stehen zur Entscheidung im Doku.
- **Raster**: `.grid-2 > *, .grid-3 > * { min-width: 0 }` - `1fr` ist
  `minmax(auto,1fr)`, ein Diagramm drueckte die Spalte ueber den Rand.
- Tests: `AufgabenSammelaktionTest`, `GeburtsortOptionalTest`,
  `tests/js/datum-logik.test.js`.

## System-Audit 12.11.2026: Links in Mails folgen nie dem Host-Header

- **KI-103 (HIGH, behoben)**: `route()` nimmt den Host der laufenden
  Anfrage. `POST /forgot-password` mit fremdem `Host:` verschickte eine
  echte Mail, deren Reset-Link samt Token auf den fremden Host zeigte.
  **Regel**: Links in Mails, die ein NICHT angemeldeter Besucher ausloesen
  kann (Passwort vergessen, Registrierung bestaetigen), nur ueber
  `App\Support\VertrauterHost::route()`. Eigener Host -> unveraendert,
  sonst feste Basis aus `portal_url`/`admin_url`. Bewusst KEIN
  `trustHosts`: ein vergessener eigener Host waere ein Totalausfall.
  Betreiber zusaetzlich: nginx-Standard-vHost, der unbekannte Hosts abweist.
- **KI-104**: JEDER Weg, der einen 2FA-Code annimmt, haengt an der Bremse
  `2fa:<id>|<ip>` - jetzt auch "Ersatzcodes erneuern".
- **KI-105**: HTML unter `/admin`, `/portal`, `/partner` traegt
  `Cache-Control: no-store` (Zurueck-Taste nach dem Abmelden).
- Offen: KI-106 (CI-Actions per Commit-SHA pinnen), KI-107.
- Tests: `Security/HostHeaderVergiftungTest`,
  `ZweiFaktorEinrichtungUmgehungTest`, `ContentSecurityPolicyTest`.

## Kundenportal GESPERRT + Gast-Chat (Betreiber-Vorgabe 20.11.2026, KI-119)

- **Warum**: Dienstly24 haelt KEINE Erlaubnis nach Paragraph 34d GewO
  (siehe "ROLLE TIPPGEBER"). Kunden duerfen deshalb keinen Portalzugang
  haben. Kontakt bleibt moeglich - ohne Anmeldung.
- **EIN Schalter**: `CUSTOMER_PORTAL_ENABLED` (`config/portal.php`),
  **Voreinstellung AUS**. `true` stellt das bisherige Verhalten
  vollstaendig wieder her. Abfrage NUR ueber `App\Support\Kundenportal`
  (`aktiv()`/`gesperrt()`, Kontaktwege: WhatsApp `CUSTOMER_PORTAL_WHATSAPP`
  sonst `website.whatsapp`, nur Ziffern; Chat-Basis
  `CUSTOMER_CHAT_BASE_URL` sonst `portal_url`).
- **SERVERSEITIG** (`KundenportalSperre`, Web-Gruppe, in der
  Prioritaetsliste VOR `auth` - sonst leitete `auth` einen Gast still zur
  Anmeldung um): beendet jede Kundensitzung (abmelden, Sitzung verwerfen,
  "angemeldet bleiben" vergessen - geloescht wird nichts), sperrt
  `/portal*`, `/magic-login/*`, `/register*`, auf dem PORTAL-Host auch
  `/`, `/login`, `/forgot-password*`, und Passwort-/Einladungslinks eines
  KUNDENKONTOS (am Konto erkannt, nicht am Host - das Personal braucht
  dieselben Wege). Seiten -> `errors/portal-gesperrt` (503, `no-store`),
  JSON -> 503. **Nachlauf**: meldet sich in einer Anfrage doch ein Kunde
  an (Anmeldeformular auf dem Admin-Host, ein kuenftiger Weg), wird er
  sofort wieder abgemeldet - die Rueckfallebene fuer jeden Weg, den die
  Liste nicht kennt. Ein Gast auf dem Admin-Host landet bei der Anmeldung
  (`HomeController`).
- **Keine Mail mit Portal-Zugang**: `PortalAccessService` (Einladung,
  Reset-Link, Portal-Reset) lehnt mit Meldung ab, `autoInvite` und
  `portal:send-invitations` tun nichts, die 09:00-Erinnerung "bitte
  einloggen" laeuft leer; "Passwort vergessen" verschickt an Kundenkonten
  nichts (gleiche Antwort, keine Enumeration). Erinnerungs-JOBS
  (Wechsel, E-Scooter, Schutzbrief, Dokumente) laufen unveraendert.
- **Mails statt Portal-Link**: `ticket_reply`, `document_request`,
  `customer_message` tragen bei Sperre den TEXT in der Mail (sie ist der
  einzige Weg, ihn zu lesen) und den Baustein `emails/_kontaktwege`
  (tabellenbasierte Knoepfe Chat + WhatsApp, Telefon). Website-Kopf/-Fuss,
  Leistungsseiten, `legal/page`, `support/*`: Chat statt Login.
- **Gast-Chat `/chat`** (`WebChatController`, Kanal `webchat` /
  `WebChatAdapter`, Migration `2026_11_20_120000_webchat_kanal`): Name +
  Telefon ODER E-Mail + Einwilligung, Unterhaltung haengt an einer
  Zufallskennung der SERVER-Sitzung, landet im Postfach. Die Gastangaben
  sind UNGEPRUEFT und stehen nur als interne Notiz da - sie gehen NIE in
  den Kundenabgleich (sonst uebernaehme ein Fremder mit einer fremden
  Nummer die Akte, und der KI-Assistent antwortete mit Kundendaten; ohne
  Kundenakte antwortet er nie). `?ref=` (`ChatReferenz`: verschluesselt,
  Zweck `chat`, 30 Tage) erzeugt NUR eine interne Notiz "kam ueber Link an
  Kunde X / Vertrag Y" - keine Zuordnung, keine Daten fuer den Besucher,
  kein Portal. Gedrosselt je IP (8/min) und je Sitzung (20/10 min);
  Honeypot + `SpamFilter`. Fehler antworten immer als JSON (die App
  rendert JSON-Fehler sonst nur unter `api/*`). Antworten sieht der Gast,
  solange seine Sitzung lebt; danach meldet sich das Team ueber die
  angegebene Nummer/Adresse.
- **Protokoll** Kanal `portal_sperre` (`storage/logs/portal-sperre-*.log`,
  30 Tage): Grund, Methode, Pfad OHNE Query, Route, Konto-ID - keine IP,
  keine Formulardaten.
- Die Testsuite laeuft mit Schalter AN (`phpunit.xml`) und belegt so
  "unveraendert"; `KundenportalSperreTest` prueft die Sperre (u.a. JEDE
  `portal*`-Route einzeln) und den Schalter AN.

## Vertrags-Erinnerungen im Tippgeber-Rahmen (Betreiber-Vorgabe 20.11.2026, KI-120)

- **Rolle**: Erinnerungen erinnern, nennen die Wechselmoeglichkeit und
  bieten Kontakt zu einem zugelassenen Partner an - NIE beraten,
  empfehlen, vermitteln oder Ersparnis versprechen.
  `VertragsErinnerungTest` prueft die freigegebenen Texte auf verbotene
  Woerter.
- **EINE Fristregel** `App\Support\Kuendigungsfrist::eingangBis()`:
  (Verlaengerungstag - 1 Tag) minus Kuendigungsfrist, ohne Monatsueberlauf
  (01.01.2027 -> 30.11.2026; 31.03.2028 -> 29.02.2028). Frist je Sparte
  als Standard in `ErinnerungsSparte` (Kfz 1 Monat) - kein Feld am Vertrag.
  Vorher galt "Ende minus 1 Monat": am 01.12. ging noch eine
  "jetzt wechseln"-Mail raus, obwohl die Frist am 30.11. ablief.
- **Vorlagen** (`App\Services\Erinnerung\VertragsErinnerung`): A = Frist
  offen, B = Frist abgelaufen und Verlaengerung noch nicht erreicht, ab
  Verlaengerung nichts. B NUR fuer Vertraege OHNE bisherige Erinnerung in
  der Periode - wer A bekam, bekommt nichts mehr. Texte DE + AR
  (Hocharabisch) an EINER Stelle (`ErinnerungsTexte`), HTML und Klartext
  lesen beide daraus. Sprache = `customers.preferred_lang`. Anrede
  `ErinnerungsAnrede` (Herr/Frau Nachname, sonst voller Name, sonst nur
  "Guten Tag,"). Leere Zeilen (z.B. Vertragsnummer) erscheinen nie.
- **Kontaktwege**: Chat-Link mit `ChatReferenz` (30 Tage, nur interne
  Notiz), WhatsApp mit vorbefuelltem Text und KURZREFERENZ
  (`contract_switch_reminders.kurzreferenz`, "R-XXXXXX", nie die
  Vertragsnummer). Nennt jemand die Kurzreferenz in einer eingehenden
  Nachricht, schreibt `KurzreferenzNotieren` eine INTERNE Notiz - nie eine
  automatische Kundenzuordnung. Abmeldung im Fuss + List-Unsubscribe-Header.
- **Job-Schalter je Sparte** `ERINNERUNG_SPARTEN_AKTIV` (Standard `kfz`)
  UND freigegebene Vorlage (`ErinnerungsSparte::versandbereit`). Strom,
  Gas, Internet, GKV sind PAUSIERT; Entwuerfe zur Vorlage
  `docs/ERINNERUNG_TEXTENTWUERFE.md` (dort auch, wie eine Sparte
  eingesteckt wird). `ContractSwitchMail` (alter Text) wird nicht mehr
  verschickt.
- Der Abwesenheitshinweis (WhatsApp/Chat) traegt den Tippgeber-Hinweis
  (`AssistantTexts::mitTippgeberHinweis`, auch an eigenen Texten, nie
  doppelt).
- Kollidierende Texte an anderen Stellen (Website, Seeder, KI-Prompts):
  Rohliste `docs/TIPPGEBER_TEXTKONFLIKTE.md` - Umbau in PR 3.
- Tests: `VertragsErinnerungTest`, `tests/Unit/KuendigungsfristTest.php`,
  nachgezogen `EmailMarketingImprovementsTest`, `HealthContractExtractionTest`.

## Kein Beratungs-/Makler-Wortlaut (Betreiber-Vorgabe 20.11.2026, KI-121)

- **Regel**: Dienstly24 ist Tippgeber (keine Erlaubnis nach Paragraph 34d
  GewO). KEIN Kundentext (Website DE+AR inkl. Titel/Meta, Leistungsseiten,
  Mails, KI-Prompts, Schema) darf sagen oder nahelegen, dass Dienstly24
  beraet, Versicherungen vergleicht, empfiehlt, Angebote macht oder Makler
  ist. Erlaubt: "Service- und Kontaktplattform", "Kontakt zu unserem
  zugelassenen Partner herstellen", allgemeine Produktinfo. Jede Seite mit
  Versicherungsbezug nennt "kein Versicherungsvermittler".
- **Waechter** `TippgeberTexteTest`: rendert jede oeffentliche Seite (DE+AR,
  alle Leistungsseiten) und prueft den SICHTBAREN Text plus Titel/Meta
  gegen `ServiceSeitenTexte::VERBOTEN`. Rechtsseiten (Impressum,
  Erstinformation, Datenschutz, AGB) sind ausgenommen - dort steht
  ausdruecklich, dass Beratung und Vermittlung AUSSCHLIESSLICH der Partner
  uebernimmt; genau diese Klarstellung ist der Schutz.
- **Leistungsseiten liegen in der DB** (im Admin pflegbar). Deshalb KEIN
  Ueberschreiben ganzer Felder, sondern die Ersetzungsliste
  `App\Support\Tippgeber\ServiceSeitenTexte` (bekannte Saetze alt -> neu),
  dieselbe Liste im Seeder (`ServicePageSeeder::neutral()`) und in der
  Daten-Migration `2026_11_20_140000_...` (ruft
  `website:tippgeber-texte --schreiben`; ohne Schalter Probelauf). Vorher
  Sicherung nach `storage/app/private/backups/`. Selbst geschriebener Text
  bleibt stehen und wird im Deploy-Log als Rest-Fund gemeldet - dann im
  Admin anpassen. Aus Leistungsseiten uebernommene KI-Wissensbasis-
  Eintraege (`source_key servicepage:*`) werden mit umgestellt. Neuer Text
  im Admin: das Wort "Beratung" vermeiden.
- **Adressen**: `/versicherungsmakler-hamburg` -> 301 `/dienstly24-hamburg`
  (`WebsiteController::ALT_HAMBURG_SLUG`), `/leistungen/versicherungsmakler`
  -> 301 `/leistungen/so-arbeiten-wir` (`ServicePageController::ALTE_SLUGS`,
  auch `/ar/`). Schema: `StructuredData::unternehmen()` = `LocalBusiness`,
  nie `InsuranceAgency`.
- **Bewusst entfernt**: Maklerpool-/Vergleichsplattform-Abschnitt der
  Startseite und zwei Kundenzitate mit Beratungsbezug (ein Zitat wird nie
  umformuliert). "Ihr Berater" in Mails/Glocke heisst jetzt "Ihr
  Dienstly24-Team". Beide KI-Prompts tragen die TIPPGEBER-REGEL
  (Versicherung: nie beraten/empfehlen/anbieten, an das Team uebergeben).
- **Die STATISCHE Uebergangs-Site** (`website/*.html`, bis zum DNS-Umzug
  live auf dienstly24.de, Upload von Hand) trug den alten Wortlaut weiter,
  waehrend die App schon umgestellt war (Nachtrag 20.11.2026): dieselben
  Aenderungen dort, "Login"/"Kundenportal" -> Chat, AGB/Widerruf ohne
  "Beratung"; `TippgeberTexteTest` prueft auch diese Dateien. Wirksam
  erst, wenn der Betreiber sie hochlaedt.
- **Nicht angefasst**: Impressum, Erstinformation, Datenschutz (Pflicht-
  angaben des Partners); interne Begriffe ("Beraterwelt", Platzhalter
  `{{berater}}` in Mitarbeiter-Vorlagen).

## Facebook-Empfehlungen auf der Startseite (Betreiber-Wunsch 21.11.2026)

- **Weg**: `facebook:bewertungen-holen` (taeglich 04:50, Knopf im Admin)
  holt `/{page-id}/ratings` mit dem Seiten-Token (`MetaGraphClient`,
  Token im Header) nach `facebook_bewertungen`. Die Website liest NUR die
  Datenbank und den Cache (`App\Support\FacebookEmpfehlung`) - der
  Browser des Besuchers spricht nie mit Facebook (Test). Voraussetzung:
  Berechtigung `pages_read_user_content`; fehlt sie, uebersetzt
  `FacebookBewertungAbruf::verstaendlich()` die Meta-Meldung, nichts wird
  als entfernt markiert. Anleitung `docs/ANLEITUNG_FACEBOOK_BEWERTUNGEN_AR.md`.
- **Nichts ohne Freigabe**: `/admin/facebook-bewertungen` (nur
  admin/manager). Sichtbar ist nur `FacebookBewertung::sichtbar()`:
  freigegeben, positiv, mit Text, bei Facebook noch vorhanden. Ein Text
  wird NIE umformuliert oder gekuerzt. Aendert der Verfasser den Text,
  faellt die Freigabe auf "neu"; loescht er ihn, setzt der Abruf
  `entfernt_at` (nur bei VOLLSTAENDIG geholter Liste).
- **Tippgeber**: "Beratung" bei Strom/Gas/Internet ist echt (Betreiber,
  21.11.2026) und darf in einer Empfehlung stehen - Hinweis "pruefen".
  Beratung + Versicherungswort sperrt die Freigabe SERVERSEITIG
  (`freigabeGesperrt()`). `TippgeberTexteTest` laeuft ohne Empfehlungen;
  freigegebene Kundenstimmen sind die einzige bewusste Ausnahme von der
  Wortliste - die Verantwortung liegt bei der Freigabe.
- **Datenschutz/UWG**: gespeichert wird nur der Kurzname ("Ahmad A.",
  Partikel ueber `PersonenName`), nie der volle Name oder die
  Facebook-Kennung der Person. Unter den Stimmen steht, dass es eine
  Auswahl von Facebook ist und nicht geprueft wird, ob Verfasser Kunden
  sind (Paragraph 5b Abs. 3 UWG). Die Gesamtzahl ("X von Y empfehlen")
  laeuft nach 7 Tagen ohne Abruf ab. Das feste Zitat "Laila M." fuellt
  nur auf, solange weniger als drei Empfehlungen freigegeben sind.
- **Automatische Freigabe** (Betreiber-Wunsch 21.11.2026 "keine Zeit,
  selbst auszuwaehlen"; `SystemSetting facebook_bewertungen_automatisch`,
  Voreinstellung AN, Schalter auf der Pruefseite): nach jedem Abruf gibt
  `FacebookBewertungAbruf::automatischFreigeben()` jede Zeile im Status
  "neu" frei, die `automatischFreigebbar()` ist - positiv, mit Text und
  OHNE JEDEN Hinweis. Beratung mit Strom/Gas/Internet-Wort ist kein
  Hinweis; Beratung ohne Bezug, jedes Versicherungswort und
  Makler/Vermittlung sind einer und bleiben unsichtbar unter "Neu".
  Abgelehnte fasst die Regel nie an. Merkmal `auto_freigegeben` trennt
  Regel und Mensch; ein geaenderter Text setzt es zurueck.
- Offen: Erwaehnung in der Datenschutzerklaerung (Rechtsseite, Anwalt).
- Tests: `FacebookBewertungenTest`.

## UI-Modernisierung der Beraterwelt (Betreiber-Auftrag 27.11.2026)

- **Verbessern, nicht umbauen**: Hintergrund bleibt warmes Beige
  (`--canvas`), keine Funktion entfernt, keine DB-Aenderung, Rechte
  unveraendert. Neue Bausteine stehen in `components.css` (Abschnitt
  "UI-Modernisierung"): `.kpi`/`x-admin.kpi` (Kennzahl-Kachel, ganze Kachel
  ist ein Link), `x-admin.symbol` (Linien-Symbole aus `NavIcons` statt
  Emoji), `.liste-zeile`, `.initialen`, `.punkt-*`, `.trend-*`,
  `.dash-raster`, `.vf-leiste` (Filterleiste, vorher je Seite neu),
  `.toast-stapel`, `th a.sortier`, `.auswahl-leiste`, `.spalten-wahl`.
- **Dashboard rechnet nicht selbst** (`App\Services\Dashboard\DashboardUebersicht`):
  jede Kachel nutzt dieselbe Abfrage wie die Liste, auf die sie fuehrt
  ("Neue Kunden (Monat)" = `DashboardAnalyticsService::liste('neukunden')`).
  Trend ohne Vergleichsbasis = "neu", nie "+100 %". **Provisionen (Monat)
  NUR bei role === 'admin'** (Betreiber-Vorgabe) - auch ein Manager mit
  `provisionen-verwalten` sieht die Kachel nicht; fuer andere wird die
  Summe gar nicht berechnet. Summe = `CommissionAnalytics::sums()` netto
  des laufenden Monats. Das Sparten-Diagramm zaehlte vorher den GESAMTEN
  Bestand ohne Portfolio-Scope (ein Mitarbeiter sah fremde Zahlen) - jetzt
  Portfolio + aktive Vertraege, EINE gruppierte Abfrage. Ein Klick auf einen
  Monatsbalken oeffnet die Berichtsliste dieses Monats.
- **Vertragsliste**: Sortierung per Link (`sort` aus Whitelist, fester
  Zweitschluessel `contracts.id`, Kunde per Unterabfrage statt Join - die
  Kennzahlen-Abfragen bleiben unberuehrt); Spaltenwahl nur im Browser
  (reine Ansicht, nie Berechtigung); Mehrfachauswahl + Export Excel/CSV
  der Auswahl oder ALLER Treffer der Ansicht (`admin.contracts.export`,
  nur admin/manager an Route UND Controller, Kennungen gegen das Portfolio,
  ActivityLog `contracts_export` ohne Namen).
- **Interessenten**: Filter Quelle/Zustaendig/Kunde, Kennzahlen als
  Filter-Links, Zuweisung (`admin.leads.assign`, nur aktives Personal; einen
  schon FREMD zugewiesenen Fall verteilt nur admin/manager neu) und "In
  Kunden umwandeln" (`admin.leads.convert`): bewusste Aktion,
  `CustomerAutoCreationService` mit Duplikatschutz - gehoert die E-Mail
  schon einem Kunden oder findet der Abgleich einen, wird NICHTS angelegt
  (Name nur, wenn im eigenen Portfolio). Der Lead bleibt als Herkunft
  (`ai_leads.customer_id`).
- **Layout**: schmale Seitenleiste (Knopf neben dem Logo, `html.nav-schmal`,
  gemerkt in localStorage, VOR dem ersten Zeichnen gesetzt; nur ab 901 px;
  Menuepunkte tragen `title` als Tooltip). Rueckmeldungen nach Aktionen
  oben rechts (`ui.js` Abschnitt 10): Erfolg verschwindet nach 6 s, Fehler
  und Warnungen bleiben bis zum Schliessen.
- Tests: `UiModernisierungTest`; `ImprovementRoundTest` prueft
  "Zuletzt geoeffnete Kunden" jetzt im eigenen Abschnitt
  (`data-zuletzt-geoeffnet`), weil das Dashboard zusaetzlich "Neueste
  Kunden" zeigt.
- **Aufgaben + Dokumenten-Eingang angeglichen (Nachtrag 27.11.2026)**:
  Kopf mit Aktionen, Kennzahl-Kacheln (Aufgaben: meine offenen / heute
  faellig / ueberfaellig / Kunden-Aufgaben - `counts.today` hat DIESELBE
  Bedingung wie der Filter `due=today`; Eingang: nicht zugeordnet /
  Vorgaenge / wird analysiert / KI-Freigabe offen - gezaehlt aus der Liste
  DIESER Seite, keine zweite Abfrage), `tab-row`, `vf-leiste`,
  `.faellig-wahl`, `.aufgabe-karte`, `.eingang-zeile`, `.vorgang-box`,
  `.ablagezone` (Hervorhebung beim Ziehen per Klasse statt Inline-Stil),
  `.tabelle-schlicht` und `.etikett-*` (bewusst NICHT `.chip` - die
  Anmeldeseite definiert `.chip` selbst). Listenbereiche ohne feste
  Hex-Farben (Waechter-Test). Texte unveraendert ("KI empfohlen – wartet
  auf Freigabe", "Überfällig · N Tg."). Tests: `EingangUndAufgabenDesignTest`.
- **Dialoge + PDF-Export (Nachtrag 28.11.2026)**: Aufgaben-Dialog
  (Anlegen/Bearbeiten), "Dokument zuordnen" und "Erkannter Text" nutzen
  die Bausteine `.dialog-hinter`/`.dialog`/`.dialog-kopf`/`.dialog-inhalt`/
  `.dialog-aktionen` (Kopf und Aktionsleiste stehen fest, nur der Inhalt
  scrollt; Telefon: von unten, Knoepfe volle Breite), dazu
  `.dialog-abschnitt`, `.dialog-meldung-*`, `.dialog-feld`, `.schnellwahl`
  (aktiv per Klasse `aktiv`, nicht per Inline-Stil). Der Hintergrund behaelt
  `d24-modal` (ESC/Klick daneben schliessen), der Kasten bewusst NICHT
  `d24-modal-box` - deren `!important`-Regeln in `responsive.css` wuerden
  Kopf und Leiste einruecken. Sichtbar geschaltet wird weiter per
  `style.display`; die Klassen setzen kein `display:none`. IDs und JS
  unveraendert. Vertragsliste: **PDF** (A4 quer) neben Excel/CSV, gleiche
  Zeilen, gleiche Rechte (admin/manager), ActivityLog `format: pdf`.
  Erzeugt von `App\Services\Pdf\TabellenPdf` OHNE Fremdpaket (Helvetica-
  Breiten aus `PdfStamper`, WinAnsi aus `PdfSyntax`): Kopf je Seite,
  "Seite x von y", zu lange Zellen mit "…" gekuerzt, Summe des
  Jahresbeitrags = Summe der gezeigten Zeilen. Ohne Referenz-Nr. (passt
  nicht auf die Seite). Test: `DialogeUndPdfExportTest`.
- **Alle uebrigen Dialoge der Beraterwelt (Nachtrag 02.12.2026)**: 17
  Formular-Dialoge (Kundenakte: Notiz, Dokument hochladen/anfordern/
  bearbeiten, Smart-Upload, Familie-Suche; Ankuendigungen, Termine,
  Tarifrechner, Team-Chat, Vorlagen, Partner anlegen/bearbeiten,
  E-Mail-Vorschau, Banner-Vorschau) nutzen `.dialog-hinter` + `.dialog`;
  ohne Kopf/Inhalt-Gliederung als `.dialog-einfach` (Innenabstand,
  `.dialog-zu-fest` oben in der Ecke, `.dialog-titel-einfach`,
  `.dialog-aktionen-einfach` klebt unten - `:has()` nimmt dann den unteren
  Innenabstand weg). IDs, `data-h-*` und JS unveraendert. Waechter-Test:
  keine Vorlage unter `views/admin` traegt mehr `d24-modal-box` oder ein
  `d24-modal` ohne `dialog-hinter`. Das Kundenportal (gesperrt) behaelt
  seine eigenen Dialoge.
- Offen: Aktivitaeten-Feed (ActivityLog-Aktionen haben keine lesbaren
  Texte).

## Familienerkennung aus Kartenstapeln (Betreiber-Meldung 04.12.2026, KI-138..KI-142)

- **Anlass**: eine DAK-Familie (Vater, Mutter, zwei Kinder) als Adobe-Scan,
  je Seite Aufenthaltstitel/Ausweis UND Gesundheitskarte. Vorher: Mutter
  als "Em Loben Cang" (verlesener DAK-Spruch "Ein Leben lang"), keine Kasse,
  Rueckseite des Vaters ungelesen, hauptversichert vorgeschlagen: der
  VIERJAEHRIGE Sohn. Dazu zwei CamScanner-Karten auf farbigem Grund, die gar
  nicht erkannt wurden.
- **Gesundheitskarte (Vorderseite)**: der Name ist die LETZTE Namenszeile VOR
  der Versichertennummer, nie die erste; Werbesprueche (auch verlesen,
  Levenshtein bis 1/3) sind nie ein Name; Rauschen am Zeilenende
  ("Lina Muster er") faellt weg. EHIC: "Jako0" = "Jakoo" (0/1 hinter
  Buchstaben).
- **Versichertennummer** `App\Support\Krankenversichertennummer`:
  Pruefziffer (Buchstabe zweistellig, Gewichte 1/2, Quersumme, mod 10);
  OCR-Reparatur hoechstens 2 Zeichen und nur, wenn die Pruefziffer GENAU
  EINE Lesart bestaetigt. Eine Nummer ohne gueltige Pruefziffer wird wie
  bisher gelesen, aber im Familienvorschlag als "bitte pruefen" markiert.
- **Kasse ueber das IK** `App\Support\KassenIk`: NUR Nummern, die auf
  echten Karten mit dem Namen standen (DAK, BIG, novitas). Unbekanntes IK =
  Kassenname von der Karte, nie geraten.
- **Mehrere Karten in einem Dokument** (`CompositeDocumentTemplateParser::
  KARTEN`): trifft ein Kartenparser, laufen die uebrigen Kartenparser auf dem
  ganzen Text UND je Seite (`\f`) - Vorder- und Rueckseite auf zwei Seiten
  erkennt der Ausweis-Parser zusammen nicht. Ergebnis in
  `data.weitere_karten`; ist es dieselbe Person (Vorname gleich und
  Familienname gleich - oder einer fehlt und das Geburtsdatum ist gleich),
  ergaenzt es NUR leere Felder der Hauptperson. MRZ-Namenszeile: 0/1 hinter
  Buchstaben = O/I ("JAK00").
- **Ersatzlesung** (`LiestErsatzfassung`, `TesseractTextExtractor::
  ersatzfassung`): Schwarz-Weiss nach dem HELLSTEN Farbkanal (Schwelle 110,
  `OCR_ERSATZ_SCHWELLE` ueber `services.ocr.ersatz_schwelle`), PSM 6. Nur wenn
  auf der normalen OCR kein Parser griff oder eine Karte ohne vollstaendigen
  Namen kam - kostet Zeit, nie Geld. Gemessen an beiden CamScanner-Scans.
- **Familienvorschlag** (`FamilyBundleService`): Personen ueber Versichertennummer
  -> Name -> Familienname + aehnlicher Vorname zusammengefuehrt, NIE bei
  widerspruechlichem Geburtsdatum oder zwei verschiedenen gueltigen
  Nummern; eine Nummer bleibt immer bei ihrer Karte. **HAUPTVERSICHERT nur
  mit BELEG** (Arbeitsvertrag, Gehaltsabrechnung, Mitgliedsbescheinigung als
  HAUPTperson des Belegs); eigene KVNR, "Erwerbstaetigkeit erlaubt" und die
  Namensreihenfolge sind KEIN Beleg. Kein oder mehrere Belegte -> null +
  Warnung, der Mitarbeiter waehlt (Absenden ohne Wahl wird abgelehnt).
  Beziehung (Ehepartner/Lebenspartner/Kind/Stiefkind/Enkel/Sonstig) und
  Status (familienversichert/Mitglied/nicht anlegen) sind GETRENNTE
  Vorschlaege; "Ehepartner" nur fuer den einzigen weiteren Erwachsenen und
  nie bei bekannt gleichem Geschlecht. Warnungen: Kind ab 16, beschaeftigtes
  Kind, fehlendes Geburtsdatum. `bestandPruefen`: Name 40 / Geburtsdatum 30 /
  Anschrift 20 (PLZ allein 10), ab 70 "moeglicherweise schon im Bestand" -
  nie automatisch zugeordnet (E-Mail traegt keine Karte, deshalb nicht
  gewertet).
- **Anlage** (`createCustomerFromDocuments`): die Akte bekommt NUR die
  Angaben der Hauptperson (Kontaktdaten bleiben); ein vorbelegter Name einer
  ANDEREN erkannten Person wird ignoriert (im Browser gefunden: die Akte
  entstand sonst auf das Kind). Alles in EINER Transaktion
  (`HealthFamilySetupService` zusaetzlich als Sicherungspunkt); verschobene
  Dokumentdateien werden bei einem Fehler zurueckgelegt.
- **Noch offen (Phase 3, eigene PRs)**: Feldstatus/Quelle je Wert fuer
  Karten, gespeicherte Mitarbeiter-Korrekturen als geprueftes Wissen,
  Bildvorverarbeitung (Schraeglage/Perspektive), weitere Dokumentarten
  (Fiktionsbescheinigung, Heiratsurkunde, Schulbescheinigung), unbekannte
  Dokumente mit Kategorievorschlag.
- Tests: `FamilienKartenErkennungTest` (anonymisierte Nachbildungen der echten
  Textebenen), `OcrErsatzlesungTest`, `KrankenversichertennummerTest`,
  `HealthFamilySwitchTest`.

## Universelle Dokumentenerkennung, Phase 3a (Betreiber-Auftrag + MASTER DEVELOPMENT SPECIFICATION 04.12.2026, KI-143..KI-145)

Plan, Fahrplan 3a-3g und Messung: `docs/UNIVERSELLE_DOKUMENTENERKENNUNG.md`.

- **Die Vorlagen-Parser bleiben die spezialisierten Module VORN**; dahinter
  liegt EINE universelle Schicht (`app/Services/Ai/Universal/`). Neuer Typ =
  ein Eintrag in `DokumentSignaturen::SIGNATUREN` (Ueberschriften,
  Fachwoerter mit Gewicht, Strukturmerkmale aus `Merkmale::finde`), kein
  Parser. Plus ein Eintrag in `Document::AI_TYPES` (sonst zwingt
  AnalyzeDocumentJob den Typ auf `sonstiges`).
- **Klassifikation nach PUNKTEN mit Sicherheit** (`UniverselleKlassifikation`):
  Ueberschrift im Kopf 8, weiter unten 3, dazu Woerter/Merkmale.
  `erkannt` ab 10 Punkten UND 4 Abstand zum Zweiten - eine Ueberschrift
  ALLEIN ist nur `vermutet`; unter 5 = `unbekannt` ("Unbekannter
  Dokumenttyp - manuelle Pruefung" + Alternativen). Gesperrte Titel werden
  nur bei Folgen EINZELNER Buchstaben zusammengezogen (sonst steckt
  "rechnung" in "Abrechnung"). Wortgrenzen sind Pflicht.
- **Universelle Felder nur BESCHRIFTET** (`UniverselleFelder`): dieselbe
  Beschriftung mit VERSCHIEDENEN Werten (Kind/Mutter/Vater) = keiner wird
  uebernommen. Textebene = `sicher`, OCR = `pruefen`; Kennungen mit
  gueltiger Pruefziffer sind `sicher` (`App\Support\Kennung`: IBAN Mod 97,
  RVNR, Steuer-ID ISO 7064; KVNR wie bisher). Mehrere IBAN = `widerspruch`.
  "Geburtsort: Aleppo; SYR" -> Ort "Aleppo"; der Code ist das Geburtsland,
  nie der Ort, und der Geburtsort wird NIE aus der Staatsangehoerigkeit
  abgeleitet. Dreibuchstaben-Codes ueber `App\Support\Laendercode`
  (Landname wie bisher in der Akte, Adjektiv verfuegbar; unbekannt = roh).
- **Umschlag `data.erkennung` an JEDEM Ergebnis** (Vorlage, universell, KI):
  typ, sicherheit, quelle (vorlage/universell/ki), alternativen, seiten
  (je Seite Typ + Rolle vorderseite/rueckseite/vorder_und_rueckseite/
  seite/folgeseite), felder (Feldstatus), layout (sha1 des
  Signatur-Vokabulars + Seitenzahl - KEINE Personendaten), hinweise,
  vorschlaege. Gesetzt in `DocumentAnalyzer::analyze()`; ein Fehler darin
  bricht die Analyse nie ab.
- **Korrekturen werden VORSCHLAEGE, nie Regeln** (`KorrekturWissen`,
  Tabelle `erkennung_korrekturen`, alte/neue Werte verschluesselt): ab 2
  gleichen Typ-Korrekturen fuer dieselbe Layout-Kennung erscheint ein
  Hinweis. Das Erfassen schluckt jeden Fehler. Die Oberflaeche dafuer
  kommt in 3b.
- **Heiratsurkunde** (`HeiratsurkundeParser`, VOR der Geburtsurkunde):
  nur die Seite mit dem Titel; Spaltenform "Ehemann | Ehefrau" (OCR mit
  EINEM Leerzeichen: Namen nur bei genau einer gueltigen Trennstelle, sonst
  gibt die Vorlage auf) oder Abschnittsform. Ehe ist BELEGT, aber nie
  automatisch "familienversichert".
- **Familie aus Urkunden** (`FamilyBundleService::beziehungen`): Heirats-
  und Geburtsurkunde belegen Ehepartner/Kind auch bei verschiedenen
  Familiennamen; `vorschlag($persons, $beziehungen)` nimmt das vor jede
  Ableitung aus Alter/Anzahl (`beziehung_beleg` nennt die Urkunde).
- **Gehaltsabrechnung**: "Abrechnung der Brutto/Netto-Bezuege" (DATEV),
  Absenderzeile mit "*" getrennt, Arbeitgeber ueber Rechtsform; ein
  ZWEISTELLIGES Geburtsjahr nur, wenn genau eine gueltige RVNR dasselbe
  TTMMJJ traegt; Kasse ueber `Krankenkassenname` (mehrere verschiedene =
  keine). SV-Nr./Steuer-ID werden weiterhin NICHT uebernommen (3c/3d).
- **Geburtsurkunde vom Foto**: "Ort, Tag und Uhrzeit der Geburt" und
  Beschriftung/Wert mit EINEM Leerzeichen.
- `documents.customer_family_id` (nullable, nullOnDelete) existiert; die
  Anlage fuellt sie ab 3b.
- **Testdaten nur synthetisch** (`tests/Fixtures/Dokumente/`: Chromium-
  Repliken + Tesseract, erfundene Namen, Pruefziffern gueltig erzeugt).
- Tests: `UniverselleErkennungTest`, `UniverselleErkennungVorlagenTest`,
  `HeiratsurkundeParserTest`.

## Universelle Dokumentenerkennung, Phase 3b - Pruefmaske des Vorgangs (04.12.2026, KI-146)

- `SmartDocumentUploadController::buildBatchMeta` liefert jetzt
  `dokumente` (je Dokument aus `data.erkennung`: Typ, Sicherheit, Seiten,
  Alternativen, Vorschlaege, Anzahl unsicherer Felder, `person_index` ueber
  `eigene_dokumente` der Person), `beziehungen` (Urkunden) und `typen`.
  Aeltere Analysen ohne Umschlag: Sicherheit `vermutet` (`unbekannt` bei
  sonstiges). Der Familienvorschlag bekommt die Beziehungen.
- `POST admin/documents/{id}/dokumenttyp` (`dokumenttyp`): Typ korrigieren
  oder bestaetigen; setzt `ai_type`, `data.erkennung.sicherheit =
  bestaetigt` (`UniversalDocumentRecognizer::BESTAETIGT`) und protokolliert
  eine ECHTE Aenderung als Korrektur. Nur Typen aus `Document::AI_TYPES`.
- Nach der Familien-Anlage: `dokumenteDenMitgliedernZuordnen` setzt
  `customer_family_id` NUR fuer Dokumente, deren HAUPTperson das Mitglied
  ist (Dokumente des Hauptversicherten bleiben an der Akte);
  `beziehungsKorrekturenErfassen` protokolliert abweichende Hauptperson/
  Beziehung. `HealthFamilySetupService::setup` liefert `mitglieder`
  (Personen-Index => customer_family.id).
- Oberflaeche: Block "Erkannte Dokumente" oben in der Pruefmaske des
  Vorgangs (`renderDokumente`, alles per textContent); im Familienabschnitt
  ein Etikett mit dem Beleg der Beziehung. Im Einzel-Modus ausgeblendet.
- `/admin/erkennung-korrekturen` (`ErkennungKorrekturController`,
  admin/manager, REIN LESEND): Zaehlungen je Art, Typ-Wechsel mit Anzahl
  und Zahl der Bauformen - NIE Feld- oder Personenwerte (Test).
  `erkennung:korrekturen-aufraeumen` taeglich 03:57 (365 Tage, min. 30).
- Test: `ErkennungVorgangTest`.

## Universelle Dokumentenerkennung, Phase 3c - CRM-Felder mit Herkunft (05.12.2026, KI-147)

- **Neue Felder** (Migration `2026_12_05_120000_kundenfelder_mit_herkunft`):
  `customers.birth_country`, `nationality_code` (ISO alpha-3),
  `health_insurance_status` (mitglied/familienversichert),
  `health_insurance_start`; `customer_family.marital_status`,
  `nationality`, `nationality_code`, `birth_country`. **Die SV-Nr. ist die
  Rentenversicherungsnummer** - sie bleibt in `pension_insurance_number`
  (verschluesselt), Beschriftung jetzt "SV-/Rentenversicherungsnr."; ein
  zweites Feld fuer dieselbe Nummer waere eine zweite Wahrheit.
- **Herkunft je Feld**: Tabelle `kunden_feldherkunft` (eine Zeile je
  Kunde/Person/Feld, `person` = '' fuer den Kunden, sonst die Mitglieds-ID -
  NULL im Unique-Index zaehlt in MySQL als verschieden). Status
  automatisch | unklar | bestaetigt | korrigiert | widerspruch, Quelle
  dokument/manuell/bestand, Dokument + Typ. Logik an EINER Stelle:
  `App\Services\Kundendaten\FeldHerkunft`.
- **Nie still**: `DocumentIntakeService::applyExtractedToCustomer` fuellt
  weiterhin NUR leere Felder; ein ABWEICHENDER Dokumentwert wird jetzt als
  `widerspruch` mit dem Wert (VERSCHLUESSELT, `abweichender_wert`)
  festgehalten statt still verworfen - die Akte bleibt unveraendert.
  `FeldHerkunft::gleich` verhindert Fehlalarme (Datumsformat, Gross/klein,
  "Syrien" = "Syrisch" = "SYR"); Telefon/Mobil nie als Widerspruch (mehrere
  Nummern sind normal); eine andere Strasse ist EIN Widerspruch `address`.
  Ein Feld, das die Erkennung als "pruefen" markiert hat (Foto, KI), wird
  `unklar` statt `automatisch`. Versicherungsbeginn nur aus der Sparte
  krankenversicherung (nie der Beginn einer Kfz-Police); KV-Status nur,
  wenn das Dokument ihn nennt. Staatsangehoerigkeits-Code ueber
  `Laendercode::code()` (Land ODER Adjektiv, nie geraten).
- **Familie aus Dokumenten**: `FamilyBundleService` legt Widersprueche
  zwischen zwei Dokumenten zusaetzlich STRUKTURIERT ab (`widersprueche`);
  `HealthFamilySetupService` uebernimmt die Staatsangehoerigkeit (MRZ-Code
  -> Land + Code) und schreibt die Herkunft je Mitgliedsfeld.
- **Entscheiden**: `POST admin/customers/{id}/feldherkunft`
  (`KundenFeldherkunftController`, `customer.feldherkunft`): `bestaetigen`
  (Akte stimmt / unklarer Wert geprueft) oder `uebernehmen` (Dokumentwert
  ersetzt den Wert, nur Felder aus `UEBERNEHMBAR_KUNDE`/`_FAMILIE` - die
  Anschrift als Block nur ueber das Formular). Familienmitglied nur des
  EIGENEN Kunden. Protokoll `kundenfeld_*` mit Feldname, nie Wert. Eine
  Aenderung im Bearbeiten-Formular setzt `korrigiert` (bzw. `bestaetigt`
  ohne Vorgeschichte) und schliesst den Widerspruch.
- **Anzeige**: Kundendaten-Karte mit Etikett je Feld, Hinweis "N Angaben
  weichen von einem Dokument ab" oben mit "Akte stimmt" / "Dokumentwert
  uebernehmen"; sensible Dokumentwerte nur verdeckt. Familienkarte: neue
  Felder, Steuer-ID und SV-Nr. VERDECKT (vorher Klartext), Etiketten; im
  Bearbeiten-Formular nur Etiketten. Formular: Geburtsland, Code, KV-Status,
  Versicherungsbeginn; je neuem Mitglied Familienstand und
  Staatsangehoerigkeit.
- Test: `KundenfelderHerkunftTest`.

## Universelle Dokumentenerkennung, Phase 3d - Arbeitgeber und Beschaeftigung (06.12.2026, KI-148)

- **Arbeitgeber ist eine EIGENE Einheit** (Migration
  `2026_12_06_120000_arbeitgeber_und_beschaeftigungen`): Tabelle
  `arbeitgeber` (Name, Rechtsform, Strasse, Hausnummer, PLZ, Ort, Land,
  Betriebsnummer, Telefon, E-Mail) und `beschaeftigungen` je Kunde
  (Eintritt, Austritt, Status aktiv/beendet/unbekannt, Personalnummer und
  Brutto VERSCHLUESSELT, Steuerklasse, Wochen-/Monatsstunden, Vertragsart,
  Taetigkeit, letzter Abrechnungsmonat JJJJ-MM, Dokument). Je Betrieb genau
  EIN Datensatz: Abgleich ueber Betriebsnummer, sonst
  `App\Support\Firmenname::schluessel()` (ohne Rechtsform, Umlaute/
  Satzzeichen egal) - bei bekannter PLZ nur mit derselben PLZ (Filialen
  gleichen Namens bleiben getrennt). Logik an EINER Stelle:
  `App\Services\Kundendaten\BeschaeftigungService`.
- **Verlauf statt Ueberschreiben**: dieselbe Abrechnung zweimal legt nichts
  doppelt an; laufende Werte (Steuerklasse, Stunden, Brutto, Monat) folgen
  der JUENGSTEN Abrechnung, eine aeltere ueberschreibt sie nie. Ein
  ARBEITGEBERWECHSEL setzt die aeltere aktive Beschaeftigung auf "beendet"
  - ein Austrittsdatum wird dabei NIE erfunden. Die Alt-Felder
  `customers.employer_name/employer_address` spiegeln die aktuelle
  Beschaeftigung, aber nur, wenn sie leer sind, derselbe Betrieb drinsteht
  oder der alte Name als beendete Beschaeftigung im Verlauf steht - ein
  fremder Eintrag wird nie still ersetzt; bei zwei aktiven (Nebenjob) wird
  nichts gespiegelt.
- **Entgeltabrechnung liefert jetzt** (`GehaltsabrechnungParser`,
  `data.beschaeftigung`): SV-Nr. -> `gesundheit.pension_number`
  (Rentenversicherungsnummer, nur wenn sie das Geburtsdatum der Abrechnung
  traegt - gelesen oder aus der DATEV-Wertzeile), Steuer-ID ->
  `person.tax_id` (nur mit gueltiger Pruefziffer, `validatedPerson`),
  Personalnummer, Steuerklasse, Eintritt/Austritt, Stunden, Monat, Brutto
  und den Arbeitgeber zerlegt. Die drei Nummern (KV, SV, Steuer-ID) stehen
  STRENG getrennt; eine Abrechnung nennt keine KV-Nummer. DATEV-Tabelle:
  Werte UNTER der Kopfzelle (`wertUnter`, Spalte in Zeichen +-3) fuer
  Eintritt/Austritt/Std.; "17700" = 177,00 Std.; die Wertzeile
  "Personal-Nr. Geburtsdatum StKl" wird der REIHE nach gelesen (Werte stehen
  NICHT unter ihren Kopfzellen) und nur, wenn ihr Datum das Geburtsdatum
  ist; Ki.Frbtr./Konfession bleiben leer (nicht sicher zuordenbar).
  "Gesamt-Brutto"/"Netto-Verdienst" mit dem Betrag in der Folgezeile.
- **Uebernahme**: neue Gruppen `tax_id` und `beschaeftigung` in
  `applyExtractedToCustomer` (alle vier Zuordnungswege im
  `SmartDocumentUploadController`), Herkunft der Steuer-ID ueber
  `FeldHerkunft`. `mergeExtractions` nimmt die Beschaeftigung als BLOCK aus
  der Abrechnung mit dem juengsten Monat (feldweise gemischt stuende der
  Eintritt des einen Arbeitgebers am anderen). Pruefmaske: "Steuer-ID"
  (verdeckt), "Beschaeftigung", "SV-Nr." statt "Renten-Nr.".
- **Kundenakte**: Karte "Beschaeftigung / Arbeitgeber" in der Uebersicht
  (`admin/partials/beschaeftigung`, Formular `beschaeftigung_formular`) mit
  Verlauf, Dokument-Link, Bearbeiten und "Beschaeftigung hinzufuegen";
  Routen `POST admin/customers/{id}/beschaeftigungen[/{beschaeftigung}]`
  (`BeschaeftigungController`). Bewusst KEIN Loeschen - der Verlauf ist die
  Historie. Eine Beschaeftigung eines fremden Kunden ergibt 404.
- **Grenzen**: Der KI-Prompt liest Steuer-ID/SV-Nr./Beschaeftigung noch
  nicht (3g); der Arbeitsvertrag fuellt noch keinen Beschaeftigungsblock;
  Vertragsart (Vollzeit/Midijob ...) wird aus der Abrechnung nicht
  abgeleitet. Test: `BeschaeftigungArbeitgeberTest`.

## GKV-Modul Phase 1 (Betreiber-Entscheidungen 04.12.2026)

Bestandsaufnahme + Abgleich mit der Master-Spezifikation:
`docs/GKV_MODUL_BESTANDSAUFNAHME.md`. Grundsatz: das Modul ist ein ANBAU -
keine zweite Kunden-, Dokument-, Mail- oder Provisionstabelle.

- **KI-001 behoben (Blocker)**: `users.can_see_all_customers` Standard
  `false`, bei allen Konten ausser `admin` auf 0 gesetzt (Sicherung der
  betroffenen Konten vorher unter `storage/app/private/backups/
  ki001-sichtbarkeit-*.json`). `manager` sieht weiterhin alles - ueber die
  ROLLE, nicht das Flag.
- **Tabellen**: `gkv_krankenkassen` (Universal-Engine: alles Kassen-
  spezifische in `config` JSON, `zustaendig_user_id` = Queue),
  `gkv_tarife`, `gkv_vermittlernummern`, `gkv_antraege`,
  `gkv_antrag_verlauf` + `gkv_antrag_zuweisungen` (append-only),
  `kunden_zugriffslog` (append-only). Startkassen KKH, VIACTIV, DAK, novitas
  sind INAKTIV und ohne Kontaktdaten angelegt (keine erfundenen Daten) - der
  Admin pflegt Antrag-E-Mail und Vermittler-IDs und schaltet sie dann aktiv.
- **Vermittler-ID** (ABGELOEST 05.12.2026 - siehe "GKV-Zentrale": jetzt
  genau EINE Firmen-ID je Kasse, keine Konfiguration mehr). Stand 04.12.:
  (`VermittlerIdResolver`): eigene aktive Nummer des
  Nutzers (Partner: `vermittler`, Personal: `mitarbeiter`) > aktive
  Firmennummer der Kasse > `config('dienstly24.vermittler_id_default')`
  (`GKV_VERMITTLER_ID_DEFAULT`) > Fehler, KEIN Antrag. Der Wert wird in
  `vermittler_id_used` EINGEFROREN (Modell-Guard). ID-Wechsel (z.B. nach
  Erlaubnis Paragraph 34d) = nur Config/Firmennummer aendern.
  **Rechtlicher Stand**: die heute genutzte Vermittler-ID gehoert nicht
  Dienstly24, die Erlaubnis wird erworben (Betreiber 04.12.2026); der
  Abschnitt ROLLE TIPPGEBER gilt bis dahin unveraendert fuer alle Texte.
- **Lebenszyklus** (`GkvAntrag::UEBERGAENGE`): entwurf -> bereit ->
  in_pruefung -> genehmigt (setzt `approved_by`) -> versendet ->
  bestaetigt -> abgeschlossen; in_pruefung -> entwurf;
  genehmigt <-> versand_fehlgeschlagen; versendet -> abgelehnt.
  `zurueckgezogen` nur admin, aus jedem Nicht-Endzustand. abgelehnt und
  zurueckgezogen verlangen eine Begruendung (Service-Pruefung).
- **EIN Schreibweg**: Status, `assigned_to`, `approved_by` aendert NUR
  `GkvAntragService` (ein direktes `save()` wirft). Unveraenderlich nach dem
  Anlegen: uuid, vorgangsnummer, customer_id, created_by, krankenkasse_id,
  vermittler_id_used. Antraege werden nie geloescht (zurueckziehen).
  Neu zuweisen: admin/manager, protokolliert; `created_by` bleibt.
- **Sichtbarkeit** `GkvAntrag::sichtbarFuer($user)`: admin alles; Personal
  NUR `created_by = ich ODER assigned_to = ich` (auch manager und
  `can_see_all_customers` oeffnen hier NICHTS); Partner nur `partner_id` der
  eigenen aktiven Partnerfirma; Kunden/deaktivierte Konten nichts. Anlegen
  verlangt Portfolio-Zugriff (Personal) bzw. `customers.partner_id` =
  eigene Firma (Partner); ein Versuch an fremden Kunden steht als
  `fremdzugriff` im `kunden_zugriffslog`.
- `antrag_daten` ist `encrypted:array` (Gesundheitsdaten). Das fertige PDF
  kommt in Phase 2 nach `documents` (`pdf_dokument_id`), NICHT als BLOB in
  die Antragszeile (Backups, Abfragen, eigene Zugriffskontrolle).
- Tests: `tests/Feature/Gkv/` (`VermittlerIdTest`,
  `GkvAntragLebenszyklusTest`, `GkvIsolationTest`),
  `Security/Ki001SichtbarkeitStandardTest`.

## GKV-Modul Phase 2 (07.12.2026)

Vollstaendig in `docs/GKV_MODUL_PHASE2.md`. Kurzfassung:

- **Oberflaeche** `/admin/gkv` (Controller `app/Http/Controllers/Gkv/`):
  Antragsliste (nur sichtbare), Anlegen (auch aus der Kundenakte, Menue
  "•••"), Akte mit Verlauf, Status, Zuweisung, Daten, PDF, Versand,
  Nachrichten. (Navigation und Rechte seit 05.12.2026 siehe
  "GKV-Zentrale": eigener Menuepunkt, Rechte `gkv.*`.)
  Jede Antrags-Aktion laeuft ueber `authorizeAntrag()` (Scope
  `sichtbarFuer`, fremd = 404 + `fremdzugriff`).
- **Rechte je Kasse** `gkv_kasse_rechte` (`GkvRechte`): erstellen /
  senden / genehmigen; admin ohne Zeile. Partner brauchen keins.
- **PDF-Engine** (`Services/Gkv/Pdf`): AcroForm per Feldname, flache und
  gescannte PDFs per Koordinaten-Stempel; Mapping-JSON mit Whitelist der
  Quellen (`GkvFeldWerte`), Wiederholgruppen `{n}`, Bedingungen, Pflicht.
  Fassungen unveraenderlich, Aktivieren NUR nach erfolgreichem Testlauf;
  der Antrag friert die Fassung ein (`pdf_vorlage_id`). Ergebnis ist ein
  internes Dokument der Kundenakte.
- **Postfach kv@** (`GkvPostfachService`, eingehaengt in
  `MailboxSyncService`): genau EINE Vorgangsnummer -> Verknuepfung +
  Aufgabe + Glocke fuer `assigned_to`. NIE Antwort, NIE Statuswechsel (P4).
  Antworten nur von Hand mit Recht `senden`.
- **Provisionen** eigener Strang `gkv_provision_*` (Konfidenz
  100/95/80/50/0, Name allein nie; jede Zeile menschlich bestaetigt;
  Duplikatwarnung Antrag+Monat; Datei-Hash gegen Doppelimport).
- **Sicherheit** `SicherheitsMonitor` + `sicherheits_alarme`:
  Massenzugriff (>20 Akten/10 Min), Fremdzugriffe (>5/60 Min), neue IP,
  Partner-API-Flut (>60/Min -> 429), Export-Versuch. Alarm = Glocke an alle
  Admins. Haken: `KundenZugriff::created`, `ScopesCustomerAccess`,
  `customerShow` (view), `ImportExportController::export`, Login-Listener.
- **Downloads** nur signiert (5 Min, an den Nutzer gebunden), Wasserzeichen
  "Heruntergeladen von: Name Datum Uhrzeit" auf jeder Seite, `no-store`.
- **Offboarding** (`OffboardingService`, Hook in `User::updated` bei
  `is_active` -> false fuer Nicht-Kunden): Sitzungen, Tokens, Links,
  Vermittlernummern, Zustaendigkeit weg; offene Antraege an einen Admin.
- **Partner**: `/partner/gkv` und JSON `/api/partner/gkv/*` - nur uuid, nur
  eigene Kunden, Status in Partner-Sicht, Downloads nur signiert.
- **Phase 3 bewusst nicht gebaut**: Kundenportal (KI-119 gesperrt),
  Kassenvergleich (Tippgeber-Regel), Kassen-Reporting (P2) - Begruendung im
  Phase-2-Dokument.
- Betreiber: `GKV_POSTFACH` (Standard kv@dienstly24.de), optional
  `GKV_ALARM_MASSENZUGRIFF`/`_FREMDZUGRIFF`/`_API_PRO_MINUTE`.
- Tests: `GkvPdfEngineTest`, `GkvFormularUndPdfTest`, `GkvRechteTest`,
  `GkvVersandUndPostfachTest`, `GkvProvisionTest`, `GkvSicherheitTest`,
  `GkvPartnerApiTest`, `GkvOberflaecheTest`.

## GKV-Zentrale (Betreiber-Auftrag 05.12.2026, Phase 1 "Steuerzentrale")

Vollstaendig in `docs/GKV_ZENTRALE.md`, Bedienung arabisch in
`docs/ANLEITUNG_GKV_AR.md` (12 Schritte). Kurzfassung:

- **Eigener Menuepunkt "GKV"** (Gruppe Kunden, nach Vertraege, nur mit
  `gkv.view`; Grenze der Seitenleiste begruendet auf 17). Bereiche:
  Uebersicht (rollenabhaengig, Mitarbeiter nur eigene Antraege),
  Krankenkassen (Karten mit Logo/Status/Maengeln), Kunden & Antraege
  (`/admin/gkv/antraege`), Postfach, Formulare & Dokumente, Provisionen,
  Einstellungen (admin), Sicherheit (admin). Auswertungen erst Phase 5 -
  kein Platzhalter. Anordnung seit 05.12.2026 in drei Gruppen, siehe
  "GKV-UX-Vereinfachung".
- **Rechte `gkv.*`** (`GkvBerechtigung`, 14 Gates): Rollen-Grundrechte
  (manager: view/create/edit/review/postfach; support/employee:
  view/create/edit) + ausdrueckliche Freigaben `gkv_benutzer_rechte`
  (GKV -> Einstellungen, nur admin, protokolliert). Partner/Kunden: nichts.
  Antrag anlegen/genehmigen/senden verlangt GLOBALES Recht UND Kassenrecht
  (`GkvRechte::GLOBAL`). Provision bestaetigen ist ein eigenes Recht
  (`gkv.confirm_provisions`), `can_manage_commissions` genuegt nur zum
  Einlesen. `users.beschaeftigungsart` = angestellt/frei (freie
  Mitarbeiter, dieselben Konten).
- **Vermittler-ID = EINE Firmen-ID je Kasse** (Regel vom 04.12. abgeloest).
  Neue persoenliche Nummern wirft `GkvVermittlernummer::creating`;
  `config('dienstly24.vermittler_id_default')`/`GKV_VERMITTLER_ID_DEFAULT`
  ist ENTFERNT. Aendern nur mit `gkv.manage_vermittler_id` und Grund,
  `vermittler_id_used` am Antrag bleibt eingefroren. Ohne ID kein Antrag.
- **Kassen**: Anlage immer inaktiv (`aktiv` nicht fillable); Aktivieren nur
  ohne Maengel (`GkvKassenBereitschaft`: ID, Antragsempfaenger bzw.
  Portal-URL, freigegebener nicht abgelaufener Mitgliedsantrag);
  Deaktivieren mit Grund. Alle Schreibwege in `GkvKassenService` (Recht +
  Verlauf). Logo PNG/JPG/WebP, max. 1 MB / 2000 px, mit GD neu kodiert,
  privat, Route mit `nosniff` - kein SVG.
- **Kontakte**: 8 Rollen; Empfaenger je Nachrichtenart in `config.routing`
  (`kontaktFuer`): bestimmter Kontakt > Standardrolle > allgemein - neue
  ANTRAEGE fallen NIE auf den allgemeinen Kontakt.
- **Formulare**: Arten, Gueltigkeit, Original-Dateiname; Mapping aendern =
  neue Fassung derselben PDF; Freigabe nur nach bestandenem Test, nie
  abgelaufen; Vorschau/Original hash-geprueft. Keine OCR-Felderkennung.
- **Aenderungsverlauf** `gkv_aenderungen` (append-only, alt/neu/Grund je
  Kasse), Reiter "Aenderungsverlauf".
- Tests: `GkvZentraleTest`, `VermittlerIdTest` (neu, alte Rangfolge
  bewusst ersetzt), angepasst `GkvOberflaecheTest`, `GkvRechteTest`,
  `GkvPartnerApiTest`, `AdminNavigationTest`.

## GKV-UX-Vereinfachung (Betreiber-Auftrag 05.12.2026)

Vollstaendig in `docs/GKV_ZENTRALE.md` (Abschnitt "Bedienung"). Keine
Datenbank-Aenderung, keine Rechte-Aenderung - nur Anordnung und Sprache.

- **Navigation in drei Gruppen** (`admin/gkv/_nav`): Taegliche Arbeit
  (Uebersicht, Neuer Antrag, Kunden & Antraege, Postfach), Verwaltung
  (Krankenkassen, Kundenzuordnung, Provisionen), Erweitert als Aufklapp-
  Menue (Formulare & Dokumente, Berechtigungen = `admin.gkv.einstellungen`,
  E-Mail & Versand, Sicherheit, Aenderungsverlauf). JEDER Punkt traegt
  dieselbe Pruefung wie seine Route; eine leere Gruppe verschwindet.
- **Gefuehrte Kassen-Einrichtung**: `GkvKassenBereitschaft::schritte()`
  (6 Schritte: Stammdaten, Vermittler-ID, Ansprechpartner & Versand,
  Mitgliedsantrag, Erforderliche Dokumente [optional], Pruefen &
  Aktivieren) liest DIESELBEN Pruefungen wie `maengel()` - ein Test sichert,
  dass sich beide nie widersprechen. Knopf "Einrichtung fortsetzen" fuehrt
  zum ersten offenen Schritt, nach dem Anlegen geht es direkt dorthin.
- **Kassen-Akte: vier Haupt-Reiter** (`HAUPT_REITER`): Stammdaten,
  Vermittler-ID, Ansprechpartner & Versand (Kontakte + Versand auf EINER
  Seite), Formulare & Unterlagen (Unterlagen-Regeln jetzt dort,
  `kasse/unterlagen`). Berechtigungen/Verlauf unter "Erweitert". Die
  Adresse `.../versand` bleibt gueltig und zeigt die zusammengefasste Seite.
- **Uebersicht = "Handlungsbedarf"**: nur Punkte mit Recht UND offener
  Arbeit, jeder verlinkt auf die Seite, auf der er erledigt wird. "Fehlende
  Unterlagen" rechnet ohne Akteneinsicht wie die Antragsseite NUR mit
  eigenen Anhaengen (`nurVon`). Offene Kundenzuordnungen nur bei
  `darfZuordnungSehen`. **Behoben**: "Neueste Antraege" zeigte den Namen
  aus dem Kundenstamm - jetzt `kundenNameFuer()` (Beweis-Test).
- **Lesbare Status**: `GkvAntrag::STATUS_TEXT`/`STATUS_BADGE`/`statusText()`
  (nur Anzeige, gespeichert bleibt der Schluessel); Listen-Filter
  `?gruppe=neu|bearbeitung|offen` (`GkvAntrag::GRUPPEN`).
- **Zwei rein lesende Sammelansichten** (`GkvVerwaltungController`):
  `admin.gkv.versand` (`can:gkv.manage_contacts`) und `admin.gkv.verlauf`
  (manage_companies ODER manage_vermittler_id, wie der Kassen-Reiter).
  Kein Schreibweg - gepflegt wird weiter in der Kassen-Akte.
- Tests: `GkvUxVereinfachungTest`; angepasst (lesbare Status bzw.
  Alarm nur bei offener Arbeit): `GkvVorgangsberechtigungTest`,
  `GkvZentraleTest`.

## GKV: selektive, automatisierte Krankenkassen-Verwaltung (Spezifikation 05.12.2026)

Vollstaendig in `docs/GKV_KASSEN_AUTOMATISIERUNG.md`. Kurzfassung:

- **Kein Katalog neben der Kasse**: offizielle Werte stehen in den
  vorhandenen Spalten von `gkv_krankenkassen`; `stammdaten_quelle` haelt je
  Feld Status/Quelle/Abrufdatum und den zuletzt AUTOMATISCH geschriebenen
  Wert (`auto`). Ueberschrieben wird nur ein leeres Feld oder ein Feld, das
  noch `auto` traegt - von Hand Gepflegtes bleibt ("abweichend" + Knopf).
- **Zwei Schalter**: `auto_abgleich` (Beschaffung, nur damit gibt es je
  einen Abruf) ist GETRENNT von `aktiv` (fuer Antraege waehlbar).
- **Gepflegte Liste** `database/data/gkv_kassen_katalog.php` (6 Kassen),
  `gkv:kassenliste-einlesen` beim Deploy, kein Netzabruf, legt fehlende
  INAKTIV an. IK nur als NICHT bestaetigter Vorschlag (KassenIk), nie geraten.
- **Nur drei Arten** (`GkvDokumentFund::ARTEN`): Mitglieds-, Familien-,
  Bonusantrag; Ausschlussliste in `GkvDokumentSuche::AUSSCHLUSS`. Ein Fund
  ist NIE eine Fassung - Uebernahme ueber den Upload-Weg (`fund_id` +
  Bestaetigung), danach Test + Freigabe wie immer.
- **Abruf nur ueber `GkvWebAbruf`**: https, eigene Domain (auch bei
  Weiterleitung), keine internen Adressen (DNS), robots.txt, HEAD/ETag,
  Groessen-/Seitenlimits, nacheinander. Keine KI, keine Kosten.
- Planer `gkv:kassen-abgleich` taeglich, je Kasse alle
  `GKV_PRUEF_INTERVALL_MONATE` (3). Job `GkvKassenAbgleichJob` (tries 1,
  timeout 300 < retry_after 360, Zeitbudget der Suche 180 s, Sperre je
  Kasse).
- **Ansprechpartner**: + Vorname/Nachname/Mobil/Fax, Loeschen
  (`kontaktLoeschen`, raeumt das Routing). Die Automatik fasst sie nie an.
- Tests: `GkvKassenAutomatisierungTest`.

## GKV-Kundenerfassung + verdeckte Kundenerkennung (Abschnitte 28/29, 05.12.2026)

Vollstaendig in `docs/GKV_KUNDENERFASSUNG.md`. Kurzfassung:

- **Kein paralleler Kundenstamm**: "Neuen Kunden anlegen" im GKV-Modul
  (`GkvKundenerfassungService`) legt normale `customers` an. Was erfasst
  wurde, steht verschluesselt in `gkv_antraege.erfassung` - das PDF liest
  dann NUR diese Momentaufnahme (`GkvFeldWerte::ausErfassung`), nie die Akte.
- **Verdeckte Erkennung (KRITISCH)**: abgeglichen wird gegen den GANZEN
  Bestand, gezeigt nur, was der Erfasser sehen darf (Personal
  `canAccessCustomer`, Partner eigene Partnerfirma). Verdeckt eindeutig ->
  Antrag haengt am Bestandskunden; verdeckt unsicher -> vorlaeufiger Kunde +
  offene Pruefung. JEDER Weg gibt dieselbe Antwort. Der Erfasser bekommt
  NIE automatisch Aktenzugriff (`employee_customers`/`partner_id` werden
  auch bei echter Neuanlage nicht gesetzt - sonst verriete der Unterschied
  den Bestandskunden); ohne Akteneinsicht zeigt der Antrag nur den erfassten
  Namen und eigene Anhaenge. Fremde/erfundene Kunden-IDs: dieselbe Meldung.
- **Interne Kundenzuordnung** `/admin/gkv/kundenzuordnung`: nur "alle Kunden
  sehen" + Recht `gkv.manage_kundenzuordnung` (keine Rolle hat es von Haus
  aus). Entscheidung einmalig mit Notiz (gleiche Person = Merge, andere
  Person), Zustaendigkeit nur dort; KEIN Antragsverlauf-Eintrag.
  `gkv_kundenzuordnungen` ist unveraenderlich.
- **Unterlagen**: `documents` (Kundenakte) + `gkv_antrag_dokumente`
  (Pruefstatus, mitsenden). Upload nach Inhalt geprueft, Analyse nur
  Vorschlag, Uebernahme nur angekreuzt. Signierte Links, Zugriffe in
  `kunden_zugriffslog`. Regeln je Kasse (`config.unterlagen`/`anhang`);
  ohne Regel wird nichts verlangt.
- **Pruefliste** `GkvAntragPruefung` sperrt Freigabe, manuelles "versendet"
  und E-Mail-Versand; der Versand haengt PDF + gepruefte Anhaenge an.
- **DREI GETRENNTE BEREICHE (Folgeauftrag nach PR 456, Architekturregel)**:
  Kundenerkennung (intern), Kundenverantwortung (nur Verwaltung:
  `employee_customers`/`partner_id`) und Vorgangsberechtigung
  (`GkvAntrag::sichtbarFuer`: Ersteller/Bearbeiter) bleiben unabhaengig.
  Den eigenen Antrag verfolgen heisst NIE Akteneinsicht. Ohne Akteneinsicht:
  Pruefliste/Anhaenge/Versandliste nur aus EIGENEN Uploads
  (`GkvAntragPruefung::fuer($antrag, $userId)`), Verlauf nur Statuswechsel +
  Rueckmeldungen (`gkv_antrag_verlauf.fuer_erfasser`, Route
  `admin.gkv.rueckmeldung`, nur mit Akteneinsicht) + eigene Eintraege,
  kein Kassen-Postfach (`antworten` -> 404), keine fremden Anhaenge
  (`GkvDokumentService::anhang()` filtert), Pruefen von Unterlagen nur mit
  Akteneinsicht, Wiederverwendung/Inhalts-Abgleich nur gegen Dateien, die
  er an DIESEM Antrag angehaengt hatte. Partnerportal zeigt dieselbe Sicht.
- **Anti-Enumeration**: Mindestdauer je Erfassung
  (`GKV_ERFASSUNG_MINDESTDAUER_MS`, 700; in phpunit 0) fuer JEDEN Ausgang,
  Dummy-Passwort-Hash im verdeckten Weg, `throttle:gkv-erfassung` je Konto,
  Alarm `verdeckte_treffer` (`GKV_ALARM_VERDECKTE_TREFFER`).
  `Cache::lock` je Geburtsdatum um Suche + Anlage (Datenbank-Cache =
  prozessuebergreifend) - gleichzeitige Erfassung derselben Person ergibt
  keinen zweiten Kunden (MySQL-Test mit zwei Prozessen).
- **Dokumente**: ein am Dokument vermerktes, abgelaufenes `gueltig_bis` wird
  weder ohne noch mit neuem Datum "geprueft" (urspruengliche Gueltigkeit).
- **Migrationen**: GKV-Zeitstempel liegen in der Zukunft (bis
  `2026_12_09_110000`) - neue Migrationen an GKV-Tabellen brauchen einen
  SPAETEREN Zeitstempel, sonst bricht `migrate:fresh`.
- Tests: `GkvKundenerfassungTest`, `GkvVorgangsberechtigungTest`
  (Abnahmekriterien 1-16), `GkvParallelErfassungMysqlTest` (nur MySQL).

## Offene Themen / wartet auf den Betreiber

- **SEC-1/SEC-2 Inbetriebnahme** (Code ist fertig und seit 03.09.2026
  auf dem Server, PR #292). **Arabische Schritt-fuer-Schritt-Anleitung
  fuer den Betreiber: `docs/ANLEITUNG_SICHERHEIT_AR.md`** - dieselben
  Punkte in der Sprache, in der der Betrieb kommuniziert:
  1. `TURNSTILE_SITE_KEY` und `TURNSTILE_SECRET_KEY` in die Server-`.env`
     (Cloudflare Dashboard -> Turnstile -> Widget anlegen). **Ohne diese
     Werte lehnt die Registrierung in Produktion JEDE Anmeldung ab** -
     bewusst so, damit kein ungeschuetzter Zustand entsteht, den niemand
     bemerkt.
  2. Turnstile in die Datenschutzerklaerung aufnehmen (Empfaenger
     Cloudflare, Zweck Schutz vor missbraeuchlicher Anmeldung,
     Art. 6 Abs. 1 lit. f). Cloudflare ist als Edge-Proxy ohnehin
     Empfaenger jeder Besucher-IP - genannt werden muss es trotzdem.
  3. **Netzwerk (SEC-2): erste Messung liegt vor (05.09.2026), zwei
     Punkte bleiben offen.** Gemessen auf dem Server: die Antwort von
     `www.dienstly24.de` traegt `server: hcdn` und **keinen** `cf-ray` -
     der Edge ist also das CDN des Hosters, **nicht Cloudflare**; und
     `ufw` ist `inactive`, es gibt keine Host-Firewall. Einordnung: die
     IP-Faelschung (der eigentliche Befund) ist durch den Code
     geschlossen und davon unabhaengig; offen bleibt die Umgehung von
     WAF-/Bot-/DDoS-Schutz. **Gemessen und ERLEDIGT ist die Client-IP:**
     `php artisan netz:client-ip-pruefen` ergab am 05.09.2026 vier
     DSGVO-Einwilligungsnachweise mit ZWEI verschiedenen IPs - waere ein
     nicht gelisteter Vorschalt-Dienst dazwischen, traege jede Zeile
     dieselbe Adresse. Die Anwendung sieht also die echte Client-IP,
     `TRUSTED_PROXIES` bleibt leer. (Die eine Adresse im
     Aktivitaetsprotokoll ist kein Gegenbeweis - dort stehen fast nur
     Mitarbeiter-Aufrufe aus demselben Buero; genau daran gab der Befehl
     anfangs "unklar" aus, die Regel wertet jetzt beide Quellen.)
     Ebenfalls offen: `portal.dienstly24.de` wurde nicht gemessen, und
     ob der Origin direkt per IP antwortet. Ergebnistabelle und
     Begruendung: `docs/SICHERHEIT_NETZWERK_ORIGIN.md`.
  4. `scripts/pruefe-cloudflare-ips.sh` gelegentlich laufen lassen (laeuft
     auch als nicht blockierender CI-Job): meldet, wenn Cloudflare seine
     Adressbereiche geaendert hat. Seit Punkt 3 mit Einschraenkung: die
     Cloudflare-Ranges sind hier moeglicherweise gar nicht der richtige
     Massstab - die Standardliste in `config/trustedproxy.php` bleibt
     trotzdem stehen, weil eine zu KLEINE Vertrauensliste nie unsicher
     ist (sie glaubt zu wenigen Absendern, nie zu vielen).

- **OCR auf dem VPS ist aktiv** (Stand 18.07.2026): `tesseract-ocr`,
  `tesseract-ocr-deu`, `tesseract-ocr-ara`, `poppler-utils` sind installiert,
  `OCR_ENABLED=true` und `OCR_LANGUAGES=deu+eng+ara` in der Produktions-`.env`
  gesetzt. Der Smart Document Upload laeuft damit „kostenlos zuerst" (OCR,
  Eskalation zu Claude nur bei Bedarf). Kein offener Punkt mehr - hier nur als
  Betriebszustand dokumentiert.

- **BIMI / Markenlogo in Gmail: es fehlt genau EIN gekaufter Baustein.**
  Logo-Datei, Pruefbefehl und Doku sind fertig
  (`docs/ANLEITUNG_BIMI_AR.md`); SPF, DKIM und DMARC stehen richtig, und
  ein BIMI-Eintrag existiert bereits. Offen ist:
  1. **Wo wird die Logodatei ausgeliefert?** Der Eintrag zeigt auf
     `https://dienstly24.de/dienstly-bimi-logo.svg`; dieser Host laeuft
     laut A-Eintraegen nicht auf diesem Server. Vor allem anderen im
     Browser oeffnen und pruefen, ob dort die NEUE Datei liegt - sonst
     dorthin hochladen oder `l=` auf den Host zeigen lassen, der die
     Anwendung ausliefert (und der direkt mit 200 antwortet, nicht per
     301).
  2. **Zertifikat kaufen - aber erst nach einer Vorab-Anfrage.** Gmail
     zeigt das Logo NUR mit VMC oder CMC -
     dem bestehenden Eintrag fehlt das `a=`, und genau daran scheitert es
     heute. Ohne eingetragene Marke ist der CMC der realistische Weg (ca.
     600-1.400 EUR/Jahr, DigiCert/GlobalSign/Sectigo; Nachweis von
     12 Monaten Logo-Benutzung). VOR der Beauftragung der Stelle die
     flaechige SVG-Fassung vorlegen und bestaetigen lassen - eine
     Ablehnung nach der Zahlung waere teuer. Hier wird nichts gekauft.
     ZWEI Dinge gehoeren in diese Vorab-Anfrage, beide folgen aus dem
     Impressum: **Dienstly24 ist ein Einzelunternehmen** (Inhaber Ahmad
     Albhre), also kein Registerauszug, sondern Gewerbeanmeldung plus
     persoenliche Identifizierung - moeglich, aber zu klaeren; und der
     12-Monats-Nachweis muss sich auf GENAU die eingereichte, flaechige
     Fassung beziehen. VMC scheidet aus, solange keine eingetragene
     BILDmarke existiert (eine Wortmarke genuegt nicht); im Repository
     gibt es dafuer keinerlei Hinweis. Mehrere Stellen verlangen
     ausserdem DMARC auf Durchsetzung seit **30 zusammenhaengenden
     Tagen** - das laeuft hier bereits.
  Danach den vorhandenen TXT-Eintrag `default._bimi` um `a=` ergaenzen
  (ersetzen, nie einen zweiten anlegen) und
  `php artisan bimi:pruefen --domain=dienstly24.de` laufen lassen.
- **E-Mail-Zustellbarkeit (Spam bei Outlook):** SPF, DKIM und DMARC sind
  inzwischen **korrekt gesetzt** (geprüft 14.07.2026: SPF `include:_spf.mail.hostinger.com`,
  DKIM `hostingermail1._domainkey` = verifiziert, DMARC `p=none`). Die frühere
  Annahme „DKIM leer (`p=`)" ist damit überholt. Verbleibendes Thema ist die
  **Reputation der neuen Absender-Domain** (v. a. Microsoft/Outlook):
  aufwärmen, „Kein Spam"/Kontakt-Signal, Microsoft SNDS/JMRP. Nächster
  Schritt: Testversand an mail-tester.com. Details + Checkliste in
  `docs/EMAIL_ZUSTELLBARKEIT_SPF_DKIM_DMARC.md`.
- **Rechtsseiten liegen jetzt in der App** (`/impressum` etc., seit dem
  Website-Merge 30.07.2026) - der fruehere Punkt "WordPress-Rechtsseiten
  fuellen" ist damit erledigt. Offen bleibt die finale PRUEFUNG der Texte
  durch Rechtsanwalt/Datenschutzbeauftragten vor dem Livegang (Hinweise
  stehen als Kommentare in den Views).
- **Website-Go-Live** (nach dem Merge): DNS/vHost/Cloudflare-Umzug von
  www.dienstly24.de auf den VPS + `APP_URL` setzen + einmalige
  Reparatur-Befehle - Checkliste in `docs/WEBSITE_MERGE_UMSETZUNG.md`.
  Ausserdem vom Betreiber zu bestaetigen: schriftliche Freigaben der
  zitierten Kundenstimmen + Belegbarkeit "3.000+ Kunden" (UWG). 2FA fuer
  /admin und Cloudflare Turnstile sind bewusst offene Folgepakete.
- **KI-Kundenassistent: Inbetriebnahme** (Code ist fertig, Stand
  17.08.2026). Vom Betreiber zu erledigen, in dieser Reihenfolge:
  1. KEIN neuer Schluessel noetig: der Assistent laeuft im Standard ueber
     Claude und nutzt den bereits gesetzten `ANTHROPIC_API_KEY`. Nur
     pruefen, dass er in der Server-`.env` unter
     `/var/www/dienstly24/portal` steht (NIE ins Repo/den Chat). Nur wer
     stattdessen OpenAI will, braucht Konto + `OPENAI_API_KEY` +
     `AI_ASSISTANT_PROVIDER=openai` + eigenen AV-Vertrag.
  2. Wissensbasis fuellen: `/admin/ki-wissensbasis` - solange sie leer ist,
     beantwortet der Assistent nur, was aus der Kundenakte belegbar ist,
     und uebergibt alles andere an das Team (das ist ein sicherer, aber
     wenig hilfreicher Zustand). Startpunkt auf dem Server:
     `php artisan ki:wissensbasis-vorschlag --schreiben` uebernimmt die
     Texte der Leistungsseiten woertlich als INAKTIVE Entwuerfe; danach
     im Admin lesen, anpassen und freigeben (Filter „Nur Entwürfe").
  3. Erst danach in `/admin/settings` -> „🤖 KI-Kundenassistent" den
     Hauptschalter einschalten (Voreinstellung ist AUS).
  4. Nach jedem Schritt `php artisan ki:pruefen` auf dem Server laufen
     lassen - der Befehl nennt das jeweils naechste fehlende Glied;
     `--live` beweist zusaetzlich Schluessel/Endpunkt/Modell.
  5. Queue-Worker muss laufen (die Antwort ist ein Job); ohne Worker greift
     nach 10 Min das Sicherheitsnetz `ai:answer-pending`.
  Rechtlich noch zu klaeren, BEVOR der Schalter auf produktiv geht:
  Auftragsverarbeitungsvertrag/DPA mit dem genutzten Anbieter (bei Claude
  besteht die Beziehung wegen der Dokumentanalyse bereits - dann ist nur zu
  pruefen, ob der Vertrag die Kundenkommunikation mit abdeckt),
  Aufbewahrungsoptionen der API, Ergaenzung von Datenschutzerklaerung und
  Verarbeitungsverzeichnis (Hinweis im Chat, dass zunaechst ein Assistent
  antwortet, ist technisch umgesetzt).
- **E-Signatur: rechtliche Einordnung je Geschaeftsfall.** Das Modul ist
  fertig und produktiv nutzbar; es erzeugt eine EINFACHE elektronische
  Signatur mit technischem Nachweis und sagt das auf jeder Protokollseite
  auch so. Vom Betreiber zu klaeren, BEVOR damit formbeduerftige
  Dokumente unterschrieben werden: fuer welche Vorgaenge (Maklervollmacht,
  Kuendigung, Antrag, Beratungsdokumentation) die einfache Signatur
  genuegt und wo das Gesetz Schriftform verlangt (u.a. Sect. 126a BGB) -
  Frage an Rechtsanwalt/Datenschutzbeauftragten. Ergebnis gehoert in den
  Zustimmungstext, der je Anfrage aenderbar ist. Ausserdem: Aufnahme der
  gespeicherten Nachweisdaten (IP, Geraet, Zeitpunkt) in das
  Verarbeitungsverzeichnis.

- **KI-Training: Datenschutz VOR dem ersten echten Verlauf.** Der Weg
  ist gebaut (`/admin/ki-training`, Phase 3), aber echte
  Kundenkommunikation zur KI-Verbesserung zu verwenden ist ein EIGENER
  Verarbeitungszweck (Art. 5 Abs. 1 lit. b DSGVO). Vom Betreiber vor dem
  ersten Upload eines echten Gespraechs zu erledigen: Aufnahme in
  Datenschutzerklaerung und Verarbeitungsverzeichnis; Entscheidung, ob
  die Kunden darueber informiert werden. Die Schwaerzung ist
  deterministisch und getestet - sie ersetzt aber keine Rechtsgrundlage.
  Der Bau durfte vorher beginnen, die Benutzung mit echten Daten nicht.

- **Finale Logo-Dateien** kommen vom Betreiber (bevorzugt SVG, sonst PNG
  transparent ≥320px hoch; Light- und Dark-Variante; optional 512×512 Icon).
- **Partner-Portal: VOLLAUSBAU** (schreibende Kundenaktionen) und
  **E-Mail-Einwilligung des Kunden (Variante B)**: Konzepte in
  `docs/KONZEPT_PARTNER_GESCHAEFTSMODELL.md` und
  `docs/KONZEPT_EMAIL_EINWILLIGUNG_DSGVO.md` — warten auf Entscheidungen des
  Betreibers, noch nicht bauen.
  **ACHTUNG (UX-4, 05.09.2026): das LESENDE Partnerportal ist laengst in
  Betrieb** — Controller, Layout, fuenf Seiten, `role:partner`-Routen und
  11 Tests. Es stand hier faelschlich als "noch nicht gebaut" und wurde
  dadurch bei Reviews uebersehen, obwohl es fremden Firmen echte
  Kundendaten zeigt. Siehe jetzt "Wichtige Bausteine" und die
  Sicherheitspruefung in `docs/PARTNERPORTAL_BESTANDSAUFNAHME.md`.

## Weitere Doku

Ausführliche Berichte und Konzepte liegen unter `docs/` (Audit, Phasen,
Production-Readiness, Konzepte). Bei Bedarf dort nachschlagen.
Die strukturierte Gesamtsicht (Karten, Feature-/Issue-Register, Fahrplan,
Changelog) steht in `docs/project-knowledge/` - siehe Arbeitsweise Punkt 8.
