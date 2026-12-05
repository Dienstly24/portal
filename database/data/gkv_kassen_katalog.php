<?php

/*
 * Grundbestand des zentralen Krankenkassen-Katalogs (GKV Punkt 6).
 *
 * REGELN FUER DIESE DATEI - bitte beim Ergaenzen einhalten:
 *
 * - Hier steht nur, was BELEGBAR ist. Jeder Wert traegt seine Quelle und
 *   seinen Pruefstand. Was nicht belegt ist, bleibt null ("fehlt") - ein
 *   leeres Feld ist besser als ein geratenes.
 * - IK-Nummern werden NIE geraten und NIE aus dem Namen abgeleitet. Die
 *   beiden IKs unten stammen aus App\Support\KassenIk: sie standen auf
 *   echten, im Betrieb hochgeladenen Versichertenkarten zusammen mit dem
 *   Kassennamen ("Kennnummer des Traegers"). Amtlich bestaetigt sind sie
 *   damit NICHT - deshalb "unbestaetigt"; der Online-Abgleich bzw. ein
 *   Mensch bestaetigt sie.
 * - Die Website ist der Ausgangspunkt des Online-Abgleichs. Sie gilt erst
 *   als "verifiziert", wenn der Abgleich die Seite abgerufen und den
 *   Kassennamen darauf gefunden hat.
 * - Anschrift, Telefon, E-Mail und Logo kommen NUR aus dem Online-Abgleich
 *   (Impressum der offiziellen Website) - nie von Hand aus dem Gedaechtnis.
 * - KEINE Dienstly24-eigenen Angaben (Vermittler-ID, Ansprechpartner,
 *   Antragsadresse, Versand, Formulare): die gehoeren an die Kasse.
 *
 * Aufgenommen sind die sechs Kassen der Betreiber-Spezifikation vom
 * 05.12.2026. Der Import legt fehlende Kassen INAKTIV und OHNE automatische
 * Beschaffung an - aktiviert wird nur von Hand.
 *
 * Neue Kasse = ein Eintrag. `aliasse` sind die Schreibweisen, unter denen
 * die Kasse in der Kassenliste stehen kann (exakter Vergleich ohne
 * Umlaute/Bindestriche/Leerzeichen - nie ein Teiltreffer).
 */

$karte = 'Versichertenkarte ("Kennnummer des Traegers", App\\Support\\KassenIk)';
$hinweisKarte = 'Von echten Versichertenkarten gelesen, nicht amtlich bestätigt. Bitte im Impressum oder bei der Kasse bestätigen.';
$hinweisWebsite = 'Ausgangsadresse für den Online-Abgleich. Gilt als geprüft, sobald der Abgleich die Seite abgerufen und den Kassennamen darauf gefunden hat.';

return [
    'dak' => [
        'name' => 'DAK-Gesundheit',
        'kurzname' => 'DAK',
        'aliasse' => ['DAK-Gesundheit', 'DAK Gesundheit', 'DAK'],
        'ik_nummer' => ['wert' => '105830016', 'status' => 'unbestaetigt', 'quelle' => $karte, 'hinweis' => $hinweisKarte],
        'website' => ['wert' => 'https://www.dak.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
    'kkh' => [
        'name' => 'KKH Kaufmännische Krankenkasse',
        'kurzname' => 'KKH',
        'aliasse' => ['KKH Kaufmännische Krankenkasse', 'Kaufmännische Krankenkasse - KKH', 'Kaufmaennische Krankenkasse - KKH', 'Kaufmännische Krankenkasse', 'KKH'],
        'ik_nummer' => null,
        'website' => ['wert' => 'https://www.kkh.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
    'novitas' => [
        'name' => 'Novitas BKK',
        'kurzname' => 'novitas',
        'aliasse' => ['novitas bkk', 'Novitas BKK', 'novitas'],
        'ik_nummer' => ['wert' => '104491707', 'status' => 'unbestaetigt', 'quelle' => $karte, 'hinweis' => $hinweisKarte],
        'website' => ['wert' => 'https://www.novitas-bkk.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
    'viactiv' => [
        'name' => 'VIACTIV Krankenkasse',
        'kurzname' => 'VIACTIV',
        'aliasse' => ['VIACTIV Krankenkasse', 'VIACTIV'],
        'ik_nummer' => null,
        'website' => ['wert' => 'https://www.viactiv.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
    'big' => [
        'name' => 'BIG direkt gesund',
        'kurzname' => 'BIG',
        'aliasse' => ['BIG direkt gesund', 'BIG'],
        'ik_nummer' => ['wert' => '103501080', 'status' => 'unbestaetigt', 'quelle' => $karte, 'hinweis' => $hinweisKarte],
        'website' => ['wert' => 'https://www.big-direkt.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
    'mobil' => [
        'name' => 'Mobil Krankenkasse',
        'kurzname' => 'Mobil',
        'aliasse' => ['Mobil Krankenkasse', 'Mobil'],
        'ik_nummer' => null,
        'website' => ['wert' => 'https://www.mobil-krankenkasse.de', 'status' => 'unbestaetigt', 'quelle' => 'Pflege-Datei', 'hinweis' => $hinweisWebsite],
        'formular_seiten' => [],
    ],
];
