@extends('layouts.admin')
@section('content')
<div class="page-header">
    <h1 class="page-title">E-Mail &amp; Versand</h1>
    <div class="page-sub">Versandweg und Empfänger aller Krankenkassen auf einen Blick. Geändert wird in der jeweiligen Kasse unter „Ansprechpartner &amp; Versand“. Kein Antrag geht von selbst hinaus – versendet wird nur nach Prüfung und Freigabe.</div>
</div>
@include('admin.gkv._nav')

<div class="card scroll-x">
    <table class="table">
        <thead><tr><th>Kasse</th><th>Versandweg</th><th>Empfänger neuer Anträge</th><th>Aktive Kontakte</th><th>Zuständig</th><th></th></tr></thead>
        @forelse($kassen as $z)
            @php($k = $z['kasse'])
            <tr>
                <td><strong>{{ $k->name }}</strong> @unless($k->aktiv)<span class="badge badge-closed">inaktiv</span>@endunless</td>
                <td>{{ ['email' => 'E-Mail', 'portal' => 'Portal der Kasse', 'post' => 'Post'][$k->versandweg] ?? $k->versandweg }}</td>
                <td>
                    @if($z['versandFehlt'] !== [])
                        <span class="badge badge-pending">fehlt</span>
                        <div class="muted" style="font-size:12px;">{{ implode(' ', $z['versandFehlt']) }}</div>
                    @elseif($k->versandweg === 'portal')
                        <span class="muted">{{ $k->portal_url }}</span>
                    @elseif($k->versandweg === 'post')
                        <span class="muted">per Post</span>
                    @else
                        {{ $z['empfaenger'] }}
                    @endif
                </td>
                <td>{{ $z['kontakte'] }}</td>
                <td class="muted">{{ $k->zustaendig?->name ?? '–' }}</td>
                <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.show', [$k->id, 'kontakte']) }}#versand">Bearbeiten</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">Noch keine Krankenkasse angelegt.</td></tr>
        @endforelse
    </table>
</div>
@endsection
