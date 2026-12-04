@extends('layouts.admin')
@section('content')
<h1 class="page-title">Kassen-Postfach</h1>
<div class="page-sub">{{ $adresse }} – Mails ohne eindeutige Vorgangsnummer ordnen Sie hier von Hand zu. Es gibt keine automatische Antwort und keinen automatischen Statuswechsel.</div>
@include('admin.gkv._nav')
<div class="card">
    <h3 style="margin-top:0;">Nicht zugeordnet ({{ $gesamt }}@if($gesamt > $offen->count()), gezeigt {{ $offen->count() }}@endif)</h3>
    <table class="table">
        <thead><tr><th>Eingang</th><th>Von</th><th>Betreff</th><th>Zuordnen</th></tr></thead>
        <tbody>
        @forelse($offen as $m)
            <tr>
                <td class="muted">{{ $m->received_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>{{ $m->from_name ?: $m->from_address }}</td>
                <td>{{ $m->subject }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.gkv.postfach.zuordnen', $m->id) }}" style="display:flex;gap:6px;">@csrf
                        <input type="text" name="vorgangsnummer" required placeholder="GKV-JJJJ-NNNNN" pattern="GKV-\d{4}-\d{5}" style="width:160px;">
                        <button class="btn btn-ghost btn-sm" type="submit">Zuordnen</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted" style="text-align:center;padding:18px;">Alles zugeordnet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="card">
    <h3 style="margin-top:0;">Zuletzt zugeordnet</h3>
    <table class="table">
        @foreach($zugeordnet as $n)
            <tr>
                <td class="muted">{{ $n->created_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>@if($n->antrag)<a href="{{ route('admin.gkv.show', $n->antrag->uuid) }}">{{ $n->antrag->vorgangsnummer }}</a>@endif</td>
                <td>{{ $n->betreff }}</td>
                <td class="muted">{{ $n->zuordnung }}</td>
            </tr>
        @endforeach
    </table>
</div>
@endsection
