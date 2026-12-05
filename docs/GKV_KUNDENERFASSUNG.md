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

- Antwortzeit: seit dem Folgeauftrag zu PR 456 angeglichen (Mindestdauer
  je Erfassung + Passwort-Hash auch im verdeckten Weg, siehe unten). Ein
  Rest-Rauschen der Serverlast bleibt; Drosselung und Alarm machen eine
  Messung ueber viele Versuche teuer und sichtbar.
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

## Drei getrennte Berechtigungsbereiche (Folgeauftrag nach PR 456)

Architekturregel des Betreibers: **Kundenerkennung, Kundenverantwortung und
Vorgangsberechtigung bleiben drei voneinander unabhaengige Bereiche.** Das
Problem "der freie Mitarbeiter muss seinen Antrag verfolgen" wird NIE
dadurch geloest, dass er Rechte an der Kundenakte bekommt.

| Bereich | Wer | Woran haengt es |
|---|---|---|
| Kundenerkennung (intern, verdeckt) | nur das System, Ergebnis sieht der Innendienst | `GkvKundenerfassungService`, `gkv_kundenzuordnungen` |
| Kundenverantwortung | nur die Verwaltung | `employee_customers`, `partner_id` - die Erfassung setzt beides NIE |
| Vorgangsberechtigung | Ersteller bzw. Bearbeiter des Antrags | `GkvAntrag::sichtbarFuer` (`created_by`/`assigned_to`, Partner `partner_id` am Antrag) |

**Was der Erfasser OHNE Akteneinsicht an seinem Antrag sieht und tut**
(`kundenakteSichtbarFuer() === false`):

- sieht: erfasste Angaben, EIGENE Uploads, Status/Statuswechsel, an ihn
  gerichtete Rueckmeldungen, fehlende Unterlagen/Angaben (berechnet NUR aus
  seinen eigenen Uploads: `GkvAntragPruefung::fuer($antrag, $userId)`),
  Fortschritt.
- tut: Angaben im Entwurf bearbeiten, Unterlagen hochladen/eigene entfernen,
  erkannte Werte aus EIGENEN Uploads uebernehmen, Status weiterfuehren (im
  Rahmen der Kassenrechte), PDF erzeugen.
- sieht NICHT: Kundenakte, Kundennummer, fruehere Antraege, vorhandene
  Kundendokumente (auch nicht als Dateiname, Anzahl oder "Unterlage liegt
  vor"), interne Notizen und interne Verlaufsschritte (Zuweisung,
  Unterlagen des Innendienstes, Postfach), den Betreuer, andere
  Mitarbeiter/Partner am Kunden, die interne Zuordnung, den
  Kassen-Schriftverkehr.
- darf NICHT: Unterlagen pruefen (interner Schritt, schreibt Typ/Ablauf an
  das Dokument der Akte), fremde Anhaenge uebernehmen/pruefen/entfernen
  (`GkvDokumentService::anhang()` filtert auf `hinzugefuegt_von`), Akten-
  Dokumente zuordnen, der Kasse antworten (`antworten` -> 404),
  Rueckmeldungen schreiben. Wiederverwendung und Inhalts-Abgleich beim
  Upload nur gegen Dateien, die ER an DIESEM Antrag angehaengt hatte -
  ein Treffer aus einem frueheren Vorgang verriete die interne Zuordnung.

**Rueckmeldung an den Erfasser** (`gkv_antrag_verlauf.fuer_erfasser`,
Route `admin.gkv.rueckmeldung`, `GkvAntragService::rueckmeldung`): nur wer
die Akte sehen darf, schreibt sie. Sie erscheint in der Beraterwelt und im
Partnerportal ("Rueckmeldungen von Dienstly24"). Jede andere Verlaufsnotiz
ist intern; ohne Akteneinsicht zeigt der Verlauf nur Statuswechsel,
Rueckmeldungen und eigene Eintraege (Text nur bei Rueckmeldung/eigenem
Eintrag).

## Anti-Enumeration (Folgeauftrag nach PR 456)

- **Gleichlauf**: `erfassen` und `mitBestandskunde` dauern mindestens
  `GKV_ERFASSUNG_MINDESTDAUER_MS` (Standard 700 ms) - fuer JEDEN Ausgang
  (neu, verdeckt, Pruefung, Fehler, fremde ID). Der verdeckte Weg rechnet
  zusaetzlich einen Passwort-Hash (gleiche CPU-Last wie die Neuanlage).
  Ohne Ausgleich war allein der Passwort-Hash des neuen Kontos ein Orakel:
  bcrypt mit `BCRYPT_ROUNDS=12` dauerte hier gemessen 232 ms - nur die
  Neuanlage rechnet ihn. In Tests 0 ms
  (`phpunit.xml`), der Timing-Test setzt 300 ms.
- **Drosselung** `throttle:gkv-erfassung` (je KONTO, `GKV_ERFASSUNG_PRO_MINUTE`
  6, `GKV_ERFASSUNG_PRO_STUNDE` 40) auf `admin.gkv.store`,
  `partner.gkv.store`, `partner.gkv.erfassen`, `api.partner.gkv.antraege.store`.
  Gleiche Grenze fuer jedes Ergebnis.
- **Alarm** `verdeckte_treffer`: erzeugt ein Konto in 24 h mindestens
  `GKV_ALARM_VERDECKTE_TREFFER` (5) verdeckte Treffer (bestand_automatisch
  oder pruefung), bekommen die Admins einen Sicherheitsalarm (Glocke,
  `/admin/gkv/sicherheit`). Der Erfasser merkt nichts, die Details nennen
  nur die Anzahl.
- **Gleiche Antworten** (Test `test_abnahme_14_...`): HTTP-Status, Ziel,
  Meldung, Kartenaufbau der Antragsseite und Aktenzugriff sind fuer neu,
  verdeckt und Pruefung identisch. Fremde und erfundene IDs/UUIDs: 404 bzw.
  "Kunde nicht gefunden.", Fremdzugriff wird protokolliert.

## Gleichzeitige Erfassung derselben Person

`Cache::lock('gkv-erfassung:'.sha1(geburtsdatum))` umschliesst Suche UND
Anlage. In Produktion liegt die Sperre im Datenbank-Cache (`cache_locks`)
und gilt damit prozessuebergreifend. Die zweite Erfassung wartet
(hoechstens 15 s, sonst "bitte erneut absenden" - nichts angelegt) und
findet dann die erste: identische Angaben -> verdeckt zugeordnet, leicht
abweichende -> vorlaeufiger Datensatz MIT offener Pruefung (kontrolliert).
Nachgewiesen mit ZWEI echten Prozessen auf MySQL
(`GkvParallelErfassungMysqlTest`, nur MySQL+pcntl): mit Sperre 1 Kunde,
2 Antraege; Gegenprobe OHNE Sperre: der zweite Prozess bricht mit
`UniqueConstraintViolationException` (E-Mail) ab - ohne E-Mail entstuende
ein Doppelkunde.

## Dokumente: Gueltigkeit

- Hochgeladen, zugeordnet, wiederverwendet, entfernt+neu zugeordnet:
  immer `ungeprueft`. "geprueft" setzt nur ein Mensch mit Akteneinsicht.
- Die URSPRUENGLICHE Gueltigkeit gilt: ist am Dokument ein Ablaufdatum in
  der Vergangenheit vermerkt, wird es weder ohne Datum noch mit einem
  neuen, spaeteren Datum bestaetigt ("bitte ein aktuelles hochladen").
- Laeuft ein geprueftes Dokument spaeter ab, ist die Pruefliste wieder
  offen (Freigabe/Versand gesperrt).
- Jede Pruefung steht im Zugriffsprotokoll (`pruefen`) und im Verlauf.

## Migrationen (Pruefung im Folgeauftrag)

Reihenfolge der GKV-Migrationen: `2026_12_07_100000` (KI-001) ->
`2026_12_07_110000` (Phase 1) -> `2026_12_07_120000` (Phase 2) ->
`2026_12_08_100000` (Zentrale) -> `2026_12_09_100000` (Kundenerfassung) ->
`2026_12_09_110000` (Rueckmeldung, neu, nur additiv). Datenaendernd sind nur
KI-001 (Flag `can_see_all_customers` ausser admin auf 0, vorher gesichert)
und die vier inaktiven Startkassen ohne Kontaktdaten/IDs (Phase 1) - beides
bewusste Betreiber-Entscheidungen. Die Zeitstempel liegen NACH dem
Arbeitsdatum (05.12.2026); eine heute mit `make:migration` erzeugte
Migration saehe davor. **Neue Migrationen, die GKV-Tabellen anfassen,
brauchen deshalb einen Zeitstempel nach `2026_12_09_110000`**, sonst bricht
`migrate:fresh` (CI, neue Server). Gelaufene Migrationen werden nie
umbenannt oder geaendert. Auf MySQL 8 geprueft: `migrate:fresh`,
`migrate:rollback --step=1` und erneutes `migrate` der neuen Migration.

## Datenbank (Migration `2026_12_09_100000_gkv_kundenerfassung`, nur additiv)

- `gkv_antraege`: `erfassung` (verschluesselt), `kunden_zuordnung`
  (neu/bestand/pruefung, nur ueber den Dienst).
- `documents`: `nachweis_typ`, `gueltig_bis`.
- `gkv_kundenzuordnungen`, `gkv_antrag_dokumente` (siehe oben).
- Migration `2026_12_09_110000_gkv_rueckmeldung_an_erfasser`:
  `gkv_antrag_verlauf.fuer_erfasser` (boolean, Standard false = intern).

## Tests

`tests/Feature/Gkv/GkvKundenerfassungTest.php` (12 Faelle): 28 H 1-15 und
29 H 1-10, u. a. gleiche Antwort fuer neue und verdeckt erkannte Person,
Partner B erfaehrt nichts von Partner A, UUID-Raten, Pruefung + Merge,
Versand mit drei Dateien erst nach Pruefung, abgelaufener Nachweis.

`tests/Feature/Gkv/GkvVorgangsberechtigungTest.php` (13 Faelle):
Abnahmekriterien 1-16 des Folgeauftrags, Rollen-Matrix ueber alle
Antrags-Endpunkte, fremde Anhaenge, Antwortzeit, Drosselung + Alarm,
Sperre. `tests/Feature/Gkv/GkvParallelErfassungMysqlTest.php`: echte
Gleichzeitigkeit (nur MySQL).
