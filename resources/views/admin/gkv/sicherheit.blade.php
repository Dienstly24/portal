@extends('layouts.admin')
@section('content')
<h1 class="page-title">Sicherheit</h1>
<div class="page-sub">Alarme: mehr als 20 Kundenakten in 10 Minuten, wiederholte Zugriffe auf fremde Kunden, Anmeldung von neuer IP, Massenabruf über die Partner-API, Exporte. Das System sperrt nichts selbst – die Entscheidung liegt beim Admin.</div>
@include('admin.gkv._nav')
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;">
        <h3 style="margin-top:0;">Alarme</h3>
        <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.sicherheit', request()->boolean('alle') ? [] : ['alle' => 1]) }}">{{ request()->boolean('alle') ? 'Nur offene' : 'Alle anzeigen' }}</a>
    </div>
    <table class="table">
        <thead><tr><th>Zeit</th><th>Art</th><th>Konto</th><th>Details</th><th></th></tr></thead>
        <tbody>
        @forelse($alarme as $a)
            <tr>
                <td class="muted">{{ $a->created_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>{{ \App\Models\SicherheitsAlarm::TYPEN[$a->typ] ?? $a->typ }}</td>
                <td>{{ $a->user?->name ?? '–' }} <span class="muted">{{ $a->user?->role }}</span></td>
                <td style="font-size:12px;">@foreach((array) $a->details as $k => $v){{ $k }}: {{ is_scalar($v) ? $v : json_encode($v) }}<br>@endforeach</td>
                <td>@if(! $a->erledigt_at)<form method="POST" action="{{ route('admin.gkv.sicherheit.erledigt', $a->id) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">Erledigt</button></form>@else<span class="muted">erledigt {{ $a->erledigt_at->lokal()->format('d.m.Y') }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted" style="text-align:center;padding:18px;">Keine offenen Alarme.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div style="margin-top:10px;">{{ $alarme->links() }}</div>
</div>
<div class="card">
    <h3 style="margin-top:0;">Kundenzugriffe (letzte 100)</h3>
    <table class="table">
        <thead><tr><th>Zeit</th><th>Konto</th><th>Aktion</th><th>Kunde</th><th>IP</th></tr></thead>
        @foreach($zugriffe as $z)
            <tr>
                <td class="muted">{{ $z->created_at?->lokal()->format('d.m.Y H:i:s') }}</td>
                <td>{{ $z->user?->name ?? '–' }}</td>
                <td>{{ $z->aktion }}</td>
                <td>@if($z->customer_id)<a href="{{ route('admin.customer', $z->customer_id) }}">Akte</a>@else – @endif</td>
                <td class="muted">{{ $z->ip_adresse }}</td>
            </tr>
        @endforeach
    </table>
</div>
@endsection
