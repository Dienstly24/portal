@extends('layouts.admin')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div>
        <h1 class="page-title">Krankenkassen</h1>
        <div class="page-sub">Wählen Sie unter „Automatische Beschaffung" die Kassen aus, deren Stammdaten und Anträge Dienstly24 selbst holen soll. Für neue Anträge wählbar ist eine Kasse erst, wenn sie vollständig eingerichtet und aktiviert ist.</div>
    </div>
    @can('gkv.manage_companies')
        <a href="{{ route('admin.gkv.kassen.create') }}" class="btn btn-primary">+ Krankenkasse anlegen</a>
    @endcan
</div>
@include('admin.gkv._nav')

<form method="GET" action="{{ route('admin.gkv.kassen') }}" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
    <input class="eingabe eingabe-sm" type="search" name="q" value="{{ $suche }}" placeholder="Name oder Kurzname" maxlength="100" style="max-width:280px;">
    <select class="eingabe eingabe-sm" name="status">
        <option value="">Alle</option>
        <option value="aktiv" @selected($filter === 'aktiv')>Aktiv</option>
        <option value="inaktiv" @selected($filter === 'inaktiv')>Inaktiv</option>
        <option value="automatik" @selected($filter === 'automatik')>Automatische Beschaffung an</option>
    </select>
    <button class="btn btn-ghost btn-sm" type="submit">Filtern</button>
</form>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;">
@forelse($kassen as $k)
    @php($m = $maengel[$k->id] ?? [])
    <div class="card" style="margin:0;">
        <a href="{{ route('admin.gkv.kasse.show', $k->id) }}" style="display:flex;gap:12px;align-items:center;text-decoration:none;color:inherit;">
            @include('admin.gkv._kassen_logo', ['k' => $k, 'groesse' => 44])
            <div style="min-width:0;">
                <div style="font-weight:700;">{{ $k->name }}</div>
                <div class="muted" style="font-size:12px;">{{ $k->kurzname ?: '–' }} @if($k->ik_nummer)· IK {{ $k->ik_nummer }}@endif</div>
            </div>
        </a>
        @php($sch = collect($schritte[$k->id] ?? []))
        @php($pfl = $sch->where('pflicht', true))
        @php($erl = $pfl->where('zustand', 'erledigt')->count())
        @php($naechster = $sch->firstWhere('zustand', 'offen'))
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:12px;">
            @if($k->aktiv)
                <span class="badge badge-active">aktiv</span>
            @else
                <span class="badge badge-closed">inaktiv</span>
            @endif
            @if($m === [])
                <span class="badge badge-active">eingerichtet</span>
            @else
                <span class="badge badge-pending">{{ count($m) }} offen</span>
            @endif
            <span class="badge">Versand: {{ ['email' => 'E-Mail', 'portal' => 'Portal', 'post' => 'Post'][$k->versandweg] ?? $k->versandweg }}</span>
        </div>
        <div class="fortschritt" style="margin-top:10px;"><span style="width:{{ $pfl->count() ? round($erl / $pfl->count() * 100) : 0 }}%;"></span></div>
        <div class="muted" style="font-size:12px;margin-top:4px;">
            Einrichtung {{ $erl }} von {{ $pfl->count() }}
            @if($naechster) · als Nächstes: <strong>{{ $naechster['titel'] }}</strong>@endif
        </div>
        @if($m !== [])
            <ul class="muted" style="font-size:12px;margin:8px 0 0;padding-inline-start:18px;">
                @foreach($m as $punkt)<li>{{ $punkt }}</li>@endforeach
            </ul>
        @endif
        @include('admin.gkv._kasse_automatik_status', ['k' => $k, 'dok' => $dokumente[$k->id] ?? null])
    </div>
@empty
    <div class="card muted">Keine Krankenkasse gefunden.</div>
@endforelse
</div>
@endsection
