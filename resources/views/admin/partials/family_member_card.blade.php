{{--
    Rich-Karte fuer ein Familienmitglied (CustomerFamily). Zeigt alle
    relevanten Daten (Geburtsdatum, Geschlecht, Krankenkasse, KV-Nummer,
    KV-Status, Steuer-ID) statt nur Name + Beziehung.

    Erwartete Variablen:
      $f          CustomerFamily
      $showDelete bool  - Loeschen-Button rendern (nur in der Bearbeitung)
--}}
@php
    $showDelete = $showDelete ?? false;
    $rel = strtolower(trim($f->relation ?? ''));
    // Geschlecht robust lesen: neues Feld gender (male|female) mit Fallback
    // auf die Alt-Spalte geschlecht (m|w).
    $g = strtolower(trim($f->gender ?? $f->geschlecht ?? ''));
    $isFemale = in_array($g, ['female', 'w', 'weiblich'], true);
    $isMale   = in_array($g, ['male', 'm', 'maennlich', 'männlich'], true);
    $isKind   = str_contains($rel, 'kind');
    $icon = $isKind
        ? ($isFemale ? '👧' : ($isMale ? '👦' : '🧒'))
        : ($isFemale ? '👩' : ($isMale ? '👨' : '👤'));
    $genderLabel = $isFemale ? 'Weiblich' : ($isMale ? 'Männlich' : null);
    $relLabels = [
        'kind' => 'Kind', 'ehepartner' => 'Ehepartner', 'hauptversicherter' => 'Hauptversicherter',
        'andere' => 'Weitere Person', 'familienmitglied' => 'Familienmitglied',
        'elternteil' => 'Elternteil', 'geschwister' => 'Geschwister', 'sonstige' => 'Sonstige',
    ];
    $relLabel = $relLabels[$rel] ?? ($f->relation ?: 'Familienmitglied');
    $age   = $f->birth_date ? \Carbon\Carbon::parse($f->birth_date)->age : null;
    $birth = $f->birth_date ? \Carbon\Carbon::parse($f->birth_date)->format('d.m.Y') : null;
    $statusLabel = \App\Models\CustomerFamily::HEALTH_STATUS[$f->health_insurance_status] ?? null;
    $kvStart = $f->health_insurance_start ? \Carbon\Carbon::parse($f->health_insurance_start)->format('d.m.Y') : null;
    // Phase 3c: Herkunft/Status je Feld dieses Mitglieds und verdeckte
    // Kennungen (Steuer-ID, SV-Nr. - Aufdecken nur im Bearbeiten-Formular).
    $fhEintraege = \App\Models\KundenFeldherkunft::query()->where('customer_id', $f->customer_id)
        ->where('person', (string) $f->id)->with('document:id,file_name')->get()->keyBy('feld');
    $fh = fn (string $feld, bool $sensibel = false) => isset($fhEintraege[$feld])
        ? \App\Support\Kundendatenblatt::herkunft($fhEintraege[$feld], $feld, $sensibel, familie: true) : null;
    $maske = fn (?string $w) => filled($w) && mb_strlen($w) > 6 ? mb_substr($w, 0, 2).'••••••••'.mb_substr($w, -4) : $w;
    $fhZeilen = array_filter([
        'marital_status' => ['Familienstand', $f->marital_status ? ucfirst((string) $f->marital_status) : null, false],
        'nationality' => ['Staatsangehörigkeit', trim(($f->nationality ?? '').($f->nationality_code ? ' ('.$f->nationality_code.')' : '')) ?: null, false],
        'birth_place' => ['Geburtsort', $f->birth_place, false],
        'birth_country' => ['Geburtsland', $f->birth_country, false],
        'pension_insurance_number' => ['SV-Nr.', $maske($f->pension_insurance_number), true],
    ], fn ($z, $k) => filled($z[1]) || isset($fhEintraege[$k]), ARRAY_FILTER_USE_BOTH);
@endphp
<div style="border:1px solid var(--line);border-radius:12px;padding:16px;background:var(--surface,#FBFAF6);position:relative;">
    @if($showDelete)
    {{-- Der Knopf gehoert per form-Attribut zu einem Formular AUSSERHALB des
         Bearbeiten-Formulars (siehe customer_edit.blade.php). Ein Formular IM
         Formular ist ungueltiges HTML - der Browser wirft das innere weg und
         der Klick sendet dann das Kunden-Formular ab, statt zu loeschen. --}}
    <button type="submit" form="family-delete-{{ $f->id }}" title="Entfernen"
            data-confirm="Familienmitglied „{{ $f->name }}“ wirklich entfernen?"
            style="position:absolute;top:8px;right:10px;background:none;border:0;cursor:pointer;color:#A32D2D;font-size:14px;padding:0;line-height:1;">✕</button>
    @endif
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;{{ $showDelete ? 'padding-right:18px;' : '' }}">
        <div style="width:44px;height:44px;border-radius:10px;background:#EDEAE0;display:flex;align-items:center;justify-content:center;font-size:24px;flex:none;">{{ $icon }}</div>
        <div style="min-width:0;">
            <div style="font-size:14.5px;font-weight:700;line-height:1.25;">{{ $f->name }}</div>
            <div style="font-size:12px;color:var(--ink-soft);margin-top:3px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <span style="background:#EAF2FB;color:#185FA5;border-radius:999px;padding:1px 9px;">{{ $relLabel }}</span>
                @if($age !== null)<span>{{ $age }} J.</span>@endif
            </div>
        </div>
    </div>
    <div style="display:grid;grid-template-columns:auto 1fr;gap:6px 12px;font-size:12.5px;">
        <span class="muted">Geburtsdatum</span><span style="font-weight:600;text-align:right;">{{ $birth ?? '—' }}@if($fh('birth_date')) @include('admin.partials.kundendaten_herkunft', ['h' => $fh('birth_date'), 'person' => (string) $f->id, 'nurEtikett' => $showDelete])@endif</span>
        <span class="muted">Geschlecht</span><span style="font-weight:600;text-align:right;">{{ $genderLabel ?? '—' }}</span>
        <span class="muted">Krankenkasse</span><span style="font-weight:600;text-align:right;">{{ $f->health_insurance_company ?? '—' }}</span>
        <span class="muted">KV-Nummer</span><span style="font-weight:600;font-family:monospace;text-align:right;word-break:break-all;">{{ $f->health_insurance_number ?? '—' }}</span>
        @if($statusLabel)
        <span class="muted">KV-Status</span><span style="font-weight:600;text-align:right;">{{ $statusLabel }}</span>
        @endif
        @if($kvStart)
        <span class="muted">Versichert seit</span><span style="font-weight:600;text-align:right;">{{ $kvStart }}</span>
        @endif
        @if($f->tax_id)
        <span class="muted">Steuer-ID</span><span style="font-weight:600;font-family:monospace;text-align:right;word-break:break-all;" title="Verdeckt – vollständig im Bearbeiten-Formular">{{ $maske($f->tax_id) }}@if($fh('tax_id', true)) @include('admin.partials.kundendaten_herkunft', ['h' => $fh('tax_id', true), 'person' => (string) $f->id, 'nurEtikett' => $showDelete])@endif</span>
        @endif
        @foreach($fhZeilen as $fhFeld => [$fhLabel, $fhWert, $fhSensibel])
        <span class="muted">{{ $fhLabel }}</span><span style="font-weight:600;text-align:right;overflow-wrap:anywhere;{{ $fhSensibel ? 'font-family:monospace;' : '' }}">{{ $fhWert ?? '—' }}@if($fh($fhFeld, $fhSensibel)) @include('admin.partials.kundendaten_herkunft', ['h' => $fh($fhFeld, $fhSensibel), 'person' => (string) $f->id, 'nurEtikett' => $showDelete])@endif</span>
        @endforeach
    </div>
</div>
