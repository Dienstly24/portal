# GKV-Modul Phase 2 - Oberflaeche, PDF, Postfach, Provisionen, Sicherheit

Stand: 07.12.2026. Baut auf Phase 1 auf (`docs/GKV_MODUL_BESTANDSAUFNAHME.md`,
CLAUDE.md "GKV-Modul"). Grundsaetze der Spezifikation:

| Prinzip | Umsetzung |
|---|---|
| P1 Universal-Engine | Alles Kassenspezifische liegt in Daten: Kontakte, Vermittler-IDs, Rechte, Formular-Fassungen mit `field_mapping`, `gkv_krankenkassen.config` (z.B. `provision_spalten`, `provision_regex`). Keine Kasse hat eigenen Code. |
| P2 Row-Level-Isolation | `GkvAntrag::sichtbarFuer()` (admin alles; Personal `created_by ODER assigned_to`; Partner nur eigene Firma). Jeder Controller-Zugriff laeuft ueber `authorizeAntrag()`; fremde uuid = 404 + `fremdzugriff` im Protokoll. |
| P3 getrenntes Partnerportal | `/partner/gkv` (Web) + `/api/partner/gkv/*` (JSON, Partner-Sitzung), beide `role:partner`. |
| P4 kein Automatismus | Keine automatische Antwort, kein Statuswechsel aus Mails, jede Provision einzeln vom Menschen bestaetigt. |
| P5 Kundenschutz | Kein Export des Bestands; Export-Versuche, Massenzugriffe und Fremdzugriffe alarmieren den Admin; Downloads nur ueber 5-Minuten-Links mit Wasserzeichen. |

## 1. Rechte je Kasse (`gkv_kasse_rechte`, `GkvRechte`)

Drei Rechte je Mitarbeiter und Kasse: `erstellen`, `senden`, `genehmigen`.
Admin braucht keine Zeile. Gepflegt auf der Kassenseite (nur admin).
- `erstellen`: Antrag anlegen (Partner brauchen das Recht nicht - sie sind
  ueber ihre Kunden begrenzt).
- `genehmigen`: `in_pruefung -> genehmigt`.
- `senden`: Versand und alle Schritte danach (`versendet`,
  `versand_fehlgeschlagen`, `bestaetigt`, `abgelehnt`), Antwort an die Kasse.

## 2. PDF-Engine

Formulare sind VERSIONIERT (`gkv_formulare` -> `gkv_formular_versionen`).
Eine Fassung ist unveraenderlich (PDF-Hash + Mapping); geaendert wird durch
eine neue Fassung. Der Antrag friert beim Anlegen die damals aktive Fassung
ein (`pdf_vorlage_id`) - eine spaeter aktivierte Fassung aendert laufende
Antraege nicht.

**Pflichttest vor dem Livegang**: Fassung hochladen -> "Probelauf" (PDF mit
Musterwerten herunterladen) -> Ergebnis erfassen (`ok`/`fehler`) ->
"Aktivieren" nur, wenn der LETZTE Test `ok` ist.

Drei Bauformen (`pdf_typ`):
- `acroform`: Felder per Namen (`feld`), Checkbox/Radio ueber die
  Erscheinungsbilder (AP-States) des Formulars.
- `flach` / `scan`: Text per Koordinaten (`pos`: seite, x, y, b, h in
  Punkten, Ursprung oben links) als Stempel in einer inkrementellen
  Aktualisierung. Kein OCR noetig - die Koordinaten legt der Admin fest.

### Mapping-Format (`field_mapping` JSON)

```json
{
  "felder": [
    {"quelle": "kunde.nachname", "feld": "Name", "pflicht": true},
    {"quelle": "kunde.geburtsdatum", "feld": "GebDat", "typ": "datum"},
    {"quelle": "antrag.familienversicherung", "feld": "FV", "typ": "checkbox", "wenn": "ja"},
    {"quelle": "kunde.geschlecht", "feld": "Geschlecht", "typ": "radio", "optionen": {"m": "/M", "w": "/W"}},
    {"quelle": "kind.{n}.vorname", "pos": {"seite": 1, "x": 60, "y": 400, "b": 150, "h": 12}, "max": 3, "schritt_y": 20},
    {"quelle": "ehepartner.nachname", "feld": "EP_Name", "bedingung": "antrag.familienversicherung=ja"}
  ]
}
```

Quellen sind eine WHITELIST (`GkvFeldWerte`): Kunden-, Antrags- und
Familienfelder. Ein unbekannter Quellname wird beim Hochladen abgelehnt.
Die IBAN wird nur gelesen, wenn eine Fassung sie wirklich mappt - und dann
als `view_iban` protokolliert.

Das erzeugte PDF landet als Dokument (`visibility internal`) in der
Kundenakte und am Antrag (`pdf_dokument_id`).

## 3. Versand und Kassen-Postfach (kv@)

- Versand nur aus `genehmigt`, mit Recht `senden`, Versandweg `email`, an
  den Kontakt `antragseingang` (sonst `antrag_email` der Kasse). Reply-To =
  `GKV_POSTFACH`. Fehler -> `versand_fehlgeschlagen`, nie still.
- Eingehende Mails laufen ueber den VORHANDENEN Postfach-Abruf
  (`MailboxSyncService`), kein zweiter IMAP-Abruf. Steht genau EINE
  Vorgangsnummer (`GKV-JJJJ-NNNNN`) in Betreff/Text, wird die Mail
  verknuepft und fuer `assigned_to` entsteht eine Aufgabe + Glocke.
- KEINE automatische Antwort, KEIN Statuswechsel. Mehrere oder keine
  Nummer -> Liste "nicht zugeordnet" (`/admin/gkv/postfach`, admin/manager),
  Zuordnung per Hand.
- Antworten nur durch einen Menschen mit Recht `senden`; die
  Vorgangsnummer wird an den Betreff gehaengt.

## 4. Provisionsabgleich (GKV-Strang)

Bewusst ein EIGENER Strang (`gkv_provision_*`), nicht `commission_imports`:
die Kassenliste kennt nur Vorgangsnummer/Mitgliedsnummer/Name/Geburtsdatum,
der bestehende Strang ordnet ueber Vertragsnummern zu. Sichtbar nur mit
`provisionen-verwalten`.

| Konfidenz | Regel |
|---|---|
| 100 | Vorgangsnummer |
| 95 | Mitgliedsnummer |
| 80 | Nachname (Tippfehler bis 2 Zeichen) + Vorname + Geburtsdatum |
| 50 | Nachname + Geburtsdatum (Vorname fehlt/weicht ab) |
| 0 | sonst, oder mehrdeutig |

Name allein zaehlt NIE. Jede Zeile wird einzeln bestaetigt; existiert fuer
Antrag + Monat schon eine Provision, warnt das System und verlangt eine
ausdrueckliche Bestaetigung. Dieselbe Datei wird nicht zweimal importiert
(Hash). CSV: Spalten per Kopfzeile oder `config.provision_spalten`; PDF:
Textebene + `config.provision_regex`.

## 5. Sicherheitsueberwachung (`sicherheits_alarme`)

Alarm (Glocke an alle aktiven Admins, Liste `/admin/gkv/sicherheit`):
- mehr als 20 verschiedene Kundenakten in 10 Minuten (`massenzugriff`),
- mehr als 5 Versuche auf fremde Kunden in 60 Minuten (`fremdzugriffe`),
- Anmeldung von einer neuen IP (`neue_ip`, Abgleich mit `work_sessions`),
- mehr als 60 Partner-API-Anfragen je Minute (`bulk_api`, Antwort 429),
- jeder Export-Versuch (`export_versuch`).
Schwellen in `config/dienstly24.php` `sicherheit`. Ein Alarm je Ereignis und
Zeitfenster (`dedupe_key`).

## 6. Downloads und Wasserzeichen

Dokumente des Antrags gibt es nur ueber `temporarySignedRoute` (5 Minuten),
gebunden an den anfragenden Nutzer. Jede Seite traegt
"Heruntergeladen von: [Name] [Datum] [Uhrzeit]" (deutsche Ortszeit), jeder
Download steht im `kunden_zugriffslog`, Antwort `no-store`.

## 7. Offboarding (`OffboardingService`)

Wird ein Personal- oder Partnerkonto deaktiviert (`is_active` -> false):
Sitzungen und API-Tokens geloescht, Remember-Token geleert,
`zugangslink_version` erhoeht (alte Links ungueltig), eigene
Vermittlernummern deaktiviert, Kassen-Zustaendigkeit entfernt, offene
Antraege an den ersten aktiven Admin umgehaengt (Zuweisung + Verlauf).
Die Kunden bleiben bei Dienstly24 - nichts wird geloescht oder mitgegeben.

## 8. Partner-Schnittstelle

| Methode | Pfad | Inhalt |
|---|---|---|
| GET | `/api/partner/gkv/kassen` | aktive Kassen (uuid, Name) |
| GET | `/api/partner/gkv/kunden` | eigene Kunden (uuid, Name, Kundennummer) |
| GET | `/api/partner/gkv/kunden/{uuid}` | Kunde + seine Antraege |
| POST | `/api/partner/gkv/antraege` | Antrag anlegen |
| GET | `/api/partner/gkv/antraege/{uuid}` | Status (Partner-Sicht), Dokument-Link |
| GET | `/api/partner/gkv/dokumente/{uuid}/download` | nur signierte URL, 5 Min |

Nie interne IDs, nie Vermittler-ID, Kassenkontakte oder interne Notizen;
der Status erscheint in der Partner-Sicht (`PARTNER_STATUS`). Jeder Zugriff
steht im `kunden_zugriffslog`.

## 9. Phase 3 - bewusst NICHT gebaut

- **Kundenportal (GKV-Status fuer Endkunden)**: das Kundenportal ist per
  Betreiber-Entscheidung gesperrt (KI-119, `CUSTOMER_PORTAL_ENABLED` aus).
  Ein GKV-Bereich dort widerspraeche dieser Entscheidung.
- **Kassenvergleich / Empfehlung fuer den Kunden**: ein Vergleich mit
  Empfehlung ist Beratung. Dienstly24 ist Tippgeber (CLAUDE.md "ROLLE
  TIPPGEBER", `TippgeberRolleTest`) und haelt (noch) keine Erlaubnis nach
  Paragraph 34d GewO. Erst nach der Erlaubnis.
- **Reporting/Dashboard ueber Kassen**: die Antrags- und Provisionslisten
  decken den Bedarf; eine Auswertung ueber alle Antraege wuerde der
  Row-Level-Isolation (P2) widersprechen, sobald sie fuer Mitarbeiter
  sichtbar ist. Spaeter nur fuer admin, auf Anforderung.

## 10. Inbetriebnahme (Betreiber)

1. `GKV_POSTFACH` in der Server-`.env` pruefen (Standard `kv@dienstly24.de`)
   und sicherstellen, dass das Postfach in `email_accounts` abgerufen wird.
2. Je Kasse: Kontakt `antragseingang`, Vermittler-ID, Rechte der
   Mitarbeiter, Formular hochladen -> Probelauf -> Test -> Aktivieren, dann
   Kasse aktiv schalten.
3. Optional Schwellen `GKV_ALARM_*` setzen.
