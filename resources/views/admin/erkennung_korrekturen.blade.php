@extends('layouts.admin')
@section('content')
<div class="page-header">
    <div class="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">🏠</a><span class="breadcrumb-sep">›</span>
        <a href="{{ route('admin.system_health') }}">Systemzustand</a><span class="breadcrumb-sep">›</span><span>Erkennungs-Korrekturen</span>
    </div>
    <h1 class="page-title">Erkennungs-Korrekturen</h1>
    <div class="page-sub">Wo die Dokumentenerkennung irrt – Korrekturen der letzten {{ $tage }} Tage.</div>
</div>

<div style="font-size:12.5px;color:var(--ink-soft);margin-bottom:16px;line-height:1.6;background:#EEF0F3;border:1px solid #E0DCD0;border-radius:8px;padding:10px 14px;">
    Korrekturen werden <strong>nie automatisch</strong> angewandt. Ab zwei gleichen Typ-Korrekturen für dieselbe Bauform
    erscheint bei neuen Dokumenten dieser Bauform ein <strong>Vorschlag</strong> in der Prüfmaske.
    Feld- und Personenwerte sind verschlüsselt gespeichert und werden hier nicht angezeigt.
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:18px;">
    @foreach(['typ' => 'Dokumenttyp', 'person' => 'Hauptperson', 'zuordnung' => 'Beziehung', 'feld' => 'Felder'] as $art => $label)
    <div class="card" style="padding:14px 16px;">
        <div class="muted-sm">{{ $label }}</div>
        <div style="font-size:24px;font-weight:700;">{{ $jeArt[$art] ?? 0 }}</div>
    </div>
    @endforeach
</div>

<div class="card card-flush">
    <table>
        <thead>
            <tr style="background:#F8F9FA;">
                <th style="padding:12px 20px;">Erkannt als</th>
                <th>Korrigiert zu</th>
                <th class="num">Anzahl</th>
                <th class="num" style="padding-right:20px;">Bauformen</th>
            </tr>
        </thead>
        <tbody>
        @forelse($typWechsel as $w)
        <tr>
            <td style="padding:12px 20px;">{{ $typen[$w['alt']]['label'] ?? $w['alt'] }}</td>
            <td><strong>{{ $typen[$w['neu']]['label'] ?? $w['neu'] }}</strong></td>
            <td style="text-align:right;font-weight:700;">{{ $w['anzahl'] }}</td>
            <td style="text-align:right;padding-right:20px;">{{ count($w['layouts']) }}</td>
        </tr>
        @empty
        <tr><td colspan="4" style="text-align:center;padding:40px;color:var(--ink-soft);">Keine Typ-Korrekturen im Zeitraum.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@if($beziehungen)
<div class="card" style="margin-top:16px;padding:14px 18px;">
    <div style="font-weight:700;margin-bottom:6px;">Familien-Vorschläge geändert</div>
    @foreach($beziehungen as $feld => $anzahl)
        <div class="muted-sm">{{ $feld === 'hauptperson' ? 'Hauptperson anders gewählt' : 'Beziehung anders gewählt' }}: <strong>{{ $anzahl }}</strong></div>
    @endforeach
</div>
@endif
@endsection
