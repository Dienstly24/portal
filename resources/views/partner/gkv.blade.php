@extends('layouts.partner')
@section('content')
<h1 class="page-title">GKV-Anträge</h1>
<div class="page-sub">Mitgliedsanträge für Ihre Kunden einreichen und den Stand verfolgen.</div>

@if(session('error'))<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">{{ session('error') }}</div>@endif
@if($errors->any())<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card">
    <h3 style="margin-top:0;">Neuer Antrag</h3>
    @if($kunden->isEmpty() || $kassen->isEmpty())
        <p class="muted">Derzeit nicht möglich (keine Kunden oder keine aktive Kasse).</p>
    @else
    <form method="POST" action="{{ route('partner.gkv.store') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end;">
        @csrf
        <div class="field"><label>Kunde</label><select name="kunde_uuid" required>@foreach($kunden as $c)<option value="{{ $c->id }}">{{ $c->user?->name }} ({{ $c->customer_number }})</option>@endforeach</select></div>
        <div class="field"><label>Krankenkasse</label><select name="krankenkasse_uuid" required>@foreach($kassen as $k)<option value="{{ $k->uuid }}">{{ $k->name }}</option>@endforeach</select></div>
        <div class="field"><label>Gewünschter Beginn</label><input type="date" name="beginn_datum"></div>
        <div class="field"><label>Bemerkung</label><input type="text" name="bemerkung" maxlength="500"></div>
        <button class="btn btn-primary" type="submit">Einreichen</button>
    </form>
    @endif
</div>

<div class="card">
    <table>
        <thead><tr><th>Vorgang</th><th>Kunde</th><th>Kasse</th><th>Stand</th><th>Eingereicht</th></tr></thead>
        <tbody>
        @forelse($antraege as $a)
            <tr>
                <td style="font-weight:600;">{{ $a->vorgangsnummer }}</td>
                <td>{{ $a->customer?->user?->name }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td>{{ \App\Models\Gkv\GkvAntrag::PARTNER_STATUS[$a->status] ?? 'In Bearbeitung' }}</td>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;padding:24px;" class="muted">Noch keine Anträge.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
