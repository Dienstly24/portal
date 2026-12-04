{{-- Phase 3d: Beschaeftigung / Arbeitgeber. Der Arbeitgeber ist eine eigene
     Einheit (mehrere Kunden koennen beim selben Betrieb arbeiten), der
     Verlauf bleibt bei einem Wechsel stehen. Kein Loeschen - Historie. --}}
@php
    /** @var \App\Models\Customer $customer */
    $beschaeftigungen = $customer->beschaeftigungen()->with(['arbeitgeber', 'document'])->get();
    $statusFarbe = ['aktiv' => 'var(--emerald-ink)', 'beendet' => 'var(--ink-soft)', 'unbekannt' => 'var(--ink-soft)'];
@endphp
<style>
    .besch-row{border:1px solid var(--line);border-radius:10px;padding:12px 14px;margin-bottom:10px;}
    .besch-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:6px 16px;font-size:13px;margin-top:8px;}
    .besch-grid dt{color:var(--ink-soft);font-size:11.5px;}
    .besch-grid dd{margin:0;font-weight:600;overflow-wrap:anywhere;}
    .besch-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-top:10px;}
    .besch-form label{display:flex;flex-direction:column;gap:3px;font-size:12px;color:var(--ink-soft);}
    .besch-form input,.besch-form select{width:100%;box-sizing:border-box;}
    .besch-badge{font-size:11px;font-weight:700;border:1px solid var(--line);border-radius:999px;padding:1px 8px;}
</style>
<div class="card" id="beschaeftigung" style="margin-bottom:20px;">
    <div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
        <div class="card-title" style="margin-bottom:0;">💼 Beschäftigung / Arbeitgeber</div>
        <span style="font-size:12px;color:var(--ink-soft);">{{ $beschaeftigungen->count() }} {{ $beschaeftigungen->count() === 1 ? 'Eintrag' : 'Einträge' }}</span>
    </div>

    @forelse($beschaeftigungen as $b)
        @php $ag = $b->arbeitgeber; @endphp
        <div class="besch-row" data-beschaeftigung="{{ $b->id }}">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <strong style="font-size:14px;">{{ $ag->name }}</strong>
                <span class="besch-badge" style="color:{{ $statusFarbe[$b->status] ?? 'var(--ink-soft)' }};">{{ \App\Models\Beschaeftigung::STATUS[$b->status] ?? $b->status }}</span>
                @if($ag->anschrift() !== '')<span style="font-size:12.5px;color:var(--ink-soft);">{{ $ag->anschrift() }}</span>@endif
            </div>
            <dl class="besch-grid">
                <div><dt>Beginn</dt><dd>{{ $b->eintritt?->format('d.m.Y') ?? '–' }}</dd></div>
                <div><dt>Ende</dt><dd>{{ $b->austritt?->format('d.m.Y') ?? '–' }}</dd></div>
                @if($b->steuerklasse)<div><dt>Steuerklasse</dt><dd>{{ $b->steuerklasse }}</dd></div>@endif
                @if($b->monatsstunden)<div><dt>Stunden / Monat</dt><dd>{{ number_format((float) $b->monatsstunden, 2, ',', '.') }}</dd></div>@endif
                @if($b->wochenstunden)<div><dt>Stunden / Woche</dt><dd>{{ number_format((float) $b->wochenstunden, 2, ',', '.') }}</dd></div>@endif
                @if($b->vertragsart)<div><dt>Vertragsart</dt><dd>{{ \App\Models\Beschaeftigung::VERTRAGSARTEN[$b->vertragsart] ?? $b->vertragsart }}</dd></div>@endif
                @if($b->taetigkeit)<div><dt>Tätigkeit</dt><dd>{{ $b->taetigkeit }}</dd></div>@endif
                @if($b->personalnummer)<div><dt>Personalnummer</dt><dd>{{ $b->personalnummer }}</dd></div>@endif
                @if($b->letzter_abrechnungsmonat)<div><dt>Letzte Abrechnung</dt><dd>{{ substr($b->letzter_abrechnungsmonat, 5, 2) }}/{{ substr($b->letzter_abrechnungsmonat, 0, 4) }}</dd></div>@endif
                @if($b->brutto)<div><dt>Brutto (letzte Abrechnung)</dt><dd>{{ number_format((float) $b->brutto, 2, ',', '.') }} €</dd></div>@endif
                @if($ag->betriebsnummer)<div><dt>Betriebsnummer</dt><dd>{{ $ag->betriebsnummer }}</dd></div>@endif
                @if($b->document)<div><dt>Dokument</dt><dd><a href="{{ route('admin.documents.download', ['id' => $b->document->id, 'view' => 1]) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit((string) ($b->document->file_name ?: 'Dokument'), 40) }}</a></dd></div>@endif
            </dl>
            <details style="margin-top:8px;">
                <summary style="cursor:pointer;font-size:12.5px;color:var(--emerald-ink);">Bearbeiten</summary>
                @include('admin.partials.beschaeftigung_formular', ['aktion' => route('admin.customer.beschaeftigung.update', [$customer->id, $b->id]), 'b' => $b, 'ag' => $ag])
            </details>
        </div>
    @empty
        <p style="font-size:13px;color:var(--ink-soft);margin:0 0 8px;">Noch keine Beschäftigung erfasst. Eine Entgeltabrechnung im Dokumenten-Eingang füllt diesen Bereich (Gruppe „Beschäftigung“ übernehmen).</p>
    @endforelse

    <details style="margin-top:6px;">
        <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--emerald-ink);">+ Beschäftigung hinzufügen</summary>
        @include('admin.partials.beschaeftigung_formular', ['aktion' => route('admin.customer.beschaeftigung.store', $customer->id), 'b' => null, 'ag' => null])
    </details>
</div>
