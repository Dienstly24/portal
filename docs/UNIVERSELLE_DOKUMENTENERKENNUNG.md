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

## 4. Lieferung in PRs

| PR | Inhalt |
|---|---|
| **3a (dieser)** | Signaturen + neue Typen, Klassifikation mit Sicherheit, universelle Felder mit Pruefziffern, Seitenanalyse, Umschlag `data.erkennung`, Integration in `DocumentAnalyzer`; Vorgangs-Uebersicht je Dokument (Typ, Sicherheit, Seiten, Person) mit Korrektur von Typ, Person und Feldern; `documents.customer_family_id`; Korrektur-Protokoll + Vorschlaege + Auswertungsseite. |
| 3b | Bildvorverarbeitung (Schraeglage/Perspektive/Schatten) als weitere Ersatzlesung, gemessen an echten Handyfotos. |
| 3c | Feldstatus aus ALLEN Vorlagen-Parsern (heute nur Energieportal) statt pauschal "pruefen". |
| 3d | KI-Prompt auf den Umschlag umstellen (Typ + Feldstatus aus der KI-Antwort). |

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
