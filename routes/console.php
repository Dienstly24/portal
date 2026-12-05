<?php

use App\Jobs\SendCampaignJob;
use App\Mail\BirthdayMail;
use App\Mail\CustomerPortalReminderMail;
use App\Models\Customer;
use App\Models\CustomerFamily;
use App\Models\Task;
use App\Models\User;
use App\Services\ContractSwitchReminderService;
use App\Support\Kundenportal;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

if (! function_exists('dienstly_mailable')) {
    function dienstly_mailable(?string $email): bool {
        return $email && ! str_contains($email, '@dienstly24.internal');
    }
}

// Alle 2 Minuten — E-Mail-Postfächer abrufen (Architekturplan Abschnitt 3.1)
Schedule::command('mailboxes:sync')->everyTwoMinutes()->withoutOverlapping();

// 03:30 — DSGVO: nicht zugeordnete E-Mails nach Aufbewahrungsfrist löschen (Abschnitt 3.3)
Schedule::command('emails:prune-unmatched')->dailyAt('03:30');

// 04:00 — Geloeste Tickets ohne Kundenreaktion nach 7 Tagen automatisch schliessen
// withoutOverlapping: ein manueller Lauf darf nicht mit dem geplanten kollidieren.
Schedule::command('tickets:auto-close')->dailyAt('04:00')->withoutOverlapping();

// 04:05 — Abgelaufene Signaturanfragen schliessen und deren Zugaenge
// widerrufen. Die Anzeige wartet nicht darauf (die Frist wird bei jedem
// Aufruf gerechnet) - der Lauf zieht den gespeicherten Zustand nach und
// meldet dem Ersteller, dass sein Dokument unterschrieben werden sollte.
Schedule::command('signaturen:ablaufen')->dailyAt('04:05')->withoutOverlapping();

// 04:25 — Signatur-Qualitaetsgate ueber den Bestand (A1/A5, 04.10.2026):
// jedes Dokument am gerenderten Bild pruefen, Befund an der Anfrage
// vermerken, bei Befund EINE Zusammenfassung an die Administratoren.
Schedule::command('signaturen:qualitaet-pruefen')->dailyAt('04:25')->withoutOverlapping();

// 04:10 — DSGVO: unkonvertierte Website-Anfragen nach 6 Monaten loeschen (P0-1)
Schedule::command('tickets:purge-website-leads')->dailyAt('04:10');

// 04:15 — Medien-Papierkorb: endgueltig loeschen nach 30 Tagen (P1-1)
Schedule::command('media:purge-trash')->dailyAt('04:15');

// Alle 15 Minuten — verwaiste Arbeitssitzungen beenden (Browser zu ohne Logout)
Schedule::command('activity:close-stale')->everyFifteenMinutes();

// 03:45 — DSGVO: alte Seitenaufruf-Eintraege (IP/Geraet je Request) loeschen
Schedule::command('activity:prune')->dailyAt('03:45');

// 08:15 — Fristen-Watchdog Dokumentenanfragen (Phase 3): Kunden-Erinnerung + Überfälligkeits-Hinweis
Schedule::command('document-requests:remind')->dailyAt('08:15');

// 07:45 — Wiedervorlage: EIN gebuendelter Glocken-Hinweis je Mitarbeiter
// ueber heute faellige + ueberfaellige Aufgaben (Aufgaben-Ausbau 26.07.2026)
Schedule::command('tasks:remind')->dailyAt('07:45');

// 05:35 — Abhaengige Kinder im Erinnerungsalter (Einstellung, Standard 15):
// Aufgabe + Glocke "eigenes Portal vorbereiten", einmal je Kind (KI-096).
Schedule::command('familie:portal-vorbereitung-erinnern')->dailyAt('05:35');
// 05:40 — Familienmitglieder im Selbststaendigkeitsalter (Einstellung,
// Standard 16) auf "eigenstaendiger Kunde" umstellen. Reiner Statuswechsel:
// die Familienbeziehung bleibt, kein Vertrag wird angefasst, die eigene
// Kundennummer vergibt das Team (Aufgabe) - Betreiber-Vorgabe 07.10.2026.
Schedule::command('familie:uebergaenge-anwenden')->dailyAt('05:40');
// Zusammenfuehrungen nach Ablauf der Rueckgaengig-Frist abschliessen (KI-064).
Schedule::command('kunden:zusammenfuehrungen-abschliessen')->dailyAt('05:45')->withoutOverlapping();

// Stuendlich tagsueber — geplante Aufgaben-E-Mails ("in 14 Tagen nachfassen")
// am Stichtag an den Kunden versenden; erledigte Aufgaben versenden nie.
Schedule::command('tasks:send-auto-emails')->hourly()->between('8:00', '18:00')->withoutOverlapping();

// Alle 10 Minuten — Sicherheitsnetz Smart Document Upload: haengende KI-Analysen neu anstossen
Schedule::command('documents:analyze-pending')->everyTenMinutes()->withoutOverlapping();

// Alle 10 Minuten — Sicherheitsnetz KI-Kundenassistent: Kundennachrichten,
// deren Antwort-Job verloren ging (Queue-Worker aus), erneut anstossen.
// Doppelte Antworten sind ausgeschlossen (Protokoll-Sperre im Dienst).
Schedule::command('ai:answer-pending')->everyTenMinutes()->withoutOverlapping();

// 03:55 — Erledigte Fehlereintraege aufraeumen. Offene bleiben stehen,
// egal wie alt: ein Problem verschwindet nicht durch Ignorieren.
Schedule::command('errors:prune')->dailyAt('03:55');

// 03:57 - Erkennungs-Korrekturen nach einem Jahr loeschen (Datenminimierung).
Schedule::command('erkennung:korrekturen-aufraeumen')->dailyAt('03:57');

/*
 | Bewertung des Google-Unternehmensprofils holen und zwischenspeichern.
 | Die Website liest danach NUR den Cache - kein Seitenaufruf wartet je
 | auf Google, und der Browser des Besuchers spricht nie mit Google.
 | Ohne eingerichteten Schluessel endet der Lauf sofort und still.
 */
Schedule::command('google:bewertungen-holen')->dailyAt('04:45');

/*
 | Empfehlungen der Facebook-Seite holen. Neue warten danach auf Freigabe
 | unter /admin/facebook-bewertungen - auf die Website kommt nichts ohne
 | einen Menschen. Ohne Meta-Einrichtung endet der Lauf still.
 */
Schedule::command('facebook:bewertungen-holen')->dailyAt('04:50');

// Provisionsmanagement: Fristen laufen ab, ohne dass jemand etwas tut.
// Frueh am Morgen, damit die Liste "Fehlende Provisionen" schon steht, wenn
// der Betrieb den Tag beginnt.
Schedule::command('provisionen:status-aktualisieren')->dailyAt('04:10');

// 03:50 — DSGVO: nie zugeordnete Eingangs-Dokumente nach Aufbewahrungsfrist loeschen
Schedule::command('documents:prune-unassigned')->dailyAt('03:50');

// 06:30 — Faellige Krankenkassenwechsel aktivieren (pending Kranken-Vertraege
// am Stichtag -> aktiv + Kasse des Kunden umstellen)
Schedule::command('health:apply-due-switches')->dailyAt('06:30')->withoutOverlapping();

// 05:15 — Erreichte Vertragsenden anwenden: "gekuendigt zum X" wird am Tag X
// wirklich cancelled (Model-Hook bucht die Storno-Gegenbuchung der
// Vermittler-Provision), E-Scooter werden nach dem Saisonende expired.
// Status, Zahlen und Tab-Filter folgen so von selbst der Realitaet.
Schedule::command('contracts:apply-endings')->dailyAt('05:15')->withoutOverlapping();

// Stuendlich tagsueber — automatische Portal-Einladungen: neue Kunden ohne
// Klick einladen, Bestand alphabetisch im Tagesbudget (~100/Tag) abarbeiten,
// nicht Registrierte alle 7 Tage erinnern. Laeuft nur, wenn der Betreiber den
// Batch per SystemSetting freigeschaltet hat (Schutz vor Massenversand).
Schedule::command('portal:send-invitations')->hourly()->between('8:00', '19:00')->withoutOverlapping();

// 07:30 — Aufgabe: Kind wird in 4 Monaten 15
Schedule::call(function () {
    // Einen ECHTEN Admin/Manager als Eigentuemer nehmen - der frueher fest
    // codierte "1" existiert nicht zwingend (geloescht/nie diese ID), was einen
    // FK-Fehler warf und die betroffenen Kinder wegen des Ein-Tages-Fensters
    // dauerhaft uebersprang (Audit SCHED-1). Ohne Staff-Konto: nichts tun.
    $ownerId = User::whereIn('role', ['admin', 'manager'])
        ->where('is_active', '!=', false)->orderBy('id')->value('id');
    if ($ownerId === null) {
        return;
    }
    $target = now()->addMonths(4)->subYears(15)->toDateString();
    $kids = CustomerFamily::with('customer.user')
        ->where('relation', 'Kind')->whereDate('birth_date', $target)->get();
    foreach ($kids as $kid) {
        try {
            $title = '🎂 '.$kid->name.' wird in 4 Monaten 15 Jahre alt';
            // Idempotent: bei einem zweiten Lauf am selben Tag (manuell/zweiter
            // Cron) keine doppelte Aufgabe.
            $exists = Task::where('customer_id', $kid->customer_id)
                ->where('type', 'reminder')->where('title', $title)
                ->whereDate('created_at', now()->toDateString())->exists();
            if ($exists) {
                continue;
            }
            Task::forceCreate([
                'title' => $title,
                'description' => 'Kunde: '.($kid->customer?->user?->name ?? '—').' ('.($kid->customer?->customer_number ?? '—').'). Beratungstermin zu Versicherungsoptionen ab 15 vereinbaren.',
                'type' => 'reminder',
                'status' => 'open',
                'priority' => 'medium',
                'due_date' => now()->addDays(14)->toDateString(),
                'created_by' => $ownerId,
                'assigned_to' => $ownerId,
                'customer_id' => $kid->customer_id,
            ]);
        } catch (Throwable $e) {
            Log::warning('Kind-wird-15-Aufgabe uebersprungen ('.$kid->id.'): '.$e->getMessage());
        }
    }
})->name('kind-wird-15-aufgabe')->dailyAt('07:30');

// 08:00 — Geburtstags-E-Mails
Schedule::call(function () {
    $today = now();
    $customers = Customer::with('user')
        ->whereNotNull('birth_date')
        ->whereMonth('birth_date', $today->month)->whereDay('birth_date', $today->day)->get();
    foreach ($customers as $c) {
        if (! dienstly_mailable($c->user?->email)) continue;
        try {
            Mail::to($c->user->email)->send(new BirthdayMail($c->user->name, $c->user->name, true, $c->preferred_lang ?? 'de'));
        } catch (Throwable $e) { Log::warning('Birthday mail failed: '.$e->getMessage()); }
    }
    $family = CustomerFamily::with('customer.user')
        ->whereNotNull('birth_date')
        ->whereMonth('birth_date', $today->month)->whereDay('birth_date', $today->day)->get();
    foreach ($family as $f) {
        $email = $f->customer?->user?->email;
        if (! dienstly_mailable($email)) continue;
        try {
            Mail::to($email)->send(new BirthdayMail($f->customer->user->name, $f->name, false, $f->customer->preferred_lang ?? 'de'));
        } catch (Throwable $e) { Log::warning('Birthday mail failed: '.$e->getMessage()); }
    }
})->name('geburtstags-mails')->dailyAt('08:00');

// 08:30 — Spartenspezifische Wechsel-Erinnerungen (Verbesserungsplan Paket C,
// ersetzt die pauschale 30/14/7-Logik). Regeln, Empfängerfilter und
// Doppelversand-Schutz liegen zentral im Service - derselbe Code wie hinter
// dem Button im E-Mail-Marketing.
Schedule::call(function () {
    $sent = app(ContractSwitchReminderService::class)->run();
    if ($sent > 0) Log::info("Wechsel-Erinnerungen: {$sent} Mails versendet.");
})->name('wechsel-erinnerungen')->dailyAt('08:30');

// 08:40 — E-Scooter-Erneuerung: aktive E-Scooter-Vertraege Anfang Februar an
// das ablaufende Kennzeichen erinnern (neues gilt ab 01.03.). Idempotent, das
// Fenster liegt naturgemaess nur im Februar. Derselbe Service wie hinter dem
// Button im Backend.
Schedule::command('escooter:renewal-reminders')->dailyAt('08:40');

// 08:45 — Schutzbrief/Mobilclub (z.B. ADAC-Mitgliedschaft): Erinnerung an die
// automatische Jahres-Verlaengerung. Fenster ab 5 Monaten vor dem Stichtag
// (= 7 Monate nach Beginn) bis zum letzten Kuendigungstag (3 Monate vorher) -
// danach ist eine Kuendigung nicht mehr moeglich. Einmal pro Jahr je Vertrag.
Schedule::command('schutzbrief:renewal-reminders')->dailyAt('08:45');

// Alle 5 Minuten — geplante E-Mail-Kampagnen anstoßen (Paket B1)
Schedule::call(fn () => SendCampaignJob::dispatchDueScheduled())
    ->name('kampagnen-versand')->everyFiveMinutes();

// 09:00 — Portal-Erinnerung nach 3 Tagen ohne Login
Schedule::call(function () {
    // Kundenportal gesperrt: keine "Bitte einloggen"-Mail (sie fuehrte auf
    // eine gesperrte Seite). Der Zeitstempel bleibt unberuehrt - nach dem
    // Oeffnen des Portals wird regulaer erinnert.
    if (Kundenportal::gesperrt()) {
        return;
    }
    // Nur Kunden erinnern, die sich auch WIRKLICH einloggen können:
    // ohne nutzbares Passwort (portal_password_set_at) wäre die
    // "Bitte einloggen"-Mail eine Sackgasse (Kundenproblem-Fix).
    $users = User::where('role', 'customer')
        ->whereNull('last_login_at')->whereNull('portal_reminder_sent_at')
        ->whereNotNull('portal_password_set_at')
        ->where('created_at', '<=', now()->subDays(3))->get();
    foreach ($users as $u) {
        if (! dienstly_mailable($u->email)) continue;
        $lang = Customer::where('user_id', $u->id)->value('preferred_lang') ?? 'de';
        try {
            Mail::to($u->email)->send(new CustomerPortalReminderMail($u->name, $lang));
            $u->forceFill(['portal_reminder_sent_at' => now()])->save();
        } catch (Throwable $e) { Log::warning('Portal reminder failed: '.$e->getMessage()); }
    }
})->name('portal-erinnerung')->dailyAt('09:00');

// Alle 15 Minuten: faellige Social-Media-Posts (Banner-Social-Publishing)
// ueber die Meta Graph API veroeffentlichen (genau ein Auto-Versuch je Kanal).
Schedule::command('social:publish-scheduled')->everyFifteenMinutes()->withoutOverlapping();

// Alle 6 Stunden: Kennzahlen (Likes/Reichweite) der Social-Posts und den
// Seiten-Ueberblick von Meta holen - Anzeige ohne API-Aufruf beim Seitenaufbau.
Schedule::command('social:refresh-insights')->everySixHours()->withoutOverlapping();

// Taeglich 03:40: abgelaufene, nie bestaetigte Registrierungs-Vormerkungen
// loeschen (Audit SEC-1). Datenminimierung UND Freigabe der Adresse - eine
// blockierte Adresse verhindert sonst die spaetere echte Registrierung.
Schedule::command('registrierungen:aufraeumen')->dailyAt('03:40');
// Papierkorb der doppelten Dokumente: nach 30 Tagen endgueltig (KI-128).
Schedule::command('dokumente:papierkorb-leeren')->dailyAt('03:50');
// GKV (Betreiber-Spezifikation 05.12.2026): nur AUSGEWAEHLTE Kassen, je Kasse
// hoechstens alle 3 Monate (GKV_PRUEF_INTERVALL_MONATE). Ohne faellige Kasse
// genau eine Abfrage, kein Netzabruf.
Schedule::command('gkv:kassen-abgleich')->dailyAt('05:25')->withoutOverlapping();
