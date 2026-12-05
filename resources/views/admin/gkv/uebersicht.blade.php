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
        <a href="{{ route('admin.gkv.create') }}" class="btn btn-primary">+ Neuen Kunden anlegen / Antrag</a>
    @endcan
</div>
@include('admin.gkv._nav')

<div class="kpi-raster">
    <x-admin.kpi label="Offene Anträge" :wert="$kennzahlen['offen']" symbol="contract" :href="route('admin.gkv.index')" />
    <x-admin.kpi label="In Prüfung" :wert="$kennzahlen['pruefung']" symbol="clock" ton="info" :href="route('admin.gkv.index', ['status' => 'in_pruefung'])" />
    <x-admin.kpi label="Versendet – Antwort offen" :wert="$kennzahlen['versendet']" symbol="inbox" :href="route('admin.gkv.index', ['status' => 'versendet'])" />
    <x-admin.kpi label="Versand fehlgeschlagen" :wert="$kennzahlen['fehler']" symbol="alert" ton="warn" :href="route('admin.gkv.index', ['status' => 'versand_fehlgeschlagen'])" />
    <x-admin.kpi label="Bestätigt / abgeschlossen" :wert="$kennzahlen['bestaetigt']" symbol="task" ton="gold" />
    @if(\App\Services\Gkv\GkvKundenerfassungService::darfZuordnungSehen(auth()->user()))
        <x-admin.kpi label="Kundenzuordnung offen" :wert="\App\Services\Gkv\GkvKundenerfassungService::offenePruefungen()" symbol="alert" ton="warn" :href="route('admin.gkv.zuordnungen')" />
    @endif
</div>

@if($verwaltung !== [])
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;align-items:start;margin-top:16px;">
    @isset($verwaltung['nichtBereit'])
        <div class="card">
            <h3 style="margin-top:0;">Krankenkassen ({{ $verwaltung['kassenAktiv'] }} von {{ $verwaltung['kassenGesamt'] }} aktiv)</h3>
            @forelse($verwaltung['nichtBereit'] as $x)
                <div style="padding:6px 0;border-bottom:1px solid var(--line);">
                    <a href="{{ route('admin.gkv.kasse.show', $x['kasse']->id) }}" style="font-weight:600;">{{ $x['kasse']->name }}</a>
                    @if($x['kasse']->aktiv)<span class="badge badge-danger">aktiv, aber unvollständig</span>@endif
                    <ul class="muted" style="font-size:12px;margin:4px 0 0;padding-inline-start:18px;">@foreach($x['maengel'] as $p)<li>{{ $p }}</li>@endforeach</ul>
                </div>
            @empty
                <p class="muted" style="margin:0;">Alle Kassen sind vollständig eingerichtet.</p>
            @endforelse
        </div>
    @endisset
    <div class="card">
        <h3 style="margin-top:0;">Zu erledigen</h3>
        <table class="table">
            @isset($verwaltung['ungetestet'])
                <tr><td>Formularfassungen ohne bestandenen Test</td><td><a href="{{ route('admin.gkv.formulare') }}">{{ $verwaltung['ungetestet'] }}</a></td></tr>
            @endisset
            @isset($verwaltung['postfachOffen'])
                <tr><td>Postfach: nicht zugeordnete Mails</td><td><a href="{{ route('admin.gkv.postfach') }}">{{ $verwaltung['postfachOffen'] }}</a></td></tr>
            @endisset
            @isset($verwaltung['alarme'])
                <tr><td>Offene Sicherheitsalarme</td><td><a href="{{ route('admin.gkv.sicherheit') }}">{{ $verwaltung['alarme'] }}</a></td></tr>
            @endisset
        </table>
    </div>
</div>

@isset($verwaltung['jeKasse'])
    <div class="card" style="overflow-x:auto;">
        <h3 style="margin-top:0;">Anträge je Kasse und Status</h3>
        @php($status = \App\Models\Gkv\GkvAntrag::STATUS)
        <table class="table">
            <thead><tr><th>Kasse</th>@foreach($status as $s)<th style="font-size:11px;">{{ $s }}</th>@endforeach</tr></thead>
            @forelse($verwaltung['jeKasse'] as $kid => $zeilen)
                @php($z = $zeilen->pluck('anzahl', 'status'))
                <tr><td>{{ $verwaltung['kassenNamen'][$kid] ?? '–' }}</td>@foreach($status as $s)<td>{{ $z[$s] ?? '' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($status) + 1 }}" class="muted">Noch keine Anträge.</td></tr>
            @endforelse
        </table>
    </div>
@endisset
@endif

<div class="card" style="margin-top:16px;">
    <h3 style="margin-top:0;">Neueste Anträge</h3>
    <table class="table">
        <thead><tr><th>Vorgang</th><th>Kunde</th><th>Kasse</th><th>Status</th><th>Angelegt</th></tr></thead>
        @forelse($neueste as $a)
            <tr data-row-nav="{{ route('admin.gkv.show', $a->uuid) }}">
                <td><a href="{{ route('admin.gkv.show', $a->uuid) }}" style="font-weight:600;">{{ $a->vorgangsnummer }}</a></td>
                <td>{{ $a->customer?->user?->name }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td><span class="badge">{{ $a->status }}</span></td>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Keine Anträge.</td></tr>
        @endforelse
    </table>
</div>
@endsection
