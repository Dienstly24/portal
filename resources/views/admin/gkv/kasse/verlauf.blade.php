@php($bereiche = \App\Models\Gkv\GkvAenderung::BEREICHE)
<div class="card">
    <h3 style="margin-top:0;">Änderungsverlauf</h3>
    <p class="muted" style="font-size:12px;">Jede Änderung an dieser Kasse - wer, wann, alter und neuer Wert, Grund. Einträge lassen sich nicht bearbeiten oder löschen.</p>
    <div class="tab-row" style="margin-bottom:10px;">
        <a class="tab {{ request('bereich') ? '' : 'active' }}" href="{{ route('admin.gkv.kasse.show', [$kasse->id, 'verlauf']) }}">Alle</a>
        @foreach($bereiche as $b => $l)
            <a class="tab {{ request('bereich') === $b ? 'active' : '' }}" href="{{ route('admin.gkv.kasse.show', [$kasse->id, 'verlauf']) }}?bereich={{ $b }}">{{ $l }}</a>
        @endforeach
    </div>
    <table class="table">
        <thead><tr><th>Zeitpunkt</th><th>Von</th><th>Bereich</th><th>Aktion</th><th>Vorher</th><th>Nachher</th><th>Grund</th></tr></thead>
        @forelse($eintraege as $e)
            <tr>
                <td class="muted" style="white-space:nowrap;">{{ $e->created_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>{{ $e->user?->name ?? 'System' }}</td>
                <td>{{ $bereiche[$e->bereich] ?? $e->bereich }}</td>
                <td>{{ $e->aktion }}</td>
                <td><code style="font-size:11px;white-space:pre-wrap;">{{ $e->alt ? json_encode($e->alt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '–' }}</code></td>
                <td><code style="font-size:11px;white-space:pre-wrap;">{{ $e->neu ? json_encode($e->neu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '–' }}</code></td>
                <td>{{ $e->grund }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">Keine Einträge.</td></tr>
        @endforelse
    </table>
    <div style="margin-top:10px;">{{ $eintraege->links() }}</div>
</div>
