@extends('layouts.admin')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div>
        <h1 class="page-title">GKV – Übersicht</h1>
        <div class="page-sub">
            @if(auth()->user()->role === 'admin') Alle Anträge. @else Ihre Anträge (angelegt oder zur Bearbeitung zugewiesen). @endif
        </div>
    </div>
    @can('gkv.create_application')
        <a href="{{ route('admin.gkv.create') }}" class="btn btn-primary">+ Neuer Antrag</a>
    @endcan
</div>
@include('admin.gkv._nav')

<div class="kpi-raster">
    <x-admin.kpi label="Offene Anträge" :wert="$kennzahlen['offen']" symbol="contract" :href="route('admin.gkv.index', ['gruppe' => 'offen'])" />
    <x-admin.kpi label="In Prüfung" :wert="$kennzahlen['pruefung']" symbol="clock" ton="info" :href="route('admin.gkv.index', ['status' => 'in_pruefung'])" />
    <x-admin.kpi label="Versendet – Antwort offen" :wert="$kennzahlen['versendet']" symbol="inbox" :href="route('admin.gkv.index', ['status' => 'versendet'])" />
    <x-admin.kpi label="Bestätigt / abgeschlossen" :wert="$kennzahlen['bestaetigt']" symbol="task" ton="gold" />
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px;align-items:start;">
    <div class="card" style="margin:0;">
        <h3 style="margin-top:0;">Handlungsbedarf</h3>
        @if($aufgaben === [])
            <p class="muted" style="margin:0;">Alles erledigt – gerade wartet keine Aufgabe auf Sie.</p>
        @else
            <ul class="aufgaben">
                @foreach($aufgaben as $t)
                    <li>
                        <a href="{{ $t['href'] }}" class="aufgabe aufgabe-{{ $t['ton'] }}">
                            <span class="aufgabe-zahl">{{ $t['anzahl'] }}</span>
                            <span class="aufgabe-inhalt">
                                <span class="aufgabe-titel">{{ $t['titel'] }}</span><br>
                                <span class="aufgabe-unter">{{ $t['unter'] }}</span>
                            </span>
                            <span class="aufgabe-pfeil" aria-hidden="true">›</span>
                        </a>
                        @if(! empty($t['liste']) && count($t['liste']) > 1)
                            <ul class="muted" style="font-size:12px;margin:-4px 0 8px;padding-inline-start:58px;">
                                @foreach($t['liste'] as $x)
                                    <li><a href="{{ route('admin.gkv.show', $x['uuid']) }}">{{ $x['vorgangsnummer'] }}</a> · {{ $x['kasse'] }}: {{ implode(', ', $x['fehlt']) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    @if($kassenEinrichtung !== null)
        <div class="card" style="margin:0;">
            <h3 style="margin-top:0;">Krankenkassen ({{ $kassenEinrichtung['aktiv'] }} von {{ $kassenEinrichtung['gesamt'] }} aktiv)</h3>
            @forelse($kassenEinrichtung['offen'] as $x)
                @php($n = $x['naechster'])
                <div style="display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--line);">
                    @include('admin.gkv._kassen_logo', ['k' => $x['kasse'], 'groesse' => 32])
                    <div style="flex:1;min-width:0;">
                        <a href="{{ route('admin.gkv.kasse.show', $x['kasse']->id) }}" style="font-weight:600;">{{ $x['kasse']->name }}</a>
                        @if($x['kasse']->aktiv && $x['unvollstaendig'])<span class="badge badge-danger">aktiv, aber unvollständig</span>@endif
                        <div class="fortschritt" style="margin:5px 0 3px;"><span style="width:{{ $x['gesamt'] ? round($x['erledigt'] / $x['gesamt'] * 100) : 0 }}%;"></span></div>
                        <div class="muted" style="font-size:12px;">{{ $x['erledigt'] }} von {{ $x['gesamt'] }} Schritten · als Nächstes: {{ $n['titel'] }}</div>
                    </div>
                    <a class="btn btn-ghost btn-sm" href="{{ $n['tab'] ? route('admin.gkv.kasse.show', [$x['kasse']->id, $n['tab']]).($n['anker'] ? '#'.$n['anker'] : '') : route('admin.gkv.kasse.show', $x['kasse']->id).'#'.$n['anker'] }}">Einrichtung fortsetzen</a>
                </div>
            @empty
                <p class="muted" style="margin:0;">Alle Kassen sind vollständig eingerichtet.</p>
            @endforelse
        </div>
    @endif
</div>

<div class="card scroll-x" style="margin-top:16px;">
    <h3 style="margin-top:0;">Neueste Anträge</h3>
    <table class="table">
        <thead><tr><th>Vorgang</th><th>Kunde</th><th>Kasse</th><th>Status</th><th>Angelegt</th></tr></thead>
        @forelse($neueste as $a)
            <tr data-row-nav="{{ route('admin.gkv.show', $a->uuid) }}">
                <td><a href="{{ route('admin.gkv.show', $a->uuid) }}" style="font-weight:600;">{{ $a->vorgangsnummer }}</a></td>
                {{-- Ohne Akteneinsicht nur der ERFASSTE Name (nie der Name aus dem Kundenstamm) --}}
                <td>{{ $a->kundenNameFuer(auth()->user()) }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td><span class="badge {{ \App\Models\Gkv\GkvAntrag::STATUS_BADGE[$a->status] ?? '' }}">{{ \App\Models\Gkv\GkvAntrag::statusText($a->status) }}</span></td>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Keine Anträge.</td></tr>
        @endforelse
    </table>
</div>

@isset($verwaltung['jeKasse'])
    <details class="card aufklapp scroll-x">
        <summary>Anträge je Kasse und Status</summary>
        @php($status = \App\Models\Gkv\GkvAntrag::STATUS)
        <table class="table" style="margin-top:10px;">
            <thead><tr><th>Kasse</th>@foreach($status as $s)<th style="font-size:11px;">{{ \App\Models\Gkv\GkvAntrag::statusText($s) }}</th>@endforeach</tr></thead>
            @forelse($verwaltung['jeKasse'] as $kid => $zeilen)
                @php($z = $zeilen->pluck('anzahl', 'status'))
                <tr><td>{{ $verwaltung['kassenNamen'][$kid] ?? '–' }}</td>@foreach($status as $s)<td>{{ $z[$s] ?? '' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($status) + 1 }}" class="muted">Noch keine Anträge.</td></tr>
            @endforelse
        </table>
    </details>
@endisset
@endsection
