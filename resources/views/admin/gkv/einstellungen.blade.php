@extends('layouts.admin')
@section('content')
<h1 class="page-title">GKV – Einstellungen</h1>
<div class="page-sub">Globale GKV-Rechte je Mitarbeiter. Grundrechte der Rolle gelten automatisch (grau). Admins dürfen alles. Jede Änderung steht im Änderungsverlauf.</div>
@include('admin.gkv._nav')

@forelse($mitarbeiter as $m)
    @php($eigene = $erteilt[$m->id] ?? [])
    @php($rolle = $standard[$m->role] ?? [])
    <div class="card">
        <form method="POST" action="{{ route('admin.gkv.einstellungen.speichern', $m->id) }}">
            @csrf
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;">
                <div><strong>{{ $m->name }}</strong> <span class="muted">{{ $m->email }} · {{ $m->role }}</span></div>
                <label style="display:flex;gap:6px;align-items:center;">Beschäftigung
                    <select class="eingabe eingabe-sm" name="beschaeftigungsart">
                        <option value="">–</option>
                        @foreach($arten as $a => $l)<option value="{{ $a }}" @selected($m->beschaeftigungsart === $a)>{{ $l }}</option>@endforeach
                    </select>
                </label>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:6px 16px;margin:12px 0;">
                @foreach($rechte as $recht => $label)
                    @php($ausRolle = in_array($recht, $rolle, true))
                    <label style="display:flex;gap:8px;align-items:center;{{ $ausRolle ? 'opacity:.6;' : '' }}">
                        <input type="checkbox" name="rechte[]" value="{{ $recht }}" @checked($ausRolle || in_array($recht, $eigene, true)) @disabled($ausRolle)>
                        {{ $label }} @if($ausRolle)<span class="muted" style="font-size:11px;">(Rolle)</span>@endif
                    </label>
                @endforeach
            </div>
            <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
        </form>
    </div>
@empty
    <div class="card muted">Keine aktiven Mitarbeiter.</div>
@endforelse
@endsection
