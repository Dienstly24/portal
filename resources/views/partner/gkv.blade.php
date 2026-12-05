@extends('layouts.partner')
@section('content')
<h1 class="page-title">GKV-Anträge</h1>
<div class="page-sub">Mitgliedsanträge für Ihre Kunden einreichen und den Stand verfolgen.</div>

@if(session('warning'))<div class="card" role="alert" style="background:#FFF4DE;color:#7A5200;">{{ session('warning') }}</div>@endif
@if(session('error'))<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">{{ session('error') }}</div>@endif
@if($errors->any())<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

@if($kassen->isEmpty())
    <div class="card muted">Derzeit ist keine Krankenkasse freigeschaltet.</div>
@else
@if($kunden->isNotEmpty())
<div class="card">
    <h3 style="margin-top:0;">Antrag für einen Ihrer Kunden</h3>
    <form method="POST" action="{{ route('partner.gkv.store') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end;">
        @csrf
        <div class="field"><label>Kunde</label><select name="kunde_uuid" required>@foreach($kunden as $c)<option value="{{ $c->id }}">{{ $c->user?->name }} ({{ $c->customer_number }})</option>@endforeach</select></div>
        <div class="field"><label>Krankenkasse</label><select name="krankenkasse_uuid" required>@foreach($kassen as $k)<option value="{{ $k->uuid }}">{{ $k->name }}</option>@endforeach</select></div>
        <div class="field"><label>Gewünschter Beginn</label><input type="date" name="beginn_datum"></div>
        <div class="field"><label>Bemerkung</label><input type="text" name="bemerkung" maxlength="500"></div>
        <button class="btn btn-primary" type="submit">Einreichen</button>
    </form>
</div>
@endif

@if(session('duplikate'))
<div class="card" style="border-left:4px solid var(--status-warning);">
    <h3 style="margin-top:0;">Möglicher Doppel-Eintrag unter Ihren Kunden</h3>
    <p class="muted" style="font-size:13px;">Diese Person ähnelt einem Ihrer Kunden. Wählen Sie ihn oben aus – oder bestätigen Sie unten, dass es eine andere Person ist.</p>
    <ul>@foreach(session('duplikate') as $d)<li>{{ $d['name'] }} ({{ $d['nummer'] }})</li>@endforeach</ul>
</div>
@endif

<div class="card">
    <h3 style="margin-top:0;">Neue Person erfassen</h3>
    <p class="muted" style="font-size:12px;">Dienstly24 prüft die Angaben und Unterlagen vor dem Versand an die Kasse. Nichts wird automatisch versendet.</p>
    <form method="POST" action="{{ route('partner.gkv.erfassen') }}">
        @csrf
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
            <div class="field"><label>Krankenkasse *</label><select name="krankenkasse_uuid" required>@foreach($kassen as $k)<option value="{{ $k->uuid }}" @selected(old('krankenkasse_uuid') === $k->uuid)>{{ $k->name }}</option>@endforeach</select></div>
            <div class="field"><label>Gewünschter Beginn</label><input type="date" name="beginn_datum" value="{{ old('beginn_datum') }}"></div>
        </div>
        @include('admin.gkv._person_felder', ['person' => [], 'familie' => []])
        @if(session('duplikate'))
            <div style="background:var(--surface-soft);padding:10px;margin:10px 0;border-radius:8px;">
                <label><input type="checkbox" name="andere_person" value="1"> Ich habe geprüft: es ist eine <strong>andere Person</strong>.</label>
                <div class="field" style="margin-top:6px;"><label>Begründung *</label><input type="text" name="andere_person_grund" maxlength="2000" value="{{ old('andere_person_grund') }}"></div>
            </div>
        @endif
        <button class="btn btn-primary" type="submit" style="margin-top:10px;">Antrag anlegen</button>
    </form>
</div>
@endif

<div class="card">
    <table>
        <thead><tr><th>Vorgang</th><th>Person</th><th>Kasse</th><th>Stand</th><th>Eingereicht</th></tr></thead>
        <tbody>
        @forelse($antraege as $a)
            <tr>
                <td style="font-weight:600;"><a href="{{ route('partner.gkv.show', $a->uuid) }}">{{ $a->vorgangsnummer }}</a></td>
                <td>{{ $a->kundenNameFuer(auth()->user()) }}</td>
                <td>{{ $a->krankenkasse?->name }}</td>
                <td>{{ \App\Models\Gkv\GkvAntrag::PARTNER_STATUS[$a->status] ?? 'In Bearbeitung' }}</td>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;padding:24px;" class="muted">Noch keine Anträge.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $antraege->links() }}
</div>
@endsection
