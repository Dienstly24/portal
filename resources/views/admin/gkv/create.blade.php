@extends('layouts.admin')
@section('content')
<h1 class="page-title">Neuer GKV-Antrag</h1>
<div class="page-sub">Die Vermittler-ID wird beim Anlegen festgelegt und danach nie mehr geändert.</div>
@include('admin.gkv._nav')
<div class="card" style="max-width:760px;">
    @if($kassen->isEmpty())
        <p class="muted">Für Sie ist keine aktive Kasse mit dem Recht „erstellen" freigegeben. Bitte beim Admin anfragen.</p>
    @else
    <form method="POST" action="{{ route('admin.gkv.store') }}">
        @csrf
        <div class="field"><label>Kunde (Kunden-ID) *</label>
            <input type="text" name="customer_id" required maxlength="36" value="{{ old('customer_id', $kunde?->id) }}" placeholder="aus der Kundenakte">
            @if($kunde)<div class="muted" style="font-size:12px;margin-top:4px;">{{ $kunde->user?->name }} · {{ $kunde->customer_number }}</div>@endif
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div class="field"><label>Krankenkasse *</label>
                <select name="krankenkasse_id" required>
                    @foreach($kassen as $k)<option value="{{ $k->id }}" @selected(old('krankenkasse_id') == $k->id)>{{ $k->name }}</option>@endforeach
                </select>
            </div>
            <div class="field"><label>Tarif</label>
                <select name="tarif_id">
                    <option value="">–</option>
                    @foreach($tarife as $t)<option value="{{ $t->id }}">{{ $kassen->firstWhere('id', $t->krankenkasse_id)?->kurzname ?: $kassen->firstWhere('id', $t->krankenkasse_id)?->name }}: {{ $t->name }}</option>@endforeach
                </select>
            </div>
            <div class="field"><label>Versicherungsbeginn</label><input type="date" name="beginn_datum" value="{{ old('beginn_datum') }}"></div>
        </div>
        @include('admin.gkv._daten_felder', ['daten' => []])
        <div style="display:flex;gap:10px;">
            <button type="submit" class="btn btn-primary">Antrag anlegen</button>
            <a href="{{ route('admin.gkv.index') }}" class="btn btn-ghost">Abbrechen</a>
        </div>
    </form>
    @endif
</div>
@endsection
