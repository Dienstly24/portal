<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:16px;align-items:start;">
<div class="card">
    <h3 style="margin-top:0;">Vermittler-ID von Dienstly24 bei dieser Kasse</h3>
    <p class="muted" style="font-size:12px;">Es gibt genau EINE ID je Kasse - die des Unternehmens. Mitarbeiter, freie Mitarbeiter und Partner erhalten keine eigene. Jeder Antrag speichert die ID beim Anlegen; eine Änderung hier gilt nur für NEUE Anträge.</p>
    <div style="font-size:22px;font-weight:700;margin:10px 0;">
        @if($vermittlerId)<code>{{ $vermittlerId }}</code>@else<span class="badge badge-danger">nicht hinterlegt - keine Anträge möglich</span>@endif
    </div>
    @can('gkv.manage_vermittler_id')
        <form method="POST" action="{{ route('admin.gkv.kasse.vermittler', $kasse->id) }}">
            @csrf
            <div class="field"><label>{{ $vermittlerId ? 'Neue Vermittler-ID' : 'Vermittler-ID' }}</label><input type="text" name="vermittler_id" required maxlength="100" autocomplete="off"></div>
            @if($vermittlerId)
                <div class="field"><label>Grund der Änderung *</label><input type="text" name="grund" required maxlength="1000"></div>
            @endif
            <button class="btn btn-primary btn-sm" type="submit" @if($vermittlerId) data-confirm="Vermittler-ID ändern? Bestehende Anträge behalten ihre bisherige ID." @endif>Speichern</button>
        </form>
    @else
        <p class="muted" style="font-size:12px;">Ändern darf nur, wer das Recht „Vermittler-ID ändern" hat.</p>
    @endcan
</div>

<div class="card">
    <h3 style="margin-top:0;">Verwendung in Anträgen</h3>
    <table class="table">
        <thead><tr><th>ID im Antrag</th><th>Anträge</th></tr></thead>
        @forelse($antraegeMitId as $id => $anzahl)
            <tr><td><code>{{ $id ?: '–' }}</code> @if($id === $vermittlerId)<span class="badge badge-active">aktuell</span>@endif</td><td>{{ $anzahl }}</td></tr>
        @empty
            <tr><td colspan="2" class="muted">Noch keine Anträge.</td></tr>
        @endforelse
    </table>
</div>
</div>

<div class="card">
    <h3 style="margin-top:0;">Änderungen der Vermittler-ID</h3>
    <table class="table">
        <thead><tr><th>Zeitpunkt</th><th>Von</th><th>Alt</th><th>Neu</th><th>Grund</th></tr></thead>
        @forelse($idVerlauf as $e)
            <tr>
                <td class="muted">{{ $e->created_at?->lokal()->format('d.m.Y H:i') }}</td>
                <td>{{ $e->user?->name ?? 'System' }}</td>
                <td><code>{{ $e->alt['vermittler_id'] ?? '–' }}</code></td>
                <td><code>{{ $e->neu['vermittler_id'] ?? '–' }}</code></td>
                <td>{{ $e->grund }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Keine Änderungen protokolliert.</td></tr>
        @endforelse
    </table>
</div>
