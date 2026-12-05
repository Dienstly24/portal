<div class="card">
    <h3 style="margin-top:0;">Berechtigungen für diese Kasse</h3>
    <p class="muted" style="font-size:12px;">Anlegen, Prüfen und Senden verlangt BEIDES: das globale Recht (GKV → Einstellungen) und den Haken hier. Admins dürfen immer alles. Partner arbeiten ausschließlich im Partnerportal.</p>
    <form method="POST" action="{{ route('admin.gkv.kasse.rechte', $kasse->id) }}">
        @csrf
        <table class="table">
            <thead><tr><th>Mitarbeiter</th><th>Anträge anlegen</th><th>prüfen / freigeben</th><th>senden</th></tr></thead>
            @forelse($mitarbeiter as $m)
                @php($r = $rechte[$m->id] ?? null)
                <tr>
                    <td>{{ $m->name }} <span class="muted">{{ $m->role }}{{ $m->beschaeftigungsart === 'frei' ? ' · frei' : '' }}</span></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][erstellen]" value="1" @checked($r?->darf_erstellen) aria-label="anlegen"></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][genehmigen]" value="1" @checked($r?->darf_genehmigen) aria-label="prüfen"></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][senden]" value="1" @checked($r?->darf_senden) aria-label="senden"></td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Keine aktiven Mitarbeiter.</td></tr>
            @endforelse
        </table>
        <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
    </form>
</div>
