@extends('layouts.admin')
@section('content')

@php
// Zentrale Sparten-Definition (Contract::TYPES) - eine Quelle für alle Views.
$typeConfig = \App\Models\Contract::TYPES;
// AKTUELLE VERTRAGSSTRUKTUR = ausschliesslich aktive Vertraege (Betreiber-
// Vorgabe 17.08.2026). Gekuendigte/abgelaufene Vertraege bleiben in der
// Registerkarte "Verträge" unter "Beendet / Historie" nachvollziehbar,
// erhoehen aber NIE die Zahl der aktiven Vertraege. Die Zuordnung kommt
// zentral aus Contract::isCurrentlyActive() - nie aus status === 'active',
// sonst wuerde z.B. ein zum Ablauf gekuendigter Vertrag mitzaehlen.
// Vertragsherkunft (28.09.2026): die Struktur und alle Summen zaehlen NUR
// den Eigenbestand (vermittelt + uebernommen). Laufende Fremdvertraege
// stehen getrennt daneben - gemischt saehe der Kunde besser betreut aus,
// als er es ist, und wir zaehlten Beitraege, fuer die wir kein Mandat haben.
$aktiveVertraege = $customer->contracts->filter(fn($c) => $c->isCurrentlyActive() && $c->isOwnPortfolio());
$fremdAktiv = $customer->contracts->filter(fn($c) => $c->isCurrentlyActive() && $c->isExternal());
$fremdMonat = $fremdAktiv->sum(fn($c) => $c->monthlyPremium());
$historieVertraege = $customer->contracts->filter(fn($c) => $c->isHistoric());
$anbahnungVertraege = $customer->contracts->filter(fn($c) => $c->isPendingStatus());
$activeTypes = $aktiveVertraege->pluck('type')->unique()->toArray();
// Zaehler-Badges an den Struktur-Symbolen: NUR aktive Vertraege.
$typeCounts = $aktiveVertraege->countBy('type')->toArray();
// Historie/Anbahnung je Sparte - nur fuer den Tooltip, nie fuer das Badge.
$historieCounts = $historieVertraege->countBy('type')->toArray();
$anbahnungCounts = $anbahnungVertraege->countBy('type')->toArray();
// WECHSEL-KETTE: Ein bereits gekuendigter Vertrag laeuft bis zum Ablauf noch
// (Betreiber-Regel 26.07.2026: "Gekündigt zum X" ist bis dahin aktiv), der
// Folgevertrag ist "Aktiv ab X". Beide sind heute aktiv - deshalb kann eine
// Sparte kurzzeitig 2 aktive Vertraege haben. Damit die Zahl erklaerbar ist,
// wird der auslaufende Vertrag im Tooltip ausgewiesen (nie als Historie
// gezaehlt, er laeuft ja noch).
$auslaufendCounts = $aktiveVertraege->filter(fn($c) => !empty($c->cancellation_date))->countBy('type')->toArray();
$auslaufendGesamt = $aktiveVertraege->filter(fn($c) => !empty($c->cancellation_date))->count();
@endphp

@include('admin.partials.kunde_kopf', ['customer' => $customer, 'aktiveVertraege' => $aktiveVertraege])


{{-- Tab-Navigation (Kundenprofil) --}}
<style>
.cust-tabs{display:flex;gap:0;align-items:center;background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:6px;margin-bottom:18px;overflow-x:auto;scrollbar-width:thin;box-shadow:0 1px 3px rgba(19,26,23,.05);}
.cust-tab{flex:1 0 auto;text-align:center;padding:11px 12px;border-radius:12px;font-size:13.5px;font-weight:600;color:var(--ink);cursor:pointer;white-space:nowrap;text-decoration:none;transition:.15s;border:none;background:none;position:relative;}
.cust-tab+.cust-tab::before{content:'';position:absolute;left:0;top:25%;bottom:25%;width:1px;background:var(--line);}
.cust-tab.active::before,.cust-tab.active+.cust-tab::before{display:none;}
.cust-tab:hover{background:var(--canvas);}
.cust-tab.active{background:linear-gradient(180deg,var(--emerald-bright),var(--emerald-deep));color:#fff;box-shadow:0 4px 12px rgba(23,166,91,.35);}
.chat-bubble{max-width:75%;padding:10px 14px;border-radius:12px;font-size:13.5px;line-height:1.55;}
.chat-row{display:flex;gap:10px;margin-bottom:14px;align-items:flex-end;}
.chat-avatar{width:32px;height:32px;border-radius:50%;background:var(--graphite);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex:none;}
</style>
@if(($familie['elternVorschlaege'] ?? collect())->isNotEmpty())
<div style="border:1px solid var(--emerald);background:var(--emerald-soft);border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;">
    👪 Für dieses Kind wurden <strong>{{ $familie['elternVorschlaege']->count() }} mögliche Eltern</strong> gefunden
    (gleicher Familienname bzw. gleiche Anschrift) – bitte unter <strong>„Familie"</strong> prüfen und verknüpfen.
</div>
@endif
<div class="cust-tabs">
    <button type="button" class="cust-tab active" data-tab="tab-uebersicht" data-h-click="d2815a66b5">🏠 Übersicht</button>
    <button type="button" id="cust-tab-familie" class="cust-tab" data-tab="tab-familie" data-h-click="bd7b7fc256">👨‍👩‍👦 Familie <span style="opacity:.7;">({{ $customer->family->count() + $familie['all']->count() }})</span></button>
    {{-- Zaehler nennt AKTIV und GESAMT getrennt: die Registerkarte enthaelt
         auch die Historie, der aktive Bestand ist aber die fuehrende Zahl. --}}
    <button type="button" class="cust-tab" data-tab="tab-vertraege" data-h-click="9e4bdc2fb5">📑 Verträge <span style="opacity:.7;" title="{{ $customer->contracts->count() }} gesamt">({{ $aktiveVertraege->count() }} aktiv)</span></button>
    <button type="button" class="cust-tab" data-tab="tab-dokumente" data-h-click="bced4692cd">📎 Dokumente <span style="opacity:.7;">(<span id="doc-tab-count">{{ $customer->documents->count() }}</span>)</span></button>
    <button type="button" class="cust-tab" data-tab="tab-tickets" data-h-click="4448baa374">🎫 Tickets <span style="opacity:.7;">({{ $customer->tickets->count() }})</span></button>
    <button type="button" class="cust-tab" data-tab="tab-kommunikation" data-h-click="5e908ed579">🧭 Kommunikation <span style="opacity:.7;">({{ $conversationTimeline->count() }})</span></button>
    <button type="button" class="cust-tab" data-tab="tab-nachrichten" data-h-click="16a5892592">📨 Nachrichten <span style="opacity:.7;">({{ $customerMessages->count() }})</span></button>
    <button type="button" class="cust-tab" data-tab="tab-intern" data-h-click="91f0bd31dc">💬 Intern <span style="opacity:.7;">({{ $internalChat->count() }})</span></button>
    <button type="button" class="cust-tab" data-tab="tab-notizen" data-h-click="dbd72c2ee1">📝 Notizen</button>
    <button type="button" class="cust-tab" data-tab="tab-verlauf" data-h-click="8eed7ed30f">🕘 Änderungen</button>
</div>
<div class="tab-section" id="tab-uebersicht">
{{-- Kundendaten in Karten + Status/Schnellaktionen (Layout 27.11.2026). --}}
@include('admin.partials.kundendaten', ['customer' => $customer, 'aktiveVertraege' => $aktiveVertraege])
{{-- Vertragsstruktur Icons: Klick oeffnet die Vertraege-Registerkarte,
     gefiltert auf die gewaehlte Sparte (siehe openContractType()). --}}
<style>
    .vstruct-tile{transition:transform .15s ease;}
    .vstruct-tile:hover{transform:translateY(-3px);}
    .vstruct-tile:hover .vstruct-icon{box-shadow:0 5px 16px rgba(0,0,0,.14);}
    .vstruct-tile:focus-visible{outline:2px solid var(--emerald);outline-offset:3px;border-radius:12px;}
    /* Beendete Vertraege (Historie) sind auch beim Mischen mit aktiven
       Vertraegen sofort als "nicht mehr aktiv" erkennbar: ausgegraut,
       gedeckter Hintergrund, zusaetzlich das Textkennzeichen unten. */
    .contract-row-historic{background:#F3F0E8;color:var(--ink-soft);}
    .contract-row-historic td{opacity:.72;}
    .contract-histflag{display:inline-block;font-size:10.5px;font-weight:700;letter-spacing:.02em;
        text-transform:uppercase;color:#5F6B62;background:#EAE6DA;border:1px solid #E0DCD0;
        border-radius:6px;padding:1px 6px;white-space:nowrap;}
</style>
<div class="card" style="margin-bottom:20px;">
    <div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-bottom:6px;">
        <div class="card-title" style="margin-bottom:0;">Aktuelle Vertragsstruktur</div>
        <span style="font-size:12px;font-weight:600;color:#0E7A41;background:#E7F6EE;border:1px solid #BFE6D2;border-radius:999px;padding:2px 10px;">
            {{ $aktiveVertraege->count() }} {{ $aktiveVertraege->count() === 1 ? 'aktiver Vertrag' : 'aktive Verträge' }}
        </span>
    </div>
    <p style="font-size:12px;color:var(--ink-soft);margin:0 0 16px;line-height:1.6;">
        Zeigt <strong>ausschließlich aktive Verträge</strong>. Symbol anklicken, um die Verträge dieser Sparte zu öffnen.
        @if($historieVertraege->count() || $anbahnungVertraege->count())
        <br>
        @if($historieVertraege->count())
        {{ $historieVertraege->count() === 1
            ? '1 beendeter Vertrag (gekündigt/abgelaufen) zählt nicht mit und steht'
            : $historieVertraege->count() . ' beendete Verträge (gekündigt/abgelaufen) zählen nicht mit und stehen' }}
        in der Registerkarte „Verträge“ unter <strong>„Beendet / Historie“</strong>.
        @endif
        @if($anbahnungVertraege->count())
        {{ $anbahnungVertraege->count() }} Vertrag/Verträge „In Bearbeitung“ zählen ebenfalls nicht zum aktiven Bestand.
        @endif
        @endif
        @if($fremdAktiv->count())
        <br>📁 zzgl. {{ $fremdAktiv->count() === 1 ? '1 Fremdvertrag' : $fremdAktiv->count() . ' Fremdverträge' }}@if($fremdMonat > 0), {{ number_format($fremdMonat, 2, ',', '.') }} €/Monat @endif
        – nicht über uns vermittelt, nur zur Dokumentation erfasst (zählt nicht zum Bestand).
        @endif
        @if($auslaufendGesamt > 0)
        <br>Hinweis: {{ $auslaufendGesamt === 1 ? 'ein aktiver Vertrag ist' : $auslaufendGesamt . ' aktive Verträge sind' }}
        bereits <strong>gekündigt und läuft noch bis zum Ablauf</strong> – bis dahin zählt er zum Bestand
        (Versicherer-Wechsel: „Gekündigt zum X“ + „Aktiv ab X“).
        @endif
    </p>
    <div style="display:flex;gap:12px;flex-wrap:wrap;">
        @foreach($typeConfig as $key => $cfg)
        @php
            $isActive = in_array($key, $activeTypes);
            $count = $typeCounts[$key] ?? 0;
            // Tooltip nennt Historie/Anbahnung ausdruecklich, damit niemand
            // die kleinere Badge-Zahl fuer Datenverlust haelt.
            $tipExtra = [];
            if (($auslaufendCounts[$key] ?? 0) > 0) $tipExtra[] = ($auslaufendCounts[$key]) . ' davon gekündigt (läuft noch bis zum Ablauf)';
            if (($historieCounts[$key] ?? 0) > 0) $tipExtra[] = ($historieCounts[$key]) . ' beendet (Historie)';
            if (($anbahnungCounts[$key] ?? 0) > 0) $tipExtra[] = ($anbahnungCounts[$key]) . ' in Bearbeitung';
            $tip = $count > 0
                ? $count . ' aktive' . ($count === 1 ? 'r Vertrag' : ' Verträge') . ' – ' . $cfg['label'] . ' öffnen'
                : 'Kein aktiver Vertrag – ' . $cfg['label'] . ' anlegen';
            if ($tipExtra) $tip .= ' · ' . implode(', ', $tipExtra);
        @endphp
        <div class="vstruct-tile" role="button" tabindex="0"
            title="{{ $tip }}"
            style="display:flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer;"
            data-h-click="a1bc6ea58c" data-a0="{{ $key }}"
            data-h-keydown="sparte-taste" data-a0="{{ $key }}">
            <div class="vstruct-icon" style="position:relative;width:52px;height:52px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:24px;
                background:{{ $isActive ? $cfg['bg'] : '#EEF0F3' }};
                border:2px solid {{ $isActive ? $cfg['color'] : '#E5E1D6' }};
                opacity:{{ $isActive ? '1' : '0.4' }};
                transition:.2s;">
                {{ $cfg['icon'] }}
                @if($count > 0)
                <span style="position:absolute;top:-6px;right:-6px;min-width:18px;height:18px;padding:0 4px;border-radius:9px;background:{{ $cfg['color'] }};color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 3px rgba(0,0,0,.2);">{{ $count }}</span>
                @endif
            </div>
            <span style="font-size:11px;color:{{ $isActive ? $cfg['color'] : 'var(--ink-soft)' }};font-weight:{{ $isActive ? '600' : '400' }};">
                {{ $cfg['label'] }}
            </span>
        </div>
        @endforeach
    </div>
</div>

<div class="grid-2">

{{-- Familie (Ehepartner/Kinder): auf einen Blick sichtbar, ob der Kunde
     eine Familie hinterlegt hat und wer dazugehoert. Voller Datensatz je
     Person in der eigenen Registerkarte „Familie". --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
        <div class="card-title" style="margin-bottom:0;">👨‍👩‍👦 Familie ({{ $customer->family->count() }})</div>
        @if($customer->family->count())
        <button type="button" data-h-click="a721382507" class="btn btn-ghost" style="padding:6px 12px;font-size:12.5px;">Alle Details →</button>
        @endif
    </div>
    @forelse($customer->family as $f)
    @php
        $frel = strtolower(trim($f->relation ?? ''));
        $fg = strtolower(trim($f->gender ?? $f->geschlecht ?? ''));
        $ffemale = in_array($fg, ['female','w','weiblich'], true);
        $fmale = in_array($fg, ['male','m','maennlich','männlich'], true);
        $fkind = str_contains($frel, 'kind');
        $ficon = $fkind ? ($ffemale ? '👧' : ($fmale ? '👦' : '🧒')) : ($ffemale ? '👩' : ($fmale ? '👨' : '👤'));
        $frelLabels = ['kind'=>'Kind','ehepartner'=>'Ehepartner','hauptversicherter'=>'Hauptversicherter','andere'=>'Weitere Person','familienmitglied'=>'Familienmitglied','elternteil'=>'Elternteil','geschwister'=>'Geschwister','sonstige'=>'Sonstige'];
        $frelLabel = $frelLabels[$frel] ?? ($f->relation ?: 'Familienmitglied');
        $fage = $f->birth_date ? \Carbon\Carbon::parse($f->birth_date)->age : null;
        $fmeta = $frelLabel;
        if ($fage !== null) { $fmeta .= ' · ' . $fage . ' J.'; }
        if ($f->birth_date) { $fmeta .= ' · ' . \Carbon\Carbon::parse($f->birth_date)->format('d.m.Y'); }
    @endphp
    <div style="display:flex;align-items:center;gap:10px;padding:8px 0;{{ !$loop->first ? 'border-top:1px solid var(--line);' : '' }}">
        <div style="font-size:22px;flex:none;">{{ $ficon }}</div>
        <div style="flex:1;min-width:0;">
            <div style="font-size:13.5px;font-weight:600;">{{ $f->name }}</div>
            <div class="muted-xs">{{ $fmeta }}</div>
        </div>
        @if($f->health_insurance_company)<span style="font-size:11.5px;background:var(--surface);border:1px solid var(--line);border-radius:5px;padding:2px 7px;color:var(--ink-soft);flex:none;">{{ $f->health_insurance_company }}</span>@endif
    </div>
    @empty
    <p style="color:var(--ink-soft);font-size:13px;margin:4px 0 0;">Keine Familienmitglieder hinterlegt.</p>
    @endforelse

    {{-- Familienkarte: verknuepfte KUNDENAKTEN. Jedes Mitglied ist anklickbar
         und fuehrt direkt in sein eigenes Kundenprofil. --}}
    @if($familie['all']->isNotEmpty())
    <div style="border-top:1px solid var(--line);margin-top:12px;padding-top:12px;">
        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--ink-soft);margin-bottom:8px;">Familie (verknüpfte Kundenakten)</div>
        @foreach($familie['all'] as $famRel)
        @php $famMitglied = $famRel->relatedCustomer; $famAlter = $famMitglied->age(); @endphp
        <div style="display:flex;align-items:center;gap:10px;padding:7px 0;{{ !$loop->first ? 'border-top:1px solid var(--line);' : '' }}">
            <div style="font-size:20px;flex:none;">{{ \App\Models\CustomerFamilyRelation::roleEmoji($famRel->relationship_type) }}</div>
            <div style="flex:1;min-width:0;">
                <a href="{{ route('admin.customer', $famMitglied->id) }}" style="font-size:13.5px;font-weight:600;color:var(--ink);text-decoration:none;">{{ $famMitglied->user?->name ?? 'Kunde' }}</a>
                <div class="muted-xs">{{ \App\Models\CustomerFamilyRelation::roleLabel($famRel->relationship_type) }}@if($famAlter !== null) · {{ $famAlter }} J.@endif · {{ $famRel->dependentNow() ? 'Familienmitglied' : 'Eigenständiger Kunde' }}</div>
            </div>
        </div>
        @endforeach
    </div>
    @endif

    <button type="button" data-h-click="a721382507" class="btn btn-ghost" style="width:100%;margin-top:14px;font-size:12.5px;text-align:center;">👪 Familie &amp; Kinder verwalten</button>
    <a href="{{ route('admin.customer.edit', $customer->id) }}#familie" class="btn btn-ghost" style="width:100%;margin-top:8px;font-size:12.5px;text-align:center;">✏️ Familie bearbeiten</a>
</div>

{{-- Verwandte Kunden: andere Akten mit gemeinsamen Merkmalen (Telefon,
     Anschrift, E-Mail, IBAN ...). Rein informativ - hilft zu erkennen, ob
     dieser Kunde mit einem anderen verbunden oder ein Duplikat ist. --}}
@if(!empty($relations) && count($relations) > 0)
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
        <div class="card-title" style="margin-bottom:0;">🔗 Verwandte Kunden ({{ count($relations) }})</div>
        <span class="muted-2xs">gemeinsame Merkmale</span>
    </div>
    @foreach($relations as $rel)
    @php $rc = $rel['customer']; @endphp
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 0;{{ !$loop->first ? 'border-top:1px solid var(--line);' : '' }}flex-wrap:wrap;">
        <div style="min-width:0;">
            <a href="{{ route('admin.customer', $rc->id) }}" style="font-size:13.5px;font-weight:600;color:var(--ink);text-decoration:none;">{{ $rc->user?->name ?? 'Unbekannt' }}</a>
            <span class="muted-xs"> · {{ $rc->customer_number }}</span>
            @if($rel['dismissed'])
                @php $rt = $rel['relationship_type'] ?? 'not_duplicate'; @endphp
                <span style="font-size:11px;background:#EDE9FE;color:#5B21B6;border-radius:999px;padding:2px 8px;margin-left:6px;">{{ \App\Models\CustomerRelationship::typeEmoji($rt) }} {{ $rt === 'not_duplicate' ? 'verwandt' : \App\Models\CustomerRelationship::typeLabel($rt) }}</span>
            @endif
            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:4px;">
                @foreach($rel['signals'] as $signal)
                <span style="background:var(--surface);border:1px solid var(--line);border-radius:5px;padding:2px 7px;font-size:11px;color:var(--ink-soft);">{{ $signal }}</span>
                @endforeach
            </div>
        </div>
        @if(!$rel['dismissed'])
        <a href="{{ route('admin.customer.merge', $customer->id) }}?duplicate={{ $rc->id }}" class="btn btn-ghost" style="padding:6px 12px;font-size:12.5px;flex:none;">Prüfen</a>
        @endif
    </div>
    @endforeach
</div>
@endif

@include('admin.partials.linked_customers', ['customer' => $customer, 'verknuepft' => $verknuepft])

{{-- E-Mail-Verlauf (Priorität 8: alle Informationen am Kunden verbunden) --}}
@php
    $customerMails = \App\Models\EmailMessage::where('customer_id', $customer->id)->latest('received_at')->limit(6)->get();
    // E-Mail-Detailansicht ist auf admin/manager/support beschraenkt (DSGVO);
    // nur dann werden die Zeilen als Links gerendert.
    $canOpenMail = in_array(auth()->user()->role, ['admin', 'manager', 'support'], true);
@endphp
@if($customerMails->isNotEmpty())
<div class="card">
    <div class="card-title" style="font-size:14px;margin-bottom:10px;">E-Mails ({{ $customerMails->count() }})</div>
    @foreach($customerMails as $cm)
    @if($canOpenMail)
    <a href="{{ route('admin.email_inbox.show', $cm->id) }}" class="row-link" title="E-Mail öffnen" style="display:block;padding:8px 0;border-bottom:1px solid var(--line);font-size:13px;color:inherit;text-decoration:none;">
    @else
    <div style="padding:8px 0;border-bottom:1px solid var(--line);font-size:13px;">
    @endif
        <div style="display:flex;justify-content:space-between;gap:10px;">
            <span style="font-weight:600;">{{ Str::limit($cm->subject ?: '(kein Betreff)', 60) }}</span>
            <span style="display:flex;gap:6px;align-items:center;flex:none;">
                <span class="badge badge-pending">{{ $cm->categoryLabel() }}</span>
                @if($canOpenMail)<span style="color:var(--ink-soft);font-size:12px;">→</span>@endif
            </span>
        </div>
        <div style="color:var(--ink-soft);font-size:12px;margin-top:2px;">
            von {{ $cm->from_name ?: $cm->from_address }} · {{ ($cm->received_at ?? $cm->created_at)->lokal()->format('d.m.Y H:i') }}
            @if($cm->match_status === 'suggested') · <span style="color:#92400E;">Zuordnung unbestätigt</span>@endif
        </div>
    @if($canOpenMail)
    </a>
    @else
    </div>
    @endif
    @endforeach
</div>
@endif
</div>{{-- .grid-2 --}}
</div>{{-- #tab-uebersicht --}}

{{-- ================= Familie-Tab ================= --}}
<div class="tab-section" id="tab-familie" style="display:none;">
@include('admin.partials.haushalt', ['customer' => $customer, 'haushalt' => $haushalt])
@include('admin.partials.family_relations', ['customer' => $customer, 'familie' => $familie])
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;flex-wrap:wrap;gap:10px;">
        <div class="card-title" style="margin-bottom:0;">👨‍👩‍👦 Familienmitglieder ohne eigene Kundenakte ({{ $customer->family->count() }})</div>
        <a href="{{ route('admin.customer.edit', $customer->id) }}#familie" class="btn btn-emerald btn-sm">✏️ Familie bearbeiten</a>
    </div>
    <p style="font-size:12px;color:var(--ink-soft);margin:0 0 18px;">Personen, die <strong>keinen eigenen Kundendatensatz</strong> haben – erfasst mit Geburtsdatum, Geschlecht, Krankenkasse, KV-Nummer und KV-Status. Familienmitglieder mit eigener Akte stehen oben unter „Verknüpfte Kunden".</p>
    @if($customer->family->count())
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;">
        @foreach($customer->family as $f)
            @include('admin.partials.family_member_card', ['f' => $f, 'showDelete' => false])
        @endforeach
    </div>
    @else
    <div style="text-align:center;padding:32px 12px;color:var(--ink-soft);">
        <div style="font-size:40px;margin-bottom:8px;">👨‍👩‍👦</div>
        <div style="font-size:14px;font-weight:600;margin-bottom:4px;">Keine Familienmitglieder hinterlegt</div>
        <div style="font-size:12.5px;">Ueber „Familie bearbeiten" koennen Sie Ehepartner und Kinder mit ihren Versicherungsdaten anlegen.</div>
    </div>
    @endif
</div>
</div>

{{-- ================= Dokumente-Tab ================= --}}
<div class="tab-section" id="tab-dokumente" style="display:none;">
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
        <div class="card-title" style="margin-bottom:0;">📎 Dokumente</div>
        <div style="display:flex;gap:8px;">
            <button data-h-click="fc4994b3a7" class="btn btn-ghost btn-sm">📩 Dokument anfordern</button>
            <button data-h-click="3af726e69b" class="btn btn-primary btn-sm">⚡ Smart-Upload (KI)</button>
            <button data-h-click="8cde53335d" class="btn btn-emerald btn-sm">+ Hochladen</button>
        </div>
    </div>
    @php
        $docs = $customer->documents;
        $darfDublettenEntfernen = in_array(auth()->user()->role, ['admin', 'manager'], true);
        $dublettenAnzahl = count($dokumentDubletten['entfernen'] ?? []);
        $dublettenBehalten = collect($dokumentDubletten['uebersprungen'] ?? [])->keyBy(fn ($u) => $u['doc']->id);
    @endphp
    {{-- Doppelte Dokumente in den Papierkorb (KI-128) --}}
    @if($dublettenAnzahl > 0)
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;margin-bottom:12px;border:1px solid #F0E0B0;background:#FEF3C7;border-radius:8px;font-size:13px;color:#92400E;">
        <span>⧉ <strong>{{ $dublettenAnzahl }}</strong> doppelte(s) Dokument(e) mit identischem Inhalt in dieser Akte.</span>
        @if($darfDublettenEntfernen)
        <form method="POST" action="{{ route('admin.customer.documents.dedupe', $customer->id) }}" style="margin:0;"
              data-confirm="{{ $dublettenAnzahl }} doppelte(s) Dokument(e) in den Papierkorb legen? Die älteste Fassung (bzw. die mit Vertrag) bleibt. Wiederherstellbar {{ \App\Models\DokumentPapierkorb::AUFBEWAHRUNG_TAGE }} Tage.">
            @csrf
            <button type="submit" class="btn btn-ghost btn-sm">🧹 Duplikate entfernen</button>
        </form>
        @else
        <span style="font-size:12px;">Entfernen dürfen Administrator und Manager.</span>
        @endif
    </div>
    @endif
    @if($docs->isNotEmpty())
    {{-- Filter + Mehrfachauswahl (Betreiber-Auftrag 02.12.2026). Gefiltert
         wird im Browser ueber die data-Attribute der Zeilen - die Liste ist
         bereits vollstaendig geladen, ein Serveraufruf je Filter waere
         ueberfluessig. Loeschen laeuft per fetch: der Nutzer bleibt im Reiter. --}}
    <div id="doc-liste-werkzeuge" data-bulk-url="{{ route('admin.customer.documents.bulk_destroy', $customer->id) }}">
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;padding:10px 12px;margin-bottom:10px;border:1px solid var(--line);border-radius:8px;background:var(--surface, #FBFAF6);font-size:12.5px;">
            <label style="display:flex;flex-direction:column;gap:2px;">Typ
                <select data-doc-filter="kategorie" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;">
                    <option value="">Alle</option>
                    @foreach(\App\Models\Document::CATEGORIES as $katKey => $katLabel)
                        @if($docs->contains('category', $katKey))<option value="{{ $katKey }}">{{ $katLabel }}</option>@endif
                    @endforeach
                </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:2px;">Von
                <input type="date" data-doc-filter="von" style="padding:4px 8px;border:1px solid var(--line);border-radius:6px;">
            </label>
            <label style="display:flex;flex-direction:column;gap:2px;">Bis
                <input type="date" data-doc-filter="bis" style="padding:4px 8px;border:1px solid var(--line);border-radius:6px;">
            </label>
            <label style="display:flex;flex-direction:column;gap:2px;">Vertrag
                <select data-doc-filter="vertrag" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;max-width:220px;">
                    <option value="">Alle</option>
                    <option value="-">Ohne Vertrag</option>
                    @foreach($customer->contracts as $fv)
                        @if($docs->contains('contract_id', $fv->id))<option value="{{ $fv->id }}">{{ $fv->typeIcon() }} {{ $fv->insurer }}@if($fv->contract_number) · {{ $fv->contract_number }}@endif</option>@endif
                    @endforeach
                </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:2px;">Status
                <select data-doc-filter="status" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;">
                    <option value="">Alle</option>
                    <option value="kunde">👤 Für Kunden sichtbar</option>
                    <option value="intern">🔒 Intern</option>
                    <option value="ki-laeuft">⏳ KI-Analyse läuft</option>
                    <option value="ki-fehler">⚠ KI-Analyse fehlgeschlagen</option>
                    <option value="ki-erkannt">⚡ KI erkannt</option>
                    <option value="doppelt">⧉ Doppelt</option>
                </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:2px;flex:1;min-width:140px;">Dateiname
                <input type="search" data-doc-filter="suche" placeholder="Suchen …" style="padding:4px 8px;border:1px solid var(--line);border-radius:6px;" aria-label="Dateiname suchen">
            </label>
            <button type="button" class="btn btn-ghost btn-sm" data-doc-filter-reset>Zurücksetzen</button>
        </div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:4px 0 8px;border-bottom:1px solid var(--line);font-size:13px;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" data-doc-select-all aria-label="Alle sichtbaren Dokumente auswählen">
                <span>Alle auswählen</span>
                <span class="muted-sm" data-doc-sichtbar></span>
            </label>
            <div style="display:flex;align-items:center;gap:8px;">
                <span data-doc-auswahl-text class="muted-sm"></span>
                <button type="button" class="btn btn-ghost btn-sm" style="color:#A32D2D;" data-doc-bulk-delete disabled>🗑 Ausgewählte löschen</button>
            </div>
        </div>
    </div>
    @endif
    <div id="doc-liste">
    @forelse($docs as $d)
    @php
        $dotColor = ['red'=>'#E24B4A','yellow'=>'#F0A500','green'=>'var(--emerald)'][$d->color ?? 'green'];
        $docContract = $d->contract_id ? $customer->contracts->firstWhere('id', $d->contract_id) : null;
        // Doppelt in DIESER Akte (gleicher Inhalt, frueher hochgeladen) - KI-126.
        $docDoppelt = $d->content_hash ? $docs->first(fn ($o) => $o->id !== $d->id && $o->content_hash === $d->content_hash
            && ($o->created_at < $d->created_at || ($o->created_at == $d->created_at && strcmp((string) $o->id, (string) $d->id) < 0))) : null;
    @endphp
    @php
        $docStatus = [($d->visibility ?? 'customer') === 'internal' ? 'intern' : 'kunde'];
        if ($d->aiInProgress()) { $docStatus[] = 'ki-laeuft'; }
        elseif ($d->ai_status === 'failed') { $docStatus[] = 'ki-fehler'; }
        elseif ($d->aiTypeLabel()) { $docStatus[] = 'ki-erkannt'; }
        if ($docDoppelt) { $docStatus[] = 'doppelt'; }
    @endphp
    <div data-doc-row="{{ $d->id }}"
         data-kategorie="{{ $d->category }}"
         data-datum="{{ $d->created_at->lokal()->format('Y-m-d') }}"
         data-vertrag="{{ $d->contract_id ?: '-' }}"
         data-status="{{ implode(' ', $docStatus) }}"
         data-name="{{ mb_strtolower(\App\Support\Dateiname::dekodiere($d->file_name)) }}"
         style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--line);">
        <input type="checkbox" data-doc-select value="{{ $d->id }}" aria-label="Dokument {{ \App\Support\Dateiname::dekodiere($d->file_name) }} auswählen" style="flex:none;">
        <div style="width:10px;height:10px;border-radius:50%;background:{{ $dotColor }};flex:none;" title="Priorität"></div>
        <div style="flex:1;min-width:0;">
            <div style="font-size:14px;font-weight:600;">{{ \App\Support\Dateiname::dekodiere($d->file_name) }}</div>
            <div style="font-size:12px;color:var(--ink-soft);display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:2px;">
                <span>{{ \App\Models\Document::CATEGORIES[$d->category] ?? ucfirst($d->category) }}</span>
                <span>· {{ $d->created_at->lokal()->format('d.m.Y') }}</span>
                @if($docDoppelt)<span style="background:#FEF3C7;color:#92400E;padding:1px 6px;border-radius:4px;" title="Identischer Inhalt wie „{{ $docDoppelt->file_name }}“">⧉ Doppelt – schon vorhanden seit {{ $docDoppelt->created_at->lokal()->format('d.m.Y') }}</span>@endif
                @if($dublettenBehalten->has($d->id))<span style="background:#EEF0F3;color:#5F6B62;padding:1px 6px;border-radius:4px;" title="Wird beim Entfernen der Duplikate bewusst behalten">🔒 bleibt: {{ $dublettenBehalten[$d->id]['grund'] }}</span>@endif
                @if(($d->visibility ?? 'customer') === 'internal')<span style="background:#F7E7D6;color:#B5651D;padding:1px 6px;border-radius:4px;">🔒 intern</span>@else<span style="background:#EAF2FB;color:#185FA5;padding:1px 6px;border-radius:4px;">👤 Kunde</span>@endif
                @if($docContract)<span style="background:var(--emerald-soft);color:var(--emerald);padding:1px 6px;border-radius:4px;">{{ $docContract->typeIcon() }} {{ $docContract->insurer }}</span>@endif
                @if($docContract?->isExternal())@include('admin.partials.contract_origin_badge', ['contract' => $docContract])@endif
                @if($d->aiInProgress())<span style="background:#FEF3C7;color:#92400E;padding:1px 6px;border-radius:4px;">⏳ KI-Analyse läuft</span>
                @elseif($d->ai_status === 'failed')<span style="background:#FBE9E9;color:#B3261E;padding:1px 6px;border-radius:4px;" title="{{ $d->ai_error }}">⚠ KI-Analyse fehlgeschlagen</span>
                    <button type="button" data-h-click="doc-neu-analyse" data-doc="{{ $d->id }}" style="border:none;background:none;color:#185FA5;cursor:pointer;font-size:12px;padding:0;">erneut analysieren</button>
                @elseif($d->aiTypeLabel())<span style="background:var(--emerald-soft);color:var(--emerald-deep);padding:1px 6px;border-radius:4px;" title="{{ $d->ai_summary }}">⚡ {{ $d->aiTypeLabel() }}</span>@endif
                @if($d->uploader)<span>· {{ $d->uploader->name }}</span>@endif
            </div>
        </div>
        <div style="display:flex;gap:4px;flex:none;align-items:center;">
            @php $pvKind = $d->isImage() ? 'image' : ($d->isPdf() ? 'pdf' : 'other'); @endphp
            @if($d->isViewable())
            {{-- Ansehen ohne Download: Ueberfahren zeigt eine Schnellvorschau,
                 Klick oeffnet das Dokument gross im Vorschau-Fenster. --}}
            <a href="{{ route('admin.documents.download', $d->id) }}?view=1" class="btn btn-ghost btn-sm" title="Anzeigen (ohne Download)"
                data-preview-open
                data-preview-url="{{ route('admin.documents.download', $d->id) }}?view=1"
                data-preview-name="{{ $d->file_name }}"
                data-preview-kind="{{ $pvKind }}"
                data-preview-download="{{ route('admin.documents.download', $d->id) }}">👁</a>
            @endif
            <a href="{{ route('admin.documents.download', $d->id) }}" class="btn btn-ghost btn-sm" title="Herunterladen">⬇</a>
            <button type="button" class="btn btn-ghost btn-sm" title="Bearbeiten"
                data-doc-id="{{ $d->id }}" data-doc-name="{{ $d->file_name }}" data-doc-category="{{ $d->category }}"
                data-doc-visibility="{{ $d->visibility ?? 'customer' }}" data-doc-color="{{ $d->color ?? 'green' }}" data-doc-contract="{{ $d->contract_id }}"
                data-h-click="165ce16963">✏️</button>
            <form method="POST" action="{{ route('admin.documents.replace', $d->id) }}" enctype="multipart/form-data" style="display:inline;margin:0;">
                @csrf
                <label class="btn btn-ghost btn-sm" style="cursor:pointer;margin:0;" title="Datei ersetzen">↺<input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" style="display:none;" data-h-change="7020c6975c"></label>
            </form>
            <form method="POST" action="{{ route('admin.documents.destroy', $d->id) }}" data-doc-delete="{{ $d->id }}" data-doc-delete-frage="Dokument „{{ $d->file_name }}“ wirklich löschen?" style="display:inline;margin:0;">
                @csrf @method('DELETE')
                <input type="hidden" name="zurueck" value="dokumente">
                <button type="submit" class="btn btn-ghost btn-sm" style="color:#A32D2D;" title="Löschen">🗑</button>
            </form>
        </div>
    </div>
    @empty
    <p style="color:var(--ink-soft);font-size:14px;">Keine Dokumente. Über „+ Hochladen" können Sie Dateien hinzufügen und einem Vertrag zuordnen.</p>
    @endforelse
    <p data-doc-leer-filter hidden style="color:var(--ink-soft);font-size:14px;padding:12px 0;">Keine Dokumente passen zum Filter.</p>
    <p data-doc-leer-alle hidden style="color:var(--ink-soft);font-size:14px;padding:12px 0;">Keine Dokumente mehr in dieser Akte.</p>
    </div>

    {{-- Papierkorb (KI-128): entfernte Duplikate, 30 Tage wiederherstellbar --}}
    @if($dokumentPapierkorb->isNotEmpty())
    <details style="margin-top:16px;">
        <summary style="cursor:pointer;font-size:13.5px;font-weight:600;color:var(--ink-soft);">🗑 Papierkorb ({{ $dokumentPapierkorb->count() }})</summary>
        @foreach($dokumentPapierkorb as $p)
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--line);font-size:13px;">
            <div style="min-width:0;">
                <div style="font-weight:600;overflow-wrap:anywhere;">{{ \App\Support\Dateiname::dekodiere($p->file_name) }}</div>
                <div style="font-size:12px;color:var(--ink-soft);">Duplikat · entfernt {{ $p->entfernt_at->lokal()->format('d.m.Y') }}@if($p->entferntVon) von {{ $p->entferntVon->name }}@endif · endgültig gelöscht am {{ $p->endgueltig_ab->lokal()->format('d.m.Y') }}</div>
            </div>
            @if($darfDublettenEntfernen)
            <form method="POST" action="{{ route('admin.documents.trash.restore', $p->id) }}" style="margin:0;flex:none;">
                @csrf
                <button type="submit" class="btn btn-ghost btn-sm">↩ Wiederherstellen</button>
            </form>
            @endif
        </div>
        @endforeach
    </details>
    @endif

    {{-- Dokumentenanfragen (Priorität 7): Dokument beim Kunden anfordern --}}
    @php $docRequests = \App\Models\DocumentRequest::with('contract')->where('customer_id', $customer->id)->latest()->limit(8)->get(); @endphp
    <div class="card-title" style="font-size:14px;margin:22px 0 10px;">Angeforderte Dokumente</div>
    @forelse($docRequests as $dr)
    <a href="{{ $dr->document_id ? route('admin.documents.download', $dr->document_id) : route('admin.document_requests') }}" class="row-link" title="{{ $dr->document_id ? 'Hochgeladenes Dokument herunterladen' : 'Zur Anfragen-Übersicht' }}" style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--line);font-size:13px;color:inherit;text-decoration:none;">
        <div>
            <span style="font-weight:600;">{{ $dr->title }}</span>
            @if($dr->deadline)<span class="muted"> · Frist {{ $dr->deadline->format('d.m.Y') }}</span>@endif
        </div>
        <span style="display:flex;gap:6px;align-items:center;">
            <span class="badge {{ $dr->status === 'approved' ? 'badge-active' : ($dr->status === 'rejected' ? 'badge-danger' : 'badge-pending') }}">{{ $dr->statusLabel() }}</span>
            <span style="color:var(--ink-soft);font-size:12px;">→</span>
        </span>
    </a>
    @empty
    <p class="muted-sm">Keine Dokumentenanfragen.</p>
    @endforelse

    {{-- Signaturen zu diesem Kunden (natives E-Signatur-Modul, 09.09.2026).
         Eine Signaturanfrage BRAUCHT keinen Kunden - hier stehen die, die
         ihm bereits zugeordnet sind. --}}
    @include('admin.partials.signature_section', [
        'signatures' => \App\Models\SignatureRequest::with('signers')
            ->where('customer_id', $customer->id)->latest()->limit(8)->get(),
        'neueSignaturUrl' => route('admin.signatures.create', ['kunde' => $customer->id]),
    ])
</div>
</div>

<div class="tab-section" id="tab-vertraege" style="display:none;">
@if($beteiligungen['eintraege']->isNotEmpty() || $beteiligungen['verborgen'] > 0)
{{-- PR-6: Vertraege anderer Kunden, an denen diese Person beteiligt ist
     (versichert, zahlt oder beguenstigt). Sie zaehlen NICHT zu den eigenen
     Vertraegen und nicht in die Beitragsuebersicht. --}}
<div class="card" id="beteiligungen" style="margin-bottom:20px;">
    <div class="card-title" style="margin-bottom:6px;">👥 Beteiligt an Verträgen anderer Kunden</div>
    <p style="font-size:12px;color:var(--ink-soft);margin:0 0 10px;">Versicherungsnehmer ist jeweils ein anderer Kunde – diese Verträge zählen nicht zu den eigenen.</p>
    @foreach($beteiligungen['eintraege'] as $b)
    @php $v = $b->contract; @endphp
    <div style="display:flex;justify-content:space-between;gap:10px;font-size:13px;padding:5px 0;{{ !$loop->first ? 'border-top:1px solid var(--line);' : '' }}flex-wrap:wrap;">
        <span><a href="{{ route('admin.contract.edit', $v->id) }}" style="color:var(--ink);font-weight:600;text-decoration:none;">{{ $v->typeIcon() }} {{ $v->typeLabel() }} · {{ $v->insurer ?: '—' }}</a>
            <span class="muted-xs">· VN: {{ $v->customer?->user?->name ?? 'Kunde' }}</span></span>
        <span class="muted-xs">{{ $b->rolleLabel() }}@if($b->anteil_prozent !== null) · {{ rtrim(rtrim(number_format((float) $b->anteil_prozent, 2, ',', ''), '0'), ',') }} %@endif</span>
    </div>
    @endforeach
    @if($beteiligungen['verborgen'] > 0)
    <div class="muted-xs" style="padding-top:6px;">+ {{ $beteiligungen['verborgen'] }} weitere(r) Vertrag/Verträge außerhalb Ihres Kundenbestands.</div>
    @endif
</div>
@endif
{{-- Beitrags-Statistik: was zahlt der Kunde ueber alle AKTIVEN Vertraege
     (auf den Monat normiert, damit unterschiedliche Zahlweisen vergleichbar sind). --}}
@php
    // Gleiche Quelle wie die Vertragsstruktur: nur AKTIVE Vertraege - ein
    // gekuendigter Vertrag darf die laufenden Kosten nicht aufblaehen.
    $activeContracts = $aktiveVertraege;
    $monthlyTotal = $activeContracts->sum(fn($c) => $c->monthlyPremium());
    $yearlyTotal  = $activeContracts->sum(fn($c) => $c->yearlyPremium());
    $withPremium  = $activeContracts->filter(fn($c) => $c->hasPremium())->count();
    $eur = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
@endphp
@if($withPremium > 0)
<div class="card" style="margin-bottom:20px;">
    <div class="card-title" style="margin-bottom:14px;">💶 Beitragsübersicht (aktive Verträge)</div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;">
        <div style="background:var(--canvas);border:1px solid var(--line);border-radius:10px;padding:14px 16px;">
            <div style="font-size:12px;color:var(--ink-soft);margin-bottom:4px;">Monatlich gesamt</div>
            <div style="font-size:22px;font-weight:700;">{{ $eur($monthlyTotal) }}</div>
        </div>
        <div style="background:var(--canvas);border:1px solid var(--line);border-radius:10px;padding:14px 16px;">
            <div style="font-size:12px;color:var(--ink-soft);margin-bottom:4px;">Jährlich gesamt</div>
            <div style="font-size:22px;font-weight:700;">{{ $eur($yearlyTotal) }}</div>
        </div>
        <div style="background:var(--canvas);border:1px solid var(--line);border-radius:10px;padding:14px 16px;">
            <div style="font-size:12px;color:var(--ink-soft);margin-bottom:4px;">Verträge mit Beitrag</div>
            <div style="font-size:22px;font-weight:700;">{{ $withPremium }} <span style="font-size:13px;color:var(--ink-soft);font-weight:500;">von {{ $activeContracts->count() }}</span></div>
        </div>
    </div>
    @if($fremdAktiv->count())
    <div class="muted-xs" style="margin-top:10px;">📁 zzgl. {{ $fremdAktiv->count() === 1 ? '1 Fremdvertrag' : $fremdAktiv->count() . ' Fremdverträge' }}@if($fremdMonat > 0), {{ $eur($fremdMonat) }}/Monat @endif – nicht enthalten.</div>
    @endif
</div>
@endif
{{-- Verträge --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;gap:12px;flex-wrap:wrap;">
        <div class="card-title" style="margin-bottom:0;">Verträge</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            {{-- Bestandsgruppe: aktiver Bestand (Standard) / Historie / alles.
                 Historie ist bewusst NICHT vorausgewaehlt und wird beim
                 Anzeigen klar als beendet gekennzeichnet (Zeilen ausgegraut,
                 Badge "Historie", Hinweiszeile ueber der Tabelle). --}}
            <select id="filter-group" data-h-change="2a1a3b4648" style="padding:6px 12px;border:1px solid var(--line);border-radius:6px;font-size:13px;">
                <option value="aktiv">✅ Aktiver Bestand ({{ $aktiveVertraege->count() }})</option>
                @if($anbahnungVertraege->count())
                <option value="anbahnung">🕓 In Bearbeitung ({{ $anbahnungVertraege->count() }})</option>
                @endif
                <option value="historie">🗄 Beendet / Historie ({{ $historieVertraege->count() }})</option>
                <option value="">Alle Verträge ({{ $customer->contracts->count() }})</option>
            </select>
            <select id="filter-type" data-h-change="2a1a3b4648" style="padding:6px 12px;border:1px solid var(--line);border-radius:6px;font-size:13px;">
                <option value="">Alle Typen</option>
                @foreach($typeConfig as $key => $cfg)
                <option value="{{ $key }}">{{ $cfg['icon'] }} {{ $cfg['label'] }}</option>
                @endforeach
            </select>
        </div>
    </div>
    {{-- Hinweis-Leiste: erklaert die gerade gezeigte Gruppe (per JS umgeschaltet). --}}
    <div id="contract-group-hint" style="display:none;font-size:12.5px;border-radius:8px;padding:9px 12px;margin-bottom:14px;line-height:1.55;"></div>
    <table id="contracts-table" style="width:100%;border-collapse:collapse;font-size:14px;">
        <thead><tr style="background:#F8F9FA;">
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Typ</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Versicherer</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Vertragsnr.</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Beginn</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Beitrag</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Status</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Hinzugefügt von</th>
            <th style="text-align:right;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Aktionen</th>
        </tr></thead>
        <tbody>
        @forelse($customer->contracts as $c)
        @php
            $cfg = $typeConfig[$c->type] ?? $typeConfig['andere'];
            // Bestandsgruppe zentral aus dem Modell - dieselbe Quelle wie die
            // Vertragsstruktur, damit Liste und Struktur nie widersprechen.
            $cGroup = $c->statusGroup();
            $cHistoric = $cGroup === \App\Models\Contract::GROUP_HISTORY;
        @endphp
        <tr class="contract-row row-link{{ $cHistoric ? ' contract-row-historic' : '' }}{{ $c->isExternal() ? ' contract-row-fremd' : '' }}" data-type="{{ $c->type }}" data-group="{{ $cGroup }}" style="border-bottom:1px solid var(--line);" data-row-nav="{{ route('admin.contract.edit', $c->id) }}" title="{{ $cHistoric ? 'Beendeter Vertrag (Historie) – öffnen' : 'Vertrag öffnen' }}">
            <td style="padding:12px;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="width:32px;height:32px;border-radius:8px;background:{{ $cfg['bg'] }};display:flex;align-items:center;justify-content:center;font-size:16px;">{{ $c->typeIcon() }}</span>
                    <div>
                        <span style="font-weight:600;">{{ $c->typeLabel() }}</span>
                        @include('admin.partials.contract_origin_badge', ['contract' => $c])
                        @if($c->subtypeLabel())<div class="muted-2xs">{{ $c->subtypeLabel() }}</div>@endif
                    </div>
                </div>
            </td>
            <td style="padding:12px;">{{ $c->insurer }}
                @if($c->successor)<div class="muted-2xs">↪ Ersetzt durch: {{ $c->successor->insurer }}</div>@endif
                @if($c->predecessor)<div class="muted-2xs">↩ Ersetzt: {{ $c->predecessor->insurer }}@if($c->predecessor->isExternal()) (Fremdvertrag)@endif</div>@endif
            </td>
            <td style="padding:12px;font-family:monospace;font-size:13px;">
                {{ $c->contract_number }}
                {{-- Referenz-/Vorgangsnummer: beim Antrag oft die einzige
                     Kennung - spaetere Post findet damit ihren Vertrag. --}}
                @if($c->reference_number)
                    <div style="font-size:11px;color:var(--ink-soft);" title="Referenz-/Vorgangsnummer des Antrags">Ref. {{ $c->reference_number }}</div>
                @endif
                {{-- Vermittler-ID: unter dieser Nummer steht der Vertrag in der
                     Abrechnung des Vermittlers (Abgleich 20.08.2026). --}}
                @if($c->vermittler_id)
                    <div style="font-size:11px;color:var(--ink-soft);" title="Vermittler-ID / Abrechnungs-ID">ID {{ $c->vermittler_id }}</div>
                @endif
            </td>
            <td style="padding:12px;color:var(--ink-soft);font-size:13px;">{{ $c->start_date ? \Carbon\Carbon::parse($c->start_date)->format('d.m.Y') : '—' }}</td>
            <td style="padding:12px;font-size:13px;white-space:nowrap;">
                @if($c->hasPremium())
                    <div style="font-weight:600;">{{ $eur($c->premium_amount) }}</div>
                    <div class="muted-2xs">{{ $c->premiumIntervalLabel() }}@if(!$c->isOneTime() && $c->premium_interval !== 'monthly') · {{ $eur($c->monthlyPremium()) }}/Mon.@endif</div>
                @else
                    <span class="muted">—</span>
                @endif
            </td>
            <td style="padding:12px;">
                @php $st = $c->displayStatus(); @endphp
                <span class="badge badge-{{ $st['badge'] }} nowrap">{{ $st['label'] }}</span>
                {{-- Eindeutige Kennzeichnung: dieser Vertrag ist NICHT Teil der
                     aktuellen Vertragsstruktur (Betreiber-Vorgabe 17.08.2026). --}}
                @if($st['historic'])
                <div style="margin-top:4px;"><span class="contract-histflag">🗄 Historie – nicht aktiv</span></div>
                @elseif($cGroup === \App\Models\Contract::GROUP_PENDING)
                <div style="margin-top:4px;"><span class="contract-histflag">🕓 Noch nicht im Bestand</span></div>
                @endif
                @include('admin.partials.contract_stage_badge', ['contract' => $c])
            </td>
            <td style="padding:12px;font-size:12px;color:var(--ink-soft);">
                {{ $c->added_by ?? 'System' }}
                @php $openReminder = $c->switchReminders->whereNull('responded_at')->isNotEmpty(); @endphp
                @if($openReminder)
                {{-- Wechsel-Erinnerung offen: Klick stoppt das Follow-up (Paket C2) --}}
                <form method="POST" action="{{ route('admin.contracts.switch_responded', $c->id) }}" style="margin-top:6px;">
                    @csrf
                    <button type="submit" class="btn btn-ghost" style="padding:4px 8px;font-size:11px;" title="Wechsel-Erinnerung wurde beantwortet – keine Folge-Erinnerung senden">✋ Kunde hat reagiert</button>
                </form>
                @elseif($c->switchReminders->isNotEmpty())
                <div style="margin-top:6px;font-size:11px;color:var(--emerald);">✓ Erinnerung beantwortet</div>
                @endif
            </td>
            <td style="padding:12px;text-align:right;white-space:nowrap;">
                <a href="{{ route('admin.contract.edit', $c->id) }}" class="btn btn-ghost btn-sm" title="Vertrag bearbeiten">✏️ Bearbeiten</a>
                <form method="POST" action="{{ route('admin.contract.destroy', $c->id) }}" data-confirm="Vertrag {{ $c->insurer }} wirklich löschen?" style="display:inline;margin:0;">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:#A32D2D;" title="Vertrag löschen">🗑</button>
                </form>
            </td>
        </tr>
        @if($c->vehicleDetail || $c->energyDetail || $c->internetDetail)
        {{-- Detailzeile traegt dieselbe Gruppe wie ihre Vertragszeile, damit
             beide Zeilen im Filter immer zusammen ein-/ausgeblendet werden. --}}
        <tr class="contract-row{{ $cHistoric ? ' contract-row-historic' : '' }}" data-type="{{ $c->type }}" data-group="{{ $cGroup }}">
            <td colspan="8" style="padding:4px 12px 12px;">
                <div style="font-size:12.5px;color:var(--ink-soft);background:var(--canvas);border:1px solid var(--line);border-radius:8px;padding:8px 12px;">
                    @if($v = $c->vehicleDetail)
                        @php $vMileage = $v->mileageStatus(); $vLatest = $v->latestMileageReading(); @endphp
                        {{ $v->vehicleTypeIcon() }} <b>{{ $v->license_plate ?? '—' }}</b> · {{ $v->manufacturer }} {{ $v->model }}@if($v->vehicleTypeLabel()) ({{ $v->vehicleTypeLabel() }})@endif
                        @if($v->first_registration) · EZ {{ $v->first_registration->format('m/Y') }}@endif
                        · <b>{{ $v->coverageLabel() }}</b>
                        @if($v->sf_liability_class)
                            @php $sfWhyHp = $v->sfReasonSummary('haftpflicht'); $sfWhyVk = $v->has_vollkasko ? $v->sfReasonSummary('vollkasko') : null; @endphp
                            <br>📊 SF Haftpflicht: <b>{{ \App\Models\ContractVehicleDetail::sfLabel($v->sf_liability_class) }}</b>@if($v->sf_liability_valid_from) (ab {{ $v->sf_liability_valid_from->format('d.m.Y') }})@endif {{ $v->sfTransferable('haftpflicht') ? '🟢' : '🔴 Sondereinstufung' }}@if($sfWhyHp) · @if($sfWhyHp['url'])<a href="{{ $sfWhyHp['url'] }}">{{ $sfWhyHp['text'] }}</a>@else{{ $sfWhyHp['text'] }}@endif @endif
                            @if($v->has_vollkasko && $v->sf_comprehensive_class)<br>📊 SF Vollkasko: <b>{{ \App\Models\ContractVehicleDetail::sfLabel($v->sf_comprehensive_class) }}</b>@if($v->sf_comprehensive_valid_from) (ab {{ $v->sf_comprehensive_valid_from->format('d.m.Y') }})@endif {{ $v->sfTransferable('vollkasko') ? '🟢' : '🔴 Sondereinstufung' }}@if($sfWhyVk) · @if($sfWhyVk['url'])<a href="{{ $sfWhyVk['url'] }}">{{ $sfWhyVk['text'] }}</a>@else{{ $sfWhyVk['text'] }}@endif @endif @endif
                        @endif
                        @if($c->sfDependents->isNotEmpty())<br>@include('admin.partials.contract_sf_erstwagen_badge', ['contract' => $c])@endif
                        @if($v->extrasLabels())
                            <br>🧩 {{ implode(' · ', $v->extrasLabels()) }}
                        @endif
                        @if($vLatest || $v->annual_mileage)
                            <br>🧭 @if($vLatest){{ number_format($vLatest->mileage, 0, ',', '.') }} km ({{ $vLatest->reading_date->format('d.m.Y') }})@endif
                            @if($v->annual_mileage) · vereinbart {{ number_format($v->annual_mileage, 0, ',', '.') }} km/Jahr @endif
                            @if($vMileage && $vMileage['exceeded']) <b style="color:#A32D2D;">⚠️ hochgerechnet {{ number_format($vMileage['projected'], 0, ',', '.') }} km/Jahr – Limit überschritten</b>@endif
                        @endif
                        @if($v->claims->isNotEmpty())
                            <br>⚠️ {{ $v->claims->count() }} Schaden{{ $v->claims->count() > 1 ? 'fälle' : 'fall' }}: @foreach($v->claims->take(4) as $claim){{ $claim->claim_date?->format('m/Y') ?? '—' }} ({{ $claim->typeLabel() }}@if($claim->status), {{ $claim->statusLabel() }}@endif)@if(!$loop->last), @endif @endforeach
                        @endif
                    @elseif($e = $c->energyDetail)
                        {{ $c->typeIcon() }} {{ $e->tariff ?? 'Tarif —' }}@if($e->consumption_kwh) · {{ number_format($e->consumption_kwh, 0, ',', '.') }} kWh/Jahr @endif
                        @if($e->working_price !== null) · {{ rtrim(rtrim(number_format((float) $e->working_price, 3, ',', '.'), '0'), ',') }} ct/kWh @endif
                        @if($e->base_price !== null) · Grundpreis {{ number_format((float) $e->base_price, 2, ',', '.') }} € @endif
                        @if($e->customer_number) · Kd-Nr.: {{ $e->customer_number }}@endif
                        @if($e->meter_number) · Zähler: {{ $e->meter_number }}@endif
                        @if($e->malo_id) · MaLo-ID: <b>{{ $e->malo_id }}</b>@endif
                        @if($e->grid_operator) · Netz: {{ $e->grid_operator }}@endif
                        @if($e->previous_provider) · Vorher: {{ $e->previous_provider }}@if($e->previous_customer_number) (Kd-Nr. {{ $e->previous_customer_number }})@endif @endif
                        {{-- Zaehlerstand + Verbrauch (29.07.2026): der letzte gemeldete
                             Stand und was seit der vorherigen Ablesung verbraucht wurde. --}}
                        @php $eLatest = $e->latestMeterReading(); $eStatus = $e->consumptionStatus(); @endphp
                        @if($eLatest)
                            <br>📊 Zählerstand <b>{{ $eLatest->formatted() }}</b> ({{ $eLatest->reading_date->format('d.m.Y') }}, {{ $eLatest->sourceLabel() }})
                            @if($eStatus)
                                · Verbrauch <b>{{ \App\Models\MeterReading::formatValue($eStatus['consumption'], $e->readingUnit()) }}</b> in {{ $eStatus['days'] }} Tagen
                                @if($eStatus['projected'] && $eStatus['expected'])
                                    @if($eStatus['exceeded'])
                                        <b style="color:#A32D2D;">⚠️ hochgerechnet {{ number_format($eStatus['projected'], 0, ',', '.') }} {{ $e->readingUnit() }}/Jahr – über dem vereinbarten Verbrauch</b>
                                    @else
                                        · hochgerechnet {{ number_format($eStatus['projected'], 0, ',', '.') }} {{ $e->readingUnit() }}/Jahr
                                    @endif
                                @endif
                            @endif
                        @endif
                    @elseif($i = $c->internetDetail)
                        📶 {{ $i->tariff ?? 'Tarif —' }}@if($i->speed) · {{ $i->speed }}@if($i->upload_speed) / {{ $i->upload_speed }} Upload @endif @endif
                        @if($i->price_initial !== null) · <b>{{ number_format((float) $i->price_initial, 2, ',', '.') }} €/Monat</b>@if($i->price_initial_months) (Monat 1–{{ $i->price_initial_months }})@endif @endif
                        @if($i->price_regular !== null) · {{ $i->price_initial !== null ? 'danach ' : '' }}<b>{{ number_format((float) $i->price_regular, 2, ',', '.') }} €/Monat</b>@endif
                        @if($i->min_duration_months) · Mindestlaufzeit {{ $i->min_duration_months }} Monate @endif
                        @if($i->has_router || $i->setup_fee !== null || $i->shipping_fee !== null || $i->bonus_amount !== null || $i->voucher_amount !== null)
                            <br>
                            @if($i->has_router)📡 Router{{ $i->router_name ? ': ' . $i->router_name : '' }}@if($i->router_price !== null) ({{ (float) $i->router_price > 0 ? number_format((float) $i->router_price, 2, ',', '.') . ' €/Monat' : 'inklusive' }})@endif @endif
                            @if($i->setup_fee !== null) {{ $i->has_router ? '· ' : '' }}Bereitstellung einmalig {{ number_format((float) $i->setup_fee, 2, ',', '.') }} € @endif
                            @if($i->shipping_fee !== null) · Versand einmalig {{ number_format((float) $i->shipping_fee, 2, ',', '.') }} € @endif
                            @if($i->bonus_amount !== null) · Bonus <b>{{ number_format((float) $i->bonus_amount, 2, ',', '.') }} €</b>@endif
                            @if($i->voucher_amount !== null) · Gutschrift {{ number_format((float) $i->voucher_amount, 2, ',', '.') }} € @endif
                        @endif
                    @endif
                </div>
            </td>
        </tr>
        @endif

        @empty
        <tr><td colspan="8" style="text-align:center;padding:24px;color:var(--ink-soft);">Keine Verträge.</td></tr>
        @endforelse
        {{-- Hinweis, wenn nach einer Sparte gefiltert wird, zu der kein Vertrag existiert
             (per JS in filterContracts() ein-/ausgeblendet). --}}
        <tr id="contract-type-empty" style="display:none;">
            <td colspan="8" style="text-align:center;padding:24px;color:var(--ink-soft);">
                <div id="contract-type-empty-text" style="margin-bottom:10px;">Keine Verträge dieser Sparte.</div>
                <a id="contract-type-empty-add" href="{{ route('admin.contract.create', $customer->id) }}" class="btn btn-emerald btn-sm">+ Vertrag anlegen</a>
            </td>
        </tr>
        </tbody>
    </table>
</div>
</div>

<div class="tab-section" id="tab-tickets" style="display:none;">
{{-- Anträge --}}
<div class="card">
    <div class="card-title" style="margin-bottom:16px;">Anträge</div>
    <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <thead><tr style="background:#F8F9FA;">
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Betreff</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Typ</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Datum</th>
            <th style="text-align:left;padding:10px 12px;font-size:12px;color:var(--ink-soft);border-bottom:1px solid var(--line);">Status</th>
            <th style="border-bottom:1px solid var(--line);"></th>
        </tr></thead>
        <tbody>
        @forelse($customer->tickets as $t)
        <tr class="row-link" data-row-nav="{{ route('admin.ticket', $t->id) }}" title="Antrag öffnen">
            <td style="padding:12px;font-weight:600;">{{ $t->subject }}</td>
            <td style="padding:12px;color:var(--ink-soft);">{{ ucfirst(str_replace('_',' ',$t->type)) }}</td>
            <td style="padding:12px;color:var(--ink-soft);font-size:13px;">{{ $t->created_at->lokal()->format('d.m.Y') }}</td>
            <td style="padding:12px;"><span class="badge badge-{{ $t->status === 'open' ? 'open' : 'closed' }}">{{ ['open'=>'Offen','in_progress'=>'In Bearb.','waiting'=>'Wartend','closed'=>'Geschlossen'][$t->status] ?? $t->status }}</span></td>
            <td style="padding:12px;"><a href="{{ route('admin.ticket', $t->id) }}" class="btn btn-ghost btn-sm">Details</a></td>
        </tr>
        @empty
        <tr><td colspan="5" style="text-align:center;padding:24px;color:var(--ink-soft);">Keine Anträge.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
</div>

<div class="tab-section" id="tab-kommunikation" style="display:none;">
{{-- Omnichannel: komplette Kommunikation aller Kanaele an einem Ort
     (gleiches Partial wie die Kundenkommunikation; Antworten dort). --}}
@include('partials.chat_styles')
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
        <div class="card-title" style="margin-bottom:0;">🧭 Komplette Kommunikation – alle Kanäle</div>
        <a href="{{ route('admin.customer_chat', ['kunde' => $customer->id]) }}" class="btn btn-emerald" style="padding:7px 16px;font-size:13px;">💬 Antworten in der Kundenkommunikation →</a>
    </div>
    <div style="max-height:560px;overflow-y:auto;background:#EFEBDF;border:1px solid var(--line);border-radius:12px;" id="komm-scroll">
        <div class="d24c-list">
            @php $timeline = $conversationTimeline; @endphp
            @include('admin.partials.conversation_timeline')
        </div>
    </div>
</div>
</div>

<div class="tab-section" id="tab-nachrichten" style="display:none;">

{{-- Direktnachrichten: sichtbar fuer den Kunden im Portal (Gegenstueck zu "Intern") --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;gap:10px;flex-wrap:wrap;">
        <div class="card-title">📨 Nachrichten an den Kunden</div>
        <span style="display:inline-flex;align-items:center;gap:10px;">
            <a href="{{ route('admin.customer_chat', ['kunde' => $customer->id]) }}" style="font-size:12px;color:var(--ink);text-decoration:none;border:1px solid var(--line);border-radius:999px;padding:4px 12px;">💬 Im Kunden-Chat öffnen →</a>
            <span style="font-size:11.5px;background:var(--emerald-soft);color:var(--emerald);border:1px solid #CBE3D2;padding:3px 10px;border-radius:999px;">👁 Für den Kunden im Portal sichtbar</span>
        </span>
    </div>
    <p style="font-size:12.5px;color:var(--ink-soft);margin-bottom:14px;">Der Kunde sieht diese Unterhaltung im Kundenportal unter „Nachrichten" und kann dort antworten – auch mit Anhängen (PDF/Bilder).</p>
    @if(!$customer->user?->hasRealEmail())
    <div style="background:#FFF8E6;color:#B5651D;border:1px solid #F7E7D6;border-radius:8px;padding:10px 14px;font-size:12.5px;margin-bottom:12px;">⚠ Dieser Kunde hat keine echte E-Mail-Adresse hinterlegt – die Nachricht erscheint nur im Portal, ein E-Mail-Versand ist nicht möglich.</div>
    @endif
    <div id="customer-msg-scroll" style="max-height:420px;overflow-y:auto;background:var(--canvas);border:1px solid var(--line);border-radius:10px;padding:14px;">
        @forelse($customerMessages as $msg)
        @php $staffSide = $msg->from_staff; @endphp
        <div class="chat-row" style="{{ $staffSide ? 'flex-direction:row-reverse;' : '' }}">
            <div class="chat-avatar" style="{{ $staffSide ? 'background:var(--emerald);' : '' }}">{{ strtoupper(mb_substr($msg->sender?->name ?? '??', 0, 2)) }}</div>
            <div style="max-width:75%;">
                <div style="font-size:11px;color:var(--ink-soft);margin-bottom:3px;{{ $staffSide ? 'text-align:right;' : '' }}">
                    {{ $msg->sender?->name ?? 'Gelöschter Nutzer' }} · {{ $msg->created_at->lokal()->format('d.m.Y H:i') }}
                </div>
                <div class="chat-bubble" style="{{ $staffSide ? 'background:var(--graphite);color:#fff;border-bottom-right-radius:4px;' : 'background:#fff;border:1px solid var(--line);border-bottom-left-radius:4px;' }}">
                    {!! nl2br(e($msg->body)) !!}
                </div>
                @if($msg->attachments->isNotEmpty())
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:5px;font-size:12px;align-items:center;{{ $staffSide ? 'justify-content:flex-end;' : '' }}">
                    @foreach($msg->attachments as $att)
                    <span style="display:inline-flex;align-items:center;gap:5px;color:var(--ink-soft);">
                        {{ $att->isImage() ? '🖼️' : ($att->isPdf() ? '📄' : '📎') }} {{ \Illuminate\Support\Str::limit($att->file_name, 30) }}
                    </span>
                    @if($att->isViewable())
                    <a href="{{ route('admin.messages.attachment.view', $att->id) }}" target="_blank" rel="noopener" data-preview-open data-preview-url="{{ route('admin.messages.attachment.view', $att->id) }}" data-preview-name="{{ $att->file_name }}" data-preview-kind="{{ $att->isImage() ? 'image' : 'pdf' }}" data-preview-download="{{ route('admin.messages.attachment', $att->id) }}" style="display:inline-flex;align-items:center;gap:5px;background:#fff;border:1px solid var(--line);border-radius:999px;padding:4px 11px;text-decoration:none;color:var(--ink);">👁 Anzeigen</a>
                    @endif
                    <a href="{{ route('admin.messages.attachment', $att->id) }}" style="display:inline-flex;align-items:center;gap:5px;background:#fff;border:1px solid var(--line);border-radius:999px;padding:4px 11px;text-decoration:none;color:var(--ink);">⬇ Herunterladen</a>
                    @endforeach
                </div>
                @endif
                <div style="font-size:10.5px;color:var(--ink-soft);margin-top:3px;{{ $staffSide ? 'text-align:right;' : '' }}">
                    @if($staffSide)
                        {{ $msg->read_at ? '✓✓ Vom Kunden gelesen ' . $msg->read_at->lokal()->format('d.m.Y H:i') : '✓ Zugestellt' }}
                        @if($msg->email_mode === 'full') · ✉️ Text per E-Mail @elseif($msg->email_mode === 'hint') · ✉️ E-Mail-Hinweis @endif
                    @endif
                </div>
            </div>
        </div>
        @empty
        <p style="color:var(--ink-soft);font-size:14px;text-align:center;padding:20px 0;">Noch keine Nachrichten. Starten Sie die Unterhaltung – der Kunde sieht sie sofort im Portal.</p>
        @endforelse
    </div>
    <form method="POST" action="{{ route('admin.customer.messages.store', $customer->id) }}" enctype="multipart/form-data" style="margin-top:14px;">
        @csrf
        @php $msgTemplates = \App\Models\MessageTemplate::where('category', 'kunde')->orderBy('sort')->orderBy('name')->get(['id', 'name']); @endphp
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
            <select id="msg-template" data-h-change="64ebdc94d3" style="padding:9px 12px;border:1px solid var(--line);border-radius:8px;font-size:13px;max-width:280px;">
                <option value="">📋 Vorlage einfügen…</option>
                @foreach($msgTemplates as $tpl)
                <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                @endforeach
            </select>
            @if(in_array(auth()->user()->role, ['admin','manager']))
            <a href="{{ route('admin.templates') }}" class="muted-xs">Vorlagen verwalten →</a>
            @endif
        </div>
        <textarea id="msg-body" name="body" required maxlength="5000" placeholder="Nachricht an den Kunden… (Vorlage wählen oder frei schreiben)" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:13.5px;font-family:inherit;resize:vertical;min-height:84px;" aria-label="Nachricht an den Kunden… (Vorlage wählen oder frei schreiben)"></textarea>
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:10px;">
            <label style="font-size:12.5px;color:var(--ink-soft);display:inline-flex;align-items:center;gap:6px;margin:0;">
                📎 <input type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp" style="width:auto;font-size:12px;padding:4px;background:none;border:none;">
            </label>
            <span class="muted-2xs">max. 5 Dateien · PDF/JPG/PNG/WEBP · je 10 MB</span>
        </div>
        <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-top:12px;">
            <span style="font-size:12.5px;font-weight:600;">E-Mail an den Kunden:</span>
            <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:5px;margin:0;color:var(--ink);"><input type="radio" name="email_mode" value="hint" checked style="width:auto;"> Nur Hinweis (ohne Inhalt)</label>
            <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:5px;margin:0;color:var(--ink);"><input type="radio" name="email_mode" value="full" style="width:auto;"> Kompletter Text per E-Mail</label>
            <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:5px;margin:0;color:var(--ink);"><input type="radio" name="email_mode" value="none" style="width:auto;"> Keine E-Mail</label>
        </div>
        <button type="submit" class="btn btn-emerald" style="margin-top:12px;">📨 Nachricht senden</button>
    </form>
</div>
<script @cspNonce>
function applyMsgTemplate(id) {
    if (!id) return;
    fetch('{{ url('admin/vorlagen') }}/' + id + '/render?customer_id={{ $customer->id }}', {headers: {'Accept': 'application/json'}})
        .then(r => r.json())
        .then(d => { document.getElementById('msg-body').value = d.body || ''; })
        .catch(() => {});
}
function openMessagesTab() {
    const btn = document.querySelector('.cust-tab[data-tab="tab-nachrichten"]');
    if (btn) { showCustTab('tab-nachrichten', btn); window.scrollTo({top: 0, behavior: 'smooth'}); }
}
</script>
</div>

<div class="tab-section" id="tab-intern" style="display:none;">

{{-- Interner Chat: NUR für Mitarbeiter, wird niemals im Kundenportal angezeigt --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
        <div class="card-title">💬 Interner Chat</div>
        <span style="font-size:11.5px;background:#FFF8E6;color:#B5651D;border:1px solid #F7E7D6;padding:3px 10px;border-radius:999px;">🔒 Nur für Mitarbeiter sichtbar</span>
    </div>
    <p style="font-size:12.5px;color:var(--ink-soft);margin-bottom:14px;">Erwähnen Sie Kollegen mit <b>@Name</b>, <b>@Support</b>, <b>@Manager</b> oder <b>@Admin</b> – sie erhalten eine Benachrichtigung.</p>
    <div id="internal-chat-scroll" style="max-height:420px;overflow-y:auto;padding:6px 2px;background:var(--canvas);border:1px solid var(--line);border-radius:10px;padding:14px;">
        @forelse($internalChat as $msg)
        @php $own = $msg->sender_id === auth()->id(); @endphp
        <div class="chat-row" style="{{ $own ? 'flex-direction:row-reverse;' : '' }}">
            <div class="chat-avatar" style="{{ $own ? 'background:var(--emerald);' : '' }}">{{ strtoupper(mb_substr($msg->sender?->name ?? '??', 0, 2)) }}</div>
            <div style="max-width:75%;">
                <div style="font-size:11px;color:var(--ink-soft);margin-bottom:3px;{{ $own ? 'text-align:right;' : '' }}">
                    {{ $msg->sender?->name ?? 'Gelöschter Nutzer' }} · {{ $msg->created_at->lokal()->format('d.m.Y H:i') }}
                </div>
                <div class="chat-bubble" style="{{ $own ? 'background:var(--graphite);color:#fff;border-bottom-right-radius:4px;' : 'background:#fff;border:1px solid var(--line);border-bottom-left-radius:4px;' }}">
                    {!! $msg->renderedMessage() !!}
                </div>
                @can('delete', $msg)
                <form method="POST" action="{{ route('admin.internal.destroy', $msg->id) }}" data-h-submit="433a66b886" style="margin-top:2px;{{ $own ? 'text-align:right;' : '' }}">
                    @csrf @method('DELETE')
                    <button type="submit" style="border:none;background:none;color:var(--ink-soft);font-size:11px;cursor:pointer;">Löschen</button>
                </form>
                @endcan
            </div>
        </div>
        @empty
        <p style="color:var(--ink-soft);font-size:14px;text-align:center;padding:20px 0;">Noch keine internen Nachrichten zu diesem Kunden.</p>
        @endforelse
    </div>
    <form method="POST" action="{{ route('admin.internal.store', $customer->id) }}" style="display:flex;gap:10px;margin-top:14px;align-items:flex-end;">
        @csrf
        <input type="hidden" name="type" value="chat">
        <textarea name="message" required maxlength="5000" placeholder="Interne Nachricht… z.B. @Support Bitte prüfen, warum die Police noch nicht aktiviert wurde." style="flex:1;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:13.5px;font-family:inherit;resize:vertical;min-height:52px;"></textarea>
        <button type="submit" class="btn btn-primary" style="height:44px;">Senden</button>
    </form>
</div>
</div>

<div class="tab-section" id="tab-notizen" style="display:none;">
<div class="grid-2">
{{-- Notizen & Aufgaben --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
        <div class="card-title">Notizen & Aufgaben</div>
        <button data-h-click="ebfbbe8505" style="width:28px;height:28px;border-radius:50%;border:none;background:var(--graphite);color:#fff;font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center;">+</button>
    </div>
    @php $notes = \App\Models\CustomerNote::where('customer_id',$customer->id)->with('createdBy')->latest()->get(); @endphp
    @forelse($notes as $n)
    <div style="padding:10px 0;border-bottom:1px solid var(--line);display:flex;align-items:flex-start;gap:10px;">
        <span style="font-size:16px;">{{ $n->type === 'task' ? '✅' : '📝' }}</span>
        <div style="flex:1;">
            <div style="font-size:13px;line-height:1.5;">{{ $n->note }}</div>
            <div style="font-size:11px;color:var(--ink-soft);margin-top:3px;">
                {{ $n->createdBy?->name }} · {{ $n->created_at->lokal()->format('d.m.Y H:i') }}
                @if($n->due_date) · Fällig: {{ \Carbon\Carbon::parse($n->due_date)->format('d.m.Y') }} @endif
            </div>
        </div>
        @if($n->type === 'task')
        <form method="POST" action="{{ route('admin.customer.note.done', $n->id) }}">
            @csrf @method('PUT')
            <button type="submit" style="border:none;background:none;cursor:pointer;font-size:14px;color:{{ $n->is_done ? 'var(--emerald)' : 'var(--ink-soft)' }};">
                {{ $n->is_done ? '✓' : '○' }}
            </button>
        </form>
        @endif
    </div>
    @empty
    <p style="color:var(--ink-soft);font-size:14px;">Noch keine Notizen.</p>
    @endforelse
</div>

{{-- Interne Notizen (dauerhaft, nur Mitarbeiter) --}}
<div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <div class="card-title">📌 Interne Notizen</div>
        <span style="font-size:11.5px;background:#FFF8E6;color:#B5651D;border:1px solid #F7E7D6;padding:3px 10px;border-radius:999px;">🔒 Nur intern</span>
    </div>
    @forelse($internalNotes as $note)
    <div style="padding:10px 12px;border:1px solid var(--line);border-left:3px solid var(--emerald);border-radius:8px;margin-bottom:10px;background:#FDFDFB;">
        <div style="font-size:13px;line-height:1.55;">{!! $note->renderedMessage() !!}</div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-top:5px;">
            <span style="font-size:11px;color:var(--ink-soft);">{{ $note->sender?->name ?? 'Gelöschter Nutzer' }} · {{ $note->created_at->lokal()->format('d.m.Y H:i') }}</span>
            @can('delete', $note)
            <form method="POST" action="{{ route('admin.internal.destroy', $note->id) }}" data-h-submit="4154b9bc38" style="margin:0;">
                @csrf @method('DELETE')
                <button type="submit" style="border:none;background:none;color:var(--ink-soft);font-size:11px;cursor:pointer;">Löschen</button>
            </form>
            @endcan
        </div>
    </div>
    @empty
    <p style="color:var(--ink-soft);font-size:14px;">Noch keine internen Notizen. Beispiele: „Kunde bevorzugt Kontakt per WhatsApp.", „Nicht telefonisch kontaktieren, nur E-Mail."</p>
    @endforelse
    <form method="POST" action="{{ route('admin.internal.store', $customer->id) }}" style="margin-top:14px;">
        @csrf
        <input type="hidden" name="type" value="note">
        <div class="field"><textarea name="message" required maxlength="5000" placeholder="Wichtige dauerhafte Information zum Kunden…" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:13.5px;font-family:inherit;resize:vertical;min-height:64px;" aria-label="Wichtige dauerhafte Information zum Kunden"></textarea></div>
        <button type="submit" class="btn btn-primary">Notiz speichern</button>
    </form>
</div>
</div>
</div>


<div class="tab-section" id="tab-verlauf" style="display:none;">
{{-- Änderungsverlauf: alle Self-Service-Anträge dieses Kunden --}}
<div class="card">
    <div class="card-title">🔄 Änderungsverlauf</div>
    @forelse($customer->changeRequests->sortByDesc('created_at') as $cr)
    <div class="item-row">
        <div>
            <div style="font-size:14px;font-weight:600;">{{ $cr->typeLabel() }}</div>
            <div class="muted-xs">
                Eingereicht {{ $cr->created_at->lokal()->format('d.m.Y H:i') }}
                @if($cr->reviewer) · {{ $cr->status === 'approved' ? 'genehmigt' : 'abgelehnt' }} von {{ $cr->reviewer->name }} am {{ $cr->reviewed_at?->lokal()->format('d.m.Y H:i') }}@endif
                @if($cr->notes) · Notiz: {{ $cr->notes }}@endif
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;">
            @if($cr->status === 'pending')<span class="badge badge-pending">Offen</span>
            @elseif($cr->status === 'approved')<span class="badge badge-active">Genehmigt</span>
            @else<span class="badge" style="background:#F9E3E3;color:#A32D2D;">Abgelehnt</span>@endif
            <a href="{{ route('admin.change_requests', ['status' => $cr->status]) }}" class="btn btn-ghost btn-sm">{{ $cr->status === 'pending' ? 'Prüfen' : 'Ansehen' }}</a>
        </div>
    </div>
    @empty
    <p style="color:var(--ink-soft);font-size:14px;">Noch keine Änderungsanfragen dieses Kunden.</p>
    @endforelse
</div>
</div>

{{-- Vertrag anlegen läuft jetzt über die vollständige Seite
     (route admin.contract.create) mit allen Spartenfeldern statt eines
     abgespeckten Modals - siehe Button im Seitenkopf. --}}

{{-- Add Note Modal --}}
<div class="d24-modal" id="add-note-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center;padding:20px;">
    <div class="d24-modal-box" style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:480px;position:relative;">
        <button data-h-click="3581a2b096" class="modal-close">✕</button>
        <div style="font-size:18px;font-weight:700;margin-bottom:20px;">Notiz / Aufgabe hinzufügen</div>
        <form method="POST" action="{{ route('admin.customer.note.store', $customer->id) }}">
            @csrf
            <div class="field"><label>Typ</label>
                <div style="display:flex;gap:12px;margin-bottom:4px;">
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="type" value="note" checked style="width:auto;"> 📝 Notiz</label>
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="type" value="task" style="width:auto;"> ✅ Aufgabe</label>
                </div>
            </div>
            <div class="field"><label>Text *</label><textarea name="note" required style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;min-height:90px;font-family:inherit;resize:vertical;" placeholder="Notiz oder Aufgabenbeschreibung..." aria-label="Text"></textarea></div>
            <div class="field"><label>Fälligkeitsdatum (optional)</label><input type="date" name="due_date" aria-label="Fälligkeitsdatum (optional)"></div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" data-h-click="3581a2b096" class="btn btn-ghost">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Hinzufügen</button>
            </div>
        </form>
    </div>
</div>

{{-- Smart-Upload Modal (KI): Typ wird automatisch erkannt, Daten extrahiert --}}
<div class="d24-modal" id="smart-doc-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center;padding:20px;">
    <div class="d24-modal-box" style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:520px;position:relative;">
        <button data-h-click="18823f210f" class="modal-close">✕</button>
        <div style="font-size:18px;font-weight:700;margin-bottom:6px;">⚡ Smart-Upload (KI)</div>
        <p style="font-size:12.5px;color:var(--ink-soft);margin-bottom:16px;">
            Dateien hochladen – die KI erkennt den Dokumenttyp, liest die Daten und ordnet passende Verträge automatisch zu.
            Mehrere Bilder werden zu EINEM mehrseitigen Dokument gebündelt.
        </p>
        <div id="smart-dropzone" style="border:2px dashed var(--line);border-radius:10px;padding:26px;text-align:center;cursor:pointer;margin-bottom:14px;transition:.15s;">
            <div style="font-size:30px;margin-bottom:6px;">⚡</div>
            <div style="font-size:13.5px;color:var(--ink-soft);">Dateien hierher ziehen oder <span style="color:var(--emerald);font-weight:600;">durchsuchen</span></div>
            <div style="font-size:11.5px;color:var(--ink-soft);margin-top:4px;">PDF, JPG, PNG, WEBP · max. 10 MB pro Datei</div>
            <input type="file" id="smart-doc-input" multiple accept=".pdf,.jpg,.jpeg,.png,.webp" style="display:none;">
        </div>
        <div id="smart-file-list" style="margin-bottom:14px;"></div>
        <label style="display:flex;gap:8px;align-items:center;font-size:12.5px;color:var(--ink-soft);margin-bottom:12px;cursor:pointer;">
            <input type="checkbox" id="smart-bundle" checked>
            Mehrere Bilder zu EINEM mehrseitigen Dokument bündeln
        </label>
        <div class="field"><label>Sichtbarkeit</label>
            <select id="smart-visibility" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Sichtbarkeit">
                <option value="internal">🔒 Nur intern (nach Prüfung freigeben)</option>
                <option value="customer">👤 Kundensichtbar</option>
            </select>
        </div>
        <div id="smart-progress" style="display:none;margin-bottom:14px;">
            <div style="height:8px;background:var(--canvas);border:1px solid var(--line);border-radius:6px;overflow:hidden;">
                <div id="smart-progress-bar" style="height:100%;width:0;background:var(--emerald);transition:width .2s;"></div>
            </div>
            <div id="smart-progress-label" style="font-size:12px;color:var(--ink-soft);margin-top:5px;">0%</div>
        </div>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button type="button" data-h-click="18823f210f" class="btn btn-ghost">Abbrechen</button>
            <button type="button" class="btn btn-primary" id="smart-upload-btn">⚡ Hochladen &amp; analysieren</button>
        </div>
    </div>
</div>
<script @cspNonce>
// Fehlgeschlagene KI-Analyse direkt aus der Kundenakte neu anstossen
function smartReanalyze(docId, btn) {
    btn.disabled = true;
    fetch(@json(route('admin.documents.reanalyze', ['id' => '__ID__'])).replace('__ID__', docId), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
    }).then(r => r.json().then(j => ({ ok: r.ok, json: j })))
    .then(res => {
        if (res.ok) { window.location.reload(); return; }
        btn.disabled = false;
        alert(res.json.message || 'Analyse konnte nicht gestartet werden.');
    })
    .catch(() => { btn.disabled = false; });
}
(function() {
    const dz = document.getElementById('smart-dropzone');
    const input = document.getElementById('smart-doc-input');
    const list = document.getElementById('smart-file-list');
    const btn = document.getElementById('smart-upload-btn');
    if (!dz) return;
    const fmt = b => b < 1024*1024 ? (b/1024).toFixed(0)+' KB' : (b/1024/1024).toFixed(1)+' MB';
    let files = [];
    function render() {
        list.innerHTML = '';
        files.forEach(f => {
            const tooBig = f.size > 10*1024*1024;
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;justify-content:space-between;align-items:center;font-size:12.5px;padding:6px 10px;border:1px solid var(--line);border-radius:6px;margin-bottom:6px;'+(tooBig?'background:#F9E3E3;':'');
            const left = document.createElement('span');
            left.textContent = '📄 ' + f.name;
            const right = document.createElement('span');
            right.style.color = tooBig ? '#A32D2D' : 'var(--ink-soft)';
            right.textContent = fmt(f.size) + (tooBig ? ' · zu groß' : '');
            row.appendChild(left); row.appendChild(right);
            list.appendChild(row);
        });
    }
    dz.addEventListener('click', () => input.click());
    input.addEventListener('change', () => { files = Array.from(input.files); input.value = ''; render(); });
    ['dragover','dragenter'].forEach(e => dz.addEventListener(e, ev => { ev.preventDefault(); dz.style.borderColor = 'var(--emerald)'; dz.style.background = 'var(--canvas)'; }));
    ['dragleave','drop'].forEach(e => dz.addEventListener(e, ev => { ev.preventDefault(); dz.style.borderColor = 'var(--line)'; dz.style.background = 'transparent'; }));
    dz.addEventListener('drop', ev => { ev.preventDefault(); files = Array.from(ev.dataTransfer.files); render(); });

    btn.addEventListener('click', function() {
        if (!files.length) { input.click(); return; }
        if (files.some(f => f.size > 10*1024*1024)) {
            alert('Mindestens eine Datei ist größer als 10 MB – bitte entfernen.');
            return;
        }
        const data = new FormData();
        data.append('_token', @json(csrf_token()));
        data.append('customer_id', @json($customer->id));
        data.append('visibility', document.getElementById('smart-visibility').value);
        data.append('bundle_images', document.getElementById('smart-bundle').checked ? 1 : 0);
        files.forEach(f => data.append('files[]', f, f.name));
        const xhr = new XMLHttpRequest();
        const wrap = document.getElementById('smart-progress');
        const bar = document.getElementById('smart-progress-bar');
        const label = document.getElementById('smart-progress-label');
        wrap.style.display = 'block';
        btn.disabled = true;
        xhr.upload.addEventListener('progress', function(e) {
            if (!e.lengthComputable) return;
            const pct = Math.round(e.loaded / e.total * 100);
            bar.style.width = pct + '%';
            label.textContent = pct + '%';
        });
        xhr.addEventListener('load', function() {
            btn.disabled = false;
            if (xhr.status >= 200 && xhr.status < 300) {
                label.textContent = '✓ Hochgeladen – KI-Analyse läuft im Hintergrund';
                bar.style.background = 'var(--emerald)';
                // Doppelt-Hinweis (KI-126): das Backend meldet bereits vorhandene
                // Dateien - vorher wurde die Meldung nie angezeigt.
                let dups = [];
                try { dups = (JSON.parse(xhr.responseText).duplicates || []); } catch(e) {}
                if (dups.length) {
                    alert('Hinweis: ' + dups.length + ' Datei(en) waren bereits im System:\n\n'
                        + dups.map(d => '• ' + d.file_name + ' (seit ' + d.uploaded_at
                            + (d.customer_name ? ', Kunde: ' + d.customer_name : (d.in_inbox ? ', im Eingang' : '')) + ')').join('\n')
                        + '\n\nDas Duplikat ist im Dokumenten-Eingang markiert und kann dort gelöscht werden.');
                }
                setTimeout(() => { window.location.href = window.location.pathname + '#tab-dokumente'; window.location.reload(); }, 800);
            } else {
                let msg = 'Fehler beim Upload.';
                try { const j = JSON.parse(xhr.responseText); if (j.message) msg = j.message; } catch(e) {}
                label.textContent = '⚠ ' + msg;
                bar.style.background = '#A32D2D';
            }
        });
        xhr.addEventListener('error', function() {
            btn.disabled = false;
            label.textContent = '⚠ Netzwerkfehler beim Upload.';
            bar.style.background = '#A32D2D';
        });
        xhr.open('POST', @json(route('admin.documents.smart_upload')));
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.send(data);
    });
})();
</script>

{{-- Add Document Modal --}}
<div class="d24-modal" id="add-doc-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center;padding:20px;">
    <div class="d24-modal-box" style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:520px;position:relative;">
        <button data-h-click="4d5e9a4c85" class="modal-close">✕</button>
        <div style="font-size:18px;font-weight:700;margin-bottom:20px;">Dokumente hochladen</div>
        <form method="POST" action="{{ route('admin.customer.document.store', $customer->id) }}" enctype="multipart/form-data" id="doc-upload-form">
            @csrf
            {{-- Drag & Drop Zone (Multi-Upload) --}}
            <div id="dropzone" style="border:2px dashed var(--line);border-radius:10px;padding:26px;text-align:center;cursor:pointer;margin-bottom:14px;transition:.15s;">
                <div style="font-size:30px;margin-bottom:6px;">📎</div>
                <div style="font-size:13.5px;color:var(--ink-soft);">Dateien hierher ziehen oder <span style="color:var(--graphite);font-weight:600;">durchsuchen</span></div>
                <div style="font-size:11.5px;color:var(--ink-soft);margin-top:4px;">PDF, JPG, PNG, DOC, XLS · max. 10 MB pro Datei · bis zu 20 Dateien</div>
                <input type="file" name="documents[]" id="doc-input" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" style="display:none;">
            </div>
            <div id="file-list" style="margin-bottom:14px;"></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="field"><label>Kategorie</label>
                    <select name="category" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Kategorie">
                        @foreach(\App\Models\Document::CATEGORIES as $ckey => $clabel)
                        <option value="{{ $ckey }}">{{ $clabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field"><label>Sichtbarkeit</label>
                    <select name="visibility" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Sichtbarkeit">
                        <option value="customer">👤 Kundensichtbar</option>
                        <option value="internal">🔒 Nur intern</option>
                    </select>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="field"><label>Priorität</label>
                    <select name="color" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Priorität">
                        <option value="green">🟢 Normal</option>
                        <option value="yellow">🟡 Wichtig</option>
                        <option value="red">🔴 Dringend</option>
                    </select>
                </div>
                <div class="field"><label>Zu Vertrag zuordnen (optional)</label>
                    <select name="contract_id" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Zu Vertrag zuordnen (optional)">
                        <option value="">— kein Vertrag —</option>
                        {{-- Alle Vertraege waehlbar (auch beendete - Post kommt
                             auch zu Altvertraegen), beendete aber gekennzeichnet. --}}
                        @foreach($customer->contracts as $ct)
                        <option value="{{ $ct->id }}">{{ $ct->typeIcon() }} {{ $ct->insurer }}@if($ct->contract_number) · {{ $ct->contract_number }}@endif @if($ct->isHistoric()) · beendet @elseif($ct->isPendingStatus()) · in Bearbeitung @endif @if($ct->isExternal()) · 📁 Fremdvertrag @endif</option>
                        @endforeach
                    </select>
                </div>
            </div>
            {{-- Doppelt-Pruefung (KI-126): Datei liegt in der Akte schon vor --}}
            <div id="doc-konflikt" style="display:none;margin-bottom:14px;padding:12px 14px;border:1px solid #F0E0B0;background:#FEF3C7;border-radius:8px;font-size:13px;color:#92400E;">
                <div style="font-weight:700;margin-bottom:6px;">⚠ Bereits in der Akte vorhanden</div>
                <div id="doc-konflikt-liste" style="margin-bottom:10px;"></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary" data-konflikt="ersetzen">🔁 Alte ersetzen</button>
                    <button type="button" class="btn btn-ghost" data-konflikt="ueberspringen">⏭ Vorhandene überspringen</button>
                    <button type="button" class="btn btn-ghost" data-konflikt="beide_behalten">➕ Beide behalten</button>
                </div>
            </div>
            <div id="upload-progress" style="display:none;margin-bottom:14px;">
                <div style="height:8px;background:var(--canvas);border:1px solid var(--line);border-radius:6px;overflow:hidden;">
                    <div id="upload-progress-bar" style="height:100%;width:0;background:var(--graphite);transition:width .2s;"></div>
                </div>
                <div id="upload-progress-label" style="font-size:12px;color:var(--ink-soft);margin-top:5px;">0%</div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" data-h-click="4d5e9a4c85" class="btn btn-ghost">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Hochladen</button>
            </div>
        </form>
    </div>
</div>
<script @cspNonce>
(function() {
    const form = document.getElementById('doc-upload-form');
    const dz = document.getElementById('dropzone');
    const input = document.getElementById('doc-input');
    const list = document.getElementById('file-list');
    if (!dz) return;
    const fmt = b => b < 1024*1024 ? (b/1024).toFixed(0)+' KB' : (b/1024/1024).toFixed(1)+' MB';
    function render() {
        list.innerHTML = '';
        Array.from(input.files).forEach(f => {
            const tooBig = f.size > 10*1024*1024;
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;justify-content:space-between;align-items:center;font-size:12.5px;padding:6px 10px;border:1px solid var(--line);border-radius:6px;margin-bottom:6px;'+(tooBig?'background:#F9E3E3;':'');
            const left = document.createElement('span');
            left.textContent = '📄 ' + f.name;
            const right = document.createElement('span');
            right.style.color = tooBig ? '#A32D2D' : 'var(--ink-soft)';
            right.textContent = fmt(f.size) + (tooBig ? ' · zu groß' : '');
            row.appendChild(left); row.appendChild(right);
            list.appendChild(row);
        });
    }
    const konfliktBox = document.getElementById('doc-konflikt');
    const konfliktListe = document.getElementById('doc-konflikt-liste');
    function resetKonflikt() { konfliktBox.style.display = 'none'; konfliktListe.innerHTML = ''; }
    function zeigeKonflikte(konflikte) {
        konfliktListe.innerHTML = '';
        konflikte.forEach(k => {
            const z = document.createElement('div');
            z.style.marginBottom = '4px';
            z.textContent = '📄 ' + k.file_name + (k.art === 'identisch'
                ? ' – identische Datei schon vorhanden'
                : ' – Datei mit gleichem Namen vorhanden (anderer Inhalt)')
                + (k.vorhanden_name && k.vorhanden_name !== k.file_name ? ' als „' + k.vorhanden_name + '"' : '')
                + (k.vorhanden_seit ? ', seit ' + k.vorhanden_seit : '') + '.';
            konfliktListe.appendChild(z);
        });
        konfliktBox.style.display = 'block';
    }
    konfliktBox.querySelectorAll('[data-konflikt]').forEach(b => b.addEventListener('click', () => senden(b.getAttribute('data-konflikt'))));
    dz.addEventListener('click', () => input.click());
    input.addEventListener('change', () => { resetKonflikt(); render(); });
    ['dragover','dragenter'].forEach(e => dz.addEventListener(e, ev => { ev.preventDefault(); dz.style.borderColor = 'var(--graphite)'; dz.style.background = 'var(--canvas)'; }));
    ['dragleave','drop'].forEach(e => dz.addEventListener(e, ev => { ev.preventDefault(); dz.style.borderColor = 'var(--line)'; dz.style.background = 'transparent'; }));
    dz.addEventListener('drop', ev => { ev.preventDefault(); input.files = ev.dataTransfer.files; resetKonflikt(); render(); });

    // Echter Upload-Fortschritt via XHR (Punkt 3): Prozent + verbleibende Zeit
    form.addEventListener('submit', function(ev) {
        if (!input.files.length) return; // normales Verhalten, Server validiert
        ev.preventDefault();
        senden(null);
    });
    function senden(entscheidung) {
        resetKonflikt();
        const xhr = new XMLHttpRequest();
        const data = new FormData(form);
        if (entscheidung) data.append('bei_konflikt', entscheidung);
        const bar = document.getElementById('upload-progress-bar');
        const wrap = document.getElementById('upload-progress');
        const label = document.getElementById('upload-progress-label');
        wrap.style.display = 'block';
        const started = Date.now();
        xhr.upload.addEventListener('progress', function(e) {
            if (!e.lengthComputable) return;
            const pct = Math.round(e.loaded / e.total * 100);
            bar.style.width = pct + '%';
            const elapsed = (Date.now() - started) / 1000;
            const rate = e.loaded / Math.max(elapsed, 0.1);
            const remain = rate > 0 ? Math.max(0, Math.round((e.total - e.loaded) / rate)) : 0;
            label.textContent = pct + '% · noch ~' + remain + ' s';
        });
        xhr.addEventListener('load', function() {
            let j = null;
            try { j = JSON.parse(xhr.responseText); } catch(e) {}
            if (xhr.status >= 200 && xhr.status < 300) {
                label.textContent = '✓ ' + ((j && j.message) || 'Erfolgreich hochgeladen');
                bar.style.background = 'var(--emerald)';
                setTimeout(() => window.location.reload(), (j && (j.ersetzt || j.uebersprungen)) ? 1400 : 600);
            } else if (xhr.status === 409 && j && j.konflikte) {
                // Nichts gespeichert - erst entscheiden lassen.
                wrap.style.display = 'none';
                bar.style.width = '0';
                zeigeKonflikte(j.konflikte);
            } else {
                let msg = 'Fehler beim Upload.';
                try { const j = JSON.parse(xhr.responseText); if (j.message) msg = j.message; } catch(e) {}
                label.textContent = '⚠ ' + msg;
                bar.style.background = '#A32D2D';
            }
        });
        xhr.addEventListener('error', function() {
            label.textContent = '⚠ Netzwerkfehler beim Upload.';
            bar.style.background = '#A32D2D';
        });
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.send(data);
    }
})();
</script>
</div>

<script @cspNonce>
// Sparten-Labels und Anlage-URL fuer den Filter-Hinweis (aus PHP gespiegelt).
const CONTRACT_TYPE_LABELS = @json(collect($typeConfig)->map(fn($c) => $c['label']));
const CONTRACT_CREATE_URL  = @json(route('admin.contract.create', $customer->id));

// Gruppen-Texte der Hinweisleiste: was der Nutzer gerade sieht und was das
// fuer den aktiven Bestand bedeutet (Betreiber-Vorgabe 17.08.2026).
const CONTRACT_GROUP_HINTS = {
    'aktiv':     {text: '✅ Aktiver Bestand: nur laufende Verträge – genau diese bilden die aktuelle Vertragsstruktur.', bg: '#E7F6EE', border: '#BFE6D2', color: '#0E7A41'},
    'anbahnung': {text: '🕓 In Bearbeitung: noch nicht abgeschlossen – diese Verträge zählen NICHT zum aktiven Bestand und erscheinen nicht in der Vertragsstruktur.', bg: '#FEF3C7', border: '#F0E0B0', color: '#92400E'},
    'historie':  {text: '🗄 Beendet / Historie: gekündigte und abgelaufene Verträge. Sie sind nur zur Nachvollziehbarkeit sichtbar, zählen NICHT als aktive Verträge und erscheinen nicht in der Vertragsstruktur.', bg: '#F3F0E8', border: '#E0DCD0', color: '#5F6B62'},
    '':          {text: 'ℹ️ Alle Verträge (aktiv + Historie gemischt). Beendete Verträge sind ausgegraut und mit „Historie – nicht aktiv" gekennzeichnet; sie zählen nicht zum aktiven Bestand.', bg: '#EEF0F3', border: '#E0DCD0', color: '#5F6B62'},
};

function filterContracts() {
    const type = document.getElementById('filter-type').value;
    const groupSel = document.getElementById('filter-group');
    const group = groupSel ? groupSel.value : '';
    const rows = document.querySelectorAll('.contract-row');
    let visible = 0;
    rows.forEach(row => {
        const typeMatch = !type || row.dataset.type === type;
        const groupMatch = !group || row.dataset.group === group;
        const show = typeMatch && groupMatch;
        row.style.display = show ? '' : 'none';
        // Nur Hauptzeilen zaehlen (Detailzeilen haben kein data-status-Feld
        // und wuerden die Anzahl verdoppeln).
        if (show && row.classList.contains('row-link')) visible++;
    });
    // Hinweisleiste zur gewaehlten Gruppe.
    const gh = document.getElementById('contract-group-hint');
    if (gh) {
        const cfg = CONTRACT_GROUP_HINTS[group] || CONTRACT_GROUP_HINTS[''];
        gh.textContent = cfg.text;
        gh.style.background = cfg.bg;
        gh.style.border = '1px solid ' + cfg.border;
        gh.style.color = cfg.color;
        gh.style.display = '';
    }
    // Hinweis + Anlage-Button zeigen, wenn die aktuelle Auswahl leer ist.
    // Wichtig: der Text nennt die GRUPPE, damit "kein aktiver Vertrag" nicht
    // mit "kein Vertrag vorhanden" verwechselt wird (die Historie kann
    // durchaus Verträge dieser Sparte enthalten).
    const hint = document.getElementById('contract-type-empty');
    if (hint) {
        if (rows.length > 0 && visible === 0) {
            const gruppe = group === 'aktiv' ? 'aktiven ' : (group === 'historie' ? 'beendeten ' : (group === 'anbahnung' ? 'Verträge „In Bearbeitung" ' : ''));
            document.getElementById('contract-type-empty-text').textContent = type
                ? 'Keine ' + gruppe + 'Verträge der Sparte „' + (CONTRACT_TYPE_LABELS[type] || type) + '".'
                : 'Keine ' + gruppe + 'Verträge vorhanden.';
            document.getElementById('contract-type-empty-add').href = type
                ? CONTRACT_CREATE_URL + '?type=' + encodeURIComponent(type)
                : CONTRACT_CREATE_URL;
            hint.style.display = '';
        } else {
            hint.style.display = 'none';
        }
    }
}

// Klick auf ein Struktur-Symbol: zur Vertraege-Registerkarte wechseln,
// auf die Sparte filtern und zur Liste scrollen. Die Struktur zeigt AKTIVE
// Vertraege - der Klick fuehrt daher in den aktiven Bestand dieser Sparte.
function openContractType(key) {
    const tabBtn = document.querySelector('.cust-tab[data-tab="tab-vertraege"]');
    if (tabBtn) showCustTab('tab-vertraege', tabBtn);
    const sel = document.getElementById('filter-type');
    if (sel) sel.value = key;
    const grp = document.getElementById('filter-group');
    if (grp) grp.value = 'aktiv';
    filterContracts();
    const table = document.getElementById('contracts-table');
    if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Startzustand herstellen: die Auswahl steht auf "Aktiver Bestand", also
// muessen die Historie-Zeilen beim Laden ausgeblendet werden (sonst zeigt die
// Tabelle etwas anderes als der Filter behauptet).
document.addEventListener('DOMContentLoaded', filterContracts);
</script>

@if(isset($zusammenfuehrungen) && $zusammenfuehrungen->isNotEmpty())
{{-- Zusammenfuehrungen in diese Akte (KI-064): innerhalb der Frist
     zuruecknehmbar, sonst steht der Grund daneben. --}}
<div class="card" style="margin-top:24px;">
    <div style="font-weight:600;margin-bottom:8px;">🔀 In diese Akte zusammengeführt</div>
    @foreach($zusammenfuehrungen as $zf)
        @php($hindernisse = app(\App\Services\Matching\CustomerMergeUndoService::class)->hindernisse($zf))
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 0;border-top:1px solid var(--line);font-size:13px;">
            <div>
                Kundennummer <strong>{{ $zf->duplicate_number ?? '–' }}</strong>
                · {{ $zf->created_at?->lokal()->format('d.m.Y H:i') }}
                @if($zf->undone_at) · <span style="color:var(--ink-soft);">rückgängig gemacht am {{ $zf->undone_at->lokal()->format('d.m.Y') }}</span>@endif
            </div>
            @if($hindernisse === [])
                <form method="POST" action="{{ route('admin.customer.merge.undo', $zf->id) }}" data-confirm="Zusammenführung mit {{ $zf->duplicate_number }} rückgängig machen? Die Akte wird wieder eigenständig; was seitdem neu an dieser Akte entstanden ist, bleibt hier." style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-ghost" style="padding:6px 12px;font-size:12.5px;">↩ Rückgängig machen</button>
                </form>
            @elseif(! $zf->undone_at)
                <span style="color:var(--ink-soft);font-size:12px;">{{ implode(' ', $hindernisse) }}</span>
            @endif
        </div>
    @endforeach
</div>
@endif



<script @cspNonce>
function showCustTab(id, btn) {
    document.querySelectorAll('.tab-section').forEach(el => el.style.display = el.id === id ? '' : 'none');
    document.querySelectorAll('.cust-tab').forEach(el => el.classList.toggle('active', el === btn));
    history.replaceState(null, '', '#' + id);
    if (id === 'tab-intern' || id === 'tab-nachrichten') scrollChatDown();
}
function scrollChatDown() {
    const box = document.getElementById('internal-chat-scroll');
    if (box) box.scrollTop = box.scrollHeight;
    const msgBox = document.getElementById('customer-msg-scroll');
    if (msgBox) msgBox.scrollTop = msgBox.scrollHeight;
}
document.addEventListener('DOMContentLoaded', () => {
    const hash = window.location.hash.replace('#', '');
    if (hash && document.getElementById(hash) && hash.startsWith('tab-')) {
        const btn = document.querySelector('.cust-tab[data-tab="' + hash + '"]');
        if (btn) showCustTab(hash, btn);
    }
    scrollChatDown();
});
</script>

<script @cspNonce>
/*
 * Reiter Dokumente: Filter, Mehrfachauswahl und Loeschen OHNE Seitenwechsel.
 * Frueher fuehrte jedes Loeschen per Weiterleitung auf die Uebersicht der
 * Akte zurueck (das Fragment #tab-dokumente ueberlebt kein redirect back).
 * Jetzt loescht fetch() und die Liste wird an Ort und Stelle nachgezogen.
 * Kein Inline-Handler (CSP SEC-4) - alles ueber delegierte Listener.
 */
(function () {
    const liste = document.getElementById('doc-liste');
    const werkzeuge = document.getElementById('doc-liste-werkzeuge');
    if (!liste) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const zeilen = () => [...liste.querySelectorAll('[data-doc-row]')];
    const sichtbar = () => zeilen().filter((z) => !z.hidden);
    const filterWert = (name) => werkzeuge?.querySelector('[data-doc-filter="' + name + '"]')?.value || '';

    function filtern() {
        const kat = filterWert('kategorie');
        const von = filterWert('von');
        const bis = filterWert('bis');
        const vertrag = filterWert('vertrag');
        const status = filterWert('status');
        const suche = filterWert('suche').trim().toLowerCase();
        zeilen().forEach((z) => {
            const d = z.dataset;
            const passt = (!kat || d.kategorie === kat)
                && (!von || d.datum >= von)
                && (!bis || d.datum <= bis)
                && (!vertrag || d.vertrag === vertrag)
                && (!status || d.status.split(' ').includes(status))
                && (!suche || d.name.includes(suche));
            z.hidden = !passt;
            // Ausgeblendete Zeilen nie "heimlich" mitloeschen.
            if (!passt) z.querySelector('[data-doc-select]').checked = false;
        });
        aktualisieren();
    }

    function aktualisieren() {
        const alle = zeilen();
        const sicht = sichtbar();
        const gewaehlt = sicht.filter((z) => z.querySelector('[data-doc-select]').checked);

        if (werkzeuge) {
            const alleBox = werkzeuge.querySelector('[data-doc-select-all]');
            alleBox.checked = sicht.length > 0 && gewaehlt.length === sicht.length;
            alleBox.indeterminate = gewaehlt.length > 0 && gewaehlt.length < sicht.length;
            alleBox.disabled = sicht.length === 0;
            werkzeuge.querySelector('[data-doc-sichtbar]').textContent =
                sicht.length === alle.length ? '(' + alle.length + ')' : '(' + sicht.length + ' von ' + alle.length + ')';
            werkzeuge.querySelector('[data-doc-auswahl-text]').textContent =
                gewaehlt.length ? gewaehlt.length + ' ausgewählt' : '';
            werkzeuge.querySelector('[data-doc-bulk-delete]').disabled = gewaehlt.length === 0;
        }
        liste.querySelector('[data-doc-leer-filter]').hidden = !(alle.length > 0 && sicht.length === 0);
        liste.querySelector('[data-doc-leer-alle]').hidden = !(alle.length === 0 && werkzeuge);
        const zaehler = document.getElementById('doc-tab-count');
        if (zaehler) zaehler.textContent = String(alle.length);
    }

    function meldung(text, art) {
        const el = document.createElement('div');
        el.setAttribute('role', 'status');
        el.textContent = text;
        el.style.cssText = 'margin:8px 0;padding:9px 12px;border-radius:8px;font-size:13px;'
            + (art === 'fehler' ? 'background:#FBE9E9;color:#B3261E;' : 'background:var(--emerald-soft);color:var(--emerald-deep);');
        liste.parentNode.insertBefore(el, werkzeuge || liste);
        setTimeout(() => el.remove(), 5000);
    }

    function zeilenEntfernen(ids) {
        ids.forEach((id) => liste.querySelector('[data-doc-row="' + CSS.escape(String(id)) + '"]')?.remove());
        aktualisieren();
    }

    async function senden(url, body) {
        const antwort = await fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body,
            credentials: 'same-origin',
        });
        if (!antwort.ok) throw new Error('HTTP ' + antwort.status);
        return antwort.json();
    }

    // Einzel-Loeschen (Muelleimer je Zeile)
    liste.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-doc-delete]');
        if (!form) return;
        event.preventDefault();
        if (!confirm(form.getAttribute('data-doc-delete-frage') || 'Dokument wirklich löschen?')) return;
        const knopf = form.querySelector('button[type="submit"]');
        if (knopf) knopf.disabled = true;
        try {
            const daten = await senden(form.action, new FormData(form));
            zeilenEntfernen(daten.ids || [form.getAttribute('data-doc-delete')]);
            meldung('Dokument gelöscht.');
        } catch (e) {
            if (knopf) knopf.disabled = false;
            meldung('Löschen fehlgeschlagen. Bitte Seite neu laden und erneut versuchen.', 'fehler');
        }
    });

    liste.addEventListener('change', (event) => {
        if (event.target.matches('[data-doc-select]')) aktualisieren();
    });

    if (werkzeuge) {
        werkzeuge.addEventListener('input', (event) => {
            if (event.target.matches('[data-doc-filter]')) filtern();
        });
        werkzeuge.addEventListener('change', (event) => {
            if (event.target.matches('[data-doc-filter]')) filtern();
            if (event.target.matches('[data-doc-select-all]')) {
                const an = event.target.checked;
                sichtbar().forEach((z) => { z.querySelector('[data-doc-select]').checked = an; });
                aktualisieren();
            }
        });
        werkzeuge.addEventListener('click', async (event) => {
            if (event.target.closest('[data-doc-filter-reset]')) {
                werkzeuge.querySelectorAll('[data-doc-filter]').forEach((f) => { f.value = ''; });
                filtern();
                return;
            }
            const knopf = event.target.closest('[data-doc-bulk-delete]');
            if (!knopf) return;
            const ids = sichtbar()
                .map((z) => z.querySelector('[data-doc-select]'))
                .filter((c) => c.checked)
                .map((c) => c.value);
            if (!ids.length) return;
            if (ids.length > 100) { meldung('Höchstens 100 Dokumente auf einmal löschen.', 'fehler'); return; }
            if (!confirm(ids.length + ' Dokument(e) endgültig löschen? Das kann nicht rückgängig gemacht werden.')) return;
            knopf.disabled = true;
            const body = new FormData();
            ids.forEach((id) => body.append('document_ids[]', id));
            try {
                const daten = await senden(werkzeuge.getAttribute('data-bulk-url'), body);
                zeilenEntfernen(daten.ids || []);
                meldung(daten.deleted + ' Dokument(e) gelöscht.'
                    + (daten.skipped ? ' ' + daten.skipped + ' übersprungen.' : ''), daten.skipped ? 'fehler' : undefined);
            } catch (e) {
                meldung('Löschen fehlgeschlagen. Bitte Seite neu laden und erneut versuchen.', 'fehler');
                aktualisieren();
            }
        });
    }

    aktualisieren();
})();
</script>

{{-- Modal: Dokument anfordern (Priorität 7) --}}
<div class="d24-modal" id="request-doc-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:100;align-items:center;justify-content:center;">
    <div class="d24-modal-box" style="background:#fff;border-radius:14px;padding:28px;width:440px;max-width:92vw;position:relative;">
        <button data-h-click="d23d5db945" class="modal-close">✕</button>
        <div style="font-size:17px;font-weight:700;margin-bottom:6px;">Dokument anfordern</div>
        <div style="font-size:13px;color:var(--ink-soft);margin-bottom:16px;">Der Kunde wird per E-Mail informiert und kann direkt im Portal hochladen.</div>
        <form method="POST" action="{{ route('admin.document_requests.store', $customer->id) }}">
            @csrf
            <div style="display:grid;gap:12px;">
                <div>
                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:4px;">Welches Dokument? *</label>
                    <input type="text" name="title" required maxlength="255" placeholder="z. B. Kopie des Personalausweises" style="width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:8px;" aria-label="Welches Dokument?">
                </div>
                <div>
                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:4px;">Hinweis für den Kunden</label>
                    <textarea name="description" rows="2" maxlength="2000" style="width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:8px;" aria-label="Hinweis für den Kunden"></textarea>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <label style="font-size:13px;font-weight:600;display:block;margin-bottom:4px;">Frist</label>
                        <input type="date" name="deadline" min="{{ now()->format('Y-m-d') }}" style="width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:8px;" aria-label="Frist">
                    </div>
                    <div>
                        <label style="font-size:13px;font-weight:600;display:block;margin-bottom:4px;">Betrifft Vertrag</label>
                        <select name="contract_id" style="width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:8px;" aria-label="Betrifft Vertrag">
                            <option value="">— keiner —</option>
                            @foreach($customer->contracts as $ct)
                            <option value="{{ $ct->id }}">{{ $ct->contract_number }} ({{ $ct->insurer }}@if($ct->isHistoric()) · beendet @endif @if($ct->isExternal()) · 📁 Fremdvertrag – kein Mandat @endif)</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px;">
                <button type="button" class="btn btn-ghost" data-h-click="d23d5db945">Abbrechen</button>
                <button type="submit" class="btn btn-emerald">Anfordern & Kunde informieren</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Dokument bearbeiten (Vertragszuordnung, Kategorie, Sichtbarkeit, Priorität, Name) --}}
<div class="d24-modal" id="doc-edit-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center;padding:20px;">
    <div class="d24-modal-box" style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:480px;position:relative;">
        <button data-h-click="d8a6407304" class="modal-close">✕</button>
        <div style="font-size:18px;font-weight:700;margin-bottom:20px;">Dokument bearbeiten</div>
        <form method="POST" id="doc-edit-form" action="">
            @csrf @method('PUT')
            <div class="field"><label>Dateiname</label><input type="text" name="file_name" id="doc-edit-name" maxlength="255" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Dateiname"></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="field"><label>Kategorie</label>
                    <select name="category" id="doc-edit-category" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Kategorie">
                        @foreach(\App\Models\Document::CATEGORIES as $ckey => $clabel)
                        <option value="{{ $ckey }}">{{ $clabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field"><label>Sichtbarkeit</label>
                    <select name="visibility" id="doc-edit-visibility" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Sichtbarkeit">
                        <option value="customer">👤 Kundensichtbar</option>
                        <option value="internal">🔒 Nur intern</option>
                    </select>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="field"><label>Priorität</label>
                    <select name="color" id="doc-edit-color" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Priorität">
                        <option value="green">🟢 Normal</option>
                        <option value="yellow">🟡 Wichtig</option>
                        <option value="red">🔴 Dringend</option>
                    </select>
                </div>
                <div class="field"><label>Zu Vertrag zuordnen</label>
                    <select name="contract_id" id="doc-edit-contract" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Zu Vertrag zuordnen">
                        <option value="">— kein Vertrag —</option>
                        {{-- Alle Vertraege waehlbar (auch beendete - Post kommt
                             auch zu Altvertraegen), beendete aber gekennzeichnet. --}}
                        @foreach($customer->contracts as $ct)
                        <option value="{{ $ct->id }}">{{ $ct->typeIcon() }} {{ $ct->insurer }}@if($ct->contract_number) · {{ $ct->contract_number }}@endif @if($ct->isHistoric()) · beendet @elseif($ct->isPendingStatus()) · in Bearbeitung @endif @if($ct->isExternal()) · 📁 Fremdvertrag @endif</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px;">
                <button type="button" class="btn btn-ghost" data-h-click="d8a6407304">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>
</div>
<script @cspNonce>
function openDocEditFromBtn(btn) {
    openDocEdit(btn.dataset.docId, btn.dataset.docName, btn.dataset.docCategory, btn.dataset.docVisibility, btn.dataset.docColor, btn.dataset.docContract);
}
function openDocEdit(id, name, category, visibility, color, contractId) {
    document.getElementById('doc-edit-form').action = '/admin/documents/' + id;
    document.getElementById('doc-edit-name').value = name || '';
    document.getElementById('doc-edit-category').value = category || 'other';
    document.getElementById('doc-edit-visibility').value = visibility || 'customer';
    document.getElementById('doc-edit-color').value = color || 'green';
    document.getElementById('doc-edit-contract').value = contractId || '';
    document.getElementById('doc-edit-modal').style.display = 'flex';
}
</script>

{{-- Dokument-Vorschau (Schnellvorschau beim Ueberfahren, grosses Fenster bei Klick) --}}
@include('partials.doc_preview')
@endsection

{{-- Ereignis-Handler dieser Vorlage (Audit SEC-4): frueher
     onclick="…"-Attribute. Ein Attribut kann keinen CSP-Nonce
     tragen; dieses <script @cspNonce> kann es. Verdrahtet wird ueber
     data-h-<ereignis> in resources/js/ui.js. --}}
@pushOnce('cspScripts')
<script @cspNonce>
window.__h = window.__h || {};
window.__h["2e6547eb33"] = function (event) { openMessagesTab() };
window.__h["1ad1ce2c1c"] = function (event) { return confirm('Portal wirklich zurücksetzen? Das Passwort wird neu gesetzt und die Einladung erneut versendet.'); };
window.__h["d2815a66b5"] = function (event) { showCustTab('tab-uebersicht',this) };
window.__h["bd7b7fc256"] = function (event) { showCustTab('tab-familie',this) };
window.__h["9e4bdc2fb5"] = function (event) { showCustTab('tab-vertraege',this) };
window.__h["bced4692cd"] = function (event) { showCustTab('tab-dokumente',this) };
window.__h["4448baa374"] = function (event) { showCustTab('tab-tickets',this) };
window.__h["5e908ed579"] = function (event) { showCustTab('tab-kommunikation',this) };
window.__h["16a5892592"] = function (event) { showCustTab('tab-nachrichten',this) };
window.__h["91f0bd31dc"] = function (event) { showCustTab('tab-intern',this) };
window.__h["dbd72c2ee1"] = function (event) { showCustTab('tab-notizen',this) };
window.__h["8eed7ed30f"] = function (event) { showCustTab('tab-verlauf',this) };
window.__h["a721382507"] = function (event) { document.getElementById('cust-tab-familie').click() };
window.__h["fc4994b3a7"] = function (event) { document.getElementById('request-doc-modal').style.display='flex' };
window.__h["3af726e69b"] = function (event) { document.getElementById('smart-doc-modal').style.display='flex' };
window.__h["8cde53335d"] = function (event) { document.getElementById('add-doc-modal').style.display='flex' };
window.__h["doc-neu-analyse"] = function (event) { smartReanalyze(this.dataset.doc, this) };
window.__h["165ce16963"] = function (event) { openDocEditFromBtn(this) };
window.__h["7020c6975c"] = function (event) { this.form.submit() };
window.__h["2a1a3b4648"] = function (event) { filterContracts() };
window.__h["64ebdc94d3"] = function (event) { applyMsgTemplate(this.value) };
window.__h["433a66b886"] = function (event) { return confirm('Nachricht wirklich löschen?'); };
window.__h["ebfbbe8505"] = function (event) { document.getElementById('add-note-modal').style.display='flex' };
window.__h["4154b9bc38"] = function (event) { return confirm('Notiz wirklich löschen?'); };
window.__h["3581a2b096"] = function (event) { document.getElementById('add-note-modal').style.display='none' };
window.__h["18823f210f"] = function (event) { document.getElementById('smart-doc-modal').style.display='none' };
window.__h["4d5e9a4c85"] = function (event) { document.getElementById('add-doc-modal').style.display='none' };
window.__h["d23d5db945"] = function (event) { document.getElementById('request-doc-modal').style.display='none' };
window.__h["d8a6407304"] = function (event) { document.getElementById('doc-edit-modal').style.display='none' };
</script>
@endPushOnce

{{-- Ereignis-Handler mit veraenderlichem Wert (Audit SEC-4):
     der Wert steht in data-a0, der Code ist fuer alle Zeilen
     derselbe. --}}
@pushOnce('cspScripts')
<script @cspNonce>
window.__h = window.__h || {};
window.__h["a1bc6ea58c"] = function (event) { openContractType(this.dataset.a0) };
</script>
@endPushOnce

{{-- Sparten-Kachel per Tastatur oeffnen (Audit SEC-4) --}}
@pushOnce('cspScripts')
<script @cspNonce>
window.__h = window.__h || {};
window.__h["sparte-taste"] = function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openContractType(this.dataset.a0); } };
</script>
@endPushOnce
