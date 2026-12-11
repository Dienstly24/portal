# Known Issues - Issue Registry

**Einzige Quelle fuer alle bekannten Befunde.** Eintraege werden NIE
geloescht: behoben -> `FIXED` (mit PR), bestaetigt -> `VERIFIED` (mit
Nachweis). Kennungen werden nie wiederverwendet.

- Severity: `CRITICAL` (Datenverlust/Sicherheitsluecke/Betrieb steht) ·
  `HIGH` · `MEDIUM` · `LOW`
- Status: `OPEN` · `IN_PROGRESS` · `FIXED` · `VERIFIED` · `WONT_FIX` · `DUPLICATE`
- Kategorien: security, legal, ops, correctness, ux-i18n, testing,
  maintenance, performance, feature-gap

Stand der Pruefung: 23.09.2026 (`main` @ 04c0823). Ergebnis des ersten
Voll-Audits: **kein CRITICAL-Befund im Code.** Die hoechsten Risiken liegen im
BETRIEB (Server-Zustand nicht belegt) und in RECHTLICHEN Voraussetzungen.

## Uebersicht

Stand 23.09.2026 nach der ersten Reparaturrunde (Branch `claude/zen-sagan-xmewba`).

| ID | Sev | Kategorie | Kurz | Status |
|---|---|---|---|---|
| KI-103 | HIGH | security | Host-Header-Vergiftung: Reset- und Registrierungs-Bestaetigungslink folgten dem Host der Anfrage (Token an fremden Host) | FIXED |
| KI-104 | LOW | security | "Ersatzcodes erneuern" pruefte den 2FA-Code ohne die gemeinsame Sperre und ohne Protokoll | FIXED |
| KI-105 | LOW | security | Seiten mit Kundendaten ohne `no-store`: nach dem Abmelden per Zurueck-Taste wieder sichtbar | FIXED |
| KI-106 | MEDIUM | ops/security | CI: Fremd-Actions mit Zugriff auf den SSH-Schluessel nur per Tag gepinnt (`appleboy/ssh-action@v1.2.5`), nicht per Commit-SHA | OPEN |
| KI-113 | LOW | usability | E-Signatur-Liste: Aktionen-Spalte zu breit (Dokument abgeschnitten), Stil wich vom Rest ab, keine Vorschau beim Ueberfahren | FIXED |
| KI-114 | HIGH | usability | Dokumenten-Eingang: Vorgang/Auswahl nicht einem Bestandskunden zuordenbar (Dubletten-Meldung ohne Weg), Name ausserhalb des Portfolios genannt | FIXED |
| KI-115 | MEDIUM | cost | Bankkarte (girocard) lief mangels Vorlagen-Parser immer in die kostenpflichtige KI | FIXED |
| KI-116 | HIGH | cost | Dokument-KI lief ungefragt bei jedem nicht vollstaendig kostenlos gelesenen Dokument; E-Mail-KI-Vorschlag ungefragt je unbekannter Mail; kostenpflichtige Analysen ohne Kennzeichen im Eingang | FIXED |
| KI-117 | MEDIUM | cost/correctness | OCR (Seitenanalyse PSM 3) verlor auf Kartenfotos fast alle Felder - Gesundheitskarte lief zur KI | FIXED |
| KI-118 | MEDIUM | correctness | Gesundheitskarten-Parser: exakte Ueberschrift verlangt, Beschriftungs-Rauschen als Name, Vornamen+Geburtsdatum in einer Zeile nicht gelesen | FIXED |
| KI-119 | HIGH | legal/security | Kundenportal offen ohne Erlaubnis nach 34d GewO - globale serverseitige Sperre, Gast-Chat ohne Anmeldung | FIXED |
| KI-152 | MEDIUM | correctness | Energieportal-Screenshot: Telefon, E-Mail oder IBAN fehlten "manchmal" - die OCR-Seitenanalyse liess je Bild andere Zeilen weg | FIXED |
| KI-151 | MEDIUM | cost/correctness | Dokumenten-Eingang: NAFI-Kfz-Antrag fuer ein neu anzumeldendes Fahrzeug (Kennzeichen nur "MA", FIN "---") nicht erkannt | FIXED |
| KI-150 | MEDIUM | correctness | FIN aus Dokumenten mit O/I (verlesene 0/1) wurde komplett verworfen; Q ohne Hinweis | FIXED |
| KI-149 | HIGH | privacy/correctness | Fahrzeugschein: Kennzeichen, Zulassung auf den Halter und Halterdaten wurden gelesen und gespeichert; FIN-Treffer ordnete ohne Rueckfrage zu; Farbe/Getriebe fehlten | FIXED |
| KI-148 | HIGH | correctness | Gehaltsabrechnung lieferte SV-Nr., Steuer-ID, Personalnummer, Steuerklasse, Eintritt und Stunden nicht; Arbeitgeber nur als Textfeld ohne Verlauf | FIXED |
| KI-147 | HIGH | correctness | Abweichender Dokumentwert wurde bei der Uebernahme STILL verworfen; keine Herkunft je Feld; Steuer-ID/SV-Nr. auf der Familienkarte im Klartext | FIXED |
| KI-146 | MEDIUM | correctness | Vorgang: Typ/Sicherheit je Dokument unsichtbar und nicht korrigierbar; Dokumente eines Familienmitglieds hingen nur an der Akte | FIXED |
| KI-145 | MEDIUM | correctness | Aufenthaltsgestattung/Duldung landeten als "sonstiges" (Ueberschrift auf Handyfotos von der OCR zerlegt); Typ jetzt erkannt, Felder folgen in 3e | FIXED (Typ) / OPEN (Felder) |
| KI-144 | HIGH | correctness | Gehaltsabrechnung DATEV/Handyfoto: Arbeitgeber, Geburtsdatum und Kasse fehlten bzw. falsch | FIXED |
| KI-143 | HIGH | correctness | Uebersetzte Heiratsurkunde wurde zur "Rechnung"; Geburtsurkunde vom Foto nicht erkannt | FIXED |
| KI-142 | HIGH | correctness | Familien-Anlage aus dem Eingang: vorbelegter Name aus dem Ausweis eines KINDES ueberschrieb die gewaehlte Hauptperson (Akte auf das Kind, Nummer des Vaters); Anlage ohne Transaktion | FIXED |
| KI-141 | HIGH | correctness | Familienvorschlag: "aeltester Mann" als Hauptversicherter - vorgeschlagen war ein Vierjaehriger; keine Belege, keine Warnungen | FIXED |
| KI-140 | HIGH | correctness | Zwei Karten auf einer Seite bzw. Vorder-/Rueckseite auf zwei Seiten: nur die erste Karte wurde gelesen (Geburtsdatum, Anschrift weg) | FIXED |
| KI-139 | HIGH | correctness | CamScanner-Karten auf farbigem Grund: OCR ohne Vornamen bzw. mit Rauschen hinter dem Namen - kein Parser griff | FIXED |
| KI-138 | HIGH | correctness | Gesundheitskarte: Werbespruch "Ein Leben lang" (verlesen "Em Loben Cang") als Name; Versichertennummer ohne Pruefziffer/OCR-Reparatur; Kasse nicht ueber das IK | FIXED |
| KI-137 | HIGH | correctness/data-loss | Hausnummer: Bearbeiten-Formular las nur die Alt-Spalte `address` (bei Neuanlage aus Dokumenten OHNE Nummer); Speichern loeschte die richtig erkannte Hausnummer | FIXED |
| KI-136 | MEDIUM | security/legal | Fehlerliste `/admin/fehler`: Datenbank-Meldungen enthielten die eingesetzten Werte (Vertragsnummern, Kunden-IDs) | FIXED |
| KI-135 | HIGH | correctness/usability | Dokumenten-Eingang: Vertragsnummer an einer anderen Akte bzw. abhaengiges Kind brach die Zuordnung mit 500 ab - im Stapel-Weg NACH dem Anlegen des Kunden | FIXED |
| KI-134 | HIGH | correctness | Provisionsimport: zweite Zeile desselben Namens endete mit TypeError (Kunden-UUID aus dem Lauf-Gedaechtnis als "mehrdeutig" gelesen), Vertraege fehlten | FIXED |
| KI-133 | MEDIUM | correctness/usability | Berichte: Karte rechnete Anteile auf alle Kunden inkl. ohne PLZ, "x ueberfaellig" ohne Liste, Ticket-Summe ohne unbekannte Status, Trend ohne Vergleichsbasis, keine Zahl bis zum Kunden/Vertrag aufrufbar | FIXED |
| KI-132 | HIGH | correctness | Hochkant gespeicherte Handyfotos wurden seitlich per OCR gelesen (EXIF-Ausrichtung ignoriert) - echter Fahrzeugschein ergab fast keinen Text | FIXED |
| KI-131 | HIGH | correctness | Kfz-Antrags-Zusammenfassung (KRAVAG): bei spaltenweiser OCR fehlten Name, IBAN, Beitrag, Tarif und Kilometerstand | FIXED |
| KI-130 | HIGH | usability | Dokumenten-Eingang: Fahrzeugschein-Foto ohne Parser; Kunde/Vertrag wurde ueber FIN oder Kennzeichen nur vorgeschlagen, nie automatisch zugeordnet | FIXED |
| KI-129 | MEDIUM | cost/correctness | Dokumenten-Eingang: Itzehoer-Kfz-Versicherungsschein von keinem Parser erkannt; Heuristik nahm E-Mail und IBAN der Itzehoer als Kundendaten | FIXED |
| KI-126 | HIGH | usability/correctness | Kundenakte: erneut hochgeladene, bereits vorhandene Datei wurde kommentarlos doppelt gespeichert - kein Hinweis, kein Angebot zum Ersetzen; ersetztes Dokument behielt den Hash der alten Datei | FIXED |
| KI-128 | MEDIUM | usability | Kundenakte: bereits doppelt abgelegte Dokumente liessen sich nur einzeln von Hand finden und loeschen - kein Weg, die Akte zu bereinigen | FIXED |
| KI-127 | LOW | ux-i18n | E-Mail-Anhaenge: RFC-2047-kodierte Dateinamen ("=?UTF-8?B?...?=") standen unlesbar in der Kundenakte | FIXED |
| KI-125 | HIGH | correctness | Dokumenten-Eingang: Vorgang mit Kfz-Unterlagen + ADAC-Mitgliedschaft wurde zu EINEM Vertrag verschmolzen (Mitgliedsnummer als Kfz-Vertragsnummer, Mitgliedschaft fehlte) | FIXED |
| KI-124 | MEDIUM | cost/correctness | Dokumenten-Eingang: Screenshot der Kfz-Antrags-Zusammenfassung (Vergleichsrechner) von keinem Parser erkannt - nur per KI lesbar | FIXED |
| KI-123 | MEDIUM | correctness | Dokumenten-Eingang: CosmosDirekt-Kfz-Beitragsrechnung nur per kostenpflichtiger KI lesbar ("Rechnung 40 %", kein Kunde) | FIXED |
| KI-122 | HIGH | correctness | Dokumenten-Eingang: Bestandskunde trotz vollem Namen/IBAN im OCR-Text "Kein Kunde gefunden"; Vorgang bot den Kunden eines bereits zugeordneten Geschwister-Dokuments nicht an | FIXED |
| KI-121 | HIGH | legal | Website, Leistungsseiten, Mails und KI-Prompts stellten Dienstly24 als Berater/Makler dar | FIXED |
| KI-120 | HIGH | legal/correctness | Wechsel-Erinnerung: Beratungs-/Spar-Formulierungen ohne 34d-Erlaubnis und Versand nach Fristablauf | FIXED |
| KI-112 | MEDIUM | usability | E-Signatur: bei zwei Unterzeichnern mit derselben E-Mail war nicht erkennbar, welche Einladung wem gehoert und wo welche Person unterschreibt | FIXED |
| KI-111 | MEDIUM | usability | E-Signatur: ein fertig unterschriebenes Dokument liess sich nicht ergaenzen (zweiter Unterzeichner, vergessene Stelle, Textfeld) | FIXED |
| KI-110 | MEDIUM | usability | E-Signatur: kein Weg, falsch Unterschriebenes neu anzufordern; Unterschrift nur ueber E-Mail-Link (kein WhatsApp-/Vor-Ort-Weg); Einladung wurde von Kunden fuer Betrug gehalten | FIXED |
| KI-109 | HIGH | correctness | WhatsApp-Webhook: jede Zustellung lautlos 403, sobald das App-Secret am Konto vom aktuellen META_APP_SECRET abweicht; keine Protokollierung der Zustellungen | FIXED |
| KI-108 | MEDIUM | correctness | Kfz-/E-Scooter-Formular: FIN mit "O" statt "0" (bzw. I/Q) wurde angenommen - die Nummer passt zu keinem Fahrzeug | FIXED |
| KI-107 | LOW | correctness | Portal: bei `portal_fremdvertraege = ausblenden` stehen Fremdvertraege weiter in der Vertragsauswahl des Dokument-Uploads und sind per Aenderungsantrag ansprechbar | OPEN |
| KI-025 | HIGH | security | Stored XSS: SVG/HTML aus E-Mail-/WhatsApp-Anhaengen inline (SVG ohne CSP) | FIXED |
| KI-026 | HIGH | security | Magic-Login/Einladungslink nach eigenem Passwort weiter benutzbar | FIXED |
| KI-041 | MEDIUM | security | Admin-Reset des Portals liess alte Magic-/Einladungslinks gueltig (Umgehung von KI-026) | FIXED |
| KI-042 | MEDIUM | security | 2FA-Einrichtung als zweiter Pruefweg ohne Sperre/Protokoll (Raten, Ersatzcodes ersetzt) | FIXED |
| KI-043 | MEDIUM | security | Zugangslinks ueberlebten Adress-/Passwortaenderung durch die Verwaltung und erneutes Senden | FIXED |
| KI-044 | MEDIUM | correctness | Ausweis-Rueckseiten (eAT + Personalausweis) nicht erkannt: Anschrift/Geburtsort fehlten | FIXED |
| KI-049 | MEDIUM | correctness | Dubletten-Seite: Handler-Skript seit SEC-4 syntaktisch kaputt (Sammel-Knoepfe ohne Wirkung, Rueckfragen fehlten) | FIXED |
| KI-045 | MEDIUM | correctness | Entgeltabrechnung "Verdienstabrechnung": weder Kunde noch Arbeitgeber gelesen | FIXED |
| KI-046 | MEDIUM | correctness | Erstwagen einer Zweitwagenregelung zweckentfremdet in der Vorversicherung, Vertraege nicht verknuepft | FIXED |
| KI-047 | MEDIUM | correctness | `Contract`: der Provisions-Listener auf `deleting` beendete die Listener-Kette (jeder spaetere deleting-Listener lief nie) | FIXED |
| KI-080 | MEDIUM | correctness | E-Signatur: Feldanteile auf die MediaBox bezogen - Feld im abgeschnittenen CropBox-Rand im Dokument unsichtbar | FIXED |
| KI-081 | MEDIUM | correctness | Signaturprotokoll: Zeilen ueber den Rand, alles nach Seite 1 fiel weg, Zustimmungstext/Bild-Hash abgeschnitten | FIXED |
| KI-082 | LOW | ux-i18n | Signaturprotokoll: "Geraet"/"bestaetigt" statt Umlauten | FIXED |
| KI-083 | MEDIUM | security | E-Signatur: Unterzeichner-Link nach Abschluss bis zu 30 Tage Lesezugang zum fertigen Vertrag | FIXED |
| KI-084 | MEDIUM | correctness | E-Signatur: keine Strukturpruefung beim Hochladen, Verschluesselung nur am Dateiende erkannt | FIXED |
| KI-085 | MEDIUM | correctness | E-Signatur: Selbsttest nur fuer Bildfelder, ohne poppler-/Strukturpruefung, kein Nachtlauf, keine Anzeige | FIXED |
| KI-086 | LOW | correctness | `signaturen:diagnose`: offene Vorgaenge mit deckendem Logo faelschlich "betroffen" | FIXED |
| KI-087 | LOW | ops | E-Signatur: Mitarbeiter-Download des Originals nicht protokolliert | FIXED |
| KI-088 | MEDIUM | correctness | E-Signatur: zu helles Firmenbild scheiterte erst nach dem Unterschreiben | FIXED |
| KI-089 | MEDIUM | correctness | E-Signatur: keine formale Zustandsmaschine (Status an 9 Stellen direkt gesetzt) | OPEN (Teil C) |
| KI-090 | LOW | performance | E-Signatur: Abschluss + Qualitaetsgate synchron im Unterschreiben-Request (12 Seiten 1,1 s) | OPEN (Warnung ab 5 s im Log, 07.10.2026) |
| KI-093 | HIGH | correctness | Dokumenten-Eingang: NAFI-Kfz-Antrag mit "Tarifkennung / Versicherer" - Versicherer leer, kein Vertrag angelegt | FIXED |
| KI-096 | HIGH | correctness | Kinder unter 16 bekamen eine eigene Kundennummer (und damit Vertrag/Portal moeglich) - kein Anlageweg fragte das Alter | FIXED (Bestand: Umstellung wartet auf Betreiber) |
| KI-097 | HIGH | ux | Checkbox/Radio in `.field` als grauer Balken ueber die ganze Breite, Zustand unsichtbar | FIXED |
| KI-098 | HIGH | ux | Popover "Beziehung festlegen" in Karte mit overflow:hidden abgeschnitten - Speichern unerreichbar | FIXED |
| KI-099 | MEDIUM | security | `/admin/tasks?tab=<unbekannt>` zeigte ALLE Aufgaben, auch fremde | FIXED |
| KI-100 | MEDIUM | ux | Datumsfelder im Format der Browser-Sprache (06/10/2026) | FIXED |
| KI-101 | HIGH | correctness | Dokumenten-Eingang: NAFI-Kfz-Antrag mit Klammerzusatz im Versicherer ("KRAVAG LOGISTIC (R+V)") - Versicherer leer, kein Vertrag angelegt | FIXED |
| KI-102 | HIGH | correctness | Dokumenten-Eingang: DEVK-Kfz-Versicherungsschein (Anpassung) wurde als CHECK24-Beratungsprotokoll gelesen - fast keine Daten | FIXED |
| KI-094 | MEDIUM | correctness | Merge ergaenzte leere Teilfelder der Anschrift aus der ANDEREN Anschrift (Strasse der einen + Zusatz der anderen); abweichende Stammdaten waren nicht waehlbar | FIXED |
| KI-092 | HIGH | correctness | E-Signatur: zweite Fortschreibung vergibt dieselben Bildnamen (`/D24Sig4x0` doppelt) - ein Bild faellt weg | FIXED |
| KI-091 | LOW | correctness | E-Signatur: fertiges PDF nicht PDF/A-konform; Zeichen ausserhalb WinAnsi umschrieben (Bestand 0/1424) | OPEN |
| KI-062 | HIGH | correctness | E-Signatur: /Resources als Referenz -> Bilder in verschachteltes /Resources geschrieben, "XObject unknown" (8 von 11 Vorgaengen) | FIXED |
| KI-055 | HIGH | correctness | E-Signatur: Firmenlogo/-stempel im fertigen PDF unsichtbar (Stempler setzt EINE Farbe -> weisse Flaeche) | FIXED |
| KI-056 | HIGH | correctness | E-Signatur: indirektes `/Contents`-Array -> Seite fuer poppler kaputt, Unterschrift faellt weg | FIXED |
| KI-057 | MEDIUM | correctness | E-Signatur: Seitenvorschau zeigt nach Abschluss weiter das ORIGINAL (ohne Unterschriften) | FIXED |
| KI-058 | MEDIUM | correctness | E-Signatur: kein Selbsttest des fertigen PDF, kein Zustand "Fehler bei Fertigstellung" | FIXED |
| KI-059 | MEDIUM | correctness | `PdfDocument`: "Klartext ist juenger als Objekt-Strom" gilt bei Fortschreibungen nicht (Verdacht) | OPEN |
| KI-060 | LOW | correctness | `PdfStamper` schreibt Seitenobjekte immer mit Generation 0 (Verdacht) | OPEN |
| KI-063 | CRITICAL | correctness | Dubletten: Vater/Sohn mit gleicher E-Mail als "✓ sicher" angezeigt; Sammel- und Einzel-Merge ohne Widerspruchspruefung, anderer Vorname kein Widerspruch | FIXED |
| KI-064 | HIGH | correctness | Merge loescht die Duplikat-Akte HART: kein Archiv, kein Undo, alte Kundennummer nicht mehr suchbar | FIXED |
| KI-065 | HIGH | correctness | Merge loescht den Portal-Login des unterlegenen Kontos, wenn beide einen echten Zugang haben | FIXED |
| KI-066 | HIGH | correctness | Merge: `customer_family_relations` mit `related_customer_id` = Duplikat fallen per Kaskade weg (Rueckrichtung der Familienrolle verloren) | FIXED |
| KI-067 | MEDIUM | correctness | Merge: KI-Unterhaltung (`ai_conversations`, UNIQUE customer_id) des Duplikats wird still verworfen | WONT_FIX (Fehlbefund) |
| KI-068 | MEDIUM | correctness | Sammel-Merge auch fuer nur "moegliche" Dubletten (z. B. nur gleicher Name); Vorgabe: Massen-Merge nur fuer sichere | FIXED |
| KI-069 | MEDIUM | correctness | Anschrift doppelt nummeriert ("Nagelshof 20 51"): Hausnummer in `address_street` UND Feld; Haushalts-Schluessel weicht ab | FIXED |
| KI-095 | MEDIUM | correctness | Gemeinsam genutzte Kontaktdaten (Familien-E-Mail, Festnetz, Konto der Eltern) erzeugten immer wieder dieselben Verdachtspaare | FIXED |
| KI-061 | MEDIUM | testing | Signatur-Tests pruefen nur `/Subtype /Image` im Text, nie die SICHTBARKEIT - KI-055/056 blieben deshalb unentdeckt | FIXED |
| KI-048 | LOW | testing | `ReportsDashboardTest::test_verlaengerung_ist_ablauf_im_zeitraum_ohne_kuendigung` scheitert am 1. eines Monats (datumsabhaengig) | FIXED |
| KI-050 | MEDIUM | correctness | Krankenkassen-Bestaetigung an den Arbeitgeber: nicht erkannt, Service-Adresse der Kasse als Kunden-E-Mail | FIXED |
| KI-051 | MEDIUM | correctness | Namenspartikel (Al/El/Abu/bin/van/von) landeten im VORnamen: "Yusuf Al" + "Rahman" | FIXED |
| KI-052 | LOW | maintenance | Wissensbasis-Dateien kollidierten bei jedem parallelen Zweig (immer dieselbe Zeile) | FIXED |
| KI-053 | MEDIUM | correctness | Antrag auf Familienversicherung: Mitglied, Partnerin und Kinder nicht erkannt (als Geburtsurkunde der Ehefrau gelesen) | FIXED |
| KI-054 | MEDIUM | correctness | `GeburtsurkundeParser` loeste am Stichwort im Kleingedruckten aus und beanspruchte fremde Formulare | FIXED |
| KI-040 | HIGH | security | Mitarbeiterverwaltung lud jedes Konto: Kundenkonto -> manager, sperren, loeschen | FIXED |
| KI-027 | MEDIUM | security | E-Signatur: Code-Versand unbegrenzt, Fehlversuche je Code zurueckgesetzt | FIXED |
| KI-028 | MEDIUM | security | HTML-Injection per innerHTML in Such-/Trefferlisten | FIXED |
| KI-029 | MEDIUM | correctness | E-Mail-Eingang: Kundensuche fuer Support 403 (tot) | FIXED |
| KI-030 | MEDIUM | concurrency | E-Signatur: gleichzeitiges Absenden -> doppelter Abschluss | FIXED |
| KI-033 | MEDIUM | business-logic | Oeffentliche Formulare ordnen ungepruefte Anfragen per E-Mail einer Kundenakte zu | FIXED |
| KI-038 | LOW | security | `/reset-password` verriet per Meldung, ob ein Konto existiert | FIXED |
| KI-039 | LOW | concurrency | Doppelklick auf Registrierungs-Bestaetigung -> HTTP 500 | FIXED |
| KI-031 | LOW | correctness | WhatsApp: mehrere Rufnummern in einer Zustellung -> erstes Konto | FIXED |
| KI-032 | LOW | security | Sprachumschalter folgte fremdem Referer | FIXED |
| KI-034 | LOW | business-logic | Abmeldelink wirkt schon beim GET (Link-Scanner) | OPEN (Betreiber-Entscheidung) |
| KI-035 | LOW | security | 2FA-Schalter AUS entwertet eingerichtete zweite Faktoren | OPEN (Betreiber-Entscheidung) |
| KI-036 | LOW | maintenance | `ActivityLog.meta` doppelt kodiert (~85 Schreibstellen) | FIXED |
| KI-037 | LOW | security | SvgSanitizer liess externe `url()`/`@import` durch | FIXED |
| KI-002 | HIGH | ops/security | Turnstile-Schluessel in Produktion nicht belegt | OPEN (Betreiber) |
| KI-004 | HIGH | ops | Sicherung auf dem Server nicht belegt in Betrieb | OPEN (Betreiber) |
| KI-008 | HIGH | legal | KI-Assistent/KI-Training: DPA, Datenschutz, Verzeichnis | OPEN (Betreiber) |
| KI-012 | MEDIUM | legal | Rechtstexte: TODOs; Turnstile-Absatz jetzt vorhanden | IN_PROGRESS |
| KI-003 | MEDIUM | security | Netzseite: keine Host-Firewall, Origin ungeprueft | OPEN (Betreiber) |
| KI-009 | MEDIUM | legal | E-Signatur: Formerfordernis ungeklaert | OPEN (Betreiber) |
| KI-013 | MEDIUM | ops | Worker und Cron nicht aus dem Repo belegbar | OPEN (Betreiber) |
| KI-001 | LOW | security | `can_see_all_customers` Default `true` | FIXED (07.12.2026, Betreiber-Entscheidung 04.12.2026) |
| KI-005 | LOW | feature-gap | BIMI: Zertifikat + Auslieferungsort | OPEN (Betreiber) |
| KI-018 | LOW | maintenance | phpstan in netzbeschraenkter Umgebung nicht installierbar | OPEN (Umgehung belegt, siehe Eintrag) |
| KI-007 | MEDIUM | ux-i18n | 21 Kundentexte ohne arabische Uebersetzung | FIXED |
| KI-006 | LOW | correctness | Einladungsmail nennt nicht vergebene Rechte | FIXED |
| KI-010 | LOW | security | Interne Kennungen am Vertragsdatensatz | FIXED (Waechter-Test) |
| KI-011 | LOW | testing | Termine, Ankuendigungen, Tarifrechner ohne Tests | FIXED |
| KI-014 | LOW | ops | Standard-Locale `en` in Konsole/Queue | FIXED |
| KI-015 | LOW | maintenance | CI: gemischte Action-Versionen | FIXED |
| KI-016 | LOW | maintenance | Tote Breeze-Reste | FIXED (Mail-Anbieter-Konfiguration: WONT_FIX) |
| KI-017 | LOW | maintenance | `autoprefixer` ungenutzt | FIXED |
| KI-019 | MEDIUM | security | Jeder Mitarbeiter konnte jede Ankuendigung loeschen | FIXED |
| KI-020 | LOW | correctness | Termin: `assigned_to` ungeprueft (500er unter MySQL) | FIXED |
| KI-021 | LOW | ux-i18n | Registrierungsseite AR: Haekchen ueber dem Text | FIXED |
| KI-022 | HIGH | security | Provisionsbetrag in der Vertragsakte fuer jedes Personal sichtbar | FIXED |
| KI-024 | HIGH | ops | `main` seit PR #354 rot (PHPStan-Baseline verwies auf geloeschte Datei) - #354 nie ausgeliefert | FIXED |
| KI-023 | HIGH | correctness | TARIFCHECK24-Status falsch gedeutet (1 = "bestaetigt", 3 unbekannt), kein Rechnungs-Upload | FIXED |

FIXED wird zu VERIFIED, sobald der PR gemergt und die CI (inkl. MySQL-Lauf
und PHPStan) auf `main` gruen ist.

---

## Befunde im Detail

### KI-103 - Host-Header-Vergiftung bei Reset- und Bestaetigungslinks
- **Category** security · **Severity** HIGH · **Status** FIXED
- **Location** `app/Mail/PasswordResetMail.php`, `RegisteredUserController::sendVerificationMail`
- **Description** `route()` baut absolute Adressen aus dem Host der laufenden Anfrage, und es gibt keine Host-Liste (`trustHosts`). `POST /forgot-password` mit `Host: angreifer.example` und der Kennung (E-Mail ODER Kundennummer) des Opfers verschickte eine echte Dienstly24-Mail, deren Link samt gueltigem Reset-Token auf den fremden Host zeigte. Ein Klick des Opfers = Kontouebernahme (Kunden haben keinen zweiten Faktor). Voraussetzung auf dem Server: der vHost nimmt fremde Host-Header an - aus dem Repository nicht feststellbar (UNKNOWN), bei einem Einzel-vHost aber der Normalfall.
- **Fix (12.11.2026)**: `App\Support\VertrauterHost::route()` - auf einem eigenen Host (APP_URL, Portal-/Admin-Adresse, Website-/Staging-Hosts) unveraendert, sonst feste Basis (Kunde -> `portal_url`, Personal/Partner -> `admin_url`). Bewusst kein `trustHosts` (ein vergessener eigener Host waere ein Totalausfall).
- **Betreiber (empfohlen, zusaetzlich)**: in nginx einen Standard-vHost anlegen, der unbekannte Hosts mit 444 abweist.
- **Test** `Security/HostHeaderVergiftungTest` (scheitert ohne den Fix)
- **Discovered** 12.11.2026 (System-Audit)

### KI-104 - Ersatzcodes erneuern ohne gemeinsame Bremse
- **Category** security · **Severity** LOW · **Status** FIXED
- **Location** `TwoFactorController::regenerate`
- **Description** Der Weg nimmt einen Code an, hing aber nicht am Limiter `2fa:<id>|<ip>` (Regel aus KI-042) und protokollierte Fehlversuche nicht. Nur aus einer bereits bestaetigten Sitzung erreichbar: wer eine solche Sitzung uebernimmt, konnte den Code mit 10/min durchprobieren und sich mit einem Treffer frische Ersatzcodes (= dauerhaften zweiten Faktor) erzeugen.
- **Fix (12.11.2026)**: `sperreGreift` + `fehlversuch(..., 'ersatzcodes')` wie Abfrage und Einrichtung.
- **Test** `Security/ZweiFaktorEinrichtungUmgehungTest::test_ersatzcodes_erneuern_zaehlt_fehlversuche_und_sperrt`

### KI-105 - Kundendaten im Browser-Cache
- **Category** security · **Severity** LOW · **Status** FIXED
- **Location** `app/Http/Middleware/SecurityHeaders.php`
- **Description** Laravel sendet `Cache-Control: no-cache, private`; die Seite wird gespeichert und nach dem Abmelden zeigt die Zurueck-Taste (gemeinsam genutzter Rechner) die Kundenakte wieder.
- **Fix (12.11.2026)**: `no-store, private` fuer HTML unter `/admin`, `/portal`, `/partner`; Downloads unberuehrt.
- **Test** `Security/ContentSecurityPolicyTest::test_anwendungsseiten_werden_nicht_im_browser_gespeichert`

### KI-106 - CI-Actions mit Geheimniszugriff nur per Tag gepinnt
- **Category** ops/security · **Severity** MEDIUM · **Status** OPEN
- **Location** `.github/workflows/deploy.yml` (Job `deploy`: `appleboy/ssh-action@v1.2.5`; ausserdem `shivammathur/setup-php@v2`)
- **Description** Ein Tag ist verschiebbar: wird das Fremd-Repository uebernommen, laeuft fremder Code mit `SSH_PRIVATE_KEY` und Root-Deploy auf dem Produktionsserver. Abhilfe: auf vollstaendigen Commit-SHA pinnen (Dependabot aktualisiert SHA-Pins) oder den SSH-Schritt ohne Fremd-Action schreiben. Nicht in diesem PR geaendert: der SHA muss gegen GitHub geprueft werden, das war in der Audit-Umgebung nicht erreichbar.
- **Discovered** 12.11.2026

### KI-152 - Energieportal-Screenshot: Telefon/E-Mail/IBAN fehlen manchmal
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `App\Services\Ocr\TesseractTextExtractor::portalSeiteNachlesen`, `EnergiePortalAuftragParser`
- **Description** Betreiber-Meldung 11.12.2026 mit zwei Mainova-Screenshots desselben Kunden (Strom + Gas): im einen fehlten Telefon und E-Mail, im anderen E-Mail und IBAN. Gemessen: nicht der Parser, sondern die OCR. Die Seitenanalyse PSM 3 ordnet die Spalten mit gepunktet unterstrichenen Beschriftungen je Bild anders und laesst ganze Zeilen weg ("Mail:", "Konto:", "IBAN:"; aus "BLZ:" wurde "E", die Telefonzeile war damit unlesbar).
- **Fix (11.12.2026)**: Auftragsseiten werden zusaetzlich als Block (PSM 6) gelesen - zuerst im Original, dann vergroessert; es gewinnt der Lauf mit mehr Kontakt-/Bankangaben. Logo-Rauschen vor der Strasse ("L Musterstr.") faellt weg. Grenze: der BIC kann verlesen sein (5/S), die IBAN ist per Pruefziffer gesichert.
- **Test** `EnergiePortalOcrNachlesenTest` (5 Faelle, 3 scheitern ohne den Fix)
- **Discovered** 11.12.2026 (Betreiber)

### KI-151 - Eingang: NAFI-Kfz-Antrag fuer eine Neuzulassung nicht erkannt
- **Category** cost/correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `App\Services\Ai\TemplateParsers\NafiKfzAntragParser`
- **Description** Betreiber-Upload 11.12.2026 (R+V, Lkw bis 3,5 t, NAFI): "das System erkennt weder Auftrag noch Vertrag". Gemessen (pdftotext -layout): kein Parser griff. Der NAFI-Parser verlangte als Kern Kennzeichen ODER FIN - beim Antrag fuer ein neu anzumeldendes Fahrzeug steht aber nur der Zulassungsbezirk ("MA") und "---". Das trifft jeden Antrag zu einer Neuzulassung.
- **Fix (11.12.2026)**: Kern auch Versicherer plus eVB-Nummer bzw. HSN/TSN; Bezirk/fehlende FIN stehen in der Zusammenfassung, nie als Kennzeichen. Zusaetzlich "Typschluessel" -> TSN und Selbstbeteiligung Teil-/Vollkasko. Am echten PDF geprueft: Antrag, R+V, Beitrag, SF, Teilkasko + SB, Schutzbrief, HSN/TSN, Kundin und IBAN werden gratis gelesen.
- **Test** `NafiKfzAntragParserTest` (3 neue Faelle, die zwei positiven scheitern ohne den Fix)
- **Discovered** 11.12.2026 (Betreiber)

### KI-150 - FIN mit O/I aus der OCR verworfen
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `ValidatesExtractedFields::validatedVehicle`, `FahrzeugscheinParser`, `AnalyzeDocumentJob`
- **Description** Betreiber-Hinweis 08.12.2026: die OCR liest die Ziffer 0 oft als "O" (seltener 1 als "I"). Eine FIN enthaelt nach ISO 3779 nie I/O/Q. Der Parser suchte nur Woerter OHNE I/O/Q, `validatedVehicle` verwarf solche Werte - die FIN fehlte dann ganz, die Suche ueber die FIN lief ins Leere. Ein Q wurde ebenso still verworfen.
- **Fix (08.12.2026)**: `App\Support\FinNormierung::ausDokument()` setzt O -> 0 und I -> 1 zurueck (eindeutig laut Norm) und liefert einen Hinweis, der in der Zusammenfassung steht ("FIN korrigiert (O als 0 gelesen) – bitte prüfen"); Q -> keine FIN, Hinweis "FIN enthält Q – bitte manuell prüfen". Gilt fuer JEDE Quelle (Parser, KI, Heuristik). Der Parser sucht FIN-Kandidaten mit O/I/Q; eine saubere Fassung derselben FIN schlaegt die verlesene. Die Zuordnung bleibt ein Vorschlag; das Vertragsformular lehnt getippte I/O/Q weiterhin ab (KI-108).
- **Test** `tests/Unit/FinNormierungTest.php`, `FahrzeugscheinZuordnungTest` (6 von 7 neuen Tests scheitern ohne den Fix)
- **Discovered** 08.12.2026 (Betreiber-Hinweis)

### KI-149 - Fahrzeugschein: nur Fahrzeugdaten, Zuordnung erst nach Bestaetigung
- **Category** privacy/correctness · **Severity** HIGH · **Status** FIXED
- **Location** `FahrzeugscheinParser`, `AnalyzeDocumentJob`, `DocumentIntakeService`, Dokumenten-Eingang
- **Description** Betreiber-Vorgabe 08.12.2026: aus dem Fahrzeugschein duerfen nur FIN, Erstzulassung, HSN, TSN, Kraftstoff, Getriebe, Farbe, Hersteller und Modell gelesen werden. Der Parser (KI-130) las zusaetzlich Kennzeichen, Zulassung auf den Halter, Leistung und Name/Anschrift des Halters, die KI-Antwort ebenso; ein FIN-Treffer (96) ordnete das Dokument AUTOMATISCH zu, ein Kennzeichen mit gleichem Familiennamen ebenfalls. Farbe und Getriebe wurden nie gelesen.
- **Fix (08.12.2026)**: Whitelist `FahrzeugscheinParser::FELDER`, `nurFahrzeugdaten()` beschneidet JEDE Quelle (auch KI) und bildet Zusammenfassung/Titel neu; Treffer nur ueber die FIN, immer Stufe `confirm`; Eingang fragt "Soll das Fahrzeug diesem Kunden zugeordnet werden?" bzw. "Neues Fahrzeug anlegen oder manuell zuordnen?"; Uebernahme nach Bestaetigung mit Version History, Kennzeichen/Halter nie angefasst; ein spaeteres Dokument mit derselben FIN fuellt nur LEERE Kennzeichen-/Zulassungsfelder.
- **Test** `FahrzeugscheinZuordnungTest`, `FahrzeugscheinBestaetigungTest` (14 von 18 scheitern ohne den Fix)
- **Discovered** 08.12.2026 (Betreiber-Auftrag)

### KI-148 - Entgeltabrechnung ohne Beschaeftigungsdaten, Arbeitgeber ohne Verlauf
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `GehaltsabrechnungParser`, `DocumentIntakeService::applyExtractedToCustomer`, Kundenakte
- **Description** Die DATEV-Abrechnung (Spec Abschnitt 7) nennt SV-Nr., Steuer-ID, Personalnummer, Steuerklasse, Eintritt und Stunden - gelesen wurden nur Name, Anschrift, Kasse, IBAN und der Arbeitgeber als Text. Der Arbeitgeber war ein freies Feld je Kunde: kein Abgleich zwischen Kunden desselben Betriebs, bei einem Wechsel wurde der alte Name verdraengt oder der neue verworfen, Eintritt/Austritt/Stunden hatten keinen Platz.
- **Fix (06.12.2026)**: Tabellen `arbeitgeber` (je Betrieb ein Datensatz) und `beschaeftigungen` (Verlauf, Personalnummer/Brutto verschluesselt); Parser liefert `data.beschaeftigung`, SV-Nr. (mit Geburtsdatums-Probe) und Steuer-ID (Pruefziffer) streng getrennt; Uebernahme-Gruppen `tax_id`/`beschaeftigung`; Karte "Beschaeftigung / Arbeitgeber" in der Kundenakte.
- **Test** `BeschaeftigungArbeitgeberTest` (Regressionsfall Abschnitt 7 synthetisch)
- **Discovered** 04.12.2026 (Master-Spezifikation Abschnitte 7, 8, 11)

### KI-147 - Abweichende Dokumentwerte still verworfen, keine Feld-Herkunft
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `DocumentIntakeService::applyExtractedToCustomer`, `HealthFamilySetupService`, `admin/partials/family_member_card`
- **Description** Die Uebernahme fuellte nur leere Felder; nannte ein Dokument einen ANDEREN Wert (Geburtsdatum, Anschrift nach Umzug, Kasse), wurde er ohne Spur verworfen - niemand sah die Abweichung. Woher ein Wert stammt und ob ihn jemand geprueft hat, war nirgends festgehalten; Widersprueche zwischen zwei Dokumenten einer Person standen nur als Text-Hinweis in der Pruefmaske. Die Familienkarte zeigte Steuer-ID im Klartext. Es fehlten Geburtsland, Staatsangehoerigkeits-Code, KV-Status/Versicherungsbeginn des Kunden und Familienstand/Staatsangehoerigkeit je Mitglied.
- **Fix (05.12.2026)**: Tabelle `kunden_feldherkunft` (Status automatisch/unklar/bestaetigt/korrigiert/widerspruch, abweichender Wert verschluesselt), Widerspruch statt stillem Verwerfen, Entscheidung in der Kundenakte (`customer.feldherkunft`), neue Felder, Kennungen auf der Familienkarte verdeckt.
- **Test** `KundenfelderHerkunftTest`
- **Discovered** 04.12.2026 (Master-Spezifikation Abschnitte 9, 11, 13)

### KI-146 - Vorgang ohne Erkennungs-Uebersicht, Dokumente ohne Mitglied
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `SmartDocumentUploadController::buildBatchMeta`, `createCustomerFromDocuments`, `admin/documents_inbox`
- **Description** Der in 3a gespeicherte Umschlag `data.erkennung` wurde nirgends gezeigt: ein "vermuteter" oder "unbekannter" Typ war in der Pruefmaske nicht zu erkennen und nur ueber erneute Analyse aenderbar; die Urkunden-Beziehungen flossen nicht in den Vorschlag; die Geburtsurkunde des Kindes hing nach der Anlage nur an der Akte des Vaters.
- **Fix (04.12.2026)**: Block "Erkannte Dokumente" mit Typ-Korrektur (protokolliert), Beziehungen im Vorschlag, `customer_family_id` je Mitglied.
- **Test** `ErkennungVorgangTest`
- **Discovered** 04.12.2026 (Phase-3-Plan)

### KI-145 - Aufenthaltsgestattung/Duldung unbekannt
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (Typ) / OPEN (Felder)
- **Location** `DokumentSignaturen`, `Document::AI_TYPES`
- **Description** Zwei Handyfotos einer Aufenthaltsgestattung ergaben "sonstiges"; die OCR zerlegt die Ueberschrift ("nthaltsgestattund"). Typ jetzt ueber die Auflagen-Texte und die Etikett-MRZ "NAD<<" (gemessen: "vermutet"). Felder (Name, Geburtstag, Geburtsort "Ort; SYR", Anschrift) liest noch keine Vorlage - PR 3e.
- **Test** `UniverselleErkennungTest::test_aufenthaltsgestattung_ueber_auflagen_trotz_zerlegter_ueberschrift`
- **Discovered** 04.12.2026 (Betreiber-Upload)

### KI-144 - Gehaltsabrechnung DATEV/ADP: Arbeitgeber, Geburtsdatum, Kasse fehlten
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `GehaltsabrechnungParser`
- **Description** "Abrechnung der Brutto/Netto-Bezuege" war kein bekannter Titel; die Absenderzeile ("Firma*Strasse*PLZ Ort") wurde nicht gelesen; das Geburtsdatum steht nur zweistellig ("010193"); als Kasse wurde ein Beitragssatz-Feld gelesen. Jetzt Absenderzeile + Rechtsform, Geburtsjahr nur mit bestaetigender RVNR, Kasse aus der Namensliste.
- **Test** `UniverselleErkennungVorlagenTest` (DATEV + Handyfoto + Gegenprobe ohne passende RVNR)
- **Discovered** 04.12.2026 (Betreiber-Upload)

### KI-143 - Heiratsurkunde als "Rechnung", Geburtsurkunde vom Foto nicht erkannt
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `HeuristicDocumentClassifier` (erster Treffer), `GeburtsurkundeParser`
- **Description** Eine uebersetzte Heiratsurkunde mit angeheftetem Finanzamtsschreiben wurde ueber das erste passende Stichwort zur Rechnung; es gab weder Typ noch Parser. Die Geburtsurkunde vom Foto scheiterte an "Ort, Tag und Uhrzeit der Geburt" und an Beschriftungen mit EINEM Leerzeichen. Jetzt `HeiratsurkundeParser`, Punkte-Klassifikation mit Sicherheit, Seitenanalyse.
- **Test** `HeiratsurkundeParserTest`, `UniverselleErkennungVorlagenTest::test_geburtsurkunde_vom_foto_mit_einfachem_leerzeichen`
- **Discovered** 04.12.2026 (Betreiber-Upload)

### KI-142 - Familien-Anlage: Name eines Kindes, keine Transaktion
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `SmartDocumentUploadController::createCustomerFromDocuments`, Eingangs-Dialog
- **Description** Im Browser nachgestellt: das Namensfeld des Dialogs war aus dem Ausweis des Kindes vorbelegt; `applyManualName` ueberschrieb damit die gewaehlte Hauptperson - die Akte hiess wie das Kind und trug die Versichertennummer des Vaters, das Kind stand zusaetzlich als Familienmitglied darin. Ausserdem: Felder ANDERER Personen (Ausweisnummer, Geburtsort, Versichertennummer) flossen aus der zusammengefuehrten Extraktion in die Akte; Kunde, Zuordnung und Familie entstanden ohne Transaktion.
- **Fix (04.12.2026)**: Hauptperson-Wahl fuellt das Namensfeld; ein Name einer ANDEREN erkannten Person wird serverseitig ignoriert; die Akte bekommt nur die Angaben der Hauptperson (Kontaktdaten bleiben); alles in EINER Transaktion, verschobene Dateien werden bei einem Fehler zurueckgelegt.
- **Test** `FamilienKartenErkennungTest::test_anlage_uebernimmt_nur_angaben_der_hauptperson`, `::test_fehler_bei_der_familie_legt_nichts_an`
- **Discovered** 04.12.2026 (Browser-Pruefung)

### KI-141 - Familienvorschlag: Hauptperson ohne Beleg
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `FamilyBundleService::suggestHauptIndex`
- **Description** Vorgeschlagen war "der aelteste Mann" - im gemeldeten Fall der vierjaehrige Sohn (beim Vater fehlte das Geschlecht). Zusammengefuehrt wurde nur ueber den exakten Namen.
- **Fix (04.12.2026)**: Vorschlag NUR mit Beleg (Arbeitsvertrag, Gehaltsabrechnung, Mitgliedsbescheinigung der Person); sonst oder bei mehreren null + Warnung. Personen ueber Versichertennummer/Name/aehnlichen Vornamen zusammengefuehrt, nie bei widerspruechlichem Geburtsdatum. Beziehung und Status getrennt vorgeschlagen; Warnungen (Kind ab 16, beschaeftigtes Kind, fehlendes Geburtsdatum); Bestandsabgleich 40/30/20 ab 70 Punkten.
- **Test** `FamilienKartenErkennungTest`, `HealthFamilySwitchTest`
- **Discovered** 04.12.2026 (Betreiber-Screenshot)

### KI-140 - Mehrere Karten in einem Dokument
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CompositeDocumentTemplateParser`, `LiestDeutscheAusweiskarte::mrzNamenszeile`
- **Description** Adobe-Scan-Seiten mit Aufenthaltstitel UND Gesundheitskarte: der erste Parser gewann, die zweite Karte (Geburtsdatum, Anschrift) ging verloren. Vorder- und Rueckseite auf zwei Seiten erkannte der Ausweis-Parser zusammen gar nicht. "JAK00" in der MRZ-Namenszeile liess die Rueckseite durchfallen.
- **Fix (04.12.2026)**: bei einem Kartentreffer laufen die uebrigen Kartenparser auf dem ganzen Text UND je Seite; Ergebnis in `data.weitere_karten`, dieselbe Person ergaenzt nur LEERE Felder. 0/1 hinter Buchstaben in der MRZ-Namenszeile = O/I.
- **Test** `FamilienKartenErkennungTest`
- **Discovered** 04.12.2026

### KI-139 - Karten auf farbigem Grund (CamScanner)
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `TesseractTextExtractor`, `DocumentAnalyzer`, `AufenthaltstitelParser::frontNames`
- **Description** Normale OCR: "10 an MUSTER" ohne Vornamen, "Lina Muster er" - kein Parser griff.
- **Fix (04.12.2026)**: Ersatzlesung (`LiestErsatzfassung`): Schwarz-Weiss nach dem hellsten Farbkanal (Schwelle 110), PSM 6 - nur wenn kein Parser griff oder eine Karte ohne vollstaendigen Namen kam. Randrauschen vor/hinter Namen wird abgeschnitten.
- **Test** `OcrErsatzlesungTest`, `FamilienKartenErkennungTest`
- **Discovered** 04.12.2026

### KI-138 - Gesundheitskarte: Werbespruch als Name, KVNR ohne Pruefung
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `GesundheitskarteParser`
- **Description** Die ERSTE passende Zeile galt als Name - auf der DAK-Karte der Spruch "Ein Leben lang" (OCR "Em Loben Cang"). Versichertennummer ohne Pruefziffer ("1424938176" fiel weg), Kasse nur aus Text neben dem IK.
- **Fix (04.12.2026)**: Name = LETZTE Namenszeile vor der Nummer, Werbesprueche (auch verlesen) nie; `App\Support\Krankenversichertennummer` (Pruefziffer, Reparatur hoechstens 2 Zeichen, nur bei eindeutiger Lesart); `App\Support\KassenIk` (nur auf echten Karten belegte IK).
- **Test** `KrankenversichertennummerTest`, `FamilienKartenErkennungTest`
- **Discovered** 04.12.2026 (Betreiber-Screenshot)

### KI-137 - Hausnummer geht in der Kundenakte verloren
- **Category** correctness/data-loss · **Severity** HIGH · **Status** FIXED
- **Location** `AdminController::customerEdit/customerUpdate` (`splitAddress`), `CustomerAutoCreationService::createFromUnmatched`, `DocumentIntakeService::applyExtractedToCustomer`/`mergeExtractions`
- **Description** Gemeldet: nach dem Hochladen "Koetzer Weg" in der Akte, Feld "Nr." leer, obwohl das Dokument "Koetzer Weg 12" nennt. Die Erkennung trennte richtig und die Anlage schrieb `address_house_number`. Das Bearbeiten-Formular las aber NUR die Alt-Spalte `address`, und die Anlage setzte diese als "Strasse, PLZ Ort" OHNE Nummer - im Formular stand "Nr." leer, und jedes Speichern schrieb die leere Nummer zurueck (Datenverlust). Dazu: feldweise Uebernahme/Zusammenfuehrung konnte Strasse und Nummer aus ZWEI verschiedenen Anschriften mischen.
- **Fix (27.11.2026)**: Formular liest die strukturierten Spalten (`formAddress`, Alt-Spalte nur Rueckfall); `Anschrift::trenne()` ist die EINE Trennregel (auch "Nr. 12", "Str.25", Komma am Ende) fuer Dokumente, KI, OCR und Formular; Anlage schreibt die Nummer auch in `address`; Anschrift wird als BLOCK uebernommen/zusammengefuehrt (nur bei gleicher Strasse ergaenzt). Bestand: `kunden:hausnummer-nachtragen` (Probelauf, `--ausfuehren`), nur belegte Nummern, nie ueberschreiben.
- **Test** `KundendatenUndHausnummerTest`, `tests/Unit/AnschriftTrennenTest.php`
- **Discovered** 27.11.2026 (Betreiber-Screenshot)

### KI-136 - Fehlerliste: SQL-Werte in der gespeicherten Meldung
- **Category** security/legal · **Severity** MEDIUM · **Status** FIXED
- **Location** `App\Support\ErrorRecorder::record`
- **Description** Die Seite verspricht "nur technische Angaben". Laravel haengt an eine `QueryException` aber die SQL-Anweisung MIT eingesetzten Werten an, MySQL nennt den doppelten Wert selbst ("Duplicate entry '738015177'"). In der Liste standen Vertragsnummern und Kunden-UUIDs.
- **Fix (25.11.2026)**: `ErrorRecorder::meldung()` speichert die Treiber-Meldung mit ausgeblendeten Werten plus die Anweisung mit PLATZHALTERN (`getSql()`); Migration `2026_11_25_120000_fehlermeldungen_ohne_sql_werte` bereinigt den Bestand. Die Werte stehen weiter nur in der Logdatei.
- **Test** `ErrorVisibilityTest::test_datenbankfehler_ohne_eingesetzte_werte`
- **Discovered** 25.11.2026 (Fehlerliste des Betreibers)

### KI-135 - Dokumenten-Eingang: vergebene Vertragsnummer / abhaengiges Kind = 500er
- **Category** correctness/usability · **Severity** HIGH · **Status** FIXED
- **Location** `DocumentIntakeService::createContractFromExtraction`, `SmartDocumentUploadController` (assign, createCustomer, createCustomerFromDocuments, assignDocumentsToCustomer)
- **Description** `contracts.contract_number` ist systemweit eindeutig, die Identitaets-Suche schaut nur in die EIGENE Akte. Nannte ein Dokument die Nummer eines Vertrags an einer anderen Akte, scheiterte `Contract::create` an der Unique-Sperre (Fehlerliste: `create_customer_batch` 16.11., `assign` 14.10.). Ebenso die `AbhaengigerKundeException` aus `Contract::saving` (29.10.). Im Stapel-Weg war der Kunde da schon angelegt und die Dokumente zugeordnet - der Mitarbeiter sah nur "Fehler".
- **Fix (25.11.2026)**: vor dem Anlegen wird die Nummer systemweit geprueft (`VertragsnummerVergebenException`, nennt den anderen Kunden NIE); der Controller faengt beide fachlichen Ablehnungen (`vertraegeAnlegen`), die Zuordnung bleibt, es entsteht kein Vertrag, der Grund steht als `contract_hinweis` in der Erfolgsmeldung. Nie geraten: kein Umhaengen, keine Nummer weglassen.
- **Test** `SmartDocumentUploadTest::test_vergebene_vertragsnummer_bricht_die_zuordnung_nicht_ab`
- **Discovered** 25.11.2026 (Fehlerliste des Betreibers)

### KI-134 - Provisionsimport: TypeError in `withContract()` (134 Auftreten)
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CommissionContractBuilder::byExactName`
- **Description** Das Lauf-Gedaechtnis haelt je Name `'ambiguous'`, `null` oder die Kunden-ID. Die ID ist eine UUID - also ebenfalls ein String, und `is_string()` gab sie als "mehrdeutig" zurueck. Ab der ZWEITEN Zeile desselben Namens landete die UUID als `$customer` in `withContract(Customer ...)`: TypeError, Bestaetigung brach ab, Vertraege fehlten.
- **Fix (25.11.2026)**: nur `'ambiguous'`/`null` direkt zurueckgeben, sonst den Kunden laden.
- **Test** `ContractCommissionImportTest::test_zwei_vertraege_desselben_neuen_kunden_in_einer_datei`
- **Discovered** 25.11.2026 (Fehlerliste des Betreibers, letztes Auftreten 12.09.)

### KI-133 - Berichte: Zahlen nicht nachvollziehbar (Karte, Ueberfaellig, Tickets, Trend)
- **Category** correctness/usability · **Severity** MEDIUM · **Status** FIXED
- **Location** `DashboardAnalyticsService`, `ReportController::index`, `admin/reports.blade.php`, `partials/analytics/kpi_card`
- **Description** Betreiber-Ansicht 25.11.2026: "1.488 Kunden ausgewertet", gleichzeitig "230 ohne PLZ nicht enthalten" - die Anteile (NRW 22,6 %) bezogen sich auf alle 1.488 (F1). "8 bereits ueberfaellig", die Tabelle zeigte nur 2 auslaufende, die 8 waren nirgends aufrufbar (F2). Vorgaenge: 9 gesamt, Status-Zeilen ergaben 8 - ein Status ausserhalb der vier fiel still heraus (F3). "+324 % vs. Vorjahr" ohne die Vergleichszahl - ein unvollstaendig erfasstes Vorjahr sah wie ein Rekord aus (F4). Und keine Zahl liess sich bis zu den Kunden/Vertraegen dahinter oeffnen.
- **Fix (25.11.2026)**: Karte mit `gesamt` (auf der Karte) und `alle`; Liste `ueberfaellig`; Zeile "Anderer / kein Status"; Vergleichszahl an jeder Trend-Angabe; Drill-down-Listen ueber dieselbe Abfrage wie die Kachel (siehe CLAUDE.md "BERICHTE 2.0").
- **Test** `BerichteDrillDownTest` (F1-F4 scheitern ohne den Fix), `ReportsDashboardTest::test_karte_weist_kunden_ohne_plz_getrennt_aus` angepasst
- **Discovered** 25.11.2026 (Betreiber)

### KI-132 - Handyfoto seitlich gelesen: EXIF-Ausrichtung, Graustufen, Fahrzeugschein ohne Beschriftungen
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `TesseractTextExtractor` (Aufrichten + Graustufen im zweiten Lauf), neu `App\Support\ExifAusrichtung`, `App\Support\FinVerlesen`, `FahrzeugscheinParser`, `DocumentIntakeService::findVehicleMatch`
- **Description** Betreiber-Foto 23.11.2026 (echter Fahrzeugschein): die OCR lieferte 3 Zeilen (Bruchstuecke der Anschrift). Ursache: das Telefon speichert das Bild HOCHKANT und vermerkt die Drehung nur im EXIF-Feld Orientation (hier 8); Browser zeigen es richtig herum, Tesseract nicht - es las seitlich. Betrifft JEDES so gespeicherte Handyfoto im Eingang, nicht nur Fahrzeugscheine. Aufgerichtet blieb es duenn (42 lesbare Woerter): der gruen gemusterte Grund verschluckt in Farbe die Schrift. Und der Parser verlangte die kleinen Beschriftungen ("Amtliches Kennzeichen", "Vorname") und "Teil I" sauber gelesen - am Foto steht "Teil |", die Beschriftungen fehlen ganz, die TSN "733" ist rein numerisch, und in der FIN kam ein "B" als "E" an.
- **Fix (23.11.2026)**: (1) Bild vor der OCR nach EXIF aufrichten (`ExifAusrichtung`, dieselbe Regel nutzt jetzt `ImagesToPdfService`). (2) Zweiter Lauf (nur bei duennem Text) liest zusaetzlich eine GD-Graustufen-Fassung; es gewinnt der Lauf mit mehr lesbaren Woertern (gemessen 42 -> 86, mit Ueberschrift, Kennzeichen, FIN, Anschrift). (3) Parser: "Teil |"/"Teil!"; ohne Beschriftungen genuegt Ueberschrift-Anfang + FIN-Wort + Formularaufdruck (nie bei Versicherung/Beitrag/Antrag); Kennzeichen ohne Beschriftung nur, wenn im ganzen Text genau EINES; TSN numerisch erlaubt; Hausnummer ohne angeklebtes Rauschen. Namen bleiben leer, wenn sie im Rauschen stehen (nicht raten). (4) Verlesene FIN wird NIE repariert (Pruefziffer ergab 4 gueltige Kandidaten), sondern mit dem Bestand verglichen: genau ein Kunde mit einer FIN, die in EINEM verwechselbaren Zeichen abweicht = Vorschlag, automatisch nur, wenn das Kennzeichen auf denselben Kunden zeigt. Gemessen an der echten Aufnahme: 3,5 s OCR, Kennzeichen, HSN/TSN, Erstzulassung, Kraftstoff, Strasse erkannt; Grenze: die PLZ kam verlesen an (Pruefung im Review).
- **Test** `FahrzeugscheinZuordnungTest` (4 neue Faelle, Fixture = Tesseract-Ausgabe mit ausgetauschten Daten), `tests/Unit/FotoAusrichtungTest.php`
- **Discovered** 23.11.2026 (Betreiber)

### KI-131 - Antrags-Zusammenfassung: Werte getrennt von ihren Beschriftungen
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `TarifcheckKfzAntragUebersichtParser`
- **Description** Betreiber-Meldung 23.11.2026 (KRAVAG-Screenshot): "Name, Anschrift, Bankkonto, E-Mail werden nicht erkannt". Nachgestellt (Chromium + Tesseract, erfundene Daten): bei diesem Layout liefert die OCR je Karte erst ALLE Beschriftungen, dann die Werte. Der Parser las nur "Beschriftung + Wert" in einer Zeile bzw. der Folgezeile - es fehlten Name (dort stand die E-Mail), Kontoinhaber (dort stand "225.000 km", IBAN verworfen), Kilometerstand; dazu "monatiich" statt "monatlich", "153, 11 €" (2x vergroessert), der Tarif hinter "KRAVAG-Allgem. Vers." und der zweizeilige Tarif-/Modellname.
- **Fix (23.11.2026)**: Rueckfallwege nur fuer den getrennten Fall: Name = erste Zeile MIT Anrede in den naechsten vier Zeilen; Kontoinhaber = Name DIREKT ueber dem Vermerk "(Versicherungsnehmer)" (ohne Vermerk keine IBAN); km-Stand nur als EINZIGER km-Wert und ohne Fahrleistung; Zahlweise am Wortanfang; Komma-Leerzeichen nur vor "€"; Gesellschaft auch mit Bindestrich-Zusatz; Zeile auf "mit/und/plus/ohne/inkl." wird mit der naechsten verbunden; Modell um ein einzelnes Folgewort ergaenzt. Die bisherigen Testeingaben liefern unveraendert dasselbe.
- **Test** `TarifcheckKfzAntragUebersichtParserTest` (2 Fassungen + Gegenprobe ohne Vermerk)
- **Discovered** 23.11.2026 (Betreiber)

### KI-130 - Fahrzeugschein: Kunde und Vertrag ueber FIN/Kennzeichen
- **Category** usability · **Severity** HIGH · **Status** FIXED
- **Location** neu `App\Services\Ai\TemplateParsers\FahrzeugscheinParser`, `DocumentIntakeService::findVehicleMatch`, `AnalyzeDocumentJob`
- **Description** Betreiber-Wunsch 23.11.2026: ein Fahrzeugschein-Foto soll Kunde und Vertrag ueber Kennzeichen oder FIN finden und die Daten ins System bringen. Es gab keinen Parser (nur die Heuristik), und die Fahrzeug-Identitaet wurde nur als Zuordnungs-VORSCHLAG genutzt, nie fuer die automatische Zuordnung.
- **Fix (23.11.2026)**: Parser liest nach der FORM der Werte (OCR vermischt die Spalten, gemessen an einer Chromium-Nachbildung als PNG und JPEG): FIN (einziges 17-stelliges Wort ohne I/O/Q), Kennzeichen, Halter, Anschrift, Erstzulassung + HSN/TSN, Hersteller/Modell, Kraftstoff, Leistung, Zulassungsdatum. `findVehicleMatch`: FIN bei genau EINEM Kunden = automatisch; Kennzeichen allein = Vorschlag, automatisch nur mit passendem Familiennamen; mehrere Kunden = nichts. Danach ergaenzt `linkMatchingContract` die leeren Fahrzeugfelder des Vertrags (Version History).
- **Test** `FahrzeugscheinZuordnungTest` (7 Faelle)
- **Discovered** 23.11.2026 (Betreiber)

### KI-129 - Itzehoer-Kfz-Versicherungsschein nur per KI lesbar
- **Category** cost/correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `App\Services\Ai\TemplateParsers\ItzehoerKfzPoliceParser`, Reihenfolge in `AppServiceProvider`
- **Description** Betreiber-Meldung 23.11.2026 mit einem echten Schein: kein Parser griff, die Heuristik stufte ihn als "versicherungspolice" ein und uebernahm `info@itzehoer.de` als Kunden-E-Mail und die IBAN der Itzehoer aus dem Brieffuss.
- **Fix (23.11.2026)**: Gratis-Parser (Typ `kfz_vertrag`): VN aus dem Wertblock, Vers.-Nr., Beginn/Ablauf, Tarif, Gesamtbeitrag brutto + Zahlungsperiode, Fahrzeug (Kennzeichen, FIN, HSN/TSN, kW, Erstzulassung, Zulassung auf Halter, km-Stand, Fahrleistung), SF mit Sondereinstufung (Vertragsklasse + tatsaechliche Klasse, Grund nicht geraten), Deckung nur aus "Versicherungsumfang". Keine Bankdaten.
- **Test** `ItzehoerKfzPoliceParserTest` (6 Faelle, inkl. echter Kette aus dem Container)
- **Discovered** 23.11.2026 (Betreiber)

### KI-128 - Doppelte Dokumente im Bestand bereinigen
- **Category** usability · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `App\Services\Dokumente\DokumentDublettenService`, `App\Models\DokumentPapierkorb` (Tabelle `dokument_papierkorb`), `CustomerDocumentController::duplikateBereinigen`/`papierkorbWiederherstellen`, Befehle `dokumente:duplikate-bereinigen` und `dokumente:papierkorb-leeren`, `admin/customer_show.blade.php`
- **Description** Betreiber-Frage 23.11.2026 nach KI-126: "wie lassen wir das System die Dateien pruefen und das Doppelte loeschen?" KI-126 verhindert NEUE Duplikate; der Bestand vor dem Fix blieb doppelt.
- **Fix (23.11.2026)**: Papierkorb mit 30 Tagen Wiederherstellung (Betreiber-Entscheidung), Knopf in der Kundenakte + Server-Befehl (Probelauf zuerst), nur admin/manager. Nie raten: verschiedene Vertraege, Kundensicht, Verknuepfungen bleiben.
- **Test** `DokumentDuplikateBereinigenTest` (10 Faelle)
- **Discovered** 23.11.2026 (Betreiber-Frage)

### KI-126 - Kundenakte: dieselbe Datei wurde still doppelt gespeichert
- **Category** usability/correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CustomerDocumentController::storeDocument`/`documentReplace` (neu `findeKonflikte`, `ersetzeDatei`, `normalisiereDateiname`), `StoreCustomerDocumentRequest` (`bei_konflikt`), `AdminController::customer` (eager load `documents.uploader`), `admin/customer_show.blade.php` (Konflikt-Dialog, Badge "Doppelt", Duplikat-Hinweis beim Smart-Upload)
- **Description** Betreiber-Meldung 23.11.2026: "lade ich eine Datei hoch und spaeter noch einmal, erkennt das System nicht, dass sie schon da ist - es fragt weder nach Ersetzen noch sagt es 'bereits vorhanden'". Gemessen: `Document::boot` setzte zwar `content_hash`/`duplicate_of`, aber der Upload in der Kundenakte las das NIE aus; der Smart-Upload lieferte `duplicates` im JSON, die Seite zeigte sie nicht an. Zusaetzlich behielt `documentReplace` den Hash der ALTEN Datei.
- **Fix (23.11.2026)**: Pruefung VOR dem Speichern, nur in der EIGENEN Akte (fremde Akten verraten nichts): gleicher Inhalt (SHA-256) = "identisch", gleicher Name (ohne Browser-Zusatz "(1)") mit anderem Inhalt = "gleicher_name". Ohne Entscheidung 409 + Liste, es wird NICHTS gespeichert; der Dialog bietet "Alte ersetzen" (Datensatz bleibt, Datei + Hash neu), "Vorhandene ueberspringen", "Beide behalten". Ohne JS: Warnung statt stiller Ablage. In der Liste traegt die spaetere Kopie "Doppelt - schon vorhanden seit".
- **Test** `DoppeltesHochladenTest` (9 Faelle; 6 scheitern ohne den Fix)
- **Discovered** 23.11.2026 (Betreiber-Meldung)

### KI-127 - E-Mail-Anhaenge mit kodiertem Dateinamen
- **Category** ux-i18n · **Severity** LOW · **Status** FIXED
- **Location** neu `App\Support\Dateiname`, `EmailAttachmentService::storeFiles`, Anzeige in `admin/customer_show.blade.php`
- **Description** Am selben Screenshot sichtbar: "=?UTF-8?B?Q2FtU2Nhbm5lciDZodmk...?=" als Dokumentname (CamScanner-Datei mit arabischem Datum). Der Name wurde nie nach RFC 2047 dekodiert.
- **Fix (23.11.2026)**: Dekodierung beim Ablegen des Anhangs (alle drei Postfach-Anbieter laufen dort durch) und bei der Anzeige fuer den Altbestand; unsichtbare Richtungszeichen werden entfernt.
- **Test** `DoppeltesHochladenTest::test_mime_kodierter_anhangsname_wird_lesbar`
- **Discovered** 23.11.2026 (Nebenbefund)

### KI-125 - Eingang: zwei Vertraege eines Vorgangs zu einem verschmolzen
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `DocumentIntakeService::mergeExtractions`, neu `vertragsGruppen`/`createWeitereVertraege`, `SmartDocumentUploadController` (4 Zuordnungswege), Pruefmaske `documents_inbox.blade.php`
- **Description** Betreiber-Auftrag 23.11.2026 ("manchmal sind zwei Vertraege in den Unterlagen - Auto und Abschleppen/Pannenhilfe"). Gemessen: `mergeExtractions` nahm je Feld den ersten Wert aus IRGENDEINEM Dokument des Vorgangs. Kfz-Protokoll + Antrags-Bestaetigung + ADAC-Mitgliedschaft ergaben einen WGV-Kfz-Vertrag mit der ADAC-Mitgliedsnummer als Vertragsnummer; die Mitgliedschaft wurde nie angelegt.
- **Fix (23.11.2026)**: Gruppierung nach Sparte, Haupt-Sparte bildet den Vertrag, andere Sparten (und Eintraege, die ein Parser selbst liefert) werden `weitere_vertraege` und entstehen mit "Vertrag anlegen" als eigene Vertraege (Identitaets-Suche, kein Duplikat). Pruefmaske nennt sie vorher.
- **Test** `WeitereVertraegeTest` (4 Faelle; der Vorgangs-Fall scheitert ohne den Fix)
- **Discovered** 23.11.2026 (Betreiber-Auftrag, beim Umsetzen gemessen)

### KI-124 - Eingang: Kfz-Antrags-Zusammenfassung (Screenshot) nur per KI lesbar
- **Category** cost/correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `App\Services\Ai\TemplateParsers\TarifcheckKfzAntragUebersichtParser`, Reihenfolge in `AppServiceProvider`
- **Description** Betreiber-Auftrag 23.11.2026: kuenftig wird die Zusammenfassungsseite der Kfz-Antragsstrecke (Tarifcheck/CHECK24-Partnerrechner: "Ihr Beitrag", "Ihr Tarif", "Adresse des Versicherungsnehmers", "Angaben zum neuen Fahrzeug", "Zahlungsdaten") als Screenshot hochgeladen. Gemessen (Tesseract deu+eng, 2x vergroessert wie im Extraktor): die OCR liest die Seite fast fehlerfrei, aber KEIN Parser der Kette griff - das Bild waere "Sonstiges / KI empfohlen" geworden.
- **Fix (23.11.2026)**: eigener Gratis-Parser (Typ `kfz_vertrag`, Stufe `antrag`). Liest ueber das Beschriftungs-Vokabular (Spalten kommen gemischt bzw. nacheinander an), Gesellschaft aus dem Tarif-Block (Logo-Doppel "WGV/WGV" zaehlt einmal), Beitrag trotz verlesenem Info-Symbol ("©O58,28€"), Beginn nur als echtes Datum, Deckung nur aus "Versicherungsumfang", Kilometerstand -> `initial_mileage`, IBAN nur mit Pruefziffer UND Kontoinhaber = Versicherungsnehmer. "Thr" statt "Ihr" (verkleinerte Bilder) wird zurueckgesetzt. Steht vor `WgvKfzPoliceParser`; die Abschluss-Seite (Referenznummer) bleibt beim `AntragBestaetigungParser`.
- **Grenze**: bei starker JPEG-Kompression las Tesseract den Tarifnamen einmal falsch ("Stiel" statt "Optimal") - das ist nicht korrigierbar; die Zusammenfassung bittet deshalb, den Tarifnamen am Bild zu pruefen.
- **Nachtrag (23.11.2026, Betreiber-Upload als PDF-Scan)**: im Eingang weiterhin "Sonstiges Dokument / KI empfohlen" - die OCR des Scans las "Ihr Beitra" (Erkennung verlangte "Ihr Beitrag" woertlich) und den Tarif verstuemmelt. Mit 72 dpi nachgestellt; Erkennung und Beitrag haengen nicht mehr an der vollstaendigen Ueberschrift, ein unplausibler Tarifname bleibt leer.
- **Test** `TarifcheckKfzAntragUebersichtParserTest` (10 Faelle, inkl. echter Kette aus dem Container); am echten Screenshot als PNG, JPEG (Qualitaet 60) und auf 1000 px verkleinert gemessen.
- **Discovered** 23.11.2026 (Betreiber)

### KI-123 - Eingang: CosmosDirekt-Beitragsrechnung nur per KI lesbar
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `App\Services\Ai\TemplateParsers\CosmosDirektKfzBeitragsrechnungParser`, Reihenfolge in `AppServiceProvider`
- **Description** Betreiber-Meldung 22.11.2026: die Kfz-Beitragsrechnung der CosmosDirekt (digitale Textebene) landete als "Rechnung, 40 % sicher, OCR ohne KI, Kein Kunde gefunden" mit "KI empfohlen - wartet auf Freigabe". Kein Vorlagen-Parser kannte das Schreiben, die Heuristik liest bewusst keine Namen aus Freitext - ohne Name kein Kundenabgleich, und jede Cosmos-Beitragsrechnung kostete einen KI-Aufruf.
- **Fix (22.11.2026)**: eigener Gratis-Parser (Typ `kfz_vertrag`): Kunde aus dem Empfaengerblock (linke Spalte, rechts steht Werbetext auf derselben Zeile), Vertragsnummer, Kennzeichen, Tarif, SF-Klasse und Beitraege aus der Spalte des NEUEN Jahres, Teilkasko-SB, Werkstattbindung, Verkehrs-Rechtsschutz, Gesamtbeitrag + Zahlweise. Faelligkeit, Beitraege alt -> neu und Vergleichsbeitrag nur in der Zusammenfassung. Keine Bankdaten (Kunden-IBAN maskiert, Brieffuss-IBANs gehoeren der Cosmos). Steht hinter den anderen Kfz-Parsern; am echten PDF geprueft, dass keiner davor zugreift.
- **Test** `CosmosDirektKfzBeitragsrechnungParserTest` (3 Faelle, inkl. echter Kette aus dem Container)
- **Discovered** 22.11.2026 (Betreiber)

### KI-121 - Beratungs-/Makler-Wortlaut ohne Erlaubnis nach 34d GewO
- **Category** legal · **Severity** HIGH · **Status** FIXED
- **Location** `website/home`, `website/layout`, `website/hamburg`, `services/index`/`show`, Leistungsseiten (DB + `ServicePageSeeder`), `StructuredData`, Mails `customer_message`/`schutzbrief_renewal`/`registration_verification`/`contract_switch`, `legal/page`, `website/legal/agb`, `auth/login`, `portal/messages`, `CustomerMessageNotifier`, `AssistantPrompt`, `WebsitePrompt`, `lang/ar.json`
- **Description** Betreiber-Vorgabe 20.11.2026: Dienstly24 ist Tippgeber. Website und Mails sprachen von "anbieterunabhaengiger Beratung", "wir vergleichen", "persoenliches Angebot", "Ihr Berater", eine eigene Seite "Versicherungsmakler" und die Adresse `/versicherungsmakler-hamburg`; das Schema nannte den Betrieb `InsuranceAgency`; die KI-Prompts stellten Dienstly24 als "Versicherungs- und Energiemakler" vor.
- **Fix** Neutraler Wortlaut DE/AR ("Service- und Kontaktplattform", "Kontakt zu unserem zugelassenen Partner"), Hinweis "kein Versicherungsvermittler" auf jeder Seite mit Versicherungsbezug, Seite `so-arbeiten-wir` statt `versicherungsmakler`, `/dienstly24-hamburg` statt `/versicherungsmakler-hamburg` (beide alt -> 301), Schema `LocalBusiness`, Maklerpool-Abschnitt und zwei Kundenzitate mit Beratungsbezug entfernt, TIPPGEBER-REGEL in beiden KI-Prompts. Leistungsseiten in der DB per Ersetzungsliste `ServiceSeitenTexte` (Migration + `website:tippgeber-texte`, mit Sicherung; selbst gepflegter Text bleibt und wird gemeldet). Rechtsseiten (Impressum, Erstinformation, Datenschutz) bewusst unveraendert: dort steht, dass Beratung und Vermittlung ausschliesslich der Partner uebernimmt.
- **Test** `TippgeberTexteTest` (sichtbarer Text aller oeffentlichen Seiten DE+AR gegen die Wortliste)

### KI-120 - Wechsel-Erinnerung: Formulierungen und Fristfehler
- **Category** legal/correctness · **Severity** HIGH · **Status** FIXED
- **Location** `ContractSwitchReminderService`, `emails/contract_switch`, neu `VertragsErinnerung`, `ErinnerungsTexte`, `Kuendigungsfrist`
- **Description** Die Erinnerung versprach "Sparchance", "guenstigeren Tarif", "das beste Angebot sichern" und "Beratung" - unzulaessig ohne Erlaubnis nach 34d GewO. Ausserdem lief das Kfz-Fenster bis "Ende minus 1 Monat" (01.12. statt 30.11.): am Tag nach Fristablauf ging noch eine Wechsel-Mail raus.
- **Fix** Neue Vorlagen A/B im Tippgeber-Rahmen (DE/AR, HTML + Klartext), eine Fristregel, Job-Schalter je Sparte (nur Kfz aktiv), Kurzreferenz statt Vertragsnummer in WhatsApp.
- **Test** `VertragsErinnerungTest`, `KuendigungsfristTest`

### KI-122 - Eingang: Bestandskunde im OCR-Text nicht erkannt
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `HeuristicDocumentClassifier::findIban`, `AnalyzeDocumentJob`, `DocumentIntakeService::findSuggestions`/`mergeExtractions`, neu `App\Services\Matching\KundenImTextFinder`
- **Description** Betreiber-Meldung 21.11.2026: eine Familie (Wechsel der gesetzlichen Krankenversicherung) schickte Karten, Ausweise, Arbeitsvertrag und Heiratsurkunde; 11 Dokumente blieben mit "Kein Kunde gefunden" im Eingang. Alle liefen ueber die kostenlose OCR (KI nur nach Freigabe, KI-116). Ein Scan trug IBAN UND vollen Namen eines Bestandskunden ("DE58... 1:69 <Vorname> <Name> <Name>"). Zwei stille Ursachen: (1) die Heuristik liest bewusst keine Namen aus Freitext - ohne Name kein Abgleich; (2) die IBAN stand nicht allein auf ihrer Zeile und hatte keine Beschriftung, `findIban` fand sie nicht. Dazu: ein Dokument desselben Vorgangs war dem Kunden bereits zugeordnet, die Vorschlagsliste der uebrigen kannte ihn trotzdem nicht.
- **Fix (21.11.2026)**: `KundenImTextFinder` prueft im gelesenen Text (nur im Speicher, nie gespeichert), ob der volle Name eines VORHANDENEN Kunden dort steht (mind. 2 Teile, >= 8 Buchstaben, direkt hintereinander, auch Nachname vorn) oder seine IBAN (Pruefziffer). Ergebnis `ai_extracted.kunden_im_text` (nur ID + Grund ohne Namen); genau EIN Treffer wird Match mit Stufe `confirm` (Score <= 90 - nie automatisch zugeordnet), mehrere nur Vorschlaege. `findIban` faellt auf `ocrGermanIban` zurueck (IBAN mitten in der Zeile). Vorschlaege nennen zusaetzlich den Kunden, dem ein Dokument desselben `intake_batch` schon gehoert.
- **Nicht behoben (Betrieb)**: arabische Dokumente (Heiratsurkunde) liest die kostenlose Stufe nicht - Typ/Personen kommen nur ueber "Mit KI analysieren". Ein Vorgang mit MEHREREN Personen (Familie) ist weiterhin pro Person zuzuordnen.
- **Test** `KundeImDokumenttextTest` (6 Faelle; mit dem gemessenen OCR-Text)
- **Discovered** 21.11.2026 (Betreiber)

### KI-119 - Kundenportal offen ohne Erlaubnis nach 34d GewO
- **Category** legal/security · **Severity** HIGH · **Status** FIXED
- **Location** `App\Http\Middleware\KundenportalSperre`, `config/portal.php`, `App\Support\Kundenportal`, `PortalAccessService`, `PasswordResetLinkController`, Mails `ticket_reply`/`document_request`/`customer_message`, Website-Kopf/-Fuss, `WebChatController`
- **Description** Betreiber-Vorgabe 20.11.2026: Dienstly24 haelt keine Erlaubnis nach Paragraph 34d GewO, Kunden duerfen keinen Portalzugang haben. Portal, Anmeldung, Registrierung, Passwort- und Magic-Links waren offen; Mails und Website verlinkten das Portal; der einzige Kundenchat setzte eine Portal-Sitzung voraus.
- **Fix** Globaler Schalter `CUSTOMER_PORTAL_ENABLED` (Standard AUS), serverseitige Sperre mit Wartungsseite/503-JSON, Beenden bestehender Kundensitzungen, Nachlauf gegen jede Kundenanmeldung, keine Einladungen/Reset-Links an Kunden, Kontaktwege statt Portal-Links, Gast-Chat `/chat` (Kanal `webchat`) mit signiertem `?ref=` nur als interne Notiz, minimales Sperr-Protokoll.
- **Test** `KundenportalSperreTest`

### KI-114 - Dokumenten-Eingang: Vorgang nicht einem Bestandskunden zuordenbar
- **Category** usability/correctness · **Severity** HIGH · **Status** FIXED
- **Location** `SmartDocumentUploadController::createCustomerFromDocuments`/`createCustomer`, `admin/documents_inbox.blade.php`
- **Description** Betreiber-Meldung 20.11.2026: Bringt ein Bestandskunde neue Unterlagen (neuer Vertrag, Gesundheitskarte, Bankkarte ...), bot der Eingang fuer einen Vorgang bzw. eine Mehrfachauswahl nur "Neuen Kunden anlegen". Das scheiterte am Dubletten-Schutz mit "Es existiert bereits ein aehnlicher Kunde ... Bitte stattdessen zuordnen" - ohne Weg zur Zuordnung; die Vorschlagsliste im Vorgang war bewusst nicht klickbar. Jedes Dokument musste einzeln zugeordnet werden. Nebenbefund: die Meldung nannte den Namen auch dann, wenn der Kunde AUSSERHALB des Portfolios des Mitarbeiters lag. Nebenbefund 2: "Loeschen"/"Aufheben" in der dunklen Auswahlleiste waren seit den 3D-Knoepfen (19.11.2026) weiss auf weiss.
- **Fix (20.11.2026)**: neuer Endpunkt `admin.documents.assign_batch` (alle Dokumente in EINEM Schritt, dieselbe Zusammenfuehrung wie die Neuanlage, Abbruch bei Namenskonflikt oder fremd zugeordnetem Dokument); Knoepfe "Alle N bestehendem Kunden zuordnen" am Vorgang und "Bestehendem Kunden zuordnen" in der Auswahlleiste; Vorschlaege im Vorgang klickbar; die Dubletten-Meldung liefert den gefundenen Kunden mit und bietet "Alle Dokumente ... zuordnen" an - ausserhalb des Portfolios ohne Name/ID. Auswahlleiste: Ghost-Knoepfe mit transparentem Hintergrund.
- **Test** `BestandskundeStapelZuordnungTest` (6 Faelle, alle scheitern ohne den Fix); in Chromium nachgestellt
- **Discovered** 20.11.2026 (Betreiber)

### KI-116 - KI-Analyse lief ungefragt (Kosten)
- **Category** cost · **Severity** HIGH · **Status** FIXED
- **Location** `DocumentAnalyzer::analyze`/`acceptTemplateOrEscalate`, `EmailWorkflowService::process`, `inbox_doc_row.blade.php`
- **Description** Betreiber-Meldung 20.11.2026: "die Dateien werden automatisch mit KI analysiert - das System soll mich zuerst fragen, die Kosten sollen sehr stark sinken". Jedes Dokument, das die kostenlose Stufe nicht vollstaendig las (Heuristik nicht ausreichend, Vorlage ohne Vertragskern/Pflichtangabe), eskalierte still zu Claude. Zusaetzlich rief der E-Mail-Eingang fuer JEDE Mail der Kategorie "sonstige" die KI fuer einen blossen Kategorie-Vorschlag. Im Eingang trugen KI-Ergebnisse kein Kennzeichen - man sah nicht, was Geld gekostet hatte.
- **Fix (20.11.2026)**: Einstellung `dokumente_ki_nur_nach_freigabe` (Standard AN): statt zu eskalieren bleibt das kostenlose Ergebnis, `documents.ki_freigabe_offen` + Abzeichen "💰 KI empfohlen – wartet auf Freigabe"; Freigabe = Knopf "Mit KI analysieren" (admin/manager, Tageslimit, jetzt mit Kostenrueckfrage). `email_ki_vorschlag_automatisch` (Standard AUS). Abzeichen "🤖 KI, kostenpflichtig". Einstellungen -> "KI-Kosten".
- **Test** `KiNurNachFreigabeTest` (8 Faelle, alle scheitern ohne den Fix)
- **Discovered** 20.11.2026 (Betreiber)

### KI-117 - OCR verlor auf Kartenfotos fast alle Felder
- **Category** cost/correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `TesseractTextExtractor::extract`
- **Description** An der eingesandten BIG-Gesundheitskarte (EHIC) und der girocard GEMESSEN (Tesseract 5.3, deu+eng+ara, Bild->PDF->pdftoppm wie im Eingang): die Seitenanalyse PSM 3 stuft die hellen Feldkaesten einer Karte auf farbigem Grund als Bild ein - von der EHIC kamen nur Kopfzeile und Kartennummer (147-187 Zeichen), Name/Geburtsdatum/Versichertennummer fehlten. Als EIN Block gelesen (PSM 6) kamen alle Felder an.
- **Fix (20.11.2026)**: liefert der erste Lauf weniger als `OCR_ZWEITER_LAUF_UNTER_ZEICHEN` (600) Zeichen, folgt ein zweiter Lauf mit PSM 6; der Lauf mit mehr lesbaren Woertern gewinnt (keine Mischung, Gleichstand = erster Lauf). Briefe/Formulare (viel Text) sind nicht betroffen.
- **Test** `OcrKartenNachlesenTest` (Ersatz-Tesseract je PSM)
- **Discovered** 20.11.2026 (Betreiber)

### KI-118 - Gesundheitskarten-Parser an OCR-Text der EHIC gescheitert
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `GesundheitskarteParser`
- **Description** Selbst mit gutem OCR-Text griff der Parser nicht: (1) Gatter verlangte die exakte Ueberschrift, sie kam als "KRANKENVERSICRERUNGSKARTE"; (2) hinter "3. Name" haengte Rauschen ("Bane ee |"), das VOR dem echten Namen der Folgezeile gewann; (3) Vornamen und Geburtsdatum stehen in EINER Zeile ("Max 01/02/1990") und fielen durch die Namenspruefung.
- **Fix (20.11.2026)**: Gatter auch ueber verlesene Ueberschrift (KRANKENVERS...KARTE) oder die genormten Felder (Traeger-Kennnummer + Geburtsdatum); Wert = zuerst die Folgezeile, dann der Rest der Beschriftungszeile, jeweils nur wenn er zur Feldart passt; Namensteil = alles vor einem Datum.
- **Test** `GesundheitskarteEhicOcrTest` (gemessener Text, Daten ersetzt)
- **Discovered** 20.11.2026 (Betreiber)

### KI-115 - Bankkarte (girocard) lief immer in die kostenpflichtige KI
- **Category** cost · **Severity** MEDIUM · **Status** FIXED
- **Location** `app/Services/Ai/TemplateParsers` (fehlender Parser)
- **Description** Betreiber-Meldung 20.11.2026: eine Bankkarte stand im Eingang ohne "Vorlage, gratis" - die Karte wurde per KI gelesen. Es gab keinen Vorlagen-Parser; `KontaktdatenBlockParser` verlangt zwei Signale (IBAN allein reicht nicht), die Heuristik kennt keine Bankkarte.
- **Fix (20.11.2026)**: `BankkarteParser` (vor `KontaktdatenBlockParser`): kurzer Text, Kartenmerkmal (girocard/Debit/Maestro/V PAY/Visa/Mastercard), keine Formularwoerter, deutsche IBAN mit gueltiger Pruefziffer (OCR-Verwechslungen ueber `RepairsOcrText`). Karteninhaber nur bei GENAU einem Namenskandidaten. Typ `sepa_mandat` wie bisher.
- **Nachtrag (20.11.2026, am Kartenfoto gemessen)**: Logos ("girocard", "V PAY") sind Grafiken und fehlen im OCR-Text - als Kartenmerkmal genuegen jetzt auch die Beschriftungen "IBAN ... Gueltig bis"; der Karteninhaber ist die Zeile DIREKT ueber "IBAN" (Rauschen aus dem Motiv wie "NER TR" galt sonst als zweiter Name). Ein verstuemmelter Name wird nie uebernommen.
- **Test** `BankkarteParserTest` (inkl. echter Kette aus dem Container)
- **Discovered** 20.11.2026 (Betreiber)

### KI-113 - E-Signatur-Liste: Darstellung und Vorschau
- **Category** usability · **Severity** LOW · **Status** FIXED
- **Location** `resources/views/admin/signatures/index.blade.php`, `Admin\SignatureController::preview`, `SignedPdfBuilder::build`, Route `admin.signatures.preview`
- **Description** Betreiber-Meldung 19.11.2026 (Screenshot): bis zu fuenf flache Knoepfe je Zeile draengten die Dokumentspalte aus dem Bild; anders als in Kunden/Tickets kein •••-Menue; "Anzeigen" ohne Schnellvorschau wie im Rest des Systems.
- **Fix** Neu gestaltete Liste (erhabene Knoepfe/Reiter, Chips, •••-Menue), Schnellvorschau beim Ueberfahren mit dem AKTUELLEN Stand (auch teilweise unterschrieben, im Speicher gestempelt, ohne Protokollseite).
- **Test** `SignaturListeVorschauTest`
### KI-112 - E-Signatur: mehrere Personen mit derselben E-Mail
- **Category** usability · **Severity** MEDIUM · **Status** FIXED
- **Location** `SignatureSigner::teiltAdresseMit`, `SignatureSigningController::{show,done}`, `SignatureInvitationMail`, Views `signature/{sign,done,_layout}`, `emails/signature_invitation`, `admin/signatures/show`, `lang/{de,ar,en}/signing.php`
- **Description** Betreiber-Meldung 19.11.2026 (Vertrag mit zwei Personen, ein Postfach): beide Einladungen sahen gleich aus, die Unterschreiben-Seite nannte nur im Fliesstext den Namen und zeigte die Stellen der anderen Person gar nicht - der Kunde wusste nicht, wo er unterschreiben soll.
- **Fix** Kasten "Sie unterschreiben als" mit allen Personen und Zustand, fremde Stellen grau mit Namen, Name im Betreff und Hinweis bei geteilter Adresse, Hinweis auf die naechste Person auf der Fertig-Seite, Vermerk in der Beraterwelt.
- **Test** `SignaturMehrerePersonenTest`

### KI-111 - E-Signatur: unterschriebenes Dokument ergaenzen
- **Category** usability · **Severity** MEDIUM · **Status** FIXED
- **Location** `SignatureRequestService::ergaenzen`, `Admin\SignatureController::supplement`, `SignatureRequestPolicy::supplement`, Views `admin/signatures/{index,show}`, Migration `2026_11_19_110000_signatur_ergaenzen`
- **Description** Betreiber-Meldung 19.11.2026: nach dem Abschluss gab es keinen Weg, einen zweiten Kunden auf demselben Dokument unterschreiben zu lassen oder eine vergessene Stelle nachzuholen; "Neu anfordern" (KI-110) startet vom Original und verlangt alle Unterschriften erneut.
- **Fix** "Ergaenzen": neuer Entwurf mit dem UNTERSCHRIEBENEN PDF als Basis (`ergaenzt_id`), Unterzeichner uebernommen, keine Felder; das Ergebnis ist eine Fortschreibung des bisher unterschriebenen Dokuments. Offen: vom Mitarbeiter vorgegebener Text (Vermerk) als eigene Feldart.
- **Test** `SignaturErgaenzenTest`

### KI-110 - E-Signatur: Neu anfordern, Link ohne E-Mail, vertrauenswuerdige Einladung
- **Category** usability · **Severity** MEDIUM · **Status** FIXED
- **Location** `Admin\SignatureController::{link,reissue,send}`, `SignatureRequestService::{linkFor,reissue,send}`, `SignatureRequestPolicy::reissue`, Views `admin/signatures/{index,show,link}`, `emails/signature_invitation`, `lang/{de,ar,en}/signing.php`, Migration `2026_11_19_100000_signatur_neu_anfordern`
- **Description** Betreiber-Meldung 19.11.2026: (1) hat ein Kunde falsch unterschrieben, gab es keinen Weg, neu anzufordern (ein unterschriebener Vorgang wird zu Recht nie geloescht); (2) Unterschrift ging nur ueber die E-Mail - kein Link fuer WhatsApp, kein Unterschreiben auf dem Tablet im Buero; (3) Kunden hielten die Einladungs-Mail fuer Betrug. Loeschen (Entwurf) und Stornieren (versendet) gab es, aber nicht in der Liste.
- **Fix** "Erneut zur Unterschrift anfordern": neuer ENTWURF aus dem ORIGINAL (Unterzeichner + Felder uebernommen, keine Unterschrift), `replaces_id` verknuepft beide, ein offener Vorgang wird dabei storniert, der alte bleibt als Nachweis. "Ohne E-Mail bereitstellen" + je Unterzeichner "Link fuer WhatsApp" (vorformulierte Nachricht in seiner Sprache, QR-Code) und "Jetzt im Buero unterschreiben" (Mitarbeiter bestaetigt die Identitaet, Code-/Geburtsdatum-Abfrage entfaellt, Ereignis `onsite_identity_confirmed` mit Mitarbeiter). Einladung nennt das WhatsApp-Gespraech, den Zweck, den Ansprechpartner, die Adresse der Seite und einen WhatsApp-Knopf - in der Sprache des Unterzeichners. Liste: Loeschen/Stornieren/Neu anfordern.
- **Test** `SignaturNeuAnfordernUndLinkTest`

### KI-109 - WhatsApp-Webhook: Zustellungen ohne Spur abgewiesen
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `Webhooks\WhatsAppWebhookController::handle`, `WhatsAppAdapter::verifyWebhook`, `config/logging.php`
- **Description** Betreiber-Meldung 19.11.2026: Zustellmeldungen von Meta ("statuses", "failed") waren im Portal nicht auffindbar. (1) `/webhooks/whatsapp` protokollierte nichts - eine abgewiesene Zustellung hinterliess keine Spur. (2) Die Signatur wurde NUR mit der beim Embedded Signup kopierten `app_secret` des Kontos geprueft; wird das Secret bei Meta neu erzeugt und nur in der `.env` nachgezogen, endet jede Zustellung mit 403. (3) Signierte Zustellungen ohne `phone_number_id` (account_update u. a.) endeten immer mit 403 - Meta kann den Webhook bei anhaltenden Fehlern abschalten.
- **Fix (19.11.2026)**: eigener Log-Kanal `whatsapp_webhook` (`storage/logs/whatsapp-webhook-*.log`, 14 Tage) fuer jede Zustellung samt Abweisungsgrund und je fehlgeschlagener Zustellmeldung (code/title/message/details/recipient_id); Signatur gilt mit Konto- ODER Server-App-Secret derselben Meta-App; signierte Zustellungen ohne Kennung werden quittiert.
- **Test** `WhatsAppWebhookProtokollTest`
- **Discovered** 19.11.2026 (Betreiber)

### KI-108 - FIN mit Buchstabe O statt Ziffer 0 angenommen
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `Admin\ContractController::validateContract` (`vehicle.vin`, `escooter.vin`), `contract_kfz_fields.blade.php`, `contract_form_fields.blade.php`
- **Description** Betreiber-Meldung 18.11.2026: bei der Erfassung wird in der FIN "O" statt "0" getippt (z.B. `WFOPXX...` statt `WF0PXX...`). Die Validierung war nur `string|max:30`. Eine FIN nach ISO 3779 enthaelt NIE I, O oder Q; eine solche Nummer passt zu keinem Fahrzeug und faellt erst beim Versicherer auf. Der Dokumenten-Eingang lehnte I/O/Q schon immer ab (`validatedVehicle`), nur die Handerfassung nicht.
- **Fix (18.11.2026)**: Regel `App\Rules\Fahrgestellnummer` lehnt I/O/Q ab (mit Hinweis "0 statt O"), bewusst OHNE stille Umdeutung und ohne Laengenpruefung (E-Scooter/Altfahrzeuge haben kuerzere Nummern). Im Formular zusaetzlich `pattern`, damit der Browser schon vor dem Absenden warnt. Die Kfz-FIN wird jetzt wie beim E-Scooter grossgeschrieben gespeichert. Altbestand mit "O" wird beim naechsten Speichern des Vertrags zur Korrektur gemeldet.
- **Test** `FahrgestellnummerValidierungTest` (5 Faelle, alle scheitern ohne den Fix)
- **Discovered** 18.11.2026 (Betreiber)

### KI-107 - Ausgeblendete Fremdvertraege in der Upload-Auswahl
- **Category** correctness · **Severity** LOW · **Status** OPEN
- **Location** `PortalController::documents` / `documentUpload`, `SelfServiceController::contractChange`, `SmartDocumentUploadController::portalStore`
- **Description** Steht `portal_fremdvertraege` auf "ausblenden", filtern Liste und Detailseite ueber `ownPortfolio()`, diese vier Stellen aber nicht. Es sind die EIGENEN Vertraege des Kunden (kein Datenabfluss), aber die Einstellung wird nicht durchgehend eingehalten.
- **Discovered** 12.11.2026

### KI-049 - Dubletten-Seite: Handler-Skript syntaktisch kaputt
- **Category** functionality · **Severity** MEDIUM · **Status** FIXED
- **Location** `resources/views/admin/customer_duplicates.blade.php` (Registrierungsblock `@pushOnce('cspScripts')`)
- **Description** Bei der SEC-4-Umstellung (onclick -> `window.__h`) wurden zwei `confirm('…„Verwandte Kunden"…')`-Texte am geraden Anfuehrungszeichen abgeschnitten: im HTML blieb Restext hinter `data-h-submit` stehen, im Skript zwei nicht geschlossene Zeichenketten. Ein SyntaxError verwirft das GANZE Skript - damit fehlten auch die Handler der Sammel-Knoepfe "Ehepaar"/"Kein Duplikat" und die Rueckfrage der Sammel-Zusammenfuehrung. Kein 500er, keine Meldung: die Knoepfe taten einfach nichts (dieselbe Klasse wie die tote Dashboard-Suche, CLAUDE.md SEC-4 Falle 3). Der Waechter-Test prueft nur, DASS eine Registrierung existiert, nicht, dass das Skript gueltig ist.
- **Fix (01.10.2026)**: im Zuge von "Beziehung festlegen" neu geschrieben - Einzel-Rueckfrage per `data-confirm`, Sammel-Handler intakt, typografische Anfuehrungszeichen in den JS-Texten.
- **Discovered** 01.10.2026 (beim Umbau gelesen)
- **Hinweis**: zuerst als KI-046 vergeben; die Nummer war parallel in PR #365 belegt, deshalb KI-049.

### KI-046 - Erstwagen der Zweitwagenregelung in der Vorversicherung
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `contract_kfz_fields` (Vorversicherung, SF-Einstufung), `ContractVehicleDetail`
- **Description** Betreiber-Meldung 01.10.2026: Die Sondereinstufung eines Zweitwagens (z. B. SF 4) wird WEGEN eines anderen Vertrags gewaehrt. Dafuer gab es keinen Ort - der Erstwagen wurde in der Vorversicherung erfasst ("Vorheriger Versicherer: Zweite Wagen ADAC", "Vertragsnummer: AD-5406305005"). Die Vorversicherung beschreibt aber den Vorvertrag DIESES Fahrzeugs; die beiden Vertraege waren nicht verknuepft, nichts liess sich auswerten oder pruefen.
- **Fix (01.10.2026)**: Tabelle `vehicle_sf_references` (Bezug je Sparte, intern/extern, Halter, Snapshot, Nachweis, Pruefvermerk), `SfReferenceService` als einziger Schreibweg (Selbst-/Kreisbezug abgelehnt, Protokoll), `SfReferenceValidator` (Warnungen, optionale Pflicht), `SfReferenceNotifier` (Rueckstufung/Kuendigung/Loeschung des Erstwagens), Anzeige in beide Richtungen, Chip "Keine Vorversicherung" + Hinweis bei Zweitwagen-Text. Bestand: `kfz:zweitwagen-pruefen` (nur lesend). Tests `SfBezugsfahrzeugTest`, `KfzSfRegelnTest`.
- **Discovered** 01.10.2026 (Betreiber-Meldung)

### KI-047 - deleting-Listener am Vertrag brach die Kette ab
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `Contract::boot()` (`static::deleting` des Provisions-Stornos)
- **Description** Gefunden beim Bau von KI-046: der Listener war eine Pfeilfunktion und lieferte die ANZAHL der Stornobuchungen zurueck. Laravel feuert `deleting` als "until"-Ereignis - jeder Rueckgabewert ausser `null` beendet die Kette. Jeder spaeter registrierte `deleting`-Listener am Vertrag lief deshalb nie, ohne Fehlermeldung. Bisher gab es keinen zweiten - der erste (Benachrichtigung beim Loeschen eines Erstwagens) waere still ausgefallen.
- **Fix (01.10.2026)**: Listener als Block ohne Rueckgabewert; Provisionslogik unveraendert. Test `SfBezugsfahrzeugTest::test_kuendigung_und_loeschung_des_erstwagens_werden_gemeldet` (scheitert ohne den Fix).
- **Discovered** 01.10.2026

### KI-048 - Dashboard-Test scheitert am Monatsersten
- **Category** testing · **Severity** LOW · **Status** FIXED
- **Location** `tests/Feature/ReportsDashboardTest.php` (`test_verlaengerung_ist_ablauf_im_zeitraum_ohne_kuendigung`)
- **Description** Der Test legt den Ablauf auf `now()->startOfMonth()->addDays(2)`. Am 1. eines Monats liegt dieses Datum in der Zukunft und zaehlt (noch) nicht als Verlaengerung - der Test ist an diesem Tag rot, unabhaengig vom Code. Auf `main` am 01.10.2026 nachgestellt (Basislauf vor jeder Aenderung).
- **Fix (01.10.2026, PR #365)**: der Test blockierte am 1. Oktober die Pflicht-Checks des PRs (beide Testjobs rot, Deploy uebersprungen) und wurde deshalb hier mitbehoben. Der Code war richtig ("Dieser Monat" = Monatserster bis heute), falsch war das Testdatum. Jetzt steht die Uhr fest auf dem Monatsersten (`travelTo`), der Ablauf ist der Monatserste selbst. Gegenprobe: mit dem alten Datum ist der Test nun an JEDEM Tag rot, nicht nur am Ersten.
- **Discovered** 01.10.2026

### KI-063 - Dubletten: Familienmitglieder als "sicher" und per Ein-Klick zusammenfuehrbar
- **Category** correctness · **Severity** CRITICAL · **Status** FIXED
- **Location** `DuplicateDetectionService`, `Admin\DuplicateController`, `admin/customer_duplicates`, `admin/customer_merge`
- **Description** Vom Betreiber gemeldet (Screenshot): Fadi Saleh (geb. 14.06.1971) und Ahmad Yusuf Saleh (geb. 2002) standen als "44 % · Wahrscheinlich · ✓ sicher" in der Liste - Vater und Sohn, nur wegen derselben E-Mail. Vier Ursachen: (1) die Kennzeichnung "sicher" las nur den Score (>= 40), nicht den Widerspruch; der Score kommt aus dem Import-Abgleich und vergibt fuer ein abweichendes Geburtsdatum lediglich 0 Punkte statt einer Sperre. (2) Die Sammelauswahl ("Alle auswaehlen" + "Zusammenfuehren") pruefte gar nichts. (3) "Pruefen & zusammenfuehren" ebenfalls nicht. (4) Fehlte EIN Geburtsdatum, war ein anderer Vorname bei gleichem Nachnamen kein Widerspruch - "Alle sicheren" verschmolz solche Paare mit gemeinsamer IBAN automatisch. Ein Merge loescht die Duplikat-Akte (KI-064).
- **Fix (03.10.2026)**: EINE Klassifikation `classify()` (sicher / moeglich / moegliche Familie), die Anzeige und alle drei Merge-Wege lesen. Sicher nur bei gleichem Namen UND gleichem Geburtsdatum ohne Widerspruch. Widerspruch = abweichendes Geburtsdatum, abweichender Vorname (beidseitig ein Namensteil uebrig, Tippfehler toleriert) oder kein gemeinsamer Namensbestandteil -> "Moegliche Familie", ohne Prozentzahl, ohne Merge-Knopf. Sammel-Merge prueft JEDES Paar einer Gruppe. Einzel-Merge bei Widerspruch nur mit Bestaetigung + Begruendung (Admin), ActivityLog `customer_merge_override`. Paare mit Familienrolle (`customer_family_relations`) erscheinen nicht mehr. Test `DublettenFamilieTest` (10 Faelle, Kernfaelle ohne Fix rot).
- **Discovered** 03.10.2026

### KI-064 - Merge loescht die Duplikat-Akte hart
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CustomerMergeService::merge`
- **Description** `$duplicate->delete()` (kein SoftDeletes, kein Archiv): Undo unmoeglich, alte Kundennummer nur noch als Text im ActivityLog. Plan PR-3: `merged_into_id`/`archived_at`, Kundennummer-Alias, Undo 30 Tage.
- **Teil-Fix (04.10.2026, PR-3a)**: das Duplikat wird ARCHIVIERT (`merged_into_id`/`archived_at`, globaler Scope `Customer::SCOPE_NICHT_ARCHIVIERT`), die Kundennummer bleibt belegt und findet ueber die Suche den Hauptkunden, alte Links leiten weiter, Ketten zeigen immer auf die lebende Akte. Der unterlegene Zugang wird stillgelegt statt geloescht. `customer_merges` protokolliert umgehaengte und VERWORFENE Zeilen (vollstaendig, verschluesselt) - Grundlage fuer PR-3b. Loeschen des Hauptkunden nimmt Huellen und stillgelegte Konten mit (Art. 17 DSGVO). Test `MergeArchivTest`. Offen: Rueckgaengig (30 Tage) und Feldwahl in der Vorschau (PR-3b).
- **Fix (04.10.2026, PR-3b)**: `CustomerMergeUndoService` nimmt eine Zusammenfuehrung innerhalb von 30 Tagen zurueck (nur admin, Kundenakte); zurueck geht nur, was seither unveraendert am Hauptkunden liegt, der Rest wird gezaehlt und gemeldet. `kunden:zusammenfuehrungen-abschliessen` leert nach Fristablauf Protokoll und Stammdaten der Huelle, die Kundennummer bleibt als Alias. Test `MergeRueckgaengigTest` (9 Faelle). Die Feldwahl in der Vorschau ist eine Erweiterung, kein Teil dieses Befunds (Fahrplan PR-3c).
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)

### KI-065 - Merge loescht den Portal-Login des unterlegenen Kontos
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CustomerMergeService::preservePortalAccount`
- **Description** Der unterlegene User wird geloescht, sobald keine Akte mehr auf ihn zeigt; seine Adresse wandert nur nach `email2`, wenn dort nichts steht. Bei einem Fehl-Merge verliert eine Person Zugang und Passwort. Plan PR-2: Merge sperren, wenn beide einen aktiven Zugang haben.
- **Fix (03.10.2026)**: `CustomerMergeService::mergeBlockers()` ist die EINE Sperrliste (Identitaets-Widersprueche + "beide haben einen aktiven Portalzugang" = echte Adresse, schon angemeldet, nicht deaktiviert). `merge()` selbst verweigert sich ohne Begruendung (`MergeBlockedException`) - jeder Aufrufweg ist damit abgedeckt. Uebersteuert ein Admin, wird der unterlegene, benutzte Zugang DEAKTIVIERT statt geloescht; Begruendung und Gruende stehen im ActivityLog. Test `MergeSperrenTest`.
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)

### KI-066 - Merge verliert die Rueckrichtung der Familienrolle
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `CustomerMergeService`, `customer_family_relations`
- **Description** `related_customer_id` laeuft nicht ueber den customer_id-Abgleich und kaskadiert beim Loeschen des Duplikats; eine Zeile Duplikat->Hauptkunde wird zum Selbst-Paar. Plan PR-2.
- **Fix (03.10.2026)**: `mergeFamilyRelations()` haengt BEIDE Spalten um, verwirft Zeilen zwischen Hauptkunde und Duplikat (kein Selbst-Paar) und bei Kollision die Zeile des Duplikats. Test `MergeSperrenTest::test_familienrolle_bleibt_in_beiden_richtungen_erhalten` (ohne Fix rot).
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)

### KI-067 - Merge verwirft die KI-Unterhaltung des Duplikats
- **Category** correctness · **Severity** MEDIUM · **Status** WONT_FIX
- **Location** `CustomerMergeService::deleteCollidingDuplicateRows`, `ai_conversations`
- **Description** UNIQUE(customer_id): existiert am Hauptkunden schon eine Zeile, wird die des Duplikats still geloescht (Zustand, Uebergabe, Zustaendiger). Plan PR-2.
- **Fehlbefund (03.10.2026)**: der UNIQUE auf `ai_conversations.customer_id` wurde mit `2026_09_06_110000_make_ai_channel_aware` entfernt (eindeutig ist jetzt `omnichannel_conversation_id`). Beide Unterhaltungen ueberleben den Merge - belegt durch `MergeSperrenTest::test_ki_unterhaltungen_beider_akten_bleiben_erhalten` (gruen auch ohne Aenderung). Der Eintrag bleibt als Nachweis stehen.
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)

### KI-068 - Sammel-Merge auch fuer nur moegliche Dubletten
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `Admin\DuplicateController::duplicatesMerge`
- **Description** Seit KI-063 werden Widersprueche ausgelassen, Paare der Klasse `moeglich` (z. B. nur gleicher Name) bleiben sammel-zusammenfuehrbar. Vorgabe: Massen-Merge nur fuer `sicher`. Plan PR-2.
- **Fix (03.10.2026)**: die Gruppenpruefung der Sammelauswahl laesst nur Gruppen durch, in denen JEDES Paar `sicher` ist und keine Merge-Sperre traegt; die uebrigen werden mit Grund gemeldet ("nicht eindeutig dieselbe Person"). Test `MergeSperrenTest` (2 Faelle).
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)

### KI-069 - Anschrift doppelt nummeriert ("Nagelshof 20 51")
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (08.10.2026)
- **Location** `Customer::fullAddress()`, `householdKey()`
- **Description** Strasse + Hausnummer + Zusatz werden ungeprueft zusammengesetzt; steht die Nummer schon in `address_street`, erscheint sie doppelt, und der Haushalts-Schluessel derselben Anschrift weicht ab. Plan PR-4.
- **Fix** PR-4: `App\Support\Anschrift` ist die EINE Regel. Dieselbe Nummer in Strasse und Feld wird einmal gezeigt; zwei VERSCHIEDENE Nummern ("Nagelshof 20" + "51") bleiben wie erfasst - geraten wird nie, welche stimmt. Der Haushalts-Schluessel gleicht "Straße"/"Strasse"/"Str." und Umlaute an. `php artisan kunden:anschriften-pruefen [--alle] [--csv=]` listet Widersprueche (nur lesend). Tests `GeteilteKontaktdatenTest`, `tests/Unit/AnschriftTest.php` (2 Faelle rot ohne den Fix).
- **Discovered** 03.10.2026 (Bestandsaufnahme Dubletten/Merge)
### KI-080 - E-Signatur: Felder auf die MediaBox bezogen
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `FeldGeometrie`, `PdfPage::alsSichtbereich`, `SignaturePageRenderer`, `PdfSichtbarkeit`
- **Description** Betrachter zeigen die CropBox, Vorschau und Stempler rechneten mit der MediaBox: ein Feld im abgeschnittenen Rand stand im Editor sichtbar, im Dokument nicht.
- **Fix** Neue Anfragen `feld_bezug = cropbox` (Vorschau mit -cropbox, Stempler/Selbsttest/Diagnose ueber den Sichtbereich); Bestand bleibt `mediabox`, keine Umrechnung. Test `SignaturQualitaetsmatrixTest::test_cropbox_feld_am_sichtbaren_rand`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-081 - Signaturprotokoll abgeschnitten
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `PdfStamper::appendProtocolPage`, `SignedPdfBuilder::protocolSections`
- **Description** Lange Zeilen liefen ueber den Rand, alles nach Seite 1 fiel still weg ("break 2"), Zustimmungstext nach 160 Zeichen und Bild-Hash nach 32 Zeichen abgeschnitten.
- **Fix** Umbruch nach Helvetica-Breiten, weitere Protokollseiten mit "Protokoll n / m", volle Texte. Tests `ProtokollUmbruchTest`, `SignaturQualitaetsmatrixTest::test_zustimmungstext_wird_umbrochen_nicht_abgeschnitten`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-082 - Signaturprotokoll ohne Umlaute
- **Category** ux-i18n · **Severity** LOW · **Status** FIXED (04.10.2026)
- **Location** `SignedPdfBuilder`, `lang/de/signing.php`
- **Description** "Geraet", "bestaetigt" usw., obwohl die WinAnsi-Schrift Umlaute kann.
- **Fix** Echte Umlaute; die alte Zustimmungs-Vorgabe wird in `consentTextFor()` weiter als Vorgabe erkannt. Test `test_umlaute_im_protokoll_und_in_feldern`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-083 - Unterzeichner-Link nach Abschluss zu lange gueltig
- **Category** security · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `SignatureSigningService::completeUnterSperre`, `SignatureSigningController::document`
- **Description** Nach dem Abschluss blieb der Link bis zu 30 Tage ein Lesezugang zum unterschriebenen Vertrag; CLAUDE.md behauptete "widerrufen".
- **Fix** Frist beim Abschluss auf 7 Tage (`NACHLAUF_TAGE`), danach HTTP 410. Test `SignaturQualitaetsgateTest::test_link_nach_dem_abschluss_nur_noch_kurz_lesend`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-084 - Keine Strukturpruefung beim Hochladen
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `PdfEingangspruefung`, `SignatureRequestService::createFromUpload`
- **Description** Beschaedigte PDF fielen erst beim Stempeln/Anzeigen auf; Verschluesselung wurde nur an den letzten 3000 Bytes erkannt.
- **Fix** qpdf --check, Reparatur per Neuschreiben mit erneuter Pruefung, hochgeladene Datei bleibt mit Hash (`upload_original_*`); Verschluesselung ueber den Trailer. Tests `test_beschaedigtes_pdf_wird_repariert_...`, `test_verschluesseltes_pdf_...`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-085 - Selbsttest zu schmal, kein Nachtlauf
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `SignedPdfVerifier`, `SignatureQualityGate`, `CheckSignatureQuality`
- **Description** Nur Bildfelder wurden geprueft, poppler-Meldungen und Struktur nicht; es gab keinen Lauf ueber den Bestand und keine Anzeige in der Beraterwelt.
- **Fix** Qualitaetsgate bei Versand, Abschluss, Neu-Erzeugen und nachts; Liste `/admin/signaturen/qualitaet`, Systemzustand, Glocke + Zusammenfassung. Tests `SignaturQualitaetsgateTest`, `SignaturQualitaetsmatrixTest`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-086 - Diagnose: Fehlalarm bei offenen Vorgaengen
- **Category** correctness · **Severity** LOW · **Status** FIXED (04.10.2026)
- **Location** `SignatureDiagnostics`
- **Description** Server-Lauf 04.10.2026: offene Vorgaenge mit deckendem Logo standen als "betroffen" da - die Bildanalyse beschrieb den ALTEN Stempler.
- **Fix** Offene Vorgaenge werden im Speicher gestempelt und am Bild geprueft; deckendes Bild ist nur noch Risiko. Test `test_diagnose_offener_vorgang_mit_deckendem_logo_ist_nicht_betroffen`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-087 - Original-Download nicht protokolliert
- **Category** ops · **Severity** LOW · **Status** FIXED (04.10.2026)
- **Location** `Admin\SignatureController::download`
- **Description** Nur der Download des unterschriebenen PDF stand im Protokoll.
- **Fix** Jeder Download wird protokolliert.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-088 - Zu helles Firmenbild
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (04.10.2026)
- **Location** `CompanySignatureAssetService::render`, `Bildfreistellung::sichtbarerAnteil`
- **Description** Ein sehr helles Stempelbild waere erst NACH dem Unterschreiben an der Pruefung gescheitert.
- **Fix** Ablehnung beim Hochladen. Test `test_zu_helles_firmenbild_wird_beim_hochladen_abgelehnt`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-089 - Keine formale Zustandsmaschine
- **Category** correctness · **Severity** MEDIUM · **Status** OPEN
- **Location** `SignatureSigningService`, `SignatureRequestService`
- **Description** Der Status wird an 9 Stellen direkt gesetzt, Uebergaenge werden nicht geprueft.
- **Fix** Geplant in Teil C (Ablehnen/Reaktivieren).
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-090 - Abschluss synchron im Request
- **Category** performance · **Severity** LOW · **Status** OPEN
- **Location** `SignatureSigningService::complete`
- **Description** Gemessen 108 ms (1 Seite) bzw. 1,1 s (12 Seiten); hochgerechnet ~18 s bei 200 Seiten mit je einer Unterschrift.
- **Fix** Auslagerung in einen Job erst bei Bedarf; Dauer steht je Vorgang in `render_ms`. Seit 07.10.2026 (Betreiber-Vorgabe) schreibt `SignatureQualityGate::vermerke()` ab `LANGSAM_MS` (5000 ms) eine Warnung ins Log - das Signal, wann der Job noetig wird. Test `InterneUnterschriftTest::test_langsame_fertigstellung_wird_gemeldet`.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-091 - Fertiges PDF nicht PDF/A, Schrift nur WinAnsi
- **Category** correctness · **Severity** LOW · **Status** OPEN
- **Location** `PdfStamper`
- **Description** Transparenz der Unterschrift und nicht eingebettete Helvetica; Zeichen ausserhalb WinAnsi werden umschrieben (Bestand 0 von 1424 Namen).
- **Fix** Eingebettete Unicode-Schrift erst bei Bedarf.
- **Discovered** 04.10.2026 (Audit E-Signatur Teil A, `docs/AUDIT_2026-10-04_SIGNATUR.md`)

### KI-095 - Gemeinsam genutzte Kontaktdaten als Dauer-Verdacht
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (08.10.2026)
- **Location** `DuplicateDetectionService` (Blocking + Signale)
- **Description** M2 des Berichts vom 03.10.2026: eine Familien-E-Mail, ein Festnetzanschluss, das Konto der Eltern oder ein Mehrfamilienhaus liessen sich nicht als "gemeinsam genutzt" kennzeichnen. Jedes Paar, das nur daran hing, stand dauerhaft in der Dubletten-Liste - und eine Liste, die immer dieselben falschen Treffer zeigt, wird nicht mehr gelesen.
- **Fix** PR-4: Tabelle `geteilte_kontaktdaten` (Art, HMAC des normalisierten Werts, maskierte Anzeige, Notiz, Ersteller). Ein markierter Wert bildet systemweit keinen Block und kein Signal mehr; der Wert wird aus den Akten ermittelt, nie aus dem Formular. Markieren/Aufheben nur admin/manager, ActivityLog `shared_contact_marked/_unmarked`. Test `GeteilteKontaktdatenTest` (7 Faelle rot ohne den Fix).
- **Discovered** 03.10.2026 (Bericht Schritt 1, M2)

### KI-094 - Merge mischte zwei Anschriften, abweichende Angaben nicht waehlbar
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (07.10.2026)
- **Location** `CustomerMergeService::fillMissingFields`
- **Description** Beim Zusammenfuehren gewann bei abweichenden Stammdaten immer der Hauptkunde, und jedes LEERE Feld wurde einzeln vom Duplikat ergaenzt. Hatten beide Akten verschiedene Anschriften und fehlte beim Hauptkunden z. B. der Hausnummer-Zusatz, entstand "Hauptstr. 5 b" - die Strasse der einen, der Zusatz der anderen Anschrift, eine Adresse, die es nicht gibt. Und war die neuere Angabe (Telefon, IBAN, Anschrift) beim Duplikat, gab es keinen Weg, sie zu uebernehmen.
- **Fix** PR-3c: `abweichendeFelder()` nennt die Gruppen, in denen beide Akten verschiedene Werte fuehren (Anschrift, Krankenkasse, Arbeitgeber als GANZES, sonst je Feld; Schreibweisen wie "Strasse"/"Str." gelten als gleich). Die Merge-Vorschau laesst je Gruppe waehlen (Voreinstellung Hauptkunde, IBAN/Steuer-ID maskiert); der Server ermittelt die Gruppen selbst neu und nimmt aus dem Formular nur die Wahl. Eine behaltene abweichende Gruppe wird nicht mehr teilweise ergaenzt. Der alte Wert steht im (verschluesselten) Merge-Protokoll; Rueckgaengig stellt ihn wieder her, wenn das Feld seither unveraendert ist. Test `MergeFeldwahlTest` (9 von 10 Faellen rot ohne den Fix).
- **Discovered** 07.10.2026 (Bau PR-3c)

### KI-092 - Zweite Fortschreibung: doppelte Bildnamen
- **Category** correctness · **Severity** HIGH · **Status** FIXED (07.10.2026)
- **Location** `PdfStamper::stampPage` (Bildname)
- **Description** Bildnamen hiessen `D24Sig<Seite>x<Zaehler>`. Wird ein bereits fortgeschriebenes PDF ein ZWEITES Mal gestempelt (interne Unterschrift, danach der Kunde - Teil B), vergab der zweite Lauf dieselben Namen: qpdf meldete "dictionary has duplicated key /D24Sig4x0", ein Betrachter verwirft dann eines der beiden Bilder. Vor Teil B gab es nur einen Stempellauf je Dokument, deshalb fiel es nie auf.
- **Fix** Der Name traegt die im ganzen Dokument eindeutige OBJEKTNUMMER des Bildes (`D24Sig<obj>`). Test `InterneUnterschriftTest::test_intern_kunde_endfassung_drei_hashes_und_sichtbar` (ohne den Fix "Fehler bei Fertigstellung").
- **Discovered** 07.10.2026 (eigener Test, Teil B)

### KI-097 - Checkbox/Radio als grauer Balken
- **Category** ux · **Severity** HIGH · **Status** FIXED (09.10.2026)
- **Location** `resources/css/components.css` (`.field input`)
- **Description** Betreiber-Meldung: in der Vertragsherkunft ("Ich aendere die Herkunft ... bewusst", "Kuendigung haben wir ... eingereicht") und beim Router standen Checkboxen als breiter grauer Balken, der Text rechts gequetscht, der Zustand nicht erkennbar. `.field input { width:100%; padding; background }` traf auch Checkbox/Radio; der `background`-Kurzwert loeschte zudem die Fuellung des forms-Plugins.
- **Fix** `.field input:where(:not([type=checkbox],[type=radio]))` (Spezifitaet unveraendert) + eigene Gestalt in `bedienung.css` (20 px, gruen + ✓, Fokusring); `.wahl`, `.segment`, `.schalter`. Browser-Sweep ueber alle Admin-Seiten: 0 Checkboxen breiter als 30 px.
- **Discovered** 09.10.2026 (Betreiber-Meldung)

### KI-098 - Abgeschnittene Popover
- **Category** ux · **Severity** HIGH · **Status** FIXED (09.10.2026)
- **Location** `admin/partials/beziehung_festlegen` (`.bz-panel` absolut in `.dupCard{overflow:hidden}`), ebenso `.pop-panel`, `[data-menu-panel]` in Tabellen
- **Fix** `ui.js` Abschnitt 7: offene Popover `position:fixed` am Ausloeser, Hoehe auf freien Platz begrenzt, Esc/Klick ausserhalb; "Beziehung festlegen" als Dialog mit fester Aktionsleiste. Im Browser bei 1366 und 820 px geprueft.
- **Discovered** 09.10.2026 (Betreiber-Meldung)

### KI-099 - Aufgabenliste mit unbekanntem Reiter
- **Category** security · **Severity** MEDIUM · **Status** FIXED (09.10.2026)
- **Location** `TaskController::index` - die Reiter-Bedingung kannte nur mine/customer/done; jeder andere Wert liess sie ganz weg.
- **Fix** Unbekannter Reiter = "Meine Aufgaben"; dieselbe Abfrage (`filterQuery`) speist die Sammelaktion, die zusaetzlich die Rechte als Bedingung traegt. Test `AufgabenSammelaktionTest::test_unbekannter_reiter_zeigt_keine_fremden_aufgaben`.
- **Discovered** 09.10.2026 (Code-Analyse beim Bau der Sammelaktionen)

### KI-102 - DEVK-Kfz-Police als CHECK24-Beratungsprotokoll gelesen
- **Category** correctness · **Severity** HIGH · **Status** FIXED (11.10.2026)
- **Location** Parser-Kette in `AppServiceProvider` (`Check24KfzProtocolParser` stand vorn, ein DEVK-Parser fehlte)
- **Description** Betreiber-Meldung 11.10.2026 mit einer echten "Anpassung Kfz-Versicherung" der DEVK, per pdftotext -layout durch die echte Kette nachgestellt. Die Police nennt CHECK24 als Vermittler ("Ihr Vertrag wurde online vermittelt ueber") und im Kleingedruckten das Wort "Beratungsprotokoll" ("siehe auch Hinweis im Beratungsprotokoll/Antrag"). Damit erfuellte sie alle drei Stichworte des `Check24KfzProtocolParser` (BERATUNGSPROTOKOLL + KFZ + CHECK24), und der Composite nimmt den ERSTEN Treffer: Ergebnis "CHECK24-Beratungsprotokoll Kfz" ohne Person und mit Vergleichs-Logik statt Police. Einen Parser fuer die DEVK-Police gab es nicht. Dieselbe Klasse wie KI-054 (Stichwort im Kleingedruckten) und die Lehre "spezialisiert vor generisch" (13.09.2026).
- **Fix** Neuer `DevkKfzPoliceParser` (Neuvertrag UND Anpassung), registriert VOR dem CHECK24-Protokoll. Die Kopftabelle (Beginn der Versicherung / Beginn der Aenderung / Ablauf) wird ueber die SPALTENPOSITION gelesen - bei der Anpassung ist "Beginn der Versicherung" leer, und der Reihe nach gelesen waere der Aenderungstag zum Vertragsbeginn geworden. Tests `DevkKfzPoliceParserTest` (6 Faelle, Kettentest rot ohne den Fix).
- **Discovered** 11.10.2026 (Betreiber-Meldung)

### KI-101 - NAFI-Kfz-Antrag: Klammerzusatz im Versicherer -> kein Vertrag
- **Category** correctness · **Severity** HIGH · **Status** FIXED (09.10.2026)
- **Location** `NafiKfzAntragParser::insurerName` (Feld "Versicherer / Risikotraeger")
- **Description** Betreiber-Meldung 09.10.2026 ("manchmal erkennt das System den Vertrag nicht"), am echten KRAVAG-Antrag nachgestellt (pdftotext -layout). Das Feld lautet "KRAVAG LOGISTIC (R+V)" - der Konzern steht in Klammern. Die Namensregel liess keine Klammern zu -> Versicherer leer -> ein Antrag ohne Vertragsnummer UND ohne Versicherer ergibt in `createContractFromExtraction` keinen Vertrag. Dieselbe Klasse wie KI-093 (dort Tarifkennung mit Schraegstrich): eine zu enge Zeichenregel an EINEM Feld, still. Daher "manchmal": es trifft nur Gesellschaften, deren Feld einen Klammerzusatz traegt.
- **Fix** Klammerzusatz wird vor der Pruefung abgetrennt (nur Klammer -> ihr Inhalt); Namensregel erlaubt zusaetzlich Komma und Apostroph. Rueckfall: ist das Feld unlesbar, gilt die Briefkopf-Zeile mit Rechtsform vor dem Titel (der Antrag ist an die Gesellschaft adressiert) - ohne Rechtsform wird nichts geraten. Tests `NafiKfzAntragParserTest` (3 neue Faelle, rot ohne den Fix, einer durch die echte Kette bis zum angelegten Vertrag).
- **Discovered** 09.10.2026 (Betreiber-Meldung)

### KI-100 - Datumsanzeige nach Browser-Sprache
- **Category** ux · **Severity** MEDIUM · **Status** FIXED (09.10.2026)
- **Location** alle `<input type="date">` (rund 70 in 34 Vorlagen)
- **Fix** `resources/js/datum.js`: Textfeld TT.MM.JJJJ mit Maske vor dem Original, das als Formularfeld (ISO) und Kalender bleibt. Speicherformat unveraendert. Tests `tests/js/datum-logik.test.js`.
- **Discovered** 09.10.2026 (Betreiber-Meldung)

### KI-096 - Kinder unter 16 mit eigener Kundennummer
- **Category** correctness · **Severity** HIGH · **Status** FIXED (07.10.2026) - der BESTAND ist noch nicht umgestellt (Betreiber entscheidet nach `kunden:kinder-pruefen`)
- **Location** `Customer` (creating-Hook), `CustomerAutoCreationService`, `AdminController::storeCustomer`, `RegisteredUserController`, `SmartDocumentUploadController::createCustomersFromPersons`, `Contract` (saving-Hook), `PortalAccessService`
- **Description** Betreiber-Meldung 07.10.2026: "Lina Haddad" ist als Kind mit den Eltern verknuepft und traegt trotzdem die Kundennummer 2600981. Jeder Anlageweg zog die Nummer vorab beim `CustomerNumberGenerator`, keiner fragte Geburtsdatum oder Rolle. Besonders "👪 N Kunden anlegen" (Gesundheitskarten / Antrag auf Familienversicherung) legt je Person eine Akte an - Kinder eingeschlossen. Folge: Kinder konnten Vertraege, Portal-Einladungen und eigene Vorgaenge bekommen.
- **Fix** Regel als Einstellung (`App\Support\FamilienAlter`, Standard Erinnerung 15 / Selbststaendigkeit 16). `customer_number` nullbar; creating-Hook leert die Nummer unter 16, `als_kind` ohne Geburtsdatum. `Customer::eigenstaendigkeitsSperre()` sperrt Vertrag (Modell-Hook + Formular + Eingang), Portal (Einladung) und Registrierung. Erinnerung mit 15 (`familie:portal-vorbereitung-erinnern`, Aufgabe an der Vaterakte), Nummer ab 16 durch das Team. Bestand: `kunden:kinder-pruefen` (lesend), `kunden:kind-umstellen` (Probelauf, verweigert bei Vertrag/Provision/Signatur), alte Nummer in `archivierte_kundennummern`. Tests `AbhaengigeKinderTest` (23 Faelle).
- **Discovered** 07.10.2026 (Betreiber-Meldung)

### KI-093 - NAFI-Kfz-Antrag: Versicherer mit Tarifkennung -> kein Vertrag
- **Category** correctness · **Severity** HIGH · **Status** FIXED (07.10.2026)
- **Location** `NafiKfzAntragParser::parseInsurance` (Feld "Versicherer / Risikotraeger")
- **Description** Betreiber-Meldung 07.10.2026 ("manchmal erkennt das System den Vertrag nicht, nur die Kundendaten"), am echten andsafe-Antrag nachgestellt. Das Feld traegt je nach Gesellschaft nur den Namen ("Itzehoer Versicherung") oder die Tarifkennung VOR dem Risikotraeger ("HFK1676 / andsafe AG"). Der ganze Wert wurde gegen eine Namensregel ohne Ziffern und Schraegstrich geprueft -> Versicherer leer. Ein Antrag hat keine Vertragsnummer, also lieferte `createContractFromExtraction` mangels Versicherer `null`: der Eingang zeigte nur Personendaten. Still - kein Fehler, nur "kein Vertrag". Daher "manchmal": es trifft nur Gesellschaften, deren Feld eine Kennung traegt. Nebenbei nicht gelesen: Leistung unter "(kw/ps/ccm)", TSN/Typ unter "TSN / Fahrzeug".
- **Fix** `insurerName()`: Wert am Schraegstrich teilen, der letzte NAME gewinnt; eine reine Kennung (Buchstaben + Ziffern) neben einem Namen ist nie der Versicherer, allein bleibt sie Name ("HUK24"). Dazu Leistung/TSN/Typ. Tests `NafiKfzAntragParserTest` (3 neue Faelle, rot ohne den Fix, einer durch die echte Kette bis zum angelegten Vertrag).
- **Discovered** 07.10.2026 (Betreiber-Meldung)

### KI-062 - E-Signatur: /Resources als Referenz - Bilder unauffindbar ("XObject unknown")
- **Category** correctness · **Severity** HIGH · **Status** FIXED (03.10.2026)
- **Location** `PdfStamper::registerResources`
- **Description** Gefunden durch `signaturen:diagnose` auf dem Server (03.10.2026): 8 von 11 betroffenen Vorgaengen, auch die gemeldete Anfrage 9982d7a2-..., poppler: "XObject 'D24Sig1x0' is unknown". Zeigt `/Resources` der Seite auf ein eigenes Objekt (Word, LibreOffice und viele Generatoren schreiben so), liefert `resourcesOwner()` das RESSOURCEN-Objekt selbst; `registerResources` suchte darin erneut nach `/Resources`, fand keins und legte ein VERSCHACHTELTES `/Resources << /XObject ... >>` an. Die Unterschrift stand im Inhaltsstrom, ihr Bild war fuer keinen Betrachter auffindbar - deshalb fehlte auch die KUNDENunterschrift, nicht nur das Firmenbild. Die alten Tests merkten es nicht: ihre Test-PDF hatten gar kein /Resources.
- **Fix** Ist das Ressourcen-Objekt selbst der Eigentuemer, wird DIREKT darin ergaenzt. Test `SignaturPdfSichtbarkeitTest::test_ressourcen_als_referenz_die_haeufigste_ursache_auf_dem_server` (rot ohne den Fix). Der Selbsttest (KI-058) prueft genau diese Auffindbarkeit fuer jedes gesetzte Bild.
- **Discovered** 03.10.2026 (Diagnose auf dem Server)

### KI-055 - E-Signatur: Firmenbild im fertigen PDF unsichtbar
- **Category** correctness · **Severity** HIGH · **Status** FIXED (03.10.2026)
- **Fix** Bilder werden als echtes Farbbild (/DeviceRGB) mit Alphakanal als /SMask eingebettet, auf 300 dpi des Feldes verkleinert; bei Firmenbildern wird ein VOLLSTAENDIG deckender weisser Hintergrund vom Rand aus freigestellt (`App\Support\Bildfreistellung`) - weiss innerhalb des Logos bleibt, ein schon freigestelltes Bild wird nie angefasst. Server-Befund: beide Firmenbilder 100 % deckend, Stempelfarbe #fefffe/#fdfffe.
- **Location** `PdfStamper::addSignatureImage`
- **Description** Betreiber-Meldung 02.10.2026 (Anfrage 9982d7a2-...): Protokoll nennt "Firmenstempel (Seite 1)", im PDF fehlt er. Der Stempler bettet JEDES Bild als 1x1-Farbflaeche + Alphakanal ein - Farbe = erstes deckendes Pixel. Das passt fuer die durchsichtige Handschrift, nicht fuer ein Logo: ein deckendes Bild (JPG, PNG mit weissem Grund) wird zur Flaeche in der Farbe des ersten Pixels, meist WEISS -> unsichtbar; ein mehrfarbiges Logo wird einfarbig. Nachgebaut: 0 sichtbare Pixel im Logo-Kasten.
- **Nachweis** `signaturen:diagnose` Ursache `U1_BILD_OPAK_WIRD_FLAECHE`, Test `SignaturDiagnoseTest`.
- **Discovered** 02.10.2026

### KI-056 - E-Signatur: indirektes /Contents-Array laesst die Unterschrift wegfallen
- **Category** correctness · **Severity** HIGH · **Status** FIXED (03.10.2026)
- **Fix** `PdfStamper::contentRefs` loest das Array-Objekt auf. Server-Befund: 1 Vorgang.
- **Location** `PdfStamper::stampPage` / `contentRefs`
- **Description** Zeigt `/Contents` einer Seite auf ein Array-OBJEKT (`/Contents 6 0 R`, `6 0 obj [4 0 R] endobj` - von vielen PDF-Programmen geschrieben), uebernimmt der Stempler die Referenz als Strom. poppler meldet "Weird page contents", die Stempel fallen weg (0/7500 Pixel). Andere Bauformen (Objekt-Stroeme, linearisiert, /Rotate 90, xref-Strom) wurden geprueft und sind in Ordnung.
- **Nachweis** Ursache `U2_CONTENTS_INDIREKTES_ARRAY`, Test `SignaturDiagnoseTest`.
- **Offen** Ob die gemeldete Anfrage daran scheitert, sagt erst `signaturen:diagnose` auf dem Server. Passt keine bekannte Ursache, meldet der Befehl `UX_UNSICHTBAR_OHNE_BEKANNTE_URSACHE`.
- **Discovered** 02.10.2026

### KI-057 - E-Signatur: Vorschau zeigt nach Abschluss das Original
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (03.10.2026)
- **Fix** `SignaturePageRenderer::page` rendert nach dem Abschluss aus `signed_path`, Speicherpfad traegt den Hash (neu erzeugte Datei = neue Bilder).
- **Location** `SignaturePageRenderer::page` (liest immer `original_path`)
- **Description** Auch nach dem Abschluss sind die Seitenbilder in Beraterwelt und Unterzeichner-Seite die des Originals - das unterschriebene Dokument "sieht unveraendert aus", selbst wenn das PDF stimmt.
- **Discovered** 02.10.2026

### KI-058 - E-Signatur: kein Selbsttest, kein Fehlerzustand bei der Fertigstellung
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED (03.10.2026)
- **Fix** `SignedPdfVerifier` (Fortschreibung, jedes Bild in den Seitenressourcen auffindbar, Sichtbarkeit am Bild per `PdfSichtbarkeit`) VOR Speichern/Versand; sonst Status `completion_failed` ("Fehler bei Fertigstellung"), Glocke, Knopf "Erneut erzeugen" (`admin.signatures.regenerate`). Bestand: `signaturen:neu-erzeugen`.
- **Location** `SignatureSigningService::completeUnterSperre`
- **Description** "Abgeschlossen" wird gesetzt, sobald IRGENDEIN PDF geschrieben ist - ob die Stempel darin sichtbar sind, prueft niemand. Scheitert die Erzeugung, bleibt der Vorgang offen, es gibt aber weder Zustand "Fehler bei Fertigstellung" noch "Erneut erzeugen".
- **Discovered** 02.10.2026

### KI-059 - PdfDocument: Klartext gilt pauschal als juengere Fassung
- **Category** correctness · **Severity** MEDIUM · **Status** OPEN (Verdacht, nicht nachgebaut)
- **Location** `PdfDocument::indexObjectStreams`
- **Description** Steht ein Objekt im Klartext UND in einem Objekt-Strom, gewinnt immer der Klartext. Bei einer Fortschreibung, die das Objekt in einen NEUEN Objekt-Strom legt, ist das die ALTE Fassung - gestempelt wuerde eine veraltete Seite. Die Querverweistabelle entscheidet, nicht die Position. Diagnose-Kennung `U8_...`.
- **Discovered** 02.10.2026

### KI-060 - PdfStamper: Generation immer 0
- **Category** correctness · **Severity** LOW · **Status** OPEN (Verdacht)
- **Location** `PdfStamper::writeIncrementalUpdate`
- **Description** Fortgeschriebene Seitenobjekte werden als "N 0 obj" geschrieben; hat das Original Generation > 0, passt die Fortschreibung nicht zur Referenz. Diagnose-Kennung `U9_...`.
- **Discovered** 02.10.2026

### KI-061 - Signatur-Tests pruefen keine Sichtbarkeit
- **Category** testing · **Severity** MEDIUM · **Status** FIXED (03.10.2026)
- **Fix** `SignaturPdfSichtbarkeitTest` (10 Faelle, Pixel im Feldkasten + Gegenprobe an falscher Stelle; 4 davon rot mit dem alten Stempler).
- **Location** `UnternehmenssignaturTest`, `SignatureModuleTest`, `PdfStamperTest`
- **Description** Geprueft wurde, dass `/Subtype /Image` im PDF-Text steht - ein weisser Kasten erfuellt das. Erster Bildvergleich (pdftoppm, Pixel im Feldkasten) jetzt in `SignaturDiagnoseTest`; die Pixelpruefung fuer alle Faelle (mehrseitig, gedreht, Zoom, Geraetepixel) folgt mit dem Fix.
- **Discovered** 02.10.2026

### KI-051 - Namenspartikel landeten im Vornamen
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `App\Support\PersonenName`, `ValidatesExtractedFields::validatedPerson()`
- **Description** Alle Vorlagen-Parser teilen einen Namen nach "letztes Wort = Nachname". Aus "Yusuf Al Rahman" wurde damit der Vorname "Yusuf Al" und der Nachname "Rahman" - der Artikel gehoert aber zum Familiennamen. Gleiches bei "Jan van der Berg", "Ahmed Abu Bakr", "Khalid bin Walid", "Jean Le Blanc". Der Befund faellt kaum auf, weil der Datensatz vollstaendig AUSSIEHT; falsch wird erst die Anrede im Schreiben ("Herr Rahman") und der Abgleich mit dem naechsten Dokument, das "Al Rahman" schreibt. Bei einem Kundenstamm mit vielen arabischen Namen trifft das haeufig.
- **Fix (02.10.2026)**: `PersonenName::teile()` schiebt Partikel vom Ende des Vornamens an den Anfang des Nachnamens; eingehaengt in `validatedPerson()` - der EINEN Stelle, durch die 23 Parser, die KI-Antwort und die OCR-Heuristik laufen (dieselbe Entscheidung wie bei der Hausnummer-Trennung). Konservativ: nie der ganze Vorname ("Al Pacino" bleibt "Al" + "Pacino"), und "abd"/"abdul" stehen bewusst NICHT in der Liste (meist Teil des Rufnamens). Tests `tests/Unit/PersonenNameTest.php` (19 Faelle).
- **Discovered** 30.09.2026 (beim Entgeltabrechnungs-Parser notiert), behoben auf Betreiber-Auftrag 02.10.2026

### KI-052 - Wissensbasis kollidierte bei jedem parallelen Zweig
- **Category** maintenance · **Severity** LOW · **Status** FIXED
- **Location** `.gitattributes`, `tests/Feature/WissensbasisRegisterTest.php`
- **Description** Vom Betreiber gemeldet ("die Datei ist nicht zusammenfuehrbar, das war vorher nicht so"). Gemessen: 29 Aenderungen am CHANGELOG und 22 am Issue-Register in 14 Tagen - und JEDE fuegt ihren Eintrag OBEN ein. Zwei parallele Zweige schreiben damit zwangslaeufig auf dieselbe Zeile derselben Datei; der Konflikt ist kein Pech, sondern der Normalfall, seit mehrere Sitzungen gleichzeitig arbeiten. Dazu kamen doppelt vergebene Kennungen (KI-046/047 in #365, KI-049 in #366), weil jeder Zweig die naechste freie Nummer aus SEINEM Stand nimmt.
- **Fix (02.10.2026)**: `.gitattributes` setzt die beiden PROTOKOLL-Dateien auf `merge=union` - Git behaelt dann beide Seiten, statt zu scheitern (am Versuchsaufbau nachgestellt). Bewusst NUR diese zwei: `CLAUDE.md` und `FEATURE_MAP.md` werden mitten im Text geaendert, dort waere "union" gefaehrlich. Weil "union" nie scheitert, wuerde es eine doppelte Kennung still durchwinken - deshalb der Waechter `WissensbasisRegisterTest` (doppelte Nummer, Uebersicht gegen Detail, doppelte Kopfzeile, offene Konfliktmarker). Gegenprobe: mit einer doppelten Nummer werden 2 der 5 Faelle rot.
- **Discovered** 02.10.2026 (Betreiber-Meldung)

### KI-050 - Krankenkassen-Bestaetigung: Empfaenger ist der ARBEITGEBER, nicht der Kunde
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** neu `MitgliedsbescheinigungParser`, neu `App\Services\Ai\Concerns\LiestSpalten`, `Document::AI_TYPES`, `AppServiceProvider`, `ClaudeDocumentAiProvider` (Prompt)
- **Description** Vom Betreiber mit einem echten Schreiben gemeldet ("Bestaetigung: <Name> ist bei uns versichert", KKH). An Foto (Tesseract) UND PDF-Textebene gemessen: KEIN Parser griff; die Heuristik stufte das Dokument als "Sonstiges" ein und uebernahm dabei die SERVICE-ADRESSE DER KASSE als E-Mail des Kunden. Jedes solche Schreiben lief danach in die KI-Eskalation. Der eigentliche Befund ist aber struktureller Art: dieser Brief ist an den ARBEITGEBER gerichtet, im Empfaengerblock steht die FIRMA, und der Kunde steht ausschliesslich im Fliesstext. Die sonst ueberall gueltige Regel "Empfaengerblock = Kunde" legt hier den ARBEITGEBER als Kunden an - und der KI-Prompt kannte diese Briefart nicht, haette also dasselbe getan.
- **Fix (02.10.2026)**: eigener Parser fuer die Briefart (Kunde aus dem Kernsatz samt Anrede und Geburtsdatum). Die Zuordnung Empfaenger -> Arbeitgeber wird aus dem Brief BELEGT (Paragraph 6 DEUEV / Betriebsnummer / Sozialversicherungsbeitraege) und geht nach `employer_name`/`employer_address`; traegt der Empfaengerblock den Namen des Mitglieds, ist es dessen eigene Anschrift; ohne beides bleibt das Feld leer. Die "Krankenkassennummer" wird NIE Versichertennummer (Betriebsnummer der Kasse - dieselbe Regel wie die Traeger-Kennnummer der Gesundheitskarte), die RVNR nur mit passendem eingebautem Geburtsdatum. Stufe `vertrag`, bewusst KEIN neues Geschaeft (sonst zweiter Kranken-Vertrag). Spaltenlesung des Briefkopfs jetzt gemeinsam in `LiestSpalten`. Prompt-Absatz ergaenzt. Tests `MitgliedsbescheinigungParserTest` (13 Faelle).
- **Hinweis zur Nummer**: KI-046/047 waren in PR #365 vergeben, KI-048 ebenfalls
  (derselbe datumsabhaengige Dashboard-Test, den dieser Zweig zunaechst selbst
  repariert hatte - uebernommen wird die Fassung aus `main`), KI-049 in PR #366.
- **Discovered** 02.10.2026 (Betreiber-Meldung mit echtem Dokument)

### KI-053 - Antrag auf Familienversicherung: Mitglied, Partnerin und Kinder nicht erkannt
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `FamilienversicherungParser` (zweite Bauform), `DocumentIntakeService::linkFamilienversicherungAngehoerige()`, `SmartDocumentUploadController::createCustomersFromPersons`, `ClaudeDocumentAiProvider` (Prompt)
- **Description** Vom Betreiber mit zwei echten PDF gemeldet (ausgefuellter Antrag + Blankoformular): "erkenne diese Art von Familien-Antraegen, damit das System den Antragsteller, die Ehefrau und die Kinder erkennt und sie automatisch unter der Akte des Antragstellers anlegt." An der PDF-Textebene gemessen (`pdftotext -layout`) war der Ausgangszustand schlimmer als "wird nicht erkannt": die Kette gab `geburtsurkunde` zurueck und darin als Kind den VORNAMEN DER EHEFRAU - Mitglied, Partnerin und beide Kinder waren verloren, und das Dokument lief als Urkunde in eine falsche Akte. Die Heuristik haette zusaetzlich die Service-Adresse der Kasse als E-Mail des Kunden uebernommen (dieselbe Klasse wie KI-050). Ursache war der Erkennungs-Gatter des vorhandenen Parsers: er kannte nur die aeltere Bauform ("Vorname Name des Mitglieds", Spalte "Ehegatte"), waehrend der KKH-Vordruck 0765 "Name, Vorname (Mitglied)" und "Ehe-/Lebenspartner" schreibt - also dieselbe Ursachenklasse wie die fehlende Ueberschrift "Verdienstabrechnung" (KI-045): ein fehlendes Wort laesst den Parser STUMM bleiben, und genau das faellt niemandem auf.
- **Fix (02.10.2026)**: zweite Bauform im VORHANDENEN Parser (bewusst kein 45. Parser - derselbe Dokumenttyp, dieselbe Ausgabeform, derselbe Folge-Workflow, ARCH-8). Gelesen werden Mitglied (Nachname/Vorname, Anschrift ohne Trennzeichen, Geburtsdatum, Familienstand, KVNR) und die DREISPALTIGE Tabelle "Ehe-/Lebenspartner | Kind | Kind" samt Geburtsdatum, Geburtsort/Staatsangehoerigkeit von Seite 2, angekreuztem Geschlecht und Verwandtschaftsverhaeltnis. Die ROLLE kommt aus der Kopfzeile, NIE aus dem Nachnamen: der Vordruck rechnet ausdruecklich mit abweichenden Familiennamen, und im gemessenen Fall hiessen Mitglied, Partnerin und Kinder dreimal verschieden - `linkSameFamilyName` haette NICHTS verknuepft. Die Angehoerigen werden deshalb ueber ihre Rolle unter dem Mitglied verknuepft (Partner -> `ehepartner`, Kind -> `sohn`/`tochter` nach angekreuztem Geschlecht, ohne eindeutiges Kreuz `kind`). Stiefkind/Enkel/Pflegekind sind KEINE Kinder des Mitglieds: dort entsteht nur die Beziehung "verwandt" OHNE Rolle. Die Gegenrolle bleibt neutral (`elternteil`), weil der Vordruck das Geschlecht des MITGLIEDS nicht nennt. Seite 2 hat ein EIGENES Spaltenraster (gemessen 47/79/117 gegen 54/94/137) - dort wird der Reihenfolge nach zugeordnet und nur bei genau passender Anzahl. Das Ergebnis traegt `pflichtangaben => ['personen']`: ohne gelesene Angehoerige eskaliert `DocumentAnalyzer` zur KI ("Zweck vor erkannt", wie bei der Ausweis-Rueckseite ohne Anschrift). Tests `FamilienversicherungFaveParserTest` (20 Faelle), `FamilienversicherungAnlageTest` (7 Faelle); Gegenprobe ohne den Fix: 22 von 24 rot.
- **Discovered** 02.10.2026 (Betreiber-Auftrag mit echten Dokumenten)

### KI-054 - `GeburtsurkundeParser` loeste am Stichwort im Kleingedruckten aus
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `app/Services/Ai/TemplateParsers/GeburtsurkundeParser.php`
- **Description** Gefunden beim Bau von KI-053. Der Erkennungs-Gatter war EIN Wort: `mb_stripos($text, 'Geburtsurkunde')`. Der KKH-Vordruck 0765 nennt im Kleingedruckten die Urkunden, mit denen ein abweichender Familienname nachzuweisen ist - "(z. B. Eheurkunde, Lebenspartnerschaftsurkunde, Geburtsurkunde)". Daraufhin beanspruchte dieser Parser den GANZEN Antrag, gab den Vornamen der Ehefrau als "Kind" aus und blockierte jeden spaeteren Parser (der Composite nimmt den ersten Treffer). Der Hinweis auf eine Urkunde ist kein Einzelfall dieses Formulars: ein Nachweis ueber Personenstandsverhaeltnisse steht im Kleingedruckten vieler Kassen- und Versicherungsformulare. Ein Parser laeuft auf JEDEM hochgeladenen Text mit; ein Fehlalarm haelt ein echtes Kundendokument von seiner Akte fern.
- **Fix (02.10.2026)**: zusaetzlich zum Stichwort wird ein BELEG verlangt, dass das Dokument eine Urkunde IST - eines von Standesamt, Standesbeamt, Urkundsperson, Registernummer, Beurkundung, Geburtenregister, Personenstandsregister. Jede deutsche Geburtsurkunde traegt die ausstellende Stelle und ihren Eintrag; die vorhandene Vorlage im Test enthaelt alle davon. Gegenprobe im Test: der Antrag enthaelt das Wort und wird NICHT mehr beansprucht.
- **Discovered** 02.10.2026 (beim Bau von KI-053)

### KI-045 - Entgeltabrechnung "Verdienstabrechnung" wurde gar nicht erkannt
- **Category** functionality · **Severity** MEDIUM · **Status** FIXED
- **Location** `GehaltsabrechnungParser`, neu `App\Support\Adresszeile`, `ClaudeDocumentAiProvider` (Prompt)
- **Description** Vom Betreiber mit einer echten Abrechnung gemeldet. Vier Ursachen, jede fuer sich ausreichend, damit das Dokument als "Sonstiges / kein Kunde gefunden" im Eingang landet: (1) die Typ-Erkennung kannte nur vier Ueberschriften, das Dokument heisst "Verdienstabrechnung"; (2) der Empfaengerblock wurde ueber die Anrede "Herrn/Frau" gesucht, die dort fehlt; (3) gelesen wurde "die erste Zelle der Zeile" - im Empfaengerblock bleibt aber eine Zeile links LEER, dort steht die Merkmalsspalte ("Telefon") - dieselbe Klasse wie beim Gruenwelt-Briefkopf und der eAT-Rueckseite; (4) der Arbeitgeber wurde ueber eine Rechtsform (GmbH/AG/...) gesucht, viele Traeger fuehren keine. Nebenbefunde am selben Dokument: `Geburtsdatum: …` (Doppelpunkt statt Spaltenabstand), `Auf Konto (IBAN) : …` und "Gesetzliches Netto" statt "Gesamtnetto" fielen still weg.
- **Fix (30.09.2026)**: Titel-Liste `GehaltsabrechnungParser::TITEL`; Empfaengerblock ueber die FORM seiner Zellen an der SPALTENPOSITION (eine Zelle "PLZ Ort", darueber Strasse und Name; Anrede optional, liefert nur noch das Geschlecht); Arbeitgeber aus der einzeiligen ABSENDERZEILE ueber dem Empfaenger (`Adresszeile::mitName`) bzw. aus dem Block darueber (`Adresszeile::anschrift`) - welcher Fall gilt, entscheidet das Umfeld, nicht die Zeichenkette. Der Arbeitgeber steht jetzt in `employer_name`/`employer_address` (im Review als Gruppe "Arbeitgeber" uebernehmbar) statt nur in der Zusammenfassung. Laesst sich die Strasse nicht sicher loesen, bleibt das Feld LEER. KI-Prompt kannte die Entgeltabrechnung gar nicht und beschreibt sie jetzt inkl. Absenderzeile. Tests `GehaltsabrechnungParserTest` (8 Faelle, 6 scheitern ohne den Fix).
- **Nachgezogen (02.10.2026)**: die damals offen gelassene Namenstrennung ist behoben - siehe KI-051.
- **Discovered** 30.09.2026 (Betreiber-Meldung mit echtem Dokument)

### KI-001 - `can_see_all_customers` Default `true`
- **Category** security · **Severity** LOW · **Status** FIXED (07.12.2026)
- **Location** `database/migrations/2026_07_06_180001_add_employee_fields.php:11`
- **Description** Die Spalte hat `default(true)`. Das Mitarbeiter-Formular setzt den Wert ausdruecklich (Voreinstellung "Begrenzte Kunden", Audit UX-14) - der Default greift nur bei Wegen ohne ausdrueckliche Angabe (`admin:set-password` legt Admins an, die ohnehin alles sehen) und bei ALTkonten aus der Zeit vor UX-14.
- **Root Cause** Historische Voreinstellung.
- **Impact** Staff-Altkonten koennen den gesamten Bestand sehen, ohne dass es jemand bewusst entschieden hat.
- **Recommended Fix** (1) Liste aller Staff-Konten mit `can_see_all_customers=1` dem Betreiber vorlegen; (2) Migration `default(false)` (nicht-destruktiv, aendert keine Zeile). Teil der Aufgabe "Employee & Support Customer Access Architecture".
- **Dependencies** Portfolio-Logik (`User::canSeeAllCustomers`), Betreuer-Zuweisung
- **Verification** Test: neues Konto ohne Angabe -> `false`; Auswertung der Altkonten auf dem Server.
- **Discovered** 15.09.2026 (Audit) · **Last Verified** 23.09.2026 (Code)
- **Fix** (07.12.2026, Betreiber: "Blocker fuer das GKV-Modul"): Migration `2026_12_07_100000_ki001_sichtbarkeit_standard_aus` - Standard `false`, Flag bei allen Konten ausser `admin` auf 0 (manager sieht weiter alles ueber die ROLLE; eine Rolle "supervisor" gibt es nicht). Vorher Sicherung der betroffenen Konten nach `storage/app/private/backups/ki001-sichtbarkeit-*.json` - wer das Flag wirklich braucht, bekommt es vom Admin einzeln zurueck. Test `Ki001SichtbarkeitStandardTest` (scheitert ohne die Migration).

### KI-002 - Turnstile in Produktion nicht belegt
- **Category** ops/security · **Severity** HIGH · **Status** OPEN
- **Location** Server-`.env` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`); `App\Services\Security\TurnstileVerifier`
- **Description** Der Bot-Schutz ist fail-closed. Fehlen die Schluessel in Produktion, lehnt `/register` JEDE Selbstregistrierung ab.
- **Root Cause** Betreiber-Schritt aus SEC-1 (03.09.2026), Umsetzung nicht belegt.
- **Impact** Kunden koennen sich ggf. nicht selbst registrieren, ohne dass es auffaellt.
- **Recommended Fix** Schluessel setzen (`docs/ANLEITUNG_SICHERHEIT_AR.md`), danach Registrierung einmal real testen.
- **Verification** `/admin/systemzustand` bzw. Testregistrierung.
- **Discovered** 03.09.2026 · **Last Verified** 23.09.2026 (nur Code; Server UNKNOWN)

### KI-003 - Netzseite / Firewall
- **Category** security · **Severity** MEDIUM · **Status** OPEN
- **Location** VPS (ausserhalb des Repos); `scripts/netz-pruefen.sh`, `docs/SICHERHEIT_NETZWERK_ORIGIN.md`
- **Description** `ufw` inactive (05.09.2026); ob der Origin per IP direkt antwortet und `portal.dienstly24.de` wurden nicht gemessen. Edge ist das Hoster-CDN, nicht Cloudflare.
- **Impact** Umgehung von CDN-Schutz, unnoetig offene Ports.
- **Recommended Fix** `bash scripts/netz-pruefen.sh --vorschlag` auf dem Server, Regelsatz mit offener Zweitsitzung aktivieren (Betreiber).
- **Discovered** 05.09.2026 · **Last Verified** 16.09.2026 (Doku)

### KI-004 - Sicherung nicht belegt in Betrieb
- **Category** ops · **Severity** HIGH · **Status** OPEN
- **Location** `scripts/backup.sh`, `scripts/restore.sh`, Server-Cron
- **Description** Das Verfahren ist am 16.09.2026 vollstaendig bewiesen - auf dem Server fehlen Nachweise fuer Passwort, zweiten Speicherort, Cron und einen `restore.sh --pruefen`-Lauf.
- **Impact** Bei Datenverlust keine belegte Wiederherstellung.
- **Recommended Fix** Einrichtung laut `docs/BACKUP_UND_WIEDERHERSTELLUNG.md`; Abschnitt "Sicherung" auf `/admin/systemzustand` muss gruen sein.
- **Discovered** 16.09.2026 · **Last Verified** 23.09.2026 (Doku)

### KI-005 - BIMI unvollstaendig
- **Category** feature-gap · **Severity** LOW · **Status** OPEN (Kauf durch Betreiber)
- **Location** DNS `default._bimi`, `public/dienstly-bimi-logo.svg`
- **Recommended Fix** siehe CLAUDE.md "Offene Themen / BIMI". **Discovered** 22.09.2026

### KI-006 - Einladungsmail nennt nicht vergebene Rechte
- **Category** correctness · **Severity** LOW · **Status** FIXED
- **Location** `app/Http/Controllers/EmployeeController.php` (`store`, Liste `$permLabels`)
- **Description** Die Rechte fuer das Konto kommen aus `vergebbareRechte()` (ein Manager kann nur eigene Rechte weitergeben), die Rechte-LISTE in `EmployeeWelcomeMail` dagegen aus `$request->has(...)`. Das Formular zeigt einem Manager alle fuenf Rechte an.
- **Impact** Kreuzt ein Manager ein Recht an, das er selbst nicht hat, wird es korrekt NICHT vergeben, die Mail behauptet es aber.
- **Recommended Fix** `$permLabels` aus den tatsaechlich gespeicherten Werten des neuen Kontos bilden (`$employee->can_*`).
- **Verification** Test: Manager ohne `can_send_emails` kreuzt es an -> Mail enthaelt es nicht.
- **Discovered** 23.09.2026 · **Last Verified** 23.09.2026
- **Fix (23.09.2026)**: `$permLabels` aus dem gespeicherten Konto (`$employee->can_*`). Test `EinladungsmailRechteTest` (scheiterte vorher).

### KI-007 - Fehlende arabische Uebersetzungen
- **Category** ux-i18n · **Severity** MEDIUM · **Status** FIXED
- **Location** `lang/ar.json`; betroffen u.a. `auth/register-pending` (10 Saetze - die ganze Seite nach der Registrierung), `portal/dashboard` (Banner), `portal/messages` ("Fruehere Nachrichten laden", "Wird geladen"), `partials/doc_preview`, `website` ("Cookie-Einstellungen" im Fuss), `services/thanks`, `auth/register`.
- **Root Cause** Neue `__()`-Texte ohne `ar.json`-Eintrag; kein Test deckt Vollstaendigkeit ab.
- **Impact** Arabischsprachige Kunden sehen mitten im Ablauf deutschen Text (ausgerechnet nach der Registrierung).
- **Recommended Fix** 28 Schluessel uebersetzen + Waechter-Test "jeder `__()`-Text in portal/auth/website/services/partials steht in `ar.json`" (Breeze-Reste ausnehmen oder loeschen, KI-016).
- **Verification** Pruefskript aus dieser Sitzung (Regex ueber `__('...')`) meldet 0.
- **Discovered** 23.09.2026
- **Fix (23.09.2026)**: 21 Uebersetzungen in `lang/ar.json`; die 7 englischen Breeze-Texte entfielen mit KI-016. Waechter `ArabischeUebersetzungVollstaendigTest` (portal, auth, website, services, support, partials; scheiterte vorher). Im Browser (390 px, AR) geprueft.

### KI-008 - KI: rechtliche Voraussetzungen
- **Category** legal · **Severity** HIGH · **Status** OPEN (Betreiber)
- **Description** Vor Scharfschalten des KI-Assistenten: DPA-Umfang, Datenschutzerklaerung, Verarbeitungsverzeichnis. Vor dem ersten echten Verlauf im KI-Training: eigener Verarbeitungszweck (Art. 5 Abs. 1 lit. b DSGVO).
- **Impact** Rechtsrisiko bei Nutzung. Technisch sind beide Schalter AUS bzw. manuell.
- **Discovered** 17.08./18.09.2026 (CLAUDE.md)

### KI-009 - E-Signatur: Formerfordernis
- **Category** legal · **Severity** MEDIUM · **Status** OPEN (Betreiber)
- **Description** Einfache elektronische Signatur; welche Vorgaenge Schriftform brauchen (Sect. 126a BGB), ist anwaltlich zu klaeren; Nachweisdaten ins Verarbeitungsverzeichnis. **Discovered** 09.09.2026

### KI-010 - Interne Kennungen am Vertragsdatensatz
- **Category** security · **Severity** LOW · **Status** FIXED
- **Location** `app/Models/Contract.php` (kein `$hidden`); Spalten `vermittler_id`, `vermittler_*`, `internal_contract_number`, `commission_status`, `pool`; Relationen `contractCommissions()`, `provisions()`, `vermittlerSettlements()`
- **Description** Die strukturelle Trennung "Kunde hat keine Beziehung zu Provisionen" gilt fuer `Customer`, nicht fuer `Contract`. Im Portal ist heute nichts betroffen (Views geben Felder einzeln aus, kein `@json($contract)`, Test prueft HTML). Ein kuenftiger JSON-Endpunkt im Portal, der ein Vertragsmodell serialisiert, wuerde diese Werte ausliefern.
- **Recommended Fix** Waechter-Test: kein Portal-/Partner-Endpunkt liefert diese Schluessel; alternativ API-Resource fuer Portal-Vertraege. `$hidden` nur nach Pruefung der Admin-JSON-Nutzung.
- **Discovered** 23.09.2026
- **Fix (23.09.2026)**: Waechter `PortalOhneInterneKennungenTest` ruft JEDE GET-Seite des Kundenportals (plus Vertragsdetail) und das Partnerportal ab und verbietet `vermittler_id`, `internal_contract_number`, `pool`. Gegenprobe: ein eingebautes `json_encode($contract)` laesst ihn scheitern. `$hidden` bewusst NICHT gesetzt (Admin-JSON unveraendert).

### KI-011 - Fehlende Funktionstests
- **Category** testing · **Severity** LOW · **Status** FIXED
- **Location** `AppointmentController`, Ankuendigungen (`AdminController`), `TarifrechnerController` - nur indirekt in Rechte-/Index-Tests beruehrt.
- **Recommended Fix** je ein Feature-Test fuer Anlegen/Bearbeiten/Loeschen inkl. Portfolio-Scope. **Discovered** 23.09.2026
- **Fix (23.09.2026)**: `TermineAnkuendigungenTarifrechnerTest` (12 Faelle). Beim Schreiben gefunden: KI-019, KI-020.

### KI-012 - Rechtstexte unvollstaendig
- **Category** legal · **Severity** MEDIUM · **Status** IN_PROGRESS
- **Location** `resources/views/website/legal/`: `datenschutz` (Hoster Hostinger nennen; **Cloudflare Turnstile fehlt ganz** - Pflicht laut SEC-1), `erstinformation` (2x NESA bestaetigen), `agb` (Haftung pruefen), `widerruf` (Abschnitt deaktiviert).
- **Impact** Abmahn-/Aufsichtsrisiko; Datenschutzerklaerung nennt einen eingesetzten Empfaenger nicht.
- **Recommended Fix** Texte durch Anwalt/DSB; Turnstile-Absatz ergaenzen (Empfaenger Cloudflare, Zweck, Art. 6 Abs. 1 lit. f).
- **Discovered** vor 30.07.2026 (TODOs), Turnstile-Luecke bestaetigt 23.09.2026
- **Teilfix (23.09.2026)**: Absatz "Schutz der Registrierung (Cloudflare Turnstile)" in `website/legal/datenschutz`, erscheint NUR bei gesetztem Site-Key (wie Matomo). Test `DatenschutzTurnstileTest`. Offen bleiben die anwaltliche Pruefung des Wortlauts und die uebrigen TODOs (Hoster, NESA, AGB-Haftung, Widerruf).

### KI-013 - Worker/Cron nicht belegt
- **Category** ops · **Severity** MEDIUM · **Status** OPEN (Betreiber-Pruefung)
- **Description** Ob `schedule:run` minuetlich laeuft und Worker fuer `default` UND `lang` laufen, steht nicht im Repo. Der Import-Worker fuer `lang` ist leicht zu vergessen.
- **Verification** `/admin/systemzustand` (Planer-Abschnitt, aeltester Job), `php artisan queue:health`.
- **Discovered** 23.09.2026

### KI-014 - Standard-Locale `en`
- **Category** ops · **Severity** LOW · **Status** FIXED
- **Location** `config/app.php` (`locale`, `fallback_locale` = `en`), `.env.example`
- **Description** Web-Anfragen setzen de/ar per `SetLocale`. Konsole und Queue laufen ohne Middleware mit `en` - Validierungs-/`__()`-Texte in geplanten Laeufen und gequeueten Mails fallen auf Englisch bzw. auf den Schluessel zurueck. Produktionswert von `APP_LOCALE`: UNKNOWN.
- **Recommended Fix** Default `de` (Konfiguration + `.env.example`), Mails mit fester Sprache weiter per `->locale()`.
- **Discovered** 23.09.2026
- **Fix (23.09.2026)**: `App\Support\Sprache` (EINE Liste de/ar), `AppServiceProvider` stellt beim Start jede andere Sprache auf `de` - greift auch bei einer alten Server-.env mit `APP_LOCALE=en`; Standard in `config/app.php` und `.env.example` = `de`; `SetLocale` nutzt dieselbe Liste. Test `StandardspracheTest` (Gegenprobe ohne den Aufruf: rot).

### KI-015 - CI-Pflege
- **Category** maintenance · **Severity** LOW · **Status** FIXED
- **Location** `.github/workflows/deploy.yml`
- **Description** `actions/checkout` @v4 und @v7, `actions/cache` @v4 und @v6, `actions/setup-node` @v4 und @v7 gemischt (Dependabot hat nur einzelne Jobs angehoben); Kommentar im Job `qualitaet` nennt "922 Meldungen", Baseline hat 290.
- **Recommended Fix** Versionen vereinheitlichen, Kommentar korrigieren. **Discovered** 23.09.2026
- **Fix (23.09.2026)**: checkout@v7, cache@v6, setup-node@v7 in allen Jobs; Kommentar ohne veraltete Zahl.

### KI-016 - Tote Reste
- **Category** maintenance · **Severity** LOW · **Status** FIXED
- **Location** Routen `verify-email*`, `email/verification-notification`, `confirm-password` (keine Route nutzt `verified`/`password.confirm`); Views `auth/verify-email`, `auth/confirm-password`, `layouts/guest`; Komponenten `auth-session-status`, `danger-button`, `nav-link`, `responsive-nav-link`, `secondary-button` (0 Nutzungen) und `application-logo`, `input-*`, `text-input`, `primary-button` (nur von diesen Resten genutzt); `config/services.php`: postmark, resend, ses, slack.
- **Impact** Sieht wie Funktion aus, ist keine (Lehre Workflow-Engine); englische Texte ohne Uebersetzung.
- **Recommended Fix** Entfernen mit Test, dass die Routen 404 liefern; vorher `EnsurePasswordChanged`-Ausnahmeliste (`password.confirm`) mitziehen. **Discovered** 23.09.2026
- **Fix (23.09.2026)**: 4 Controller, 2 Seiten, `layouts/guest`, `GuestLayout`, 10 Komponenten und 2 Breeze-Tests entfernt; Routen weg (504 statt 509); `password.confirm` aus der Ausnahmeliste von `EnsurePasswordChanged`. Test `BreezeResteEntferntTest` (404, Routen fehlen, keine Route verlangt `password.confirm`). **WONT_FIX**: postmark/resend/ses/slack in `config/services.php` - sie gehoeren zu den Standard-Mailern in `config/mail.php`; einseitig entfernt waere die Konfiguration inkonsistent, Nutzen gering.

### KI-017 - `autoprefixer` ungenutzt
- **Category** maintenance · **Severity** LOW · **Status** FIXED
- **Location** `package.json` devDependencies; `postcss.config.js` ist leer
- **Recommended Fix** Paket entfernen (`npm uninstall autoprefixer`), Build pruefen. **Discovered** 23.09.2026
- **Fix (23.09.2026)**: `npm uninstall autoprefixer` (9 Pakete aus dem Lockfile), `npm run build` gruen.

### KI-018 - phpstan in netzbeschraenkter Umgebung
- **Category** maintenance · **Severity** LOW · **Status** OPEN (Hinweis)
- **Description** `phpstan/phpstan` wird nur als Zip ueber `api.github.com` verteilt; ist der Host gesperrt, hilft auch `--prefer-source` nicht. Folge: `composer stan` lokal nicht ausfuehrbar, die CI bleibt Massstab. Umgehung fuer Tests: Paket voruebergehend aus Lock/composer.json nehmen, danach `git checkout` (so am 23.09.2026 gemacht).
- **Umgehung 2 (05.12.2026, ohne composer)**: `phpstan/phpstan` (Tag laut composer.lock) und `larastan/larastan` per `git clone --depth 1 --branch <tag>` nach `vendor/` legen (git-Zugriff auf github.com klappt, nur die Zip-API nicht), dazu eine Autoload-Datei fuer `Larastan\\Larastan\\` -> `vendor/larastan/larastan/src/` und `vendor/bin/phpstan analyse --memory-limit=2G --autoload-file=<datei>`. So am 05.12.2026 fuer PR #454 gelaufen (0 Fehler; Gegenprobe: ein zurueckgenommener Fix wird gemeldet).
- **Discovered** 23.09.2026

- **Umgehung (24.09.2026, belegt)**: `composer install --prefer-source` scheitert nur an `phpstan/phpstan` (reines Release-Paket). Git-Klone der GESPERRTEN Versionen funktionieren: `git clone --depth 1 --branch <version> https://github.com/phpstan/phpstan.git vendor/phpstan/phpstan` und ebenso `larastan/larastan`, dann `php vendor/phpstan/phpstan/phpstan analyse --memory-limit=2G --autoload-file=<psr4-loader fuer Larastan\\Larastan\\ -> vendor/larastan/larastan/src>`. So am 24.09.2026 gelaufen (0 Fehler). Wer diese Pruefung auslaesst, pusht ungeprueften Code - genau so entstand KI-024.

### KI-019 - Jeder Mitarbeiter konnte jede Ankuendigung loeschen
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `TarifrechnerController::destroyAnnouncement`, `admin/announcements.blade.php`
- **Description** Die Route stand fuer alle Staff-Rollen offen und prueft den Eigentuemer nicht; der Loeschknopf stand an jeder Ankuendigung. Ein Mitarbeiter konnte Mitteilungen der Leitung entfernen.
- **Fix (23.09.2026)**: `darfAnkuendigungLoeschen()` (Ersteller oder admin/manager) als EINE Regel fuer Route UND Knopf. Test `TermineAnkuendigungenTarifrechnerTest` (scheiterte vorher mit 302 statt 403); im Browser: Mitarbeiter 1 Knopf (eigene), Leitung 2.
- **Discovered** 23.09.2026

### KI-020 - Termin nahm `assigned_to` ungeprueft an
- **Category** correctness · **Severity** LOW · **Status** FIXED
- **Location** `AppointmentController::store`
- **Description** Eine unbekannte Nutzer-ID fuehrte zu einem Fremdschluessel-Fehler (500er, im Test nachgewiesen); auch ein Kundenkonto waere als "Zustaendiger" eintragbar gewesen.
- **Fix (23.09.2026)**: Validierung `exists:users,id` beschraenkt auf Staff-Rollen. Test in `TermineAnkuendigungenTarifrechnerTest`.
- **Discovered** 23.09.2026

### KI-021 - Registrierungsseite (AR): Haekchen ueber dem Text
- **Category** ux-i18n · **Severity** LOW · **Status** FIXED
- **Location** `resources/views/auth/register-pending.blade.php`
- **Description** Im Browser (390 px, Arabisch) gefunden: das Haekchen wanderte nach rechts, der Freiraum blieb links (`padding-left`) - das Zeichen lag auf dem ersten Wort.
- **Fix (23.09.2026)**: `padding-inline-start`; Test in `ArabischeUebersetzungVollstaendigTest`; Screenshot nach dem Fix geprueft.
- **Discovered** 23.09.2026

### KI-022 - Provisionsbetrag in der Vertragsakte fuer jedes Personal sichtbar
- **Category** security · **Severity** HIGH · **Status** FIXED
- **Location** `resources/views/admin/partials/contract_vermittler_box.blade.php`, `routes/web.php` (Gruppe Partner & Provisionen), `AdminNavigation::vertrieb`
- **Description** Vom Betreiber am Screenshot gemeldet ("Provisionen nur fuer den Admin"). Die Box "Vermittler / Abrechnung" hatte keine Pruefung: jeder Mitarbeiter und Support mit Zugriff auf den Vertrag sah den Provisionsbetrag. Dazu reichte fuer Gutschriften, Ausgangs-Provisionen und Vermittler-Abrechnung die ROLLE manager statt des Rechts `provisionen-verwalten`. Kunden waren nicht betroffen.
- **Fix (23.09.2026)**: ueberall das Recht (Route + Controller + Views); Saetze bleiben erhalten, wenn jemand ohne Recht speichert. Test `ProvisionenNurFuerBerechtigteTest` (ohne Fix 4/5 rot).
- **Discovered** 23.09.2026

### KI-024 - `main` seit PR #354 rot, #354 nie ausgeliefert
- **Category** ops · **Severity** HIGH · **Status** FIXED
- **Location** `phpstan-baseline.neon`
- **Description** PR #354 hat `VerifyEmailController.php` geloescht, der Baseline-Eintrag dazu blieb stehen. PHPStan bricht bei einem Eintrag fuer eine nicht vorhandene Datei SOFORT ab ("Invalid entry in ignoreErrors"). Der Job "Codeformat und statische Analyse" war damit auf `main` und auf jedem neuen PR rot - und weil der Deploy an den Tests haengt, wurde #354 NICHT ausgeliefert. Lokal fiel es nicht auf, weil phpstan hier nicht lief (KI-018).
- **Fix (24.09.2026)**: Eintrag entfernt; dazu ein zweiter veralteter Eintrag (`VermittlerSettlement::$anzahl`, Ursache mit KI-023 behoben). PHPStan lokal nachgeholt: 5 neue Meldungen im Code von KI-023 an der Ursache behoben (keine neue Baseline-Zeile), danach 0 Fehler. LEHRE: wer eine Datei loescht, sucht sie auch in `phpstan-baseline.neon`.
- **Discovered** 24.09.2026

### KI-025 - Stored XSS ueber Dateien aus fremder Quelle
- **Category** security · **Severity** HIGH · **Status** FIXED
- **Location** `Admin\CustomerDocumentController::documentDownload` (`?view=1`), `PortalController::documentView`, `CustomerMessageController`/`PortalMessageController::viewAttachment`
- **Description** E-Mail-Anhaenge beliebiger Absender und WhatsApp-Dokumente werden Dokumente der Kundenakte. "Anzeigen" lieferte sie mit dem am Inhalt erratenen Typ aus; `SecurityHeaders` setzt die CSP nur auf `text/html` -> eine SVG mit `<script>` lief ohne CSP im Ursprung der Beraterwelt (bzw. des Portals, wenn fuer den Kunden sichtbar).
- **Fix (28.09.2026)**: `App\Support\InlineDatei` - inline nur PDF/JPEG/PNG/WebP/GIF, am INHALT bestimmt; alles andere als Download (`application/octet-stream`). Test `InlineDateiauslieferungTest` (ohne Fix 5/6 rot).
- **Discovered** 28.09.2026 (System-Audit, `docs/AUDIT_2026-09-28_SYSTEMPRUEFUNG.md`)

### KI-026 - Wiederverwendbare Zugangslinks
- **Category** security · **Severity** HIGH · **Status** FIXED
- **Location** `MagicLoginController`, `PasswordSetupController`
- **Description** Magic-Login (90 Tage) und Einladungslink (14 Tage) blieben nach dem Setzen des eigenen Passworts gueltig - eine alte Mail war ein zweiter Schluessel zum Konto.
- **Fix (28.09.2026)**: `App\Support\EinmalLink` - gilt nur, wenn nach dem letzten `password_changed_at` ausgestellt (Ausstellung = signiertes `expires` minus Gueltigkeit). Keine Migration; unbenutzte, bereits verschickte Links funktionieren weiter. Test `EinmalLinkTest` (ohne Fix rot).
- **Discovered** 28.09.2026

### KI-040 - Mitarbeiterverwaltung lud jedes Konto
- **Category** security · **Severity** HIGH · **Status** FIXED
- **Location** `EmployeeController` (edit/show/update/destroy/toggleActive/assign/unassign/transferPortfolio, storeSubstitution), `PostfachController::reassign`
- **Description** `User::findOrFail($id)` ohne Rollenfilter: ein Manager konnte einem KUNDENKONTO per "Speichern" die Rolle manager geben (Zugang zur Beraterwelt), ein Kundenkonto sperren (sonst admin-only) und ein Admin eine Kundenakte am `CustomerDeletionService` vorbei loeschen (Kaskade `customers.user_id`). Vertretungen und Postfach-Zuweisungen nahmen ebenfalls Kunden-/Partnerkonten an.
- **Fix (28.09.2026)**: nur Personal-Rollen (404 sonst), Validierung auf Personal. Test `MitarbeiterverwaltungNurPersonalTest` (ohne Fix rot).
- **Discovered** 28.09.2026 (Nachpruefung)

### KI-041 - Admin-Reset entwertete alte Zugangslinks nicht
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `PortalAccessService::resetPortal`, `App\Support\EinmalLink`
- **Description** Gefunden in der unabhaengigen Nachpruefung vor dem Merge von PR #358: KI-026 entwertet Links erst, wenn der KUNDE ein Passwort setzt. "Portal zuruecksetzen" - die Antwort des Betriebs auf "jemand anderes hat meine Mail" - setzte nur ein neues Startpasswort; ein alter Magic-Link blieb bis zu 90 Tage gueltig.
- **Fix (28.09.2026)**: `resetPortal()` setzt `password_changed_at` (eine Sekunde zurueck, damit der Link der neuen Willkommensmail gilt). Test `EinmalLinkTest::test_portal_reset_entwertet_alte_links` (ohne Fix rot).
- **Discovered** 28.09.2026 (Pre-Merge-Review)
- **Nachtrag (KI-043)**: der Mechanismus ist ersetzt - `resetPortal()` widerruft ueber `users.zugangslink_version` statt ueber `password_changed_at` (der Sekunden-Vergleich liess einen Link aus derselben Sekunde gelten). Das Verhalten ist dasselbe, der Test benutzt jetzt den Link der echten Mail.

### KI-042 - 2FA-Einrichtung als zweiter Pruefweg
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `Auth\TwoFactorController::setupStore`, `TwoFactorService::confirmSetup`, `EnsureTwoFactor::ALLOWED_ROUTES`
- **Description** Die Einrichtung ist in jedem Zustand erreichbar und pruefte den Code auch bei einem BESTAETIGTEN Faktor - gegen dasselbe Geheimnis wie die Abfrage, aber ohne deren Sperre (5/300 s je Konto+IP) und ohne `two_factor_failed`. Mit gestohlenem Passwort: 10 statt 1 Versuch je Minute, unsichtbar; ein Treffer liess herein und ersetzte die Ersatzcodes.
- **Fix (28.09.2026)**: eingerichteter Faktor -> Umleitung zur Abfrage ohne Codepruefung; `confirmSetup` lehnt einen bestaetigten Faktor ab; die Ersteinrichtung zaehlt Fehlversuche im SELBEN Limiter-Schluessel wie die Abfrage und protokolliert sie (`weg: einrichtung`). Test `ZweiFaktorEinrichtungUmgehungTest` (ohne Fix 5/6 rot; der sechste sichert die normale Ersteinrichtung).
- **Discovered** 28.09.2026 (Threat-Model-Runde vor dem Merge, `docs/AUDIT_2026-09-28_SYSTEMPRUEFUNG.md` Teil F)

### KI-043 - Zugangslinks ueberlebten Aenderungen durch die Verwaltung
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `AdminController::customerUpdate/storeCustomer`, `PortalAccessService`, `EmployeeController::resendInvitation`, `App\Support\EinmalLink`
- **Description** Nach Aenderung der Login-Adresse und/oder einem von der Verwaltung gesetzten Passwort meldete der Magic-Link an die ALTE Adresse weiter an (Tippfehler bei der Anlage -> Fremder hat 90 Tage Zugang). "Einladung erneut senden" liess alle frueheren Einladungen 14 Tage parallel gueltig.
- **Fix (28.09.2026)**: Widerrufsstand `users.zugangslink_version`; jeder Link traegt ihn signiert als `v` (`EinmalLink::parameter()`), gilt nur bei Gleichheit. Widerruf (`User::zugangslinksWiderrufen()`, atomar in der DB) bei neuer Login-Adresse (Modell-Hook), Verwaltungspasswort (`User::setzeVerwaltungsPasswort()`), Portal-Reset und jeder neuen Einladung. Manager duerfen die Einladung eines Administrators nicht mehr erneut senden (Grenze aus dem Bearbeiten). Bestandslinks ohne `v` gelten bis zum ersten Widerruf. Tests `ZugangslinkWiderrufTest`, `MitarbeiterEinladungErneutSendenTest` (Mutationen belegt).
- **Bewusst offen (Betreiber-Entscheidung)**: ein unbenutzter bzw. ohne eigenes Passwort benutzter Magic-Link ist bis zum Ablauf (90 Tage) mehrfach verwendbar; kein Einmal-Verbrauch.
- **Discovered** 28.09.2026 (Threat-Model-Runde vor dem Merge)

### KI-044 - Rueckseite von Aufenthaltstitel und Personalausweis nicht erkannt
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Location** `AufenthaltstitelParser` (Rueckseite), fehlender Parser fuer den Personalausweis, `TesseractTextExtractor::upscaleIfSmall`
- **Description** Betreiber-Meldung 30.09.2026: vom Ausweis werden vor allem ANSCHRIFT und GEBURTSORT gebraucht, erkannt wurde nur die Vorderseite. An den eingesandten Fotos mit Tesseract gemessen: (1) die Rueckseite des eAT wurde NUR an einer fehlerfrei gelesenen MRZ-Datenzeile erkannt - "<<<<" als "cccceee", "«", Rauschen am Zeilenrand oder eine verlesene Staatsangehoerigkeit liessen die ganze Karte samt Anschrift durchfallen; (2) fuer den Personalausweis gab es gar keinen Parser (Vorderseite traegt den Geburtsort, Rueckseite die Anschrift), und "D<<" (Deutschland) passte nicht auf das Muster "drei Buchstaben"; (3) die 2x-Vergroesserung kleiner Bilder liess Tesseract den MRZ-Block am echten Personalausweis-Foto komplett weglassen; (4) ein Ergebnis ohne Anschrift galt als fertig - die KI las das Bild nie.
- **Fix (30.09.2026)**: gemeinsamer Baustein `LiestDeutscheAusweiskarte` (MRZ nach POSITION gelesen, OCR-Verwechslungen nur dort zurueckgesetzt, wo die Norm sie eindeutig macht, jede Zahl ueber ihre Pruefziffer bestaetigt; Rueckseite auch ohne Datenzeile an Namenszeile + zwei Rueckseiten-Beschriftungen; Anschrift auch bei zerlegter Beschriftung, nie aus der Behoerdenzeile); neuer `PersonalausweisParser` (Vorder- und Rueckseite); MRZ-Nachlesen im Original, wenn die Vergroesserung sie verschluckt; `pflichtangaben` im Parser-Ergebnis -> `DocumentAnalyzer` eskaliert zur KI, wenn Anschrift (Rueckseite) bzw. Geburtsort (Vorderseite Personalausweis) fehlen; KI-Prompt kennt den Personalausweis. Test `AusweiskartenRueckseiteTest` (ohne Fix 12/14 rot).
- **Discovered** 30.09.2026 (Betreiber-Meldung mit Fotos)

### KI-027 - Bestaetigungscode der E-Signatur ohne echte Grenze
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `SignatureSigningController::requestCode/verify`, `SignatureTokenService`
- **Description** Jeder neue Code setzte die Fehlversuche zurueck, der Versand war nur ueber den Token-Limiter (120/min) begrenzt -> Raten in Tagen machbar, Postfach flutbar.
- **Fix**: 1 Code/Minute, 5/Stunde je Unterzeichner, 10 Fehlversuche/Stunde ueber alle Codes (Limiter, keine Migration). Test `SignaturCodeUndGleichzeitigkeitTest`.
- **Discovered** 28.09.2026

### KI-028 - HTML-Injection in Suchlisten
- **Category** security · **Severity** MEDIUM · **Status** FIXED
- **Location** `layouts/admin` (Kopfzeilen-Suche, Glocke), `layouts/portal` (Glocke), `employee_edit`, `employee_show`, `email_inbox`, `email_message`, `banners`
- **Description** Kundennamen/Ticket-Betreffe (Registrierung, oeffentliche Formulare) roh in `innerHTML`. CSP stoppt Skripte, nicht Links/Formular-Attrappen/Tracking-Bilder.
- **Fix**: escapen bzw. `textContent`; Waechter-Test `SuchlistenFremddatenTest` scannt alle Views. Im Browser (Chromium) nachgeprueft.
- **Discovered** 28.09.2026

### KI-029 - E-Mail-Eingang: Kundensuche fuer Support tot
- **Category** correctness · **Severity** MEDIUM · **Status** FIXED
- **Description** Eingang ist fuer support freigegeben, die Suche rief `admin.employees.customer-search` (nur admin/manager) -> 403, leere Liste.
- **Fix**: `admin.customers.search` (portfolio-gescoped). Test `SuchlistenFremddatenTest`, Browser: 200 + Treffer + Zuordnen-Knopf aktiv.
- **Discovered** 28.09.2026

### KI-030 - E-Signatur: gleichzeitiges Absenden
- **Category** concurrency · **Severity** MEDIUM · **Status** FIXED
- **Location** `SignatureSigningService::sign/complete`
- **Description** Pruefung "schon unterschrieben?" ohne Sperre: doppelter Abschluss (PDF + Mails doppelt), Bilddatei nach Abschluss ueberschreibbar.
- **Fix**: `Cache::lock` je Unterzeichner bzw. Vorgang, Zustand innerhalb neu gelesen. Test `SignaturCodeUndGleichzeitigkeitTest`.
- **Discovered** 28.09.2026

### KI-031 - WhatsApp: mehrere Rufnummern in einer Zustellung
- **Category** correctness · **Severity** LOW · **Status** FIXED
- **Fix**: `WhatsAppAdapter::splitByPhoneNumberId`, ein Job je Nummer. Test in `WhatsAppChannelTest`.

### KI-032 - Sprachumschalter folgte fremdem Referer
- **Category** security · **Severity** LOW · **Status** FIXED
- **Fix**: nur eigener Host, sonst Startseite. Test `SprachumschalterWeiterleitungTest`.

### KI-033 - Ungepruefte Anfragen in der Kundenakte (Designfrage)
- **Category** business-logic · **Severity** MEDIUM · **Status** FIXED (Betreiber-Entscheidung 29.09.2026: Variante "als ungeprueft markieren")
- **Location** `SupportFormController`, `WebsiteController::submitContact`, `WebsiteContactController`, `ServicePageController::submit`, `WebsiteInquiryController`
- **Description** Die Formulare haengen eine Anfrage allein ueber die E-Mail-Adresse an eine Kundenakte - wer die Adresse eines Kunden kennt, legt einen Vorgang in dessen Akte und Portal an, der wie vom Kunden aussieht. Vorschlag: sichtbar "Absender nicht verifiziert" + nicht im Portal, bis ein Mitarbeiter bestaetigt. Aendert einen Ablauf -> nicht eigenmaechtig.
- **Threat Model (28.09.2026)**: kein Lesezugriff fuer den Absender (Antwortseite und Bestaetigungsmail verraten nichts, Antworten gingen an die echte Adresse). Aber: er legte einen Vorgang im PORTAL des Opfers an (Text frei waehlbar -> Phishing im vertrauten Kanal), im KI-Assistenten als offenen Vorgang, in der Kunden-Glocke; beim Team erschien er als Anfrage des Kunden, bei `/leistungen/.../anfrage` mit der Rufnummer des Absenders an der Akte (Rueckruf beim Falschen); `/hilfe` schrieb die Anfrage im ActivityLog dem Konto des Opfers zu. Das WordPress-Formular (`/api/website-inquiry`) ist trotz Token ebenfalls oeffentlich - das Token belegt nur den Server.
- **Fix (29.09.2026)**: `App\Support\FormularAbsender` ist die EINE Stelle fuer alle vier Formulare. Zuordnung per Adresse bleibt, der Vorgang traegt `tickets.absender_status = ungeprueft` und die Angaben des Absenders (`guest_*`). `Ticket::scopeKundenSichtbar()` blendet ihn in Portal (Liste, Dashboard, Detail, Anhang, Antwort, Schliessen, Bewertung) und KI-Werkzeugen aus; Kunden-Glocke (Antwort, Status, Auto-Close) entfaellt, Antworten gehen wie bei Gast-Anfragen nur an die Formular-Adresse. Team: Hinweis in Liste, Detailseite, Glocke und Support-Mail; "Absender bestaetigen" (ab dann normal sichtbar) oder "von der Akte loesen" (Gast-Anfrage, nichts geloescht) - beides mit Ticket-Zugriff UND Bearbeiten-Recht, beides im Ticket-Verlauf. Vertrauenswuerdig bleiben Login und Token aus der Willkommensmail. Altbestand bleibt unmarkiert (ob er ueber das Token kam, steht nirgends - nicht geraten). Test `FormularAbsenderUngeprueftTest` (13, Mutationen belegt, dazu ein Waechter ueber alle kundenseitigen Ticket-Abfragen).

### KI-034 - Abmeldung schon beim GET (Designfrage)
- **Category** business-logic · **Severity** LOW · **Status** OPEN (Betreiber-Entscheidung)
- **Description** Link-Scanner (Outlook Safe Links) rufen Links vorab auf und melden Kunden ab. Vorschlag: GET zeigt Bestaetigungsknopf, POST (RFC 8058) bleibt Ein-Klick.

### KI-035 - 2FA-Schalter (Designfrage)
- **Category** security · **Severity** LOW · **Status** OPEN (Betreiber-Entscheidung)
- **Description** Schalter AUS -> auch eingerichtete zweite Faktoren werden nicht abgefragt. Vorschlag: wer eingerichtet hat, wird immer gefragt.

### KI-036 - `ActivityLog.meta` doppelt kodiert
- **Category** maintenance · **Severity** LOW · **Status** FIXED
- **Fix**: Mutator `ActivityLog::setMetaAttribute` nimmt Array oder JSON-String und speichert immer ein JSON-Objekt (eine Stelle statt ~85). Altbestand bleibt lesbar ueber `metaArray()`. Test `ActivityLogMetaKodierungTest`.

### KI-037 - SvgSanitizer: externe CSS-Verweise
- **Category** security · **Severity** LOW · **Status** FIXED
- **Fix**: `@import` und externe `url()` in `<style>`/Attributen entfernt, `url(#...)` bleibt. Test `SvgSanitizerExterneVerweiseTest`.

### KI-038 - Konto-Enumeration ueber `/reset-password`
- **Category** security · **Severity** LOW · **Status** FIXED
- **Description** Mit beliebigem Token: "kein Konto gefunden" gegen "Link abgelaufen" verriet die Existenz eines Kontos.
- **Fix**: gleiche Meldung. Test in `EinmalLinkTest`.

### KI-039 - Doppelklick auf Registrierungs-Bestaetigung
- **Category** concurrency · **Severity** LOW · **Status** FIXED
- **Description** Zweiter gleichzeitiger Aufruf scheiterte am Unique-Index `users.email` -> HTTP 500.
- **Fix**: Unique-Verletzung abgefangen, Transaktion rollt vollstaendig zurueck, Hinweis "Konto besteht bereits". Test `RegistrierungDoppelklickTest`.

### KI-023 - TARIFCHECK24-Status falsch gedeutet, Rechnung nicht hochladbar
- **Category** correctness · **Severity** HIGH · **Status** FIXED
- **Location** `VermittlerStatusMap`, `VermittlerReportService`, `contract_vermittler_box.blade.php`, Rechnungsabgleich
- **Description** Vom Betreiber gemeldet. (1) Code 1 wurde als "bestaetigt / In Abrechnung gefunden" (gruen) gedeutet - er heisst OFFEN; die Vertragsakte zeigte "Provision 75,00 EUR" neben einem Haken, als waere gezahlt. Code 3 (verifiziert) war unbekannt und landete in der Pruefliste. Auswertung und Bestaetigungsquote zaehlten offene Positionen als bestaetigt. (2) Eine Rechnung liess sich weder als PDF noch als Bild hochladen - es gab nur ein Suchfeld.
- **Fix (23.09.2026)**: Codes 1/2/3/4 = offen/storniert/verifiziert/bezahlt; Code 4 = "Bezahlt" (die Monats-CSV genuegt, Betreiber-Entscheidung); optional "auch durch Rechnung belegt" per Rechnungs-Upload (PDF/Bild/Text, zweistufig) prueft nur bekannte Ids/Referenz-Nr. und den Betrag je Zeile; Box trennt "erwartet" von "belegt". Test `VermittlerRechnungTest` (ohne Fix 12/12 rot).
- **Discovered** 23.09.2026


---

## Historie (behoben und verifiziert)

Aus den Audits uebernommen, damit die Registry vollstaendig ist. Nachweis
"Testsuite 23.09.2026" = der benannte Test lief in dieser Sitzung gruen.

| ID | Sev | Kurz | Behoben | Nachweis | Status |
|---|---|---|---|---|---|
| KI-H01 | CRITICAL | JSON-LD `@context` wurde als Blade-Direktive uebersetzt (roher PHP-Text auf jeder oeffentlichen Seite) | PR #338 (15.09.) | `StructuredDataTest`, `BladeCompileTest` | VERIFIED |
| KI-H02 | HIGH | Sichtbarkeit mehrfach implementiert, Vertretung vergessen | 15.09. | `CustomerVisibilityTest`, `ZugriffspruefungTest` | VERIFIED |
| KI-H03 | HIGH | Website-Assistent ohne Kostenbremse | 15.09. | `AssistantBudgetTest` | VERIFIED |
| KI-H04 | HIGH | `retry_after` < Job-Laufzeit (doppelte Posts bei Redis) | 15.09. | `QueueTimeoutTest` | VERIFIED |
| KI-H05 | HIGH | HTTP 500 beim Unterschreiben: `php8.3-gd` fehlte; Caches gehoerten root | 10.09. | `BildverarbeitungFehltTest`, deploy.sh chown | VERIFIED |
| KI-H06 | HIGH | `@push` nach `@stack` - Kopfzeilen-Suche/Glocke tot | 06.09. | CSP-Tests | VERIFIED |
| KI-H07 | MEDIUM | Sicherheitstests uebersprangen sich selbst | 16.09. | `TestumgebungTest` | VERIFIED |
| KI-H08 | MEDIUM | Chat lud je Abfrage den ganzen Verlauf (473 kB) | 15.09. | `ChatFeedTest` | VERIFIED |
| KI-H09 | MEDIUM | `Customer::$email`/`Document::$mime_type` existierten nicht | 15.09. | `StatischeAnalyseFundeTest` | VERIFIED |
| KI-H10 | HIGH | Manager konnte sich Provisionszugriff selbst setzen | PR #350 | `RechteEskalationTest` | VERIFIED |
| KI-H11 | MEDIUM | Antwortweg bei Webhook-Stapeln unbestimmt (SQLite vs MySQL) | 18.09. | `MehrkanalUnterhaltungTest` 10b/10c | VERIFIED |
| KI-H12 | MEDIUM | Cookie-Banner verdeckte Anmeldeformular auf iPhone | 19.09. | Browser + `EinwilligungUndHamburgTest` | VERIFIED |
| KI-H13 | HIGH | Spezialisierter Energieportal-Parser kam hinter generischem nie zum Zug | 13.09. | Waechter-Test Parser-Kette | VERIFIED |

Status VERIFIED gilt fuer den Stand dieser Sitzung; siehe
[TESTING_STATUS.md](TESTING_STATUS.md) fuer das Laufergebnis.
