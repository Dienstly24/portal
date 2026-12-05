# GKV – Kundenerfassung, Unterlagen und verdeckte Kundenerkennung

Betreiber-Auftrag 05.12.2026, Abschnitte 28 (Neuanlage + Dokumente, Prioritaet
hoch) und 29 (verdeckte zentrale Kundenerkennung, Prioritaet KRITISCH).
Baut auf der GKV-Zentrale Phase 1 auf (`docs/GKV_ZENTRALE.md`).

## Grundsatz

- **Kein paralleler Kundenstamm.** Eine erfasste Person wird ein normaler
  Kunde in `customers`/`users` (derselbe Nummernkreis
  `CustomerNumberGenerator`). Es gibt keine GKV-Kundentabelle.
- **Erfassen ist nicht Aktenzugriff.** Was der Erfasser eingibt, steht als
  verschluesselte Momentaufnahme am Antrag (`gkv_antraege.erfassung`). Das
  Antragsformular (PDF) liest NUR diese Momentaufnahme, nie die Akte - so
  wandern keine Stammdaten eines Bestandskunden in ein Formular, das ein
  Unberechtigter sieht. Altantraege ohne Momentaufnahme lesen wie bisher
  die Akte.
- **Die Erkennung laeuft immer gegen den GANZEN Bestand**, die Anzeige nur
  gegen das, was der Erfasser sehen darf.

## Ablauf der Erfassung (`GkvKundenerfassungService::erfassen`)

1. Erfasser pruefen (Partner: aktives Profil; Personal: `gkv.create_application`),
   dann Kasse/Tarif/Vermittler-ID (`GkvAntragService::vorabPruefen`) - VOR
   jedem Abgleich, damit die Antwort nie davon abhaengt, ob die Person
   bekannt ist.
2. Kandidaten ueber `CustomerMatchingService::topMatches` (Score >= 50).
3. Aufteilen: **sichtbar** (Personal: `canAccessCustomer`; Partner: Kunde der
   eigenen Partnerfirma) und **verdeckt** (alles andere).
4. Sichtbare Treffer -> Warnung mit den Treffern, nichts angelegt. Weiter nur
   mit "andere Person" + Pflicht-Begruendung (`andere_person_bestaetigt`).
5. Verdeckte Treffer - der Erfasser erfaehrt davon NICHTS:
   - **eindeutig** (genau ein Kandidat >= 70, dieser >= 90, Geburtsdatum
     exakt, Name >= 27/30 Punkte): der Antrag haengt intern am
     Bestandskunden (`bestand_automatisch`), es entsteht kein Duplikat.
   - **unsicher** (>= 70, nicht eindeutig): vorlaeufiger Kunde + offene
     Pruefung (`pruefung`), keine Stammdaten werden ueberschrieben, keine
     Familie angelegt.
   - sonst `neu`.
6. Jede Erfassung schreibt eine Zeile `gkv_kundenzuordnungen` (unveraenderlich,
   Kandidaten verschluesselt).

**Gleiche Antwort auf jedem Weg**: Weiterleitung auf den eigenen Antrag,
Meldung "Antrag GKV-... angelegt.". Kein Unterschied in Meldung, Feldfehlern,
Status oder Ziel. Die Entscheidung "existiert" vs. "existiert nicht" ist in
der Antwort nicht enthalten.

### Was der Erfasser NICHT bekommt

- Keinen Eintrag in `employee_customers` und kein `partner_id` am Kunden -
  auch nicht bei einer echten Neuanlage (sonst verriete der fehlende
  Zugriff den Bestandskunden). Gesetzt werden nur `acquired_by` /
  `acquired_by_partner_id` / `created_by`. **Zustaendigkeit vergibt der
  Innendienst** (Kundenakte oder Entscheidung in der Kundenzuordnung).
- Ohne Akteneinsicht zeigt die Antragsseite nur den erfassten Namen (keine
  Kundennummer, kein Link zur Akte), nur die EIGENEN Anhaenge, keine
  Zuordnungskarte und keine Abweichungen zur Akte.
- Wiederverwendbare Dokumente: ohne Akteneinsicht nur eigene Uploads; der
  Inhalts-Abgleich (Dubletten) laeuft nur gegen sichtbare Dokumente - ein
  "schon vorhanden" waere sonst ein Orakel.
- Ein Bestandskunde ueber die ID (`customer_id`, `kunde_uuid`, `?kunde=`):
  fremde und erfundene IDs ergeben dieselbe Meldung "Kunde nicht gefunden."
  bzw. "Kunde oder Kasse nicht gefunden.", Fremdzugriff wird protokolliert.

### Grenzen ("soweit technisch moeglich")

- Die Antwortzeit unterscheidet sich minimal (Neuanlage eines Kunden vs.
  Verknuepfung). Nicht beseitigt; mit Throttle und Protokoll ist eine
  Messung ueber viele Versuche sichtbar, aber nicht ausgeschlossen.
- Ein Erfasser, der den Kunden selbst schon kennt, sieht nichts Neues -
  bekannt ist ihm nur, was er eingegeben hat.

## Interne Kundenzuordnung (`/admin/gkv/kundenzuordnung`)

- Nur Personal mit **"alle Kunden sehen"** UND dem Recht
  `gkv.manage_kundenzuordnung` (keine Rolle hat es von Haus aus; der Admin
  vergibt es unter GKV -> Einstellungen).
- Filter: offene Pruefungen, verdeckt erkannt, alle. Je Eintrag Erfasser,
  Partner, Zeitpunkt, Kandidaten mit Score und Gruenden, Entscheidung.
- **Entscheidung** (`GkvKundenzuordnungService::entscheiden`): Notiz Pflicht,
  genau einmal.
  - *gleiche Person*: Ziel nur aus der Kandidatenliste,
    `CustomerMergeService::merge` (Sperrgruende -> Begruendung zum
    Uebersteuern), der Antrag haengt danach am Bestandskunden.
  - *andere Person*: der vorlaeufige Kunde bleibt.
  - optional "Erfasser wird zustaendig" (Betreuer bzw. Partnerfirma).
  - Bewusst KEIN Eintrag im Antragsverlauf - den sieht der Erfasser.
- Die Zuordnungskarte an der Antragsseite erscheint nur fuer diese
  Berechtigten; Kachel "Kundenzuordnung offen" in der Uebersicht.

## Unterlagen (Abschnitt 28 B-F)

- Ablage in der **zentralen** `documents`-Tabelle (Kundenakte,
  `visibility=internal`, privater Speicher), Verknuepfung ueber
  `gkv_antrag_dokumente` (Typ, Status ungeprueft/geprueft/abgelehnt,
  mitsenden, geprueft von/am, entfernt, versendet_at). Neue Spalten an
  `documents`: `nachweis_typ`, `gueltig_bis`.
- Upload (Beraterwelt und Partnerportal): PDF/JPG/PNG, bis 10 Dateien, je
  15 MB; Pruefung nach Inhalt (finfo, `%PDF`, Bildmasse 50-12000 px), nicht
  nach Endung. Die vorhandene Dokumentanalyse laeuft danach (wenn
  eingeschaltet) - ihre Werte sind **Vorschlaege**: "Im Dokument erkannt"
  zeigt Abweichungen zum Antrag, uebernommen wird nur, was ein Mensch
  ankreuzt (nur im Entwurf; protokolliert werden Feldnamen, nie Werte).
- Wiederverwenden: vorhandene Dokumente der Akte mit Warnungen (abgelaufen,
  aelter als die typische Gueltigkeit, Typ unbekannt). Wiederverwendet heisst
  **ungeprueft**; ein abgelaufener Nachweis laesst sich nicht als geprueft
  markieren (auch ueber das gespeicherte Ablaufdatum).
- Abruf nur ueber signierte Links (`gkv.anhang.datei`, an den Nutzer
  gebunden, befristet), PDF mit Wasserzeichen, `no-store`, `nosniff`,
  Sandbox-CSP. Jeder Upload/Abruf/Pruefung/Zuordnung steht in
  `kunden_zugriffslog` (`upload`, `view_dokument`/`download`, `pruefen`,
  `zuordnen`, `fremdzugriff`).

## Pruefliste und Versand (Abschnitt 28 B/D, `GkvAntragPruefung`)

- Fehlende Pflichtangaben (Erfassung + Pflichtfelder des Formular-Mappings +
  Versicherungsbeginn), von der Kasse verlangte Unterlagen, ungepruefte /
  abgelaufene Anhaenge, Format- und Groessengrenze der Kasse.
- Regeln je Kasse: Krankenkassen -> E-Mail & Versand -> "Unterlagen &
  Anhaenge" (`config.unterlagen`: Typ + Bedingung, z. B. Aufenthaltstitel
  "wenn die Staatsangehoerigkeit nicht deutsch ist"; `config.anhang`:
  max. MB, Formate). **Ohne Regel wird nichts verlangt** - keine unnoetigen
  Unterlagen.
- Die Liste sperrt "genehmigt" (aus "in Pruefung"), "versendet" (manuell)
  und den E-Mail-Versand. Der Versand prueft erneut und haengt das
  Antrags-PDF plus alle **geprueften, zum Mitsenden markierten** Anhaenge
  an; ein unlesbarer Anhang bricht ab (kein vorgetaeuschter Versand).
  Gesendete Anhaenge tragen `versendet_at` und sind danach unveraenderlich.
- Kassen ohne E-Mail-Weg: die Seite sagt, was einzureichen ist; der
  Mitarbeiter vermerkt "versendet" danach von Hand (gleiche Pruefliste).

## Datenbank (Migration `2026_12_09_100000_gkv_kundenerfassung`, nur additiv)

- `gkv_antraege`: `erfassung` (verschluesselt), `kunden_zuordnung`
  (neu/bestand/pruefung, nur ueber den Dienst).
- `documents`: `nachweis_typ`, `gueltig_bis`.
- `gkv_kundenzuordnungen`, `gkv_antrag_dokumente` (siehe oben).

## Tests

`tests/Feature/Gkv/GkvKundenerfassungTest.php` (12 Faelle): 28 H 1-15 und
29 H 1-10, u. a. gleiche Antwort fuer neue und verdeckt erkannte Person,
Partner B erfaehrt nichts von Partner A, UUID-Raten, Pruefung + Merge,
Versand mit drei Dateien erst nach Pruefung, abgelaufener Nachweis.
