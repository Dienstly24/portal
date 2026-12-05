@extends('layouts.admin')
@section('content')
<h1 class="page-title">Formulare &amp; Dokumente</h1>
<div class="page-sub">Stand der Kassenformulare. Hochladen, testen und freigeben im Reiter „Formulare &amp; Unterlagen" der jeweiligen Kasse.</div>
@include('admin.gkv._nav')
@php($arten = \App\Models\Gkv\GkvFormular::ARTEN)
<div class="card" style="overflow-x:auto;">
    <table class="table">
        <thead><tr><th>Kasse</th>@foreach($arten as $l)<th>{{ $l }}</th>@endforeach</tr></thead>
        @forelse($kassen as $k)
            @php($jeArt = ($formulare[$k->id] ?? collect())->keyBy('form_type'))
            <tr>
                <td><a href="{{ route('admin.gkv.kasse.show', [$k->id, 'formulare']) }}" style="font-weight:600;">{{ $k->name }}</a>@unless($k->aktiv) <span class="badge badge-closed">inaktiv</span>@endunless</td>
                @foreach($arten as $art => $l)
                    @php($f = $jeArt[$art] ?? null)
                    @php($aktiv = $f?->versionen->firstWhere('id', $f->aktive_version_id))
                    @php($neueste = $f?->versionen->first())
                    <td>
                        @if(! $f || ! $neueste)
                            <span class="muted">–</span>
                        @elseif($aktiv && $aktiv->abgelaufen())
                            <span class="badge badge-danger">v{{ $aktiv->version_nr }} abgelaufen</span>
                        @elseif($aktiv)
                            <span class="badge badge-active">v{{ $aktiv->version_nr }} freigegeben</span>
                            @if($neueste->id !== $aktiv->id)<br><span class="badge badge-pending">v{{ $neueste->version_nr }} wartet</span>@endif
                        @elseif($neueste->tests->first()?->ergebnis === 'ok')
                            <span class="badge badge-open">v{{ $neueste->version_nr }} getestet</span>
                        @elseif($neueste->tests->first()?->ergebnis === 'fehler')
                            <span class="badge badge-danger">v{{ $neueste->version_nr }} Test fehlgeschlagen</span>
                        @else
                            <span class="badge badge-pending">v{{ $neueste->version_nr }} ungetestet</span>
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($arten) + 1 }}" class="muted">Keine Krankenkassen angelegt.</td></tr>
        @endforelse
    </table>
</div>
@endsection
