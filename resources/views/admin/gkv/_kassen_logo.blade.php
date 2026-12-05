{{-- Logo einer Kasse (privat ausgeliefert) oder Kuerzel-Plakette. Parameter: $k, $groesse --}}
@php($g = $groesse ?? 44)
@if($k->logo_pfad)
    <img src="{{ route('admin.gkv.kasse.logo.bild', $k->id) }}" alt="Logo {{ $k->name }}" style="width:{{ $g }}px;height:{{ $g }}px;object-fit:contain;border-radius:8px;background:var(--surface);border:1px solid var(--line);">
@else
    <span aria-hidden="true" style="display:inline-flex;align-items:center;justify-content:center;width:{{ $g }}px;height:{{ $g }}px;border-radius:8px;background:var(--emerald-soft);color:var(--emerald);font-weight:700;font-size:{{ (int) ($g / 3) }}px;">{{ $k->kuerzel() }}</span>
@endif
