<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:16px;align-items:start;">
<div class="card">
    <h3 style="margin-top:0;">Stammdaten</h3>
    @can('gkv.manage_companies')
        <form method="POST" action="{{ route('admin.gkv.kasse.stammdaten', $kasse->id) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            @include('admin.gkv._stammdaten_felder', ['kasse' => $kasse])
            <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
        </form>
        @if($kasse->logo_pfad)
            <form method="POST" action="{{ route('admin.gkv.kasse.logo.entfernen', $kasse->id) }}" style="margin-top:8px;">@csrf
                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Logo entfernen?">Logo entfernen</button>
            </form>
        @endif
    @else
        <table class="table">
            <tr><td class="muted">Kurzname</td><td>{{ $kasse->kurzname ?: '–' }}</td></tr>
            <tr><td class="muted">IK-Nummer</td><td>{{ $kasse->ik_nummer ?: '–' }}</td></tr>
            <tr><td class="muted">Anschrift</td><td>{{ $kasse->anschrift ?: '–' }}</td></tr>
            <tr><td class="muted">Telefon</td><td>{{ $kasse->telefon ?: '–' }}</td></tr>
            <tr><td class="muted">E-Mail</td><td>{{ $kasse->email_allgemein ?: '–' }}</td></tr>
            <tr><td class="muted">Website</td><td>@if($kasse->website)<a href="{{ $kasse->website }}" target="_blank" rel="noopener noreferrer">{{ $kasse->website }}</a>@else – @endif</td></tr>
            <tr><td class="muted">Interne Notiz</td><td style="white-space:pre-line;">{{ $kasse->notiz_intern ?: '–' }}</td></tr>
        </table>
    @endcan
</div>

<div class="card">
    <h3 style="margin-top:0;">Tarife</h3>
    <table class="table">
        @forelse($tarife as $t)
            <tr style="{{ $t->aktiv ? '' : 'opacity:.5;' }}">
                <td>{{ $t->name }}</td>
                <td>{{ $t->zusatzbeitrag_prozent !== null ? number_format((float) $t->zusatzbeitrag_prozent, 2, ',', '.').' %' : '–' }}</td>
                <td class="muted">{{ $t->gueltig_ab?->format('d.m.Y') }} – {{ $t->gueltig_bis?->format('d.m.Y') }}</td>
                @can('gkv.manage_companies')
                    <td><form method="POST" action="{{ route('admin.gkv.kasse.tarif.umschalten', [$kasse->id, $t->id]) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $t->aktiv ? 'Deaktivieren' : 'Aktivieren' }}</button></form></td>
                @endcan
            </tr>
        @empty
            <tr><td class="muted">Keine Tarife.</td></tr>
        @endforelse
    </table>
    @can('gkv.manage_companies')
        <form method="POST" action="{{ route('admin.gkv.kasse.tarif', $kasse->id) }}" style="margin-top:10px;display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:8px;">
            @csrf
            <input class="eingabe eingabe-sm" type="text" name="name" required maxlength="150" placeholder="Tarifname">
            <input class="eingabe eingabe-sm" type="number" step="0.01" min="0" max="10" name="zusatzbeitrag_prozent" placeholder="Zusatzbeitrag %">
            <input class="eingabe eingabe-sm" type="date" name="gueltig_ab" aria-label="Gültig ab">
            <input class="eingabe eingabe-sm" type="date" name="gueltig_bis" aria-label="Gültig bis">
            <button class="btn btn-ghost btn-sm" type="submit">Anlegen</button>
        </form>
    @endcan
</div>
</div>
