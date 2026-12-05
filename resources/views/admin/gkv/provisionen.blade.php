@extends('layouts.admin')
@section('content')
<h1 class="page-title">GKV-Provisionen</h1>
<div class="page-sub">Abrechnungen der Kassen einlesen. Das System schlägt Zuordnungen vor – jede Zeile bestätigt ein Mensch. Ein Name allein ist nie ein Treffer.</div>
@include('admin.gkv._nav')
<div class="card" style="max-width:760px;">
    <form method="POST" action="{{ route('admin.gkv.provisionen.import') }}" enctype="multipart/form-data" style="display:grid;grid-template-columns:2fr 1fr 2fr auto;gap:8px;align-items:end;">
        @csrf
        <div class="field"><label>Kasse</label><select name="krankenkasse_id">@foreach($kassen as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach</select></div>
        <div class="field"><label>Monat</label><input type="month" name="monat" required value="{{ old('monat', now()->subMonth()->format('Y-m')) }}"></div>
        <div class="field"><label>Datei (CSV oder PDF)</label><input type="file" name="datei" required accept=".csv,.txt,.pdf"></div>
        <button class="btn btn-primary btn-sm" type="submit">Einlesen</button>
    </form>
</div>
<div class="card">
    <table class="table">
        <thead><tr><th>Import</th><th>Kasse</th><th>Monat</th><th>Zeilen</th><th>Offen</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($importe as $i)
            <tr data-row-nav="{{ route('admin.gkv.provisionen.show', $i->id) }}">
                <td><a href="{{ route('admin.gkv.provisionen.show', $i->id) }}">#{{ $i->id }}</a> <span class="muted">{{ $i->created_at?->lokal()->format('d.m.Y H:i') }}</span></td>
                <td>{{ $i->krankenkasse?->name }}</td>
                <td>{{ $i->monat }}</td>
                <td>{{ $i->anzahl_zeilen }}</td>
                <td>{{ $i->offen_count }}</td>
                <td>{{ $i->status }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted" style="text-align:center;padding:18px;">Noch keine Importe.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
