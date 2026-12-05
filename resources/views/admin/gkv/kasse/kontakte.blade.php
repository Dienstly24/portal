@php($rollen = \App\Models\Gkv\GkvKassenKontakt::ROLLEN)
<div class="card">
    <h3 style="margin-top:0;">Ansprechpartner</h3>
    <p class="muted" style="font-size:12px;">Welcher Kontakt welche Nachricht bekommt, legen Sie unten unter „Versand an die Kasse" fest. Ohne Festlegung gilt die Rolle (z.B. „Antragseingang" für neue Anträge).</p>
    <table class="table">
        <thead><tr><th>Rolle</th><th>Name / Abteilung</th><th>Kontakt</th><th>Notiz</th><th></th></tr></thead>
        @forelse($kontakte as $c)
            <tr style="{{ $c->aktiv ? '' : 'opacity:.5;' }}">
                <td><strong>{{ $rollen[$c->rolle] ?? $c->rolle }}</strong>@unless($c->aktiv)<br><span class="badge badge-closed">inaktiv</span>@endunless</td>
                <td>{{ $c->name ?: '–' }}<br><span class="muted">{{ collect([$c->abteilung, $c->funktion, $c->region])->filter()->implode(' · ') }}</span></td>
                <td>{{ $c->email }}<br><span class="muted">{{ $c->telefon }}</span></td>
                <td class="muted" style="max-width:240px;">{{ $c->notiz }}</td>
                <td style="white-space:nowrap;">
                    @can('gkv.manage_contacts')
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.show', [$kasse->id, 'kontakte']) }}?kontakt={{ $c->id }}">Bearbeiten</a>
                        <form method="POST" action="{{ route('admin.gkv.kasse.kontakt.umschalten', [$kasse->id, $c->id]) }}" style="display:inline;">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $c->aktiv ? 'Deaktivieren' : 'Aktivieren' }}</button></form>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Noch keine Ansprechpartner.</td></tr>
        @endforelse
    </table>
</div>

@can('gkv.manage_contacts')
    @php($k = $bearbeiten ? $kontakte->firstWhere('id', $bearbeiten) : null)
    <div class="card">
        <h3 style="margin-top:0;">{{ $k ? 'Ansprechpartner bearbeiten' : 'Ansprechpartner hinzufügen' }}</h3>
        <form method="POST" action="{{ $k ? route('admin.gkv.kasse.kontakt.update', [$kasse->id, $k->id]) : route('admin.gkv.kasse.kontakt', $kasse->id) }}">
            @csrf
            @if($k) @method('PUT') @endif
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
                <div class="field"><label>Rolle *</label><select name="rolle">@foreach($rollen as $r => $l)<option value="{{ $r }}" @selected(old('rolle', $k?->rolle) === $r)>{{ $l }}</option>@endforeach</select></div>
                <div class="field"><label>Name</label><input type="text" name="name" maxlength="150" value="{{ old('name', $k?->name) }}"></div>
                <div class="field"><label>Abteilung</label><input type="text" name="abteilung" maxlength="100" value="{{ old('abteilung', $k?->abteilung) }}"></div>
                <div class="field"><label>Funktion</label><input type="text" name="funktion" maxlength="100" value="{{ old('funktion', $k?->funktion) }}"></div>
                <div class="field"><label>E-Mail</label><input type="email" name="email" maxlength="190" value="{{ old('email', $k?->email) }}"></div>
                <div class="field"><label>Telefon</label><input type="text" name="telefon" maxlength="50" value="{{ old('telefon', $k?->telefon) }}"></div>
                <div class="field"><label>Region</label><input type="text" name="region" maxlength="100" value="{{ old('region', $k?->region) }}"></div>
            </div>
            <div class="field"><label>Notiz</label><input type="text" name="notiz" maxlength="1000" value="{{ old('notiz', $k?->notiz) }}"></div>
            <button class="btn btn-primary btn-sm" type="submit">{{ $k ? 'Speichern' : 'Hinzufügen' }}</button>
            @if($k)<a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.show', [$kasse->id, 'kontakte']) }}">Abbrechen</a>@endif
        </form>
    </div>
@endcan

@include('admin.gkv.kasse.versand')
