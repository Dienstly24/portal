@extends('layouts.admin')
@section('content')
@php($k = $antrag->customer)
<div class="page-header">
    <h1 class="page-title">{{ $antrag->vorgangsnummer }} <span class="badge" style="vertical-align:middle;">{{ $antrag->status }}</span></h1>
    <div class="page-sub">{{ $antrag->krankenkasse?->name }} · Kunde <a href="{{ route('admin.customer', $antrag->customer_id) }}">{{ $k?->user?->name }}</a> ({{ $k?->customer_number }})</div>
</div>
@include('admin.gkv._nav')

<div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:16px;align-items:start;">
<div>
    <div class="card">
        <h3 style="margin-top:0;">Antrag</h3>
        <table class="table">
            <tr><th style="width:40%;">Vermittler-ID (eingefroren)</th><td>{{ $antrag->vermittler_id_used }}</td></tr>
            <tr><th>Tarif</th><td>{{ $antrag->tarif?->name ?? '–' }}</td></tr>
            <tr><th>Beginn</th><td>{{ $antrag->beginn_datum?->format('d.m.Y') ?? '–' }}</td></tr>
            <tr><th>Mitgliedsnummer</th><td>{{ $antrag->mitgliedsnummer ?? '–' }}</td></tr>
            <tr><th>Formularfassung</th><td>{{ $antrag->vorlage ? 'v'.$antrag->vorlage->version_nr : 'noch keine' }}</td></tr>
            <tr><th>Angelegt von</th><td>{{ $antrag->ersteller?->name ?? 'Partner' }} am {{ $antrag->created_at?->lokal()->format('d.m.Y H:i') }}</td></tr>
            <tr><th>Bearbeiter</th><td>{{ $antrag->bearbeiter?->name ?? '–' }}</td></tr>
            @if($antrag->email_versendet_at)<tr><th>Versendet</th><td>{{ $antrag->email_versendet_at->lokal()->format('d.m.Y H:i') }}</td></tr>@endif
            @if($antrag->abgelehnt_grund)<tr><th>Ablehnungsgrund</th><td>{{ $antrag->abgelehnt_grund }}</td></tr>@endif
        </table>

        <details style="margin-top:12px;">
            <summary style="cursor:pointer;font-weight:600;">Antragsdaten bearbeiten</summary>
            <form method="POST" action="{{ route('admin.gkv.daten', $antrag->uuid) }}" style="margin-top:12px;">
                @csrf
                @if($antrag->status === 'entwurf')
                    <div class="field"><label>Versicherungsbeginn</label><input type="date" name="beginn_datum" value="{{ $antrag->beginn_datum?->format('Y-m-d') }}"></div>
                    @include('admin.gkv._daten_felder', ['daten' => (array) $antrag->antrag_daten])
                @else
                    <p class="muted" style="font-size:13px;">Antragsdaten sind nur im Entwurf änderbar.</p>
                @endif
                <div class="field"><label>Mitgliedsnummer (von der Kasse)</label><input type="text" name="mitgliedsnummer" maxlength="30" value="{{ $antrag->mitgliedsnummer }}"></div>
                <button type="submit" class="btn btn-ghost btn-sm">Speichern</button>
            </form>
        </details>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Formular &amp; Versand</h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            @if(in_array($antrag->status, \App\Services\Gkv\GkvAntragPdfService::ERLAUBT_IN, true))
            <form method="POST" action="{{ route('admin.gkv.pdf', $antrag->uuid) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">PDF erzeugen</button></form>
            @endif
            @if($downloadUrl)
                <a class="btn btn-ghost btn-sm" href="{{ $downloadUrl }}">PDF herunterladen (Link 5 Min. gültig)</a>
            @endif
            @if($antrag->status === 'genehmigt' && $darfSenden && ($antrag->krankenkasse?->versandweg ?? 'email') === 'email')
            <form method="POST" action="{{ route('admin.gkv.senden', $antrag->uuid) }}">@csrf
                <button class="btn btn-primary btn-sm" type="submit" data-confirm="Antrag jetzt an {{ $empfaenger ?? 'die Kasse' }} senden?">An die Kasse senden</button>
            </form>
            @endif
        </div>
        <div class="muted" style="font-size:12px;margin-top:8px;">Empfänger: {{ $empfaenger ?? 'keine Antrags-Adresse hinterlegt' }} · Versandweg: {{ $antrag->krankenkasse?->versandweg }}</div>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Nachrichten (Kassen-Postfach)</h3>
        <p class="muted" style="font-size:12px;">Eingehende Mails ändern NIE den Status. Antworten schreibt und sendet ein Mensch.</p>
        @forelse($antrag->nachrichten as $n)
            <div class="item-row" style="padding:8px 0;border-bottom:1px solid var(--line);">
                <strong>{{ $n->richtung === 'eingehend' ? '⬅ Eingang' : '➡ Ausgang' }}</strong>
                <span class="muted">{{ $n->created_at?->lokal()->format('d.m.Y H:i') }} · {{ $n->zuordnung }}</span>
                <div>{{ $n->betreff }}</div>
                @if($n->richtung === 'eingehend' && $n->email)
                    <div class="muted" style="font-size:12px;">von {{ $n->email->from_address }}</div>
                    <div style="white-space:pre-wrap;font-size:13px;max-height:180px;overflow:auto;">{{ \Illuminate\Support\Str::limit((string) $n->email->body_text, 2000) }}</div>
                @elseif($n->richtung === 'ausgehend')
                    <div class="muted" style="font-size:12px;">an {{ $n->an_email }}</div>
                @endif
            </div>
        @empty
            <p class="muted">Noch keine Nachrichten.</p>
        @endforelse
        @if($darfSenden)
        <details style="margin-top:12px;">
            <summary style="cursor:pointer;font-weight:600;">Antwort an die Kasse schreiben</summary>
            <form method="POST" action="{{ route('admin.gkv.antworten', $antrag->uuid) }}" style="margin-top:10px;">
                @csrf
                <div class="field"><label>An</label><input type="email" name="an" required value="{{ $antrag->nachrichten->firstWhere('richtung', 'eingehend')?->email?->from_address ?? $empfaenger }}"></div>
                <div class="field"><label>Betreff</label><input type="text" name="betreff" required maxlength="200" value="Rückfrage {{ $antrag->vorgangsnummer }}"></div>
                <div class="field"><label>Text</label><textarea name="text" rows="6" required></textarea></div>
                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Nachricht jetzt senden?">Senden</button>
            </form>
        </details>
        @endif
    </div>
</div>

<div>
    <div class="card">
        <h3 style="margin-top:0;">Status</h3>
        @if($moeglich === [])
            <p class="muted">Keine weiteren Schritte möglich.</p>
        @else
        <form method="POST" action="{{ route('admin.gkv.status', $antrag->uuid) }}">
            @csrf
            <div class="field"><label>Neuer Status</label>
                <select name="status">@foreach($moeglich as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select>
            </div>
            <div class="field"><label>Notiz (Pflicht bei abgelehnt/zurückgezogen)</label><textarea name="notiz" rows="2" maxlength="2000"></textarea></div>
            <button class="btn btn-primary btn-sm" type="submit">Status setzen</button>
        </form>
        @endif
    </div>

    @if($mitarbeiter->isNotEmpty())
    <div class="card">
        <h3 style="margin-top:0;">Neu zuweisen</h3>
        <form method="POST" action="{{ route('admin.gkv.zuweisen', $antrag->uuid) }}">
            @csrf
            <div class="field"><select name="user_id">@foreach($mitarbeiter as $m)<option value="{{ $m->id }}" @selected($antrag->assigned_to === $m->id)>{{ $m->name }}</option>@endforeach</select></div>
            <div class="field"><input type="text" name="notiz" maxlength="500" placeholder="Notiz (optional)"></div>
            <button class="btn btn-ghost btn-sm" type="submit">Zuweisen</button>
        </form>
    </div>
    @endif

    <div class="card">
        <h3 style="margin-top:0;">Verlauf</h3>
        @foreach($antrag->verlauf->reverse() as $v)
            <div style="font-size:13px;padding:6px 0;border-bottom:1px solid var(--line);">
                <span class="muted">{{ $v->created_at?->lokal()->format('d.m.Y H:i') }}</span>
                <strong>{{ $v->aktion }}</strong>
                @if($v->zu_status) {{ $v->von_status ?? '–' }} → {{ $v->zu_status }} @endif
                @if($v->notiz)<div class="muted">{{ $v->notiz }}</div>@endif
            </div>
        @endforeach
    </div>
</div>
</div>
@endsection
