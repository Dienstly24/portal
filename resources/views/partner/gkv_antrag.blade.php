@extends('layouts.partner')
@section('content')
<h1 class="page-title">{{ $antrag->vorgangsnummer }}</h1>
<div class="page-sub">{{ $antrag->krankenkasse?->name }} · {{ $antrag->kundenNameFuer(auth()->user()) }} · Stand: {{ \App\Models\Gkv\GkvAntrag::PARTNER_STATUS[$antrag->status] ?? 'In Bearbeitung' }}</div>
<p><a href="{{ route('partner.gkv') }}">← Alle Anträge</a></p>

@if(session('error'))<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">{{ session('error') }}</div>@endif
@if($errors->any())<div class="card" role="alert" style="background:#F9E3E3;color:#A32D2D;">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card">
    <h3 style="margin-top:0;">Was noch fehlt</h3>
    @if($pruefung['fehlende_angaben'] === [] && collect($pruefung['unterlagen'])->every(fn ($u) => $u['erfuellt']))
        <p class="muted">Aus Ihrer Sicht ist alles da. Dienstly24 prüft die Unterlagen vor dem Versand.</p>
    @else
        <ul>
            @foreach($pruefung['fehlende_angaben'] as $f)<li>Angabe: {{ $f }}</li>@endforeach
            @foreach($pruefung['unterlagen'] as $u)@if(!$u['erfuellt'])<li>Unterlage: {{ $u['label'] }} <span class="muted">({{ $u['grund'] }})</span></li>@endif @endforeach
        </ul>
    @endif
</div>

@if($rueckmeldungen->isNotEmpty())
<div class="card">
    <h3 style="margin-top:0;">Rückmeldungen von Dienstly24</h3>
    @foreach($rueckmeldungen as $r)
        <div style="padding:6px 0;border-bottom:1px solid var(--line);"><span class="muted">{{ $r->created_at?->lokal()->format('d.m.Y H:i') }}</span><div>{{ $r->notiz }}</div></div>
    @endforeach
</div>
@endif

<div class="card">
    <h3 style="margin-top:0;">Ihre Unterlagen</h3>
    <table>
        @forelse($anhaenge as $z)
            @php($an = $z['anhang'])
            <tr>
                <td><a href="{{ \App\Services\Gkv\GkvDokumentService::link($an, auth()->user(), true) }}" target="_blank" rel="noopener">{{ $an->dokument->file_name }}</a></td>
                <td>{{ \App\Services\Gkv\GkvUnterlagen::TYPEN[$an->dokumenttyp] ?? '–' }}</td>
                <td>{{ \App\Models\Gkv\GkvAntragDokument::STATUS[$an->status] }}</td>
                <td class="muted">{{ $an->created_at?->lokal()->format('d.m.Y') }}</td>
            </tr>
        @empty
            <tr><td class="muted">Noch keine Unterlagen von Ihnen.</td></tr>
        @endforelse
    </table>
    @if(in_array($antrag->status, \App\Services\Gkv\GkvDokumentService::AENDERBAR_IN, true))
    <form method="POST" action="{{ route('partner.gkv.unterlagen', $antrag->uuid) }}" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:10px;">
        @csrf
        <div class="field" style="margin:0;"><label>Dateien (PDF, JPG, PNG · je max. 15 MB)</label><input type="file" name="dateien[]" multiple required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>
        <div class="field" style="margin:0;"><label>Unterlagentyp</label><select name="dokumenttyp"><option value="">unbekannt</option>@foreach(\App\Services\Gkv\GkvUnterlagen::TYPEN as $tk => $tl)<option value="{{ $tk }}">{{ $tl }}</option>@endforeach</select></div>
        <button class="btn btn-primary" type="submit">Hochladen</button>
    </form>
    @endif
</div>
@endsection
