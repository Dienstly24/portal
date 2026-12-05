@extends('layouts.admin')
@section('content')
<h1 class="page-title">Abrechnung {{ $import->krankenkasse?->name }} · {{ $import->monat }}</h1>
<div class="page-sub">Konfidenz: 100 Vorgangsnr.+Name+Geburtsdatum · 95 Mitgliedsnr.+Name+Geburtsdatum · 80 voller Name+Geburtsdatum · 50 Nachname+Geburtsdatum · 0 sonst.</div>
@include('admin.gkv._nav')
<div class="card">
    <table class="table">
        <thead><tr><th>#</th><th>Zeile</th><th>Betrag</th><th>Vorschlag</th><th>Konfidenz</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody>
        @foreach($import->zeilen as $z)
            @php($inh = (array) $z->zeile_inhalt)
            <tr>
                <td>{{ $z->zeile }}</td>
                <td style="font-size:12px;">{{ trim(($inh['vorname'] ?? '').' '.($inh['nachname'] ?? '')) }}<br><span class="muted">{{ $inh['geburtsdatum'] ?? '' }} {{ $inh['vorgangsnummer'] ?? '' }} {{ $inh['mitgliedsnummer'] ?? '' }}</span></td>
                <td>{{ $z->betrag !== null ? number_format((float) $z->betrag, 2, ',', '.').' €' : '–' }}</td>
                <td>@if($z->antrag){{ $z->antrag->vorgangsnummer }}<br><span class="muted">{{ $z->antrag->customer?->user?->name }}</span>@else – @endif
                    <div class="muted" style="font-size:11px;">{{ $z->match_grund }}</div></td>
                <td>{{ (int) $z->match_konfidenz }}</td>
                <td>{{ $z->status }} @if(isset($duplikate[$z->id]))<span class="badge" style="background:#F9E3E3;color:#A32D2D;">Duplikat-Warnung</span>@endif</td>
                <td>
                    @if(! in_array($z->status, ['bestaetigt', 'abgelehnt'], true) && auth()->user()->can('gkv.confirm_provisions'))
                    <form method="POST" action="{{ route('admin.gkv.provisionen.bestaetigen', $z->id) }}" style="display:flex;gap:4px;flex-wrap:wrap;margin-bottom:4px;">@csrf
                        <input type="text" name="vorgangsnummer" placeholder="{{ $z->antrag?->vorgangsnummer ?? 'GKV-JJJJ-NNNNN' }}" style="width:140px;">
                        @if(isset($duplikate[$z->id]))<label style="font-size:11px;"><input type="checkbox" name="trotz_duplikat" value="1"> trotz Duplikat</label>@endif
                        <button class="btn btn-primary btn-sm" type="submit">Bestätigen</button>
                    </form>
                    <form method="POST" action="{{ route('admin.gkv.provisionen.ablehnen', $z->id) }}" style="display:flex;gap:4px;">@csrf
                        <input type="text" name="notiz" required maxlength="200" placeholder="Grund" style="width:140px;">
                        <button class="btn btn-ghost btn-sm" type="submit">Ablehnen</button>
                    </form>
                    @elseif(! in_array($z->status, ['bestaetigt', 'abgelehnt'], true))
                        <span class="muted" style="font-size:11px;">Bestätigen nur mit dem Recht „Provisionen bestätigen"</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
