<?php

namespace App\Services\Ai\Universal;

/**
 * EINE Liste aller Dokumenttypen fuer die universelle Erkennung
 * (Phase 3, Betreiber-Auftrag 04.12.2026).
 *
 * Ein Typ wird nicht an einer Vorlage erkannt, sondern an seinem
 * VOKABULAR und seinen STRUKTURMERKMALEN. Das traegt ueber Layouts hinweg:
 * jede Gehaltsabrechnung nennt Lohnsteuer und Netto, jede Ausweis-Rueckseite
 * hat eine MRZ - egal wo auf der Seite. Neuer Typ = ein Eintrag hier, kein
 * Parser. Die Vorlagen-Parser bleiben als spezialisierte Module davor.
 *
 * Aufbau je Typ:
 *  - titel:    Ueberschriften (normalisiert). Im Kopf (erste 15 Zeilen) zaehlen
 *              sie 8 Punkte, weiter unten 3 - dort ist es meist nur ein
 *              Verweis ("Nachweis z.B. durch Geburtsurkunde").
 *  - woerter:  Fachwoerter mit Gewicht (je Wort einmal).
 *  - merkmale: Strukturmerkmale mit Gewicht (siehe Merkmale::finde()).
 *
 * Normalisiert = klein, Umlaute als ae/oe/ue, ss statt ss-Ligatur.
 */
final class DokumentSignaturen
{
    public const SIGNATUREN = [
        'gesundheitskarte' => [
            'titel' => ['gesundheitskarte', 'versichertenkarte', 'krankenversicherungskarte', 'european health insurance card', 'europaeische krankenversicherungskarte'],
            'woerter' => ['versichertennummer' => 3, 'kennnummer des traegers' => 3, 'kennnummer der karte' => 2, 'versicherung' => 1],
            'merkmale' => ['kvnr' => 4, 'kassen_ik' => 3],
        ],
        'personalausweis' => [
            'titel' => ['personalausweis', 'identity card', 'carte d\'identite'],
            'woerter' => ['bundesrepublik deutschland' => 2, 'geburtsname' => 1, 'augenfarbe' => 2, 'groesse' => 1, 'gueltig bis' => 1, 'staatsangehoerigkeit' => 1, 'anschrift' => 1],
            'merkmale' => ['mrz_id' => 8],
        ],
        'aufenthaltstitel' => [
            'titel' => ['aufenthaltstitel', 'aufenthaltserlaubnis', 'niederlassungserlaubnis', 'residence permit', 'aufenthaltskarte', 'daueraufenthalt'],
            'woerter' => ['art des titels' => 3, 'erwerbstaetigkeit' => 2, 'anmerkungen' => 1, 'auslaenderbehoerde' => 1],
            'merkmale' => ['mrz_ar' => 8],
        ],
        'fiktionsbescheinigung' => [
            'titel' => ['fiktionsbescheinigung'],
            'woerter' => ['81 abs' => 3, 'aufenthg' => 2, 'gilt als fortbestehend' => 3, 'gilt als erlaubt' => 3, 'auslaenderbehoerde' => 2, 'vorlaeufig' => 1],
            'merkmale' => [],
        ],
        // Papierdokument mit Lichtbild und Klebeetikett (MRZ "NAD<<").
        // Die OCR zerlegt die Ueberschrift auf Handyfotos fast immer
        // ("nthaltsgestattund") - erkannt wird sie deshalb ueber die
        // festen Auflagen-Texte des Vordrucks.
        'aufenthaltsgestattung' => [
            'titel' => ['aufenthaltsgestattung', 'bescheinigung ueber die meldung als asylsuchender', 'ankunftsnachweis'],
            'woerter' => ['asylverfahren' => 3, 'asylverfahrens' => 3, 'asylantragstellung' => 3, 'raeumliche beschraenkung' => 3, 'wohnsitznahme' => 2, 'klebeetikett' => 2, 'klebeetiketts' => 2, 'erwerbstaetigkeit nicht gestattet' => 2, 'beschaeftigung nur erlaubt' => 2, 'ausstellende behoerde' => 1],
            'merkmale' => ['mrz_gestattung' => 6],
        ],
        'duldung' => [
            'titel' => ['duldung', 'bescheinigung ueber die aussetzung der abschiebung'],
            'woerter' => ['aussetzung der abschiebung' => 4, '60a' => 3, 'ausreisepflichtig' => 3, 'erlischt mit der ausreise' => 2, 'raeumliche beschraenkung' => 1, 'wohnsitzauflage' => 1],
            'merkmale' => [],
        ],
        'reisepass' => [
            'titel' => ['reisepass', 'passport', 'passeport'],
            'woerter' => ['ausstellende behoerde' => 1, 'staatsangehoerigkeit' => 1, 'geburtsort' => 1],
            'merkmale' => ['mrz_td3' => 8],
        ],
        'fuehrerschein' => [
            'titel' => ['fuehrerschein', 'fahrerlaubnis', 'driving licence', 'permis de conduire'],
            'woerter' => ['klasse' => 1, 'fahrerlaubnisklasse' => 3],
            'merkmale' => [],
        ],
        'geburtsurkunde' => [
            'titel' => ['geburtsurkunde', 'auszug aus dem geburtenregister', 'birth certificate', 'geburtsbescheinigung'],
            'woerter' => ['standesamt' => 2, 'registernummer' => 1, 'mutter' => 1, 'vater' => 1, 'der geburt' => 2, 'urkundsperson' => 2],
            'merkmale' => [],
        ],
        'heiratsurkunde' => [
            'titel' => ['heiratsurkunde', 'eheurkunde', 'heiratsbescheinigung', 'auszug aus dem eheregister', 'marriage certificate'],
            'woerter' => ['ehemann' => 2, 'ehefrau' => 2, 'ehegatte' => 2, 'eheschliessung' => 3, 'standesamt' => 1],
            'merkmale' => [],
        ],
        'meldebescheinigung' => [
            'titel' => ['meldebestaetigung', 'meldebescheinigung', 'anmeldebestaetigung', 'wohnungsgeberbestaetigung', 'erweiterte meldebescheinigung'],
            'woerter' => ['meldebehoerde' => 2, 'einzugsdatum' => 3, 'tag des einzugs' => 3, 'hauptwohnung' => 2, 'anmeldung' => 1, 'bundesmeldegesetz' => 2],
            'merkmale' => [],
        ],
        'arbeitsvertrag' => [
            'titel' => ['arbeitsvertrag', 'anstellungsvertrag', 'dienstvertrag', 'ausbildungsvertrag'],
            'woerter' => ['arbeitgeber' => 2, 'arbeitnehmer' => 2, 'probezeit' => 2, 'wochenarbeitszeit' => 2, 'arbeitszeit' => 1, 'kuendigungsfrist' => 1, 'urlaub' => 1, 'verguetung' => 1, 'taetigkeit' => 1],
            'merkmale' => [],
        ],
        'gehaltsabrechnung' => [
            'titel' => ['entgeltabrechnung', 'gehaltsabrechnung', 'lohnabrechnung', 'verdienstabrechnung', 'abrechnung der brutto/netto-bezuege', 'bezuegemitteilung', 'verguetungsabrechnung'],
            'woerter' => ['lohnsteuer' => 2, 'brutto' => 1, 'netto' => 1, 'auszahlungsbetrag' => 2, 'steuerklasse' => 1, 'rentenversicherung' => 1, 'krankenversicherung' => 1, 'solidaritaetszuschlag' => 2, 'gesamtbrutto' => 2],
            'merkmale' => ['rvnr' => 2, 'betragstabelle' => 2],
        ],
        'arbeitgeberbescheinigung' => [
            'titel' => ['arbeitgeberbescheinigung', 'beschaeftigungsbescheinigung', 'bescheinigung des arbeitgebers', 'arbeitsbescheinigung', 'bestaetigung des arbeitgebers'],
            'woerter' => ['beschaeftigt seit' => 3, 'seit dem' => 1, 'wochenstunden' => 2, 'unbefristet' => 2, 'befristet' => 1, 'hiermit bestaetigen wir' => 2, 'arbeitgeber' => 1, 'arbeitsverhaeltnis' => 2],
            'merkmale' => [],
        ],
        'mitgliedsbescheinigung' => [
            'titel' => ['mitgliedsbescheinigung', 'mitgliedschaftsbescheinigung', 'versicherungsbescheinigung', 'bescheinigung ueber die mitgliedschaft'],
            'woerter' => ['mitglied' => 2, 'versichert' => 1, 'krankenkasse' => 1, 'deuev' => 3, 'betriebsnummer' => 1],
            'merkmale' => ['kassen_ik' => 1],
        ],
        'versicherungsnachweis' => [
            'titel' => ['versicherungsnachweis', 'versicherungsbestaetigung', 'bescheinigung ueber das bestehen', 'nachweis ueber den versicherungsschutz'],
            'woerter' => ['versicherungsschutz' => 2, 'versichert' => 2, 'krankenversicherung' => 1, 'besteht' => 1],
            'merkmale' => [],
        ],
        'schulbescheinigung' => [
            'titel' => ['schulbescheinigung', 'schulbesuchsbescheinigung', 'immatrikulationsbescheinigung', 'studienbescheinigung', 'ausbildungsbescheinigung', 'bescheinigung ueber den schulbesuch'],
            'woerter' => ['schueler' => 2, 'schuelerin' => 2, 'schuljahr' => 3, 'semester' => 2, 'immatrikuliert' => 3, 'hochschule' => 2, 'universitaet' => 2, 'besucht' => 2, 'klasse' => 1, 'schule' => 1],
            'merkmale' => [],
        ],
        'steuerbescheinigung' => [
            'titel' => ['lohnsteuerabzugsmerkmale', 'elstam', 'mitteilung ueber die steuerliche identifikationsnummer', 'mitteilung der aktuell gespeicherten daten'],
            'woerter' => ['finanzamt' => 2, 'steuerklasse' => 2, 'kinderfreibetraege' => 2, 'bundeszentralamt fuer steuern' => 3, 'identifikationsnummer' => 2, 'kirchensteuerabzug' => 2],
            'merkmale' => ['steuerid' => 3],
        ],
        'kontoauszug' => [
            'titel' => ['kontoauszug', 'kontobestaetigung', 'bankbestaetigung', 'bestaetigung der kontoeroeffnung', 'kontoeroeffnung'],
            'woerter' => ['kontostand' => 3, 'buchungstag' => 3, 'wertstellung' => 2, 'kontoinhaber' => 2, 'kontonummer' => 1, 'bic' => 1],
            'merkmale' => ['iban' => 2],
        ],
        'familienversicherung' => [
            'titel' => ['familienversicherung', 'fragebogen zur familienversicherung', 'antrag auf familienversicherung'],
            'woerter' => ['ehe-/lebenspartner' => 2, 'familienangehoerige' => 2, 'leibl. kind' => 3, 'stiefkind' => 2, 'gesamteinkommen' => 1],
            'merkmale' => [],
        ],
        'beitrittserklaerung' => [
            'titel' => ['beitrittserklaerung', 'mitgliedschaftsantrag', 'aufnahmeantrag'],
            'woerter' => ['vorversicherung' => 2, 'krankenkasse' => 1, 'beginn der mitgliedschaft' => 3],
            'merkmale' => [],
        ],
        'versicherungspolice' => [
            'titel' => ['versicherungsschein', 'versicherungspolice', 'nachtrag zum versicherungsschein'],
            'woerter' => ['versicherungsnehmer' => 2, 'versicherungsbeginn' => 2, 'beitrag' => 1, 'vertragsnummer' => 1, 'versicherungsnummer' => 1],
            'merkmale' => [],
        ],
        'rechnung' => [
            'titel' => ['rechnung', 'invoice', 'jahresabrechnung'],
            'woerter' => ['rechnungsnummer' => 3, 'rechnungsbetrag' => 3, 'rechnungsdatum' => 2, 'umsatzsteuer' => 2, 'mwst' => 2, 'zahlbar' => 2, 'faellig' => 1],
            'merkmale' => [],
        ],
        'sepa_mandat' => [
            'titel' => ['sepa-lastschriftmandat', 'sepa-mandat', 'lastschriftmandat'],
            'woerter' => ['glaeubiger-identifikationsnummer' => 3, 'mandatsreferenz' => 3, 'kontoinhaber' => 1],
            'merkmale' => ['iban' => 1],
        ],
        'schadenmeldung' => [
            'titel' => ['schadenmeldung', 'schadenanzeige', 'unfallbericht'],
            'woerter' => ['schadentag' => 3, 'schadenort' => 3, 'unfallhergang' => 3],
            'merkmale' => [],
        ],
    ];

    /** Punkte, ab denen ein Typ als "erkannt" gilt (mit Abstand zum Zweiten). Eine Ueberschrift allein (8) reicht nicht - dazu gehoert mindestens ein Fachwort oder Merkmal. */
    public const SCHWELLE_ERKANNT = 10;

    /** Mindestabstand zum naechstbesten Typ fuer "erkannt". */
    public const ABSTAND = 4;

    /** Punkte, ab denen ein Typ "vermutet" wird. */
    public const SCHWELLE_VERMUTET = 5;
}
