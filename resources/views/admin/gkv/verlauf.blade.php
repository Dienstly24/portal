@extends('layouts.admin')
@section('content')
@php($bereiche = \App\Models\Gkv\GkvAenderung::BEREICHE)
<div class="page-header">
    <h1 class="page-title">Änderungsverlauf</h1>
    <div class="page-sub">Alle Änderungen an den GKV-Einstellungen aller Kassen – wer, wann, vorher und nachher, Grund. Einträge lassen sich nicht bearbeiten oder löschen.</div>
</div>
@include('admin.gkv._nav')

<div class="card">
    <div class="tab-row" style="margin-bottom:10px;">
        <a class="tab {{ $bereich === '' ? 'active' : '' }}" href="{{ route('admin.gkv.verlauf') }}">Alle</a>
        @foreach($bereiche as $b => $l)
            <a class="tab {{ $bereich === $b ? 'active' : '' }}" href="{{ route('admin.gkv.verlauf', ['bereich' => $b]) }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="scroll-x">
    <table class="table">
        <thead><tr><th>Zeitpunkt</th><th>Kasse</th><th>Von</th><th>Bereich</th><th>Aktion</th><th>Vorher</th><th>Nachher</th><th>Grund</th></tr></thead>
        @forelse($eintraege as $e)
            <tr>
                <td class="muted nowrap">{{ $e->created_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>@if($e->krankenkasse)<a href="{{ route('admin.gkv.kasse.show', [$e->krankenkasse->id, 'verlauf']) }}">{{ $e->krankenkasse->name }}</a>@else<span class="muted">allgemein</span>@endif</td>
                <td>{{ $e->user?->name ?? 'System' }}</td>
                <td>{{ $bereiche[$e->bereich] ?? $e->bereich }}</td>
                <td>{{ $e->aktion }}</td>
                <td><code style="font-size:11px;white-space:pre-wrap;">{{ $e->alt ? json_encode($e->alt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '–' }}</code></td>
                <td><code style="font-size:11px;white-space:pre-wrap;">{{ $e->neu ? json_encode($e->neu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '–' }}</code></td>
                <td>{{ $e->grund }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">Keine Einträge.</td></tr>
        @endforelse
    </table>
    </div>
    <div style="margin-top:10px;">{{ $eintraege->links() }}</div>
</div>
@endsection
