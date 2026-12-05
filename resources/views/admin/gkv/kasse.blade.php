@extends('layouts.admin')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div style="display:flex;gap:14px;align-items:center;">
        @include('admin.gkv._kassen_logo', ['k' => $kasse, 'groesse' => 52])
        <div>
            <h1 class="page-title" style="margin:0;">{{ $kasse->name }}</h1>
            <div class="page-sub">
                @if($kasse->aktiv)<span class="badge badge-active">aktiv</span>@else<span class="badge badge-closed">inaktiv</span>@endif
                @if($maengel === [])<span class="badge badge-active">vollständig eingerichtet</span>@else<span class="badge badge-pending">{{ count($maengel) }} Punkte offen</span>@endif
            </div>
        </div>
    </div>
    @can('gkv.manage_companies')
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            @if(! $kasse->aktiv)
                <form method="POST" action="{{ route('admin.gkv.kasse.aktivieren', $kasse->id) }}">@csrf
                    <button class="btn btn-primary btn-sm" type="submit" @disabled($maengel !== []) data-confirm="{{ $kasse->name }} für neue Anträge aktivieren?">Aktivieren</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.gkv.kasse.deaktivieren', $kasse->id) }}" style="display:flex;gap:6px;">@csrf
                    <input class="eingabe eingabe-sm" type="text" name="grund" required maxlength="1000" placeholder="Grund der Deaktivierung">
                    <button class="btn btn-danger btn-sm" type="submit" data-confirm="{{ $kasse->name }} deaktivieren? Laufende Anträge bleiben unverändert.">Deaktivieren</button>
                </form>
            @endif
        </div>
    @endcan
</div>
@include('admin.gkv._nav')

@if($maengel !== [])
    <div class="card" style="border-inline-start:4px solid #B5651D;">
        <strong>Noch offen, bevor die Kasse aktiv sein kann:</strong>
        <ul style="margin:6px 0 0;padding-inline-start:18px;">@foreach($maengel as $punkt)<li>{{ $punkt }}</li>@endforeach</ul>
    </div>
@endif

<div class="tab-row" style="margin:12px 0 16px;">
    @foreach($reiter as $schluessel => $titel)
        <a href="{{ route('admin.gkv.kasse.show', [$kasse->id, $schluessel]) }}" class="tab {{ $tab === $schluessel ? 'active' : '' }}">{{ $titel }}</a>
    @endforeach
</div>

@include('admin.gkv.kasse.'.$tab)
@endsection
