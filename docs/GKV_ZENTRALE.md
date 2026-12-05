# GKV-Zentrale – Phase 1 (Betreiber-Auftrag 05.12.2026)

Auftrag: "Dienstly24 GKV Management System" (Abschnitte 1-27), Phase 1
"GKV-Steuerzentrale". Baut auf GKV-Modul Phase 1/2 auf
(`GKV_MODUL_BESTANDSAUFNAHME.md`, `GKV_MODUL_PHASE2.md`) - nichts davon
wurde ersetzt oder abgeschwaecht, ausser wo unten ausdruecklich genannt.
Bedienung fuer den Betrieb: `ANLEITUNG_GKV_AR.md` (12 Schritte).

## Was gebaut ist

| Bereich | Route | Recht |
|---|---|---|
| Uebersicht (rollenabhaengig) | `admin.gkv.uebersicht` `/admin/gkv` | `gkv.view` |
| Krankenkassen (Karten, Suche, Filter) | `admin.gkv.kassen` | `gkv.view` |
| Kasse anlegen | `admin.gkv.kassen.create/.store` | `gkv.manage_companies` |
| Kassen-Akte, 4 Haupt-Reiter + Erweitert (seit UX 05.12.2026) | `admin.gkv.kasse.show` `/krankenkassen/{id}/{tab?}` | `gkv.view`; Berechtigungen nur admin; Verlauf `manage_companies` oder `manage_vermittler_id` |
| Kunden & Antraege | `admin.gkv.index` `/admin/gkv/antraege` (vorher `/admin/gkv`) | `gkv.view`; Anlegen `gkv.create_application` |
| Postfach | `admin.gkv.postfach` | `gkv.manage_postfach` (vorher Rolle admin/manager) |
| Formulare & Dokumente | `admin.gkv.formulare` | `gkv.view` |
| Provisionen | `admin.gkv.provisionen.*` | `gkv.manage_provisions`; Bestaetigen/Ablehnen `gkv.confirm_provisions` |
| Einstellungen (Rechte, Beschaeftigungsart) | `admin.gkv.einstellungen` | admin |
| Sicherheit | `admin.gkv.sicherheit` | admin |
| E-Mail & Versand (alle Kassen, nur lesend) | `admin.gkv.versand` `/admin/gkv/versand` | `gkv.manage_contacts` |
| Aenderungsverlauf (alle Kassen, nur lesend) | `admin.gkv.verlauf` `/admin/gkv/aenderungen` | `manage_companies` oder `manage_vermittler_id` |

**Auswertungen** fehlen bewusst in der Navigation: sie kommen in Phase 5;
ein Platzhalter-Reiter waere eine Behauptung.

Seitenleiste: eigener Punkt **GKV** in der Gruppe "Kunden" nach
"Vertraege", nur mit `gkv.view` (Grenze in `AdminNavigationTest` begruendet
von 16 auf 17 angehoben). Der Link in der Vertragsliste ist entfernt.

## Bedienung (UX-Vereinfachung 05.12.2026)

Ziel des Auftrags: ein Admin richtet eine Kasse ohne Suchen ein, ein
Mitarbeiter findet seine taeglichen Aufgaben sofort. Keine Funktion
entfernt, keine Rechte geaendert, keine Datenbank-Aenderung.

**Navigation** (`admin/gkv/_nav`), drei Gruppen, je Punkt nur mit Recht:

| Gruppe | Punkte |
|---|---|
| Taegliche Arbeit | Uebersicht, Neuer Antrag (`gkv.create_application`), Kunden & Antraege, Postfach (`gkv.manage_postfach`) |
| Verwaltung | Krankenkassen, Kundenzuordnung (`darfZuordnungSehen`), Provisionen (`gkv.manage_provisions`) |
| Erweitert (Aufklapp-Menue) | Formulare & Dokumente, Berechtigungen (admin), E-Mail & Versand (`gkv.manage_contacts`), Sicherheit (admin), Aenderungsverlauf (`manage_companies`/`manage_vermittler_id`) |

**Gefuehrte Kassen-Einrichtung** (`GkvKassenBereitschaft::schritte`):

| Schritt | Pflicht | erledigt, wenn | Ziel |
|---|---|---|---|
| 1 Stammdaten | ja | Name vorhanden (IK-Nummer nur Hinweis) | Reiter Stammdaten |
| 2 Vermittler-ID | ja | Firmen-ID hinterlegt | Reiter Vermittler-ID |
| 3 Ansprechpartner & Versand | ja | Empfaenger neuer Antraege bzw. Portal-Adresse | Reiter Ansprechpartner & Versand `#versand` |
| 4 Mitgliedsantrag (PDF) | ja | freigegebene, nicht abgelaufene Fassung | Reiter Formulare & Unterlagen |
| 5 Erforderliche Dokumente | nein | Regeln festgelegt (ohne Regel wird nichts verlangt) | Reiter Formulare & Unterlagen `#unterlagen` |
| 6 Pruefen & Aktivieren | ja | Kasse aktiv | Karte "Schritt 6" auf der Akte |

Schritte 2-4 lesen exakt die Pruefungen von `maengel()` (die Regel fuer
das Aktivieren) - beide koennen sich nicht widersprechen (Test). Der Knopf
"Einrichtung fortsetzen" springt zum ersten offenen Schritt; die
Kassenliste und die Uebersicht zeigen den Fortschritt je Kasse.

**Uebersicht "Handlungsbedarf"**: Kassen unvollstaendig, neue Antraege,
Antraege in Bearbeitung, fehlende Unterlagen (ohne Akteneinsicht nur
EIGENE Anhaenge - wie auf der Antragsseite; geprueft werden hoechstens 150
offene Antraege), nicht zugeordnete Mails, offene Kundenzuordnungen,
fehlgeschlagener Versand, ungetestete Formulare, Sicherheitsalarme. Ein
Punkt erscheint nur mit Recht und mit offener Arbeit. Die Matrix "Antraege
je Kasse und Status" (admin) ist eingeklappt.

**Status** erscheinen als Klartext (`GkvAntrag::STATUS_TEXT`), die
Antragsliste filtert nach Arbeitsgruppen (`?gruppe=neu|bearbeitung|offen`)
oder genau einem Status.

## Rechte (`App\Services\Gkv\GkvBerechtigung`)

- 14 Rechte `gkv.*`, als Gates registriert (Route `can:`, View `@can`,
  Dienste pruefen erneut).
- admin: alles. manager: view, create, edit, review, manage_postfach.
  support/employee: view, create, edit. Partner/Kunden/deaktivierte Konten:
  nichts (Partner arbeiten im Partnerportal).
- `can_manage_commissions` (bestehendes Provisionsrecht) schliesst
  `gkv.manage_provisions` ein - NICHT `gkv.confirm_provisions`.
- Weitere Rechte je Nutzer: Tabelle `gkv_benutzer_rechte`, Pflege unter
  GKV -> Einstellungen (nur admin, protokolliert). Ohne statischen
  Zwischenspeicher: ein Entzug wirkt sofort, auch im Queue-Worker.
- **Verhaltensaenderung**: Anlegen/Genehmigen/Senden eines Antrags
  verlangt jetzt das globale Recht UND das Kassenrecht
  (`GkvRechte::GLOBAL`). Ein Mitarbeiter mit Kassenrecht "senden", aber
  ohne `gkv.send_application`, kann nicht mehr senden. Nach dem Deploy
  vergibt der Admin `gkv.review_application`/`gkv.send_application` an die
  Mitarbeiter, die das bisher durften.
- **Freie Mitarbeiter**: `users.beschaeftigungsart` (angestellt/frei) -
  dieselben Konten und Rechte, nur getrennt auswertbar. Keine zweite
  Benutzerverwaltung.

## Vermittler-ID - Regel geaendert

Vorher (04.12.2026): eigene ID des Nutzers > Firmen-ID > Konfiguration
`GKV_VERMITTLER_ID_DEFAULT`. **Jetzt**: genau EINE ID je Kasse, die des
Unternehmens (`gkv_vermittlernummern`, `inhaber_type = firma`). Neue
persoenliche Nummern wirft das Modell ab (`creating`); vorhandene Altzeilen
bleiben gespeichert (Offboarding deaktiviert sie weiterhin), werden aber
nicht mehr benutzt. Die Konfiguration ist entfernt - keine erfundene oder
geerbte Nummer mehr. Ohne aktive Firmen-ID: kein Antrag (`GkvFehler`).
Aendern nur mit `gkv.manage_vermittler_id`, bei vorhandener ID mit Grund;
alt/neu/Grund stehen in `gkv_aenderungen`. Antraege behalten
`vermittler_id_used` (eingefroren).

## Kassen

- Anlegen = immer INAKTIV (`aktiv` ist nicht mehr fillable).
- Aktivieren nur, wenn `GkvKassenBereitschaft::maengel()` leer ist:
  Vermittler-ID, Empfaenger fuer neue Antraege (bei Versandweg E-Mail) bzw.
  Portal-Adresse, freigegebener und nicht abgelaufener Mitgliedsantrag. Die
  Maengel stehen auf Karte, Akte und Uebersicht.
- Deaktivieren mit Pflicht-Grund; laufende Antraege bleiben.
- Logo: PNG/JPG/WebP, max. 1 MB und 2000x2000 px (vor dem Dekodieren
  geprueft), mit GD neu als PNG kodiert, privat auf `local`
  (`gkv/logos/`), ausgeliefert ueber `admin.gkv.kasse.logo.bild` mit
  `nosniff`. Kein SVG.

## Automatische Beschaffung (Spezifikation 05.12.2026)

Stammdaten und die drei benoetigten Antraege (Mitglieds-, Familien-,
Bonusantrag) der AUSGEWAEHLTEN Kassen holt das System selbst von der
offiziellen Website; Vermittler-ID, Ansprechpartner und Freigaben bleiben
Handarbeit. Schalter `auto_abgleich` ist getrennt von `aktiv`. Details:
`docs/GKV_KASSEN_AUTOMATISIERUNG.md`.

## Kontakte und Empfaenger

Rollen: allgemein, antragseingang, mitgliedschaft, familienversicherung,
rueckfragen, fehlende_unterlagen, provisionen, kundenservice.
`GkvKrankenkasse::kontaktFuer($art)`: (1) im Reiter "E-Mail & Versand"
bestimmter aktiver Kontakt (`config.routing`), (2) erster aktiver Kontakt
der Standardrolle (`ROUTING_STANDARD`), (3) allgemeiner Kontakt - **ausser
fuer neue Antraege** (ein Antrag geht nie an "info@"). Ein Kontakt einer
anderen Kasse ist nicht waehlbar.

## Formulare

Arten `GkvFormular::ARTEN`; Fassung mit Original-Dateiname, SHA-256,
Gueltigkeit ab/bis. Ablauf Upload -> Probelauf (Musterdaten) -> Test
(Fehler nur mit Beschreibung) -> Freigabe (nur nach bestandenem Test, nie
abgelaufen). Mapping aendern erzeugt eine NEUE Fassung mit derselben PDF.
Vorschau/Original fuer alle mit `gkv.view`, Hash geprueft, `no-store`.
Flache/gescannte PDF: Koordinaten; **eine OCR-gestuetzte Felderkennung ist
nicht gebaut** (ehrlich: sie wuerde Positionen raten).

## Aenderungsverlauf `gkv_aenderungen`

append-only (Modell wirft bei update/delete), Bereiche stammdaten, status,
logo, kontakt, vermittler_id, formular, versand, rechte; alt/neu als JSON
nur der geaenderten Felder, Grund, Nutzer. Eigene Tabelle statt
`activity_logs`, weil dort alt/neu/Grund als Spalten fehlen und der
Verlauf je Kasse abfragbar sein muss.

## Datenbank (Migration `2026_12_08_100000_gkv_zentrale_phase1`, nur additiv)

- `gkv_krankenkassen` + logo_pfad, anschrift, website, telefon,
  email_allgemein, notiz_intern
- `gkv_kassen_kontakte` + abteilung, funktion
- `gkv_formular_versionen` + dateiname, gueltig_ab, gueltig_bis
- neu `gkv_aenderungen`, `gkv_benutzer_rechte`
- `users` + beschaeftigungsart

## Betreiber nach dem Deploy

1. `php artisan migrate --force` (laeuft im Deploy-Skript).
2. GKV -> Einstellungen: Pruef-/Senderechte an die Mitarbeiter vergeben, die
   bisher pruefen/senden durften; ggf. "Freier Mitarbeiter" setzen.
3. Je Kasse: echte Vermittler-ID von Dienstly24 eintragen (nur echte
   Nummern), Antragseingang-Kontakt, Mitgliedsantrag hochladen/testen/
   freigeben, dann aktivieren. `GKV_VERMITTLER_ID_DEFAULT` aus der
   Server-`.env` entfernen (wird nicht mehr gelesen).

## Tests

`GkvZentraleTest` (12), `VermittlerIdTest` (neu geschrieben, 6 - die alte
Rangfolge ist durch die Gegenprobe ersetzt), angepasst: `GkvOberflaecheTest`
(neue Routen; Mitarbeiter SEHEN Kassen jetzt), `GkvRechteTest` (globales
Recht zusaetzlich), `GkvPartnerApiTest` (ID an der Kasse statt Config),
`AdminNavigationTest` (Punkt GKV, Grenze 17), Hilfstrait `GkvTestDaten`.

## Offen (naechste Phasen)

- Phase 2 (Abschnitte 28/29: Kundenerfassung, Unterlagen, verdeckte Kundenerkennung) ist gebaut: `docs/GKV_KUNDENERFASSUNG.md`.

Phase 2 Kundenregistrierung (Suche, Datenpruefung, Familie), Phase 3
PDF-Pruefung/Freigabe/Versandkopien, Phase 4 Postfach-Anhaenge/Aufgaben/
erweiterte Status, Phase 5 Provisionsstatus (Offen/Verguetet/
Teilverguetet/Storniert/Abgelehnt/In Pruefung/Nicht zugeordnet) und
Auswertungen mit Exporten.
