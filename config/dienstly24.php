<?php

/*
|--------------------------------------------------------------------------
| Dienstly24 - GKV-Modul (Betreiber-Entscheidung 04.12.2026)
|--------------------------------------------------------------------------
|
| Die Vermittler-ID steht seit 05.12.2026 AUSSCHLIESSLICH in den
| Einstellungen der jeweiligen Kasse (eine Unternehmens-ID je Kasse) - es
| gibt keinen Rueckfallwert mehr in dieser Datei. Neue Antraege nehmen die
| aktuelle ID der Kasse, bestehende behalten ihre eingefrorene
| vermittler_id_used.
*/

return [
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
        'verdeckte_treffer_anzahl' => (int) env('GKV_ALARM_VERDECKTE_TREFFER', 5), // verdeckt erkannte Personen je Konto in 24 h
    ],

    // Kundenerfassung (Anti-Enumeration, Folgeauftrag zu PR 456)
    'gkv_erfassung' => [
        // Jede Erfassung dauert mindestens so lange (Millisekunden) - neu,
        // verdeckt erkannt, Pruefung und Fehler sind von aussen gleich schnell.
        'mindestdauer_ms' => (int) env('GKV_ERFASSUNG_MINDESTDAUER_MS', 700),
        // Erfassungen je Konto: pro Minute / pro Stunde (Route-Throttle)
        'pro_minute' => (int) env('GKV_ERFASSUNG_PRO_MINUTE', 6),
        'pro_stunde' => (int) env('GKV_ERFASSUNG_PRO_STUNDE', 40),
        // Wartezeit auf die Sperre je Geburtsdatum (Sekunden)
        'sperre_warten_s' => 15,
    ],

    // Signierte Download-Links (Minuten)
    'download_minuten' => 5,
];
