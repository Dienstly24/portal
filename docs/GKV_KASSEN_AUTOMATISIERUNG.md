# GKV: selektive und automatisierte Krankenkassen-Verwaltung

Betreiber-Spezifikation vom 05.12.2026 ("Final Development Specification").
Ziel: Dienstly24 holt die allgemeinen Unternehmensdaten und die drei
benoetigten Antraege der AUSGEWAEHLTEN Krankenkassen selbst; Vermittler-ID,
Ansprechpartner und die Freigabe neuer Fassungen bleiben in unserer Hand.
Ohne KI, ohne kostenpflichtige Dienste, mit sehr geringer Serverlast.

## 1. Was vorher schon da war und weiterverwendet wird

| Bestand | Verwendung |
|---|---|
| `gkv_krankenkassen` (Name, IK, Anschrift, Website, Telefon, E-Mail, Logo) | die offiziellen Werte stehen in DIESEN Spalten - kein Katalog daneben |
| `gkv_kassen_kontakte` | unsere Ansprechpartner, technisch getrennt von den Kassendaten |
| `gkv_vermittlernummern` (Firmen-ID) | Vermittler-ID, unveraendert, nur von Hand |
| `gkv_formulare` / `gkv_formular_versionen` / `gkv_formular_tests` | Fassungen, Test, Freigabe, alte Fassungen bleiben - der EINE produktive Weg |
| `gkv_aenderungen` | jede automatische und manuelle Aenderung mit alt/neu |
| Glocke (`NotificationService`), Warteschlange, Planer | Benachrichtigung, Hintergrundlauf, Quartalspruefung |

Neu ist nur, was es nicht gab:

- Spalten an `gkv_krankenkassen`: `katalog_schluessel` (Eintrag der
  gepflegten Liste), `fax`, `auto_abgleich` (Auswahl fuer die automatische
  Beschaffung), `stammdaten_quelle` (Pruefstand je Feld), `abgleich`
  (letzte Pruefung, Ergebnis, gesuchte Arten).
- Spalten an `gkv_kassen_kontakte`: `vorname`, `nachname`, `mobil`, `fax`.
- Tabelle `gkv_dokument_funde`: Ablage gefundener PDFs VOR der Pruefung.
  Warum keine Formularfassung direkt? Eine Fassung gehoert zu einer
  Formularart - die Art aus einem Dateinamen abzuleiten waere genau die
  ungepruefte Einstufung, die ausgeschlossen ist. Der Fund haelt Quelle,
  Abrufdatum, ETag/Last-Modified und Pruefsumme fest; erst ein Mensch
  bestaetigt Kasse, Art und Verwendbarkeit.

## 2. Die sechs Kassen und die Auswahl

`database/data/gkv_kassen_katalog.php` fuehrt die sechs Kassen der
Spezifikation (Novitas BKK, DAK-Gesundheit, VIACTIV Krankenkasse, BIG direkt
gesund, KKH, Mobil Krankenkasse) mit Website und - nur wo belegt - einer IK
als NICHT bestaetigtem Vorschlag (von echten Versichertenkarten,
`App\Support\KassenIk`). `php artisan gkv:kassenliste-einlesen` (laeuft beim
Deploy, kein Netzabruf) ordnet vorhandene Kassen ueber den EXAKTEN Namen zu
und legt fehlende INAKTIV und OHNE Beschaffung an. Ein mehrdeutiger Name
wird nicht zugeordnet.

Zwei getrennte Schalter, bewusst:

- **Automatische Beschaffung** (`auto_abgleich`, Kassenliste bzw. Reiter
  Stammdaten, Recht `gkv.manage_companies`): erst danach wird die Kasse je
  abgerufen. Nicht ausgewaehlt = kein Abruf, kein Download, kein Job.
  Abwaehlen loescht nichts.
- **Aktiv** (fuer neue Antraege waehlbar): wie bisher erst nach
  vollstaendiger Einrichtung (freigegebener Mitgliedsantrag, Vermittler-ID,
  Empfaenger). Diesen Schalter kann die Beschaffung nicht ersetzen - sie
  liefert ja erst den Antrag.

## 3. Stammdaten (`GkvStammdatenAbgleich`)

Startseite der offiziellen Website abrufen; nur wenn dort der Kassenname
steht, gilt sie als Quelle. Dann das Impressum: IK, Telefon, Fax, E-Mail
und Anschrift werden nur BESCHRIFTET uebernommen ("Institutionskennzeichen",
"IK-Nummer", "Telefon", "Telefax" ...). Zwei verschiedene IKs = nicht
eindeutig = nichts. Logo: apple-touch-icon, og:image oder PNG-Icon der
eigenen Domain, als PNG neu kodiert, lokal gespeichert (nie eine fremde
URL); nur SVG = Hinweis "von Hand".

Ueberschreibregel: ein gepruefter Wert landet nur in einem leeren Feld oder
in einem Feld, das noch den zuletzt AUTOMATISCH geschriebenen Wert traegt.
Von Hand gepflegte Werte bleiben; die Oberflaeche zeigt "abweichend" mit
dem offiziellen Wert und einem Knopf "Uebernehmen". Ein nicht bestaetigter
Vorschlag wird nie automatisch eingetragen.

## 4. Dokumente (`GkvDokumentSuche`)

Nur Mitgliedsantrag, Familienantrag, Bonusantrag. Geladen wird ein PDF nur,
wenn Linktext oder Dateiname auf eine dieser Arten deutet UND nichts auf
eine ausgeschlossene (Befreiung, Kuendigung, Aenderung, Bankverbindung,
SEPA, Leistung, Einwilligung, Bescheinigung ...). Nur https, nur die eigene
Domain (auch bei Weiterleitungen), robots.txt wird beachtet, interne
Adressen sind gesperrt, hoechstens 25 Seiten und 30 PDFs je Lauf, Abrufe
nacheinander, Zeitlimit, zwei Wiederholungen nur bei Verbindungsfehlern.

Sparsam: bekannte Adressen erst per HEAD (gleicher ETag bzw. Last-Modified
= nichts laden), sonst bedingter GET; gleiche Pruefsumme wie ein Fund oder
eine bereits hinterlegte Fassung = nichts anlegen (wiederverwenden). Eine
geaenderte Datei wird ein NEUER Fund mit Vorgaenger - nichts wird
ueberschrieben oder geloescht. 404/410 einer offenen Adresse = "Auf der
Website nicht mehr verfuegbar".

Uebernahme: "Pruefen & uebernehmen" im Reiter Formulare & Unterlagen -
Datei oeffnen, Art waehlen (nur die drei), Bestaetigung "gehoert zu dieser
Kasse, Art stimmt, verwendbar", Mapping (vorbelegt aus der freigegebenen
Fassung). Daraus entsteht ueber `GkvFormularService::neueVersion` eine
Fassung OHNE Freigabe; Probelauf, Test und Freigabe laufen wie immer. Die
bisher freigegebene Fassung bleibt bis dahin in Gebrauch.

Status je Art (`GkvKassenAutomatik::dokumentStatus`): Hinterlegt, Fehlt,
Wird geprueft, Aktualisierung verfuegbar, Zur Freigabe, Nicht verfuegbar.
"Nicht verfuegbar" erst nach einer GELUNGENEN Suche ohne Treffer - vorher
heisst es "Fehlt", und ein Netzfehler beweist nichts. Andere Formulararten
erscheinen weder im Status noch im Upload (vorhandene Fassungen bleiben
sichtbar und nutzbar).

## 5. Ablauf und Last

- Planer: `gkv:kassen-abgleich` taeglich 05:25; bearbeitet nur ausgewaehlte
  Kassen, deren letzte Pruefung aelter als `GKV_PRUEF_INTERVALL_MONATE`
  (Standard 3) ist. Ohne faellige Kasse: eine Abfrage, kein Netzabruf.
- Einschalten und "Jetzt pruefen" stossen `GkvKassenAbgleichJob` an
  (tries 1, Zeitlimit 300 s unter dem retry_after der Warteschlange,
  Suche mit eigenem Zeitbudget `GKV_WEB_LAUF_BUDGET` = 180 s - ist es
  erschoepft, gilt die Suche als unvollstaendig; Sperre je Kasse - nie
  zwei Laeufe gleichzeitig).
- Glocke an alle mit `gkv.manage_forms` oder `gkv.manage_companies`, wenn
  neue/geaenderte Dokumente gefunden oder Stammdaten aktualisiert wurden.

## 6. Ansprechpartner

Vorname, Nachname, Position/Funktion, Abteilung, Telefon, Mobil, E-Mail,
Fax, interne Notiz; mehrere je Kasse; Anlegen, Bearbeiten, (De)aktivieren
und LOESCHEN nur mit `gkv.manage_contacts`. Pflicht ist nur ein Kontaktweg
(E-Mail, Telefon, Mobil oder Fax). Loeschen entfernt den Verweis im
Versand-Routing; der Aenderungsverlauf behaelt die Angaben. Die Automatik
fasst diese Tabelle nicht an (Test).

## 7. Grenzen (ehrlich)

- Die offiziellen Websites waren aus der Entwicklungsumgebung nicht
  erreichbar. Die Erkennung ist an nachgebauten Seiten getestet; ob das
  Impressum einer bestimmten Kasse die Beschriftungen so fuehrt, zeigt erst
  der erste echte Lauf. Was nicht eindeutig gelesen wird, bleibt "fehlt" -
  es wird nichts geraten.
- PDF-Links ohne Endung `.pdf` und Seiten, die erst per JavaScript
  entstehen, findet die Suche nicht. Dann: von Hand hochladen (wie bisher).
- Empfehlung der Spezifikation (Abschnitt 15): zuerst EINE Kasse
  auswaehlen, Ergebnis pruefen, dann die uebrigen.

Tests: `tests/Feature/Gkv/GkvKassenAutomatisierungTest.php`.
