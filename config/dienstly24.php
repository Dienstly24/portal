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
];
