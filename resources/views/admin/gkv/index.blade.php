@extends('layouts.admin')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div>
        <h1 class="page-title">Kunden &amp; Anträge</h1>
        <div class="page-sub">@if(auth()->user()->role === 'admin') Alle GKV-Anträge. @else Anträge, die Sie angelegt haben oder bearbeiten. @endif</div>
    </div>
    @can('gkv.create_application')
        <a href="{{ route('admin.gkv.create') }}" class="btn btn-primary">+ Neuer Antrag</a>
    @endcan
</div>
@include('admin.gkv._nav')

@php($gesamt = collect($zaehler))
<div class="tab-row" style="margin-bottom:12px;">
    <a href="{{ route('admin.gkv.index') }}" class="tab {{ $status === '' && $gruppe === '' ? 'active' : '' }}">Alle</a>
    @foreach(\App\Models\Gkv\GkvAntrag::GRUPPEN as $g => $liste)
        @php($n = $gesamt->only($liste)->sum())
        @if($n > 0)
            <a href="{{ route('admin.gkv.index', ['gruppe' => $g]) }}" class="tab {{ $status === '' && $gruppe === $g ? 'active' : '' }}">{{ \App\Models\Gkv\GkvAntrag::GRUPPEN_TEXT[$g] }} ({{ $n }})</a>
        @endif
    @endforeach
</div>
<form method="GET" action="{{ route('admin.gkv.index') }}" style="display:flex;gap:8px;align-items:center;margin-bottom:12px;flex-wrap:wrap;">
    <label class="muted" for="gkv-status" style="font-size:12px;">Genauer Status</label>
    <select id="gkv-status" class="eingabe eingabe-sm" name="status" style="max-width:260px;">
        <option value="">– alle –</option>
        @foreach(\App\Models\Gkv\GkvAntrag::STATUS as $s)
            @if(($zaehler[$s] ?? 0) > 0 || $status === $s)
                <option value="{{ $s }}" @selected($status === $s)>{{ \App\Models\Gkv\GkvAntrag::statusText($s) }} ({{ $zaehler[$s] ?? 0 }})</option>
            @endif
        @endforeach
    </select>
    <button class="btn btn-ghost btn-sm" type="submit">Anzeigen</button>
</form>

<div class="card scroll-x">
    <table class="table">
        <thead><tr><th>Vorgang</th><th>Kunde</th><th>Kasse</th><th>Status</th><th>Bearbeiter</th><th>Angelegt</th></tr></thead>
        <tbody>
        @forelse($antraege as $a)
            <tr data-row-nav="{{ route('admin.gkv.show', $a->uuid) }}">
                <td><a href="{{ route('admin.gkv.show', $a->uuid) }}" style="font-weight:600;">{{ $a->vorgangsnummer }}</a></td>
                <td>{{ $a->kundenNameFuer(auth()->user()) }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td><span class="badge {{ \App\Models\Gkv\GkvAntrag::STATUS_BADGE[$a->status] ?? '' }}">{{ \App\Models\Gkv\GkvAntrag::statusText($a->status) }}</span></td>
                <td class="muted">{{ $a->bearbeiter?->name ?? '–' }}</td>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align:center;padding:24px;" class="muted">Keine Anträge.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div style="margin-top:12px;">{{ $antraege->links() }}</div>
@endsection
