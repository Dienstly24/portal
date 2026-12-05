@extends('layouts.admin')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div>
        <h1 class="page-title">GKV-Anträge</h1>
        <div class="page-sub">Sie sehen nur Anträge, die Sie angelegt haben oder bearbeiten.</div>
    </div>
    <a href="{{ route('admin.gkv.create') }}" class="btn btn-primary">+ Neuen Kunden anlegen / Antrag</a>
</div>
@include('admin.gkv._nav')

<div class="tab-row" style="margin-bottom:12px;">
    <a href="{{ route('admin.gkv.index') }}" class="tab {{ $status === '' ? 'active' : '' }}">Alle</a>
    @foreach(\App\Models\Gkv\GkvAntrag::STATUS as $s)
        @if(($zaehler[$s] ?? 0) > 0)
            <a href="{{ route('admin.gkv.index', ['status' => $s]) }}" class="tab {{ $status === $s ? 'active' : '' }}">{{ $s }} ({{ $zaehler[$s] }})</a>
        @endif
    @endforeach
</div>

<div class="card">
    <table class="table">
        <thead><tr><th>Vorgang</th><th>Kunde</th><th>Kasse</th><th>Status</th><th>Bearbeiter</th><th>Angelegt</th></tr></thead>
        <tbody>
        @forelse($antraege as $a)
            <tr data-row-nav="{{ route('admin.gkv.show', $a->uuid) }}">
                <td><a href="{{ route('admin.gkv.show', $a->uuid) }}" style="font-weight:600;">{{ $a->vorgangsnummer }}</a></td>
                <td>{{ $a->kundenNameFuer(auth()->user()) }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td><span class="badge">{{ $a->status }}</span></td>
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
