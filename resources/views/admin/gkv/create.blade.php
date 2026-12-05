@extends('layouts.admin')
@section('content')
<h1 class="page-title">Kunde erfassen &amp; GKV-Antrag anlegen</h1>
<div class="page-sub">Neue Person erfassen oder einen Ihrer Kunden wählen. Die Vermittler-ID wird beim Anlegen festgelegt und danach nie mehr geändert.</div>
@include('admin.gkv._nav')

@if($kassen->isEmpty())
    <div class="card"><p class="muted">Für Sie ist keine aktive Kasse mit dem Recht „erstellen" freigegeben. Bitte beim Admin anfragen.</p></div>
@else
<div class="card" style="max-width:980px;">
    <h3 style="margin-top:0;">Bestehenden Kunden wählen</h3>
    <form method="GET" action="{{ route('admin.gkv.create') }}" style="display:flex;gap:8px;flex-wrap:wrap;">
        <input class="eingabe" type="search" name="suche" value="{{ $suche }}" placeholder="Name, Kundennummer, PLZ … (nur Ihre Kunden)" style="min-width:320px;">
        <button class="btn btn-ghost btn-sm" type="submit">Suchen</button>
    </form>
    @if($suche !== '')
        <table class="table" style="margin-top:8px;">
            @forelse($treffer as $t)
                <tr><td>{{ $t->user?->name }}</td><td class="muted">{{ $t->customer_number }}</td><td class="muted">{{ $t->address_zip }} {{ $t->address_city }}</td>
                    <td style="text-align:right;"><a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.create', ['kunde' => $t->id]) }}">Wählen</a></td></tr>
            @empty
                <tr><td class="muted">Kein Treffer unter Ihren Kunden. Erfassen Sie die Person unten neu.</td></tr>
            @endforelse
        </table>
    @endif
</div>

@if(session('duplikate'))
<div class="card" style="max-width:980px;border-left:4px solid var(--status-warning);">
    <h3 style="margin-top:0;">Möglicher Doppel-Eintrag</h3>
    <p class="muted" style="font-size:13px;">Diese Kunden aus Ihrem Bestand ähneln der erfassten Person. Es wird kein zweiter Datensatz angelegt, solange Sie nicht ausdrücklich bestätigen, dass es eine andere Person ist.</p>
    <table class="table">
        <thead><tr><th>Name</th><th>Kundennr.</th><th>Geburtsdatum</th><th>Ort</th><th>Übereinstimmung</th><th></th></tr></thead>
        @foreach(session('duplikate') as $d)
            <tr>
                <td>{{ $d['name'] }}</td><td>{{ $d['nummer'] }}</td><td>{{ $d['geburtsdatum'] ?? '–' }}</td><td>{{ $d['ort'] ?? '' }}</td>
                <td class="muted" style="font-size:12px;">{{ $d['score'] ?? '' }} % · {{ implode(', ', $d['gruende'] ?? []) }}</td>
                <td><a class="btn btn-primary btn-sm" href="{{ route('admin.gkv.create', ['kunde' => $d['id']]) }}">Diesen Kunden verwenden</a></td>
            </tr>
        @endforeach
    </table>
</div>
@endif

<div class="card" style="max-width:980px;">
    <h3 style="margin-top:0;">{{ $kunde ? 'Antrag für '.$kunde->user?->name.' ('.$kunde->customer_number.')' : 'Neue Person erfassen' }}</h3>
    @if($kunde)
        <p class="muted" style="font-size:12px;">Die Angaben sind aus der Kundenakte vorbelegt und gelten für diesen Antrag. Die Kundenakte selbst wird dadurch nicht geändert. <a href="{{ route('admin.gkv.create') }}">Andere Person erfassen</a></p>
    @else
        <p class="muted" style="font-size:12px;">Vor dem Anlegen prüft das System, ob die Person schon erfasst ist. Es wird kein zweiter Datensatz angelegt.</p>
    @endif
    <form method="POST" action="{{ route('admin.gkv.store') }}">
        @csrf
        @if($kunde)<input type="hidden" name="customer_id" value="{{ $kunde->id }}">@endif
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
            <div class="field"><label>Krankenkasse *</label>
                <select name="krankenkasse_id" required>
                    @foreach($kassen as $k)<option value="{{ $k->id }}" @selected(old('krankenkasse_id') == $k->id)>{{ $k->name }}</option>@endforeach
                </select>
            </div>
            <div class="field"><label>Tarif</label>
                <select name="tarif_id">
                    <option value="">–</option>
                    @foreach($tarife as $t)<option value="{{ $t->id }}" @selected(old('tarif_id') == $t->id)>{{ $kassen->firstWhere('id', $t->krankenkasse_id)?->kurzname ?: $kassen->firstWhere('id', $t->krankenkasse_id)?->name }}: {{ $t->name }}</option>@endforeach
                </select>
            </div>
            <div class="field"><label>Versicherungsbeginn</label><input type="date" name="beginn_datum" value="{{ old('beginn_datum') }}"></div>
        </div>
        @include('admin.gkv._person_felder', ['person' => $vorbelegung, 'familie' => $vorbelegung['familie'] ?? []])
        <h4 style="margin:14px 0 6px;">Antragsangaben</h4>
        @include('admin.gkv._daten_felder', ['daten' => []])
        @if(session('duplikate'))
            <div class="card" style="background:var(--surface-soft);margin:10px 0;">
                <label style="display:flex;gap:8px;align-items:center;"><input type="checkbox" name="andere_person" value="1"> Ich habe die Treffer geprüft: es ist eine <strong>andere Person</strong>.</label>
                <div class="field" style="margin-top:6px;"><label>Begründung *</label><input type="text" name="andere_person_grund" maxlength="2000" value="{{ old('andere_person_grund') }}" placeholder="z.B. anderes Geburtsdatum laut Ausweis"></div>
            </div>
        @endif
        <div style="display:flex;gap:10px;">
            <button type="submit" class="btn btn-primary">Antrag anlegen</button>
            <a href="{{ route('admin.gkv.index') }}" class="btn btn-ghost">Abbrechen</a>
        </div>
    </form>
</div>
@endif
@endsection
