@extends('layouts.admin')
@section('content')
@php
    $naechster = collect($schritte)->firstWhere('zustand', 'offen');
    $pflicht = collect($schritte)->where('pflicht', true);
    $erledigt = $pflicht->where('zustand', 'erledigt')->count();
    $schrittZiel = fn (array $s) => $s['tab'] !== null
        ? route('admin.gkv.kasse.show', [$kasse->id, $s['tab']]).($s['anker'] ? '#'.$s['anker'] : '')
        : '#'.$s['anker'];
    $fertig = $naechster === null;
@endphp
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div style="display:flex;gap:14px;align-items:center;">
        @include('admin.gkv._kassen_logo', ['k' => $kasse, 'groesse' => 52])
        <div>
            <h1 class="page-title" style="margin:0;">{{ $kasse->name }}</h1>
            <div class="page-sub">
                @if($kasse->aktiv)<span class="badge badge-active">aktiv</span>@else<span class="badge badge-closed">inaktiv</span>@endif
                @if($maengel === [])<span class="badge badge-active">vollständig eingerichtet</span>@else<span class="badge badge-pending">{{ count($maengel) }} Punkte offen</span>@endif
            </div>
        </div>
    </div>
    @if($darfEinrichten && $naechster && $naechster['nr'] !== 6)
        <a href="{{ $schrittZiel($naechster) }}" class="btn btn-primary">Einrichtung fortsetzen: {{ $naechster['titel'] }}</a>
    @endif
</div>
@include('admin.gkv._nav')

{{-- Gefuehrte Einrichtung: dieselbe Pruefung wie beim Aktivieren (GkvKassenBereitschaft). --}}
<details class="card aufklapp" @if(! $fertig || ! $kasse->aktiv) open @endif>
    <summary>
        Einrichtung: {{ $erledigt }} von {{ $pflicht->count() }} Pflichtschritten erledigt
        @if($fertig && $kasse->aktiv)<span class="badge badge-active" style="margin-inline-start:6px;">abgeschlossen</span>@endif
    </summary>
    <div class="fortschritt" style="margin-top:10px;" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $pflicht->count() }}" aria-valuenow="{{ $erledigt }}">
        <span style="width:{{ $pflicht->count() > 0 ? round($erledigt / $pflicht->count() * 100) : 0 }}%;"></span>
    </div>
    <div class="schritte">
        @foreach($schritte as $s)
            <a href="{{ $schrittZiel($s) }}" class="schritt schritt-{{ $s['zustand'] }} {{ $naechster && $naechster['nr'] === $s['nr'] ? 'schritt-aktuell' : '' }}">
                <span class="schritt-kopf">
                    <span class="schritt-nr">@if($s['zustand'] === 'erledigt')✓@else{{ $s['nr'] }}@endif</span>
                    {{ $s['titel'] }}
                </span>
                <span>
                    @if($s['zustand'] === 'erledigt')<span class="badge badge-active">erledigt</span>
                    @elseif($s['zustand'] === 'optional')<span class="badge">optional</span>
                    @else<span class="badge badge-pending">offen</span>@endif
                </span>
                @foreach($s['fehlt'] as $text)<span class="schritt-text">{{ $text }}</span>@endforeach
                @foreach($s['hinweise'] as $text)<span class="schritt-text">{{ $text }}</span>@endforeach
            </a>
        @endforeach
    </div>
</details>

@can('gkv.manage_companies')
    <div class="card {{ $kasse->aktiv ? '' : ($maengel === [] ? '' : 'hinweis-warn') }}" id="aktivieren">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
            <div>
                <strong>Schritt 6 – Prüfen &amp; Aktivieren</strong>
                <div class="muted" style="font-size:12px;">
                    @if($kasse->aktiv)
                        Die Kasse ist für neue Anträge wählbar. Laufende Anträge bleiben beim Deaktivieren unverändert.
                    @elseif($maengel === [])
                        Alle Pflichtschritte sind erledigt – nach dem Aktivieren ist die Kasse für neue Anträge wählbar.
                    @else
                        {{ $schritte[6]['fehlt'][0] ?? 'Aktivieren ist erst möglich, wenn alle Pflichtschritte erledigt sind.' }} Was genau fehlt, steht oben bei den Schritten.
                    @endif
                </div>
            </div>
            @if(! $kasse->aktiv)
                <form method="POST" action="{{ route('admin.gkv.kasse.aktivieren', $kasse->id) }}">@csrf
                    <button class="btn btn-primary btn-sm" type="submit" @disabled($maengel !== [])>Kasse aktivieren</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.gkv.kasse.deaktivieren', $kasse->id) }}" style="display:flex;gap:6px;flex-wrap:wrap;">@csrf
                    <input class="eingabe eingabe-sm" type="text" name="grund" required maxlength="1000" placeholder="Grund der Deaktivierung">
                    <button class="btn btn-danger btn-sm" type="submit" data-confirm="{{ $kasse->name }} deaktivieren? Laufende Anträge bleiben unverändert.">Deaktivieren</button>
                </form>
            @endif
        </div>
    </div>
@endcan

<div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin:12px 0 16px;">
    <div class="tab-row" style="margin:0;">
        @foreach($reiter as $schluessel => $titel)
            <a href="{{ route('admin.gkv.kasse.show', [$kasse->id, $schluessel]) }}" class="tab {{ $tab === $schluessel ? 'active' : '' }}">{{ $titel }}</a>
        @endforeach
    </div>
    @if($erweitert !== [])
        <details class="bereich-mehr">
            <summary class="btn btn-ghost btn-sm">{{ isset($erweitert[$tab]) ? $erweitert[$tab] : 'Erweitert' }} ▾</summary>
            <div class="bereich-mehr-panel">
                @foreach($erweitert as $schluessel => $titel)
                    <a href="{{ route('admin.gkv.kasse.show', [$kasse->id, $schluessel]) }}" class="{{ $tab === $schluessel ? 'active' : '' }}">{{ $titel }}</a>
                @endforeach
            </div>
        </details>
    @endif
</div>
@if(isset($erweitert[$tab]))
    <h2 style="font-size:16px;margin:0 0 10px;">{{ $erweitert[$tab] }}</h2>
@endif

@include('admin.gkv.kasse.'.$tab)
@endsection
