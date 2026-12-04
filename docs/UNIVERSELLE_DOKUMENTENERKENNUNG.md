# Universelle Dokumentenerkennung (Phase 3) - Umsetzungsplan

Betreiber-Auftrag 04.12.2026. Ziel: Der Mitarbeiter laedt alle Dokumente
einer Familie (15-20 Dateien: PDF, Handyfotos, mehrseitige Scans) auf
einmal hoch, ohne Typen zu waehlen. Das System erkennt jedes Dokument,
findet die Personen, sammelt ihre Angaben, schlaegt Familie, Hauptmitglied
und Familienversicherte vor, zeigt Unsicheres zur Pruefung, nimmt
Korrekturen an und legt mit EINEM Klick Familie + Zuordnung an.

## 1. Ausgangslage (gemessen, nicht vermutet)

Die Kette existiert bereits und bleibt:

```
Datei -> Textebene (pdftotext) -> OCR (Tesseract, Aufrichten, Vergroessern,
Block-/Graustufen-/Kanal-Ersatzlesung) -> 51 Vorlagen-Parser (erster Treffer)
-> Heuristik (Stichwort, Typ ohne Namen) -> KI nur nach Freigabe
```

Luecken, die "universell" verhindern:

| Luecke | Folge heute |
|---|---|
| Ohne Vorlagen-Treffer entscheidet eine Stichwortliste ohne Punkte; erster Treffer gewinnt | ein unbekanntes Layout wird "Sonstiges", ohne Namen, ohne Vorschlag |
| Kein Typ fuer Fiktionsbescheinigung, Heiratsurkunde, Schul-/Studienbescheinigung, Arbeitgeberbescheinigung, Versicherungsnachweis, Kontoauszug | landen als "Sonstiges" |
| Keine Sicherheit je Typ ("erkannt / vermutet / unbekannt") | "Sonstiges" sieht aus wie eine Entscheidung |
| Keine Seitenrollen (Vorder-/Rueckseite) ausserhalb der Kartenparser | mehrseitige Scans sind ein Block |
| Feldstatus (`FieldRecognition`) nur in EINEM Parser | der Mitarbeiter muss alles pruefen |
| Dokument gehoert im Vorgang zu keiner Person | nach der Anlage weiss niemand, wessen Ausweis es war |
| Korrekturen des Mitarbeiters gehen verloren | dieselbe Fehlerkennung wiederholt sich, niemand sieht sie |

## 2. Architektur

Die Vorlagen-Parser bleiben **spezialisierte Module** (sie sind praeziser
als jede allgemeine Regel). Die universelle Schicht liegt DARUEBER und
DANEBEN - sie ersetzt keinen Parser:

```
                 +-------------------------------+
 Text/OCR  --->  | Vorlagen-Parser (51)          | -- Treffer --+
                 +-------------------------------+              |
                              | kein Treffer                    v
                              v                     +-----------------------+
                 +-------------------------------+  | UniversalDocument-    |
                 | Universelle Klassifikation    |->| Recognizer            |
                 | (Signaturen mit Punkten)      |  |  - Seitenanalyse      |
                 +-------------------------------+  |  - Feldextraktion     |
                 | Universelle Felder            |  |  - Feldstatus/Quelle  |
                 | (Beschriftungs-Vokabular +    |  |  - Korrektur-Wissen   |
                 |  Formpruefung: KVNR, IBAN,    |  +-----------------------+
                 |  MRZ, Steuer-ID, Datum)       |              |
                 +-------------------------------+              v
                                                     data.erkennung (Umschlag)
                                                              |
                  KI (nur nach Freigabe, unveraendert) <-- unbekannt
```

### Komponenten (`app/Services/Ai/Universal/`)

| Komponente | Aufgabe |
|---|---|
| `DokumentSignaturen` | EINE Liste aller Dokumenttypen: Kennwoerter mit Gewicht, Strukturmerkmale (MRZ, KVNR, IBAN, Tabellen), Seitenrollen, erwartete Felder. Neuer Typ = ein Eintrag, kein Parser. |
| `UniverselleKlassifikation` | Punkte je Typ; `erkannt` (klarer Abstand), `vermutet`, `unbekannt` mit den 3 naechsten Vorschlaegen. Erkennt mehrere Layouts desselben Typs, weil Kennwoerter UND Struktur zaehlen, nicht die Position. |
| `UniverselleFelder` | Felder ueber das Beschriftungs-Vokabular (Name/Vorname/Familienname/Geburtsdatum/Anschrift/PLZ ...), unabhaengig von der Spalte; Kennungen nur mit Pruefziffer (KVNR, IBAN Mod 97, Steuer-ID, MRZ). Jeder Wert mit Status `sicher`/`pruefen` und Quelle. |
| `Seitenanalyse` | Je Seite Typ und Rolle (Vorder-/Rueckseite/Einzelseite): MRZ = Ausweis-Rueckseite, EHIC = Rueckseite Gesundheitskarte, "Anschrift/Augenfarbe" = Rueckseite ... |
| `UniversalDocumentRecognizer` | Verbindet Vorlagen-Ergebnis, Seiten und Felder zum Umschlag `data.erkennung`. |
| `KorrekturWissen` + `erkennung_korrekturen` | Jede Korrektur (Typ, Feld, Person, Zuordnung) wird mit Quelle und Layout-Kennung gespeichert. Daraus entstehen VORSCHLAEGE ("bei diesem Layout wurde 3x Arbeitgeberbescheinigung gewaehlt") - NIE automatische globale Regeln. |

### Der Umschlag `data.erkennung`

```json
{
  "typ": "arbeitgeberbescheinigung",
  "sicherheit": "erkannt|vermutet|unbekannt",
  "quelle": "vorlage|universell|ki",
  "alternativen": [{"typ": "...", "punkte": 0, "grund": "..."}],
  "seiten": [{"nr": 1, "typ": "aufenthaltstitel", "rolle": "vorderseite"}],
  "felder": {"person.last_name": {"status": "sicher", "quelle": "vorlage", "seite": 1}},
  "layout": "sha1 der Beschriftungswoerter (keine Personendaten)",
  "hinweise": ["Unbekannter Dokumenttyp - manuelle Pruefung"]
}
```

Rohtext wird weiterhin NICHT gespeichert (Datenminimierung). Original-Datei
und erkannte Daten liegen getrennt (Datei auf der Platte, Ergebnis in
`documents.ai_extracted`).

### Vorgang (alle Dokumente einer Familie)

- Gruppiert wird wie bisher ueber `documents.intake_batch` (gemeinsamer
  Upload) bzw. Mehrfachauswahl.
- `FamilyBundleService` fuehrt Personen ueber alle Dokumente zusammen
  (Versichertennummer > Name > Familienname + aehnlicher Vorname, nie bei
  widerspruechlichem Geburtsdatum) und liefert je Person ihre Dokumente.
- Die Pruefmaske zeigt je Dokument: erkannter Typ (aenderbar), Sicherheit,
  Seitenrollen, "gehoert zu" (aenderbar); je Person: Felder (aenderbar),
  Beziehung, Status, Belege, Hinweise, moegliche Dubletten.
- EIN Klick: Kunde (Hauptmitglied), Familienmitglieder, Vertrag/Verlauf,
  Dokumente zugeordnet - in EINER Transaktion; jedes Dokument traegt danach
  `documents.customer_family_id`, wenn es einem Familienmitglied gehoert.

## 3. Regeln (unveraendert verbindlich)

- Nie raten: ein Typ unter der Schwelle ist `unbekannt`; eine Kennung ohne
  gueltige Pruefziffer ist `pruefen`; ein Widerspruch wird nie aufgeloest.
- Versichertennummern, Ausweisnummern, IBAN gehoeren der Person ihres
  Dokuments - nie uebertragen.
- Hauptmitglied nur mit Beleg (Arbeitsvertrag, Gehaltsabrechnung,
  Arbeitgeberbescheinigung, Mitgliedsbescheinigung).
- KI nur nach Freigabe (Kosten), Ergebnis laeuft durch denselben Umschlag.
- Korrekturen werden Vorschlaege, nie stille Regeln.

## 4. Lieferung in PRs (Fahrplan nach der MASTER DEVELOPMENT SPECIFICATION)

Die Master-Spezifikation (04.12.2026, Abschnitte 1-19) verlangt erst die
Analyse, dann logisch getrennte, pruefbare PRs. Abbildung:

| PR | Inhalt | Spezifikation |
|---|---|---|
| **3a (geliefert, #449)** | Universelle Schicht im Backend: Signaturen (25 Typen, neu u.a. Heiratsurkunde, Aufenthaltsgestattung, Duldung, Fiktionsbescheinigung, Arbeitgeber-/Schulbescheinigung, Steuer-Mitteilung, Kontoauszug, Versicherungsnachweis), Klassifikation mit Sicherheit (erkannt/vermutet/unbekannt + Alternativen), universelle Felder mit Pruefziffern (KVNR, IBAN, RVNR, Steuer-ID), Laendercode-Tabelle, Seitenanalyse mit Vorder-/Rueckseite, Umschlag `data.erkennung` an JEDEM Ergebnis, `HeiratsurkundeParser`, Nachbesserungen Geburtsurkunde (Foto) und Gehaltsabrechnung (DATEV/ADP), Familien-Beziehungen aus Urkunden (`FamilyBundleService::beziehungen`), Korrektur-Protokoll (`erkennung_korrekturen`, verschluesselt) + Vorschlaege, Spalte `documents.customer_family_id`. | 2, 3, 4, 5 (Kern), 6 (Laendercode, Geburtsort getrennt), 9 (Ehe belegt, nie automatisch familienversichert), 13 (Feldstatus), 14 (Erfassung) |
| **3b (geliefert)** | Vorgangs-Oberflaeche: je Dokument Typ/Sicherheit/Seiten/Person mit Korrektur (Typ, Person, Felder), Beziehungen in `buildBatchMeta`, Anlage verknuepft Dokumente mit Mitgliedern (`customer_family_id`) und protokolliert Korrekturen; Auswertungsseite + Aufraeum-Befehl. | 7, 12, 14, 15 |
| **3c (geliefert)** | Neue CRM-Felder mit Herkunft: Geburtsland, Staatsangehoerigkeitscode, SV-Nr., Steuer-ID (sichtbar/verdeckt), KV-Status, Versicherungsbeginn, Familienstand je Mitglied; Feld-Herkunft je Wert (Quelle, Status automatisch/bestaetigt/korrigiert/unklar/widerspruechlich), kein stilles Ueberschreiben, Konflikte sichtbar. | 6, 9, 11, 13 |
| 3d | Arbeitgeber als eigene CRM-Einheit + Beschaeftigungshistorie (Eintritt/Austritt, Stunden, Abrechnungsmonat, Brutto); Gehaltsabrechnung liefert SV-Nr., Steuer-ID, Personalnummer, Steuerklasse, Eintritt, Stunden. Regressionsfall Abschnitt 7 als synthetischer Test. | 7, 8, 11 |
| 3e | Ausweisdokumente vollstaendig: Aufenthaltsgestattung/Duldung/Visum als Vorlagen (Etikett-MRZ "NAD"), Vorder-+Rueckseite je Person zusammenfuehren, Abnahmetest Aufenthaltstitel. | 6, 10, 17 |
| 3f | Bildvorverarbeitung (Schraeglage/Perspektive/Schatten, CamScanner), mehrere Dokumente auf einer Aufnahme, gemessen an echten Handyfotos. | 3 |
| 3g | Feldstatus aus ALLEN Vorlagen-Parsern; KI-Prompt auf den Umschlag (Typ + Feldstatus aus der KI-Antwort), weitere Kategorien A-G (Kuendigung, Arbeitszeugnis, Steuerbescheid, Scheidungsurteil, Mietvertrag, Kindergeld ...). | 4, 5, 16 |

Jeder PR: Tests (synthetisch), volle Suite SQLite + MySQL, phpstan/pint,
CLAUDE.md + Wissensbasis, und der Bericht "was geaendert / welche
DB-Felder / welche Typen getestet / welche Tests / welche Grenzen".

### Gemessen in 3a (echte Uploads, NICHT im Repository)

| Dokument | vorher | nachher |
|---|---|---|
| Heiratsurkunde (uebersetzt, PDF-Scan + Finanzamtsseite) | "Rechnung" | Heiratsurkunde, beide Ehegatten mit Geburtsdatum/-ort, Datum der Eheschliessung; Seite 2 als Steuer-Mitteilung |
| Geburtsurkunde (Foto) | nicht erkannt | Kind, Geburtsdatum/-ort, Mutter, Vater mit Rolle |
| Brutto/Netto-Abrechnung (DATEV) | kein Arbeitgeber, kein Geburtsdatum, falsche Kasse | Arbeitgeber + Anschrift, Geburtsdatum (ueber RVNR bestaetigt), Kasse, IBAN |
| Verdienstabrechnung (Handyfoto) | Teilangaben | Name, Geburtsdatum, Arbeitgeber, Kasse, IBAN |
| Aufenthaltsgestattung (2 Handyfotos) | "sonstiges" | "Aufenthaltsgestattung - vermutet" (Ueberschrift von der OCR zerlegt; erkannt an den Auflagen-Texten). Felder: noch keine - Vorlage folgt in 3e. |

### Geliefert in 3b

- Pruefmaske des Vorgangs: Liste "Erkannte Dokumente" - je Dokument Typ
  (Auswahl), Sicherheit, Seiten mit Typ/Rolle, Person, Anzahl unsicherer
  Angaben, Alternativen und Vorschlaege aus frueheren Korrekturen; Knopf
  "Typ bestaetigen". Route `POST admin/documents/{id}/dokumenttyp`
  (Sicherheit danach `bestaetigt`, Korrektur protokolliert).
- Beziehungen aus Urkunden in `buildBatchMeta`; das Familien-Etikett nennt
  den Beleg ("laut Heiratsurkunde").
- Anlage: Dokumente, deren Hauptperson ein Familienmitglied ist, haengen
  danach an diesem Mitglied (`documents.customer_family_id`;
  `HealthFamilySetupService` liefert `mitglieder`). Abweichungen von
  Hauptperson/Beziehung gegenueber dem Vorschlag werden protokolliert.
- Auswertung `/admin/erkennung-korrekturen` (admin/manager, nur Zaehlungen
  und Typen, nie Feld-/Personenwerte), verlinkt auf der Systemzustand-Seite;
  `erkennung:korrekturen-aufraeumen` (taeglich 03:57, 365 Tage).
- Grenze: Personenfelder sind in der Maske weiterhin ueber die bekannten
  Wege korrigierbar (Namensfeld, Uebernahme-Auswahl); eine Feld-fuer-Feld-
  Korrektur je Person mit Herkunft kommt mit den CRM-Feldern in 3c.

### Geliefert in 3c

- Neue Felder: Geburtsland, Staatsangehoerigkeits-Code, KV-Status,
  Versicherungsbeginn (Kunde); Familienstand, Staatsangehoerigkeit (+ Code),
  Geburtsland (Familienmitglied). SV-Nr. = Rentenversicherungsnummer
  (vorhandenes, verschluesseltes Feld); Steuer-ID/SV-Nr. ueberall verdeckt
  mit Aufdecken in der Kundendaten-Karte.
- Herkunft je Feld (`kunden_feldherkunft`): automatisch / unklar /
  bestaetigt / korrigiert / widerspruechlich, mit Quelle und Dokument.
- Kein stilles Ueberschreiben UND kein stilles Verwerfen: ein abweichender
  Dokumentwert wird ein sichtbarer Widerspruch; der Mitarbeiter entscheidet
  ("Akte stimmt" / "Dokumentwert uebernehmen").
- Grenzen: Die Gehaltsabrechnung liefert SV-Nr./Steuer-ID noch nicht als
  Feld (3d, zusammen mit dem Arbeitgeber). Geburtsland wird nur
  uebernommen, wo ein Ergebnis es ausdruecklich nennt (bisher keine
  Vorlage - Aufenthaltsgestattung "Ort; SYR" folgt in 3e). Widersprueche
  zwischen Dokumenten einer Person werden bei der Familien-Anlage fuer
  Geburtsdatum, Geschlecht und Staatsangehoerigkeit erfasst.

### Geliefert in 3d

- Arbeitgeber als eigene Einheit (`arbeitgeber`, je Betrieb ein Datensatz,
  Abgleich Betriebsnummer bzw. Name ohne Rechtsform + PLZ) und
  Beschaeftigungsverlauf je Kunde (`beschaeftigungen`: Eintritt, Austritt,
  Status, Personalnummer, Steuerklasse, Stunden, Vertragsart, letzter
  Abrechnungsmonat, Brutto); Wechsel beendet die alte Beschaeftigung ohne
  erfundenes Austrittsdatum.
- Entgeltabrechnung liefert SV-Nr., Steuer-ID, Personalnummer,
  Steuerklasse, Eintritt und Stunden; KV-/SV-Nr./Steuer-ID streng getrennt.
  Regressionsfall Abschnitt 7 als synthetischer Test (DATEV-Spaltenlage).
- Kundenakte: Karte "Beschaeftigung / Arbeitgeber" (anzeigen, bearbeiten,
  hinzufuegen); Pruefmaske mit den Gruppen "Steuer-ID" und "Beschaeftigung".
- Grenzen: KI-Prompt liest diese Felder noch nicht (3g); Arbeitsvertrag
  fuellt noch keinen Beschaeftigungsblock; Kinderfreibetrag/Konfession der
  DATEV-Wertzeile bleiben leer (Spalten nicht sicher zuordenbar).

### Grenzen von 3a

- Keine neue Oberflaeche: der Umschlag `data.erkennung` wird gespeichert,
  aber im Eingang noch nicht angezeigt (3b).
- Gehaltsabrechnung: SV-Nr./Steuer-ID/Eintritt/Stunden werden noch NICHT
  uebernommen - dafuer fehlen die CRM-Felder (3c/3d).
- Namen auf der Heiratsurkunde: laesst sich die OCR-Namenszeile nicht
  eindeutig trennen, gibt die Vorlage auf (Typ bleibt erkannt, Namen leer).
- Laendercodes: nur die gelisteten; ein unbekannter Code bleibt roh.

## 5. Testfaelle (PR 3a)

Synthetische, anonymisierte Texte nach echten Layouts; je Gruppe mindestens
zwei Bauformen bzw. Qualitaetsstufen (sauber / OCR-verlesen):

1. Gesundheitskarte Vorderseite, Rueckseite (EHIC)
2. Personalausweis Vorder-/Rueckseite
3. Reisepass (TD3-MRZ)
4. Aufenthaltstitel Vorder-/Rueckseite
5. Fiktionsbescheinigung
6. Arbeitsvertrag (zwei Bauformen)
7. Gehaltsabrechnung
8. Arbeitgeberbescheinigung
9. Mitgliedsbescheinigung / Versicherungsnachweis
10. Meldebescheinigung
11. Geburtsurkunde, Heiratsurkunde
12. Kontoauszug / Bankbestaetigung
13. Schul- / Studienbescheinigung
14. Unbekanntes Dokument -> `unbekannt` + Vorschlaege + Hinweis
15. Mehrseitiges PDF mit Vorder- und Rueckseite -> Seitenrollen
16. Vorgang mit 4 Personen + 8 Dokumenten -> je Dokument die richtige Person
17. Korrektur von Typ/Person/Feld wird gespeichert, wirkt in der Anlage und
    erscheint spaeter als VORSCHLAG (nicht automatisch)
18. Kennung mit falscher Pruefziffer -> `pruefen`, nie `sicher`
