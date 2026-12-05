@extends('layouts.admin')
@section('content')
<h1 class="page-title">Interne Kundenzuordnung</h1>
<div class="page-sub">Erkennt das System bei einer Erfassung eine bereits bekannte Person, erfährt der Erfasser davon nichts. Hier entscheiden berechtigte interne Mitarbeiter über unsichere Übereinstimmungen und die Zuständigkeit – nachvollziehbar und unveränderlich protokolliert.</div>
@include('admin.gkv._nav')
<div class="tab-row" style="margin-bottom:12px;">
    <a class="tab {{ $filter === 'offen' ? 'active' : '' }}" href="{{ route('admin.gkv.zuordnungen', ['filter' => 'offen']) }}">Offene Prüfungen ({{ $offen }})</a>
    <a class="tab {{ $filter === 'verdeckt' ? 'active' : '' }}" href="{{ route('admin.gkv.zuordnungen', ['filter' => 'verdeckt']) }}">Verdeckt erkannt</a>
    <a class="tab {{ $filter === 'alle' ? 'active' : '' }}" href="{{ route('admin.gkv.zuordnungen', ['filter' => 'alle']) }}">Alle</a>
</div>
@forelse($zuordnungen as $z)
    <div class="card" @if($z->status === 'offen') style="border-left:4px solid var(--gold);" @endif>
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <div>
                <strong>{{ \App\Models\Gkv\GkvKundenzuordnung::ARTEN[$z->art] ?? $z->art }}</strong>
                @if($z->status === 'offen')<span class="badge badge-pending">Prüfung offen</span>@endif
                <div class="muted" style="font-size:12px;">
                    @if($z->antrag)<a href="{{ route('admin.gkv.show', $z->antrag->uuid) }}">{{ $z->antrag->vorgangsnummer }}</a> · {{ $z->antrag->krankenkasse?->name }} ·@endif
                    erfasst von {{ $z->erfasser?->name ?? '–' }}@if($z->partner_id) (Partner)@endif am {{ $z->created_at?->lokal()->format('d.m.Y H:i') }}
                </div>
                <div style="font-size:13px;margin-top:4px;">Kunde am Antrag: @if($z->kunde)<a href="{{ route('admin.customer', $z->kunde_id) }}">{{ $z->kunde->user?->name }}</a> ({{ $z->kunde->customer_number }})@else – @endif</div>
                @if($z->grund)<div class="muted" style="font-size:12px;">Begründung des Erfassers: {{ $z->grund }}</div>@endif
            </div>
            @if($z->entscheidung)
                <div style="font-size:13px;text-align:end;">
                    <strong>{{ \App\Models\Gkv\GkvKundenzuordnung::ENTSCHEIDUNGEN[$z->entscheidung] }}</strong>
                    <div class="muted">{{ $z->entscheider?->name }} · {{ $z->entschieden_at?->lokal()->format('d.m.Y H:i') }}</div>
                    @if($z->entscheidung_notiz)<div class="muted">{{ $z->entscheidung_notiz }}</div>@endif
                </div>
            @endif
        </div>
        @php($kand = (array) ($z->kandidaten ?? []))
        @if($kand !== [])
            <table class="table" style="margin-top:8px;">
                <thead><tr><th>Möglicher Bestandskunde</th><th>Übereinstimmung</th><th>Gründe</th></tr></thead>
                @foreach($kand as $k)
                    @php($kk = $kandidatenKunden[$k['kunde_id']] ?? null)
                    <tr>
                        <td>@if($kk)<a href="{{ route('admin.customer', $kk->id) }}">{{ $kk->user?->name }}</a> ({{ $kk->customer_number }})@else <span class="muted">nicht mehr vorhanden ({{ $k['kundennummer'] ?? '–' }})</span>@endif</td>
                        <td>{{ $k['score'] ?? '–' }} %</td>
                        <td class="muted" style="font-size:12px;">{{ implode(', ', (array) ($k['gruende'] ?? [])) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if($z->status === 'offen')
            <form method="POST" action="{{ route('admin.gkv.zuordnungen.entscheiden', $z->id) }}" style="display:grid;gap:8px;margin-top:10px;max-width:640px;">
                @csrf
                <div class="field" style="margin:0;"><label>Entscheidung</label>
                    <select class="eingabe" name="entscheidung" required>
                        <option value="">bitte wählen …</option>
                        <option value="gleiche_person">Gleiche Person – mit Bestandskunde zusammenführen</option>
                        <option value="andere_person">Andere Person – vorläufigen Kunden behalten</option>
                    </select>
                </div>
                <div class="field" style="margin:0;"><label>Bestandskunde (nur bei „gleiche Person")</label>
                    <select class="eingabe" name="kunde_id"><option value="">–</option>
                        @foreach($kand as $k)@php($kk = $kandidatenKunden[$k['kunde_id']] ?? null)@if($kk)<option value="{{ $kk->id }}">{{ $kk->user?->name }} ({{ $kk->customer_number }}) – {{ $k['score'] }} %</option>@endif @endforeach
                    </select>
                </div>
                <label style="font-size:13px;"><input type="checkbox" name="zustaendig" value="1"> Erfasser wird zuständig (Betreuung bzw. Partnerzuordnung) – sonst bleibt die Zuständigkeit unverändert</label>
                <div class="field" style="margin:0;"><label>Begründung / Notiz (Pflicht)</label><textarea class="eingabe" name="notiz" rows="2" required maxlength="2000"></textarea></div>
                <div class="field" style="margin:0;"><label>Begründung bei gesperrter Zusammenführung (falls verlangt)</label><input class="eingabe" type="text" name="sperr_begruendung" maxlength="1000"></div>
                <div><button class="btn btn-primary btn-sm" type="submit" data-confirm="Entscheidung speichern? Sie kann nicht mehr geändert werden.">Entscheiden</button></div>
            </form>
        @endif
    </div>
@empty
    <div class="card muted" style="text-align:center;">Keine Einträge.</div>
@endforelse
{{ $zuordnungen->links() }}
@endsection
