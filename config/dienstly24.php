<?php

/*
|--------------------------------------------------------------------------
| Dienstly24 - GKV-Modul (Betreiber-Entscheidung 04.12.2026)
|--------------------------------------------------------------------------
|
| vermittler_id_default: letzte Rueckfallstufe der Vermittler-ID, wenn fuer
| die Kasse weder eine eigene Nummer des Nutzers noch eine Firmennummer in
| gkv_vermittlernummern hinterlegt ist. Leer = kein Rueckfall, der Antrag
| kann dann nicht angelegt werden.
|
| ID-Wechsel (z.B. nach Erhalt der Erlaubnis nach Paragraph 34d GewO): nur
| diesen Wert bzw. die Firmennummern aendern. Neue Antraege nehmen die neue
| ID, bestehende behalten ihre eingefrorene vermittler_id_used.
*/

return [
    'vermittler_id_default' => env('GKV_VERMITTLER_ID_DEFAULT'),

    // Kassen-Postfach: Mails an diese Adresse werden ueber die Vorgangsnummer
    // einem Antrag zugeordnet (nie automatisch beantwortet). Auch Reply-To
    // jeder Mail an eine Kasse.
    'gkv_postfach' => env('GKV_POSTFACH', 'kv@dienstly24.de'),

    // Sicherheitsueberwachung (Alarm an alle Admins)
    'sicherheit' => [
        'massenzugriff_anzahl' => (int) env('GKV_ALARM_MASSENZUGRIFF', 20),   // Kundenakten ...
        'massenzugriff_minuten' => 10,                                        // ... in so vielen Minuten
        'fremdzugriff_anzahl' => (int) env('GKV_ALARM_FREMDZUGRIFF', 5),      // Versuche auf fremde Kunden ...
        'fremdzugriff_minuten' => 60,                                         // ... in so vielen Minuten
        'api_pro_minute' => (int) env('GKV_ALARM_API_PRO_MINUTE', 60),        // Partner-API-Anfragen je Minute
    ],

    // Signierte Download-Links (Minuten)
    'download_minuten' => 5,
];
