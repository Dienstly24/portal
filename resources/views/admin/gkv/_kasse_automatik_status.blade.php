{{-- Automatische Beschaffung einer Kasse: Auswahl-Schalter + Statusanzeige
     (Spezifikation 05.12.2026, Abschnitte 2 und 11). Erwartet $k, $dok (null = aus). --}}
@php($letzte = \App\Services\Gkv\GkvKassenAutomatik::letztePruefung($k))
@php($naechste = \App\Services\Gkv\GkvKassenAutomatik::naechstePruefung($k))
<div class="automatik-box">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
        <strong style="font-size:13px;">Automatische Beschaffung</strong>
        @if($k->auto_abgleich)
            <span class="badge badge-active">an</span>
        @else
            <span class="badge badge-closed">aus</span>
        @endif
    </div>
    @if($k->auto_abgleich && $dok)
        <div class="automatik-zeilen">
            @foreach($dok as $d)
                <div><span>{{ $d['titel'] }}</span><span class="badge {{ $d['badge'] }}">{{ \App\Services\Gkv\GkvKassenAutomatik::DOKUMENT_STATUS[$d['status']] }}</span></div>
            @endforeach
            <div><span>Stammdaten</span><span class="badge {{ \App\Services\Gkv\GkvStammdatenAbgleich::vollstaendig($k) ? 'badge-active' : 'badge-pending' }}">{{ \App\Services\Gkv\GkvStammdatenAbgleich::vollstaendig($k) ? 'vollständig' : 'unvollständig' }}</span></div>
            <div><span>Vermittler-ID</span><span class="badge {{ $k->vermittlerId() ? 'badge-active' : 'badge-pending' }}">{{ $k->vermittlerId() ? 'hinterlegt' : 'offen' }}</span></div>
            <div><span>Ansprechpartner</span><span class="badge {{ ($k->kontakte_aktiv ?? $k->kontakte()->where('aktiv', true)->count()) > 0 ? 'badge-active' : 'badge-pending' }}">{{ ($k->kontakte_aktiv ?? $k->kontakte()->where('aktiv', true)->count()) > 0 ? 'vorhanden' : 'nicht vorhanden' }}</span></div>
        </div>
        <div class="muted" style="font-size:12px;margin-top:6px;">
            Letzte Prüfung: {{ $letzte ? $letzte->lokal()->format('d.m.Y H:i') : 'noch keine' }}
            · Nächste: {{ $naechste && $letzte ? $naechste->lokal()->format('d.m.Y') : 'beim nächsten Planerlauf' }}
        </div>
    @else
        <div class="muted" style="font-size:12px;margin-top:4px;">Keine Abrufe, keine Downloads. Gespeicherte Daten bleiben erhalten.</div>
    @endif
    @can('gkv.manage_companies')
        <form method="POST" action="{{ route('admin.gkv.kasse.automatik', $k->id) }}" style="margin-top:8px;">@csrf
            <input type="hidden" name="an" value="{{ $k->auto_abgleich ? 0 : 1 }}">
            <button class="btn {{ $k->auto_abgleich ? 'btn-ghost' : 'btn-primary' }} btn-sm" type="submit"
                @if($k->auto_abgleich) data-confirm="Automatische Beschaffung für {{ $k->name }} ausschalten? Gespeicherte Daten und Dokumente bleiben erhalten." @endif>
                {{ $k->auto_abgleich ? 'Beschaffung ausschalten' : 'Beschaffung einschalten' }}
            </button>
        </form>
    @endcan
</div>
