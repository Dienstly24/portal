@php($rollen = \App\Models\Gkv\GkvKassenKontakt::ROLLEN)
@php($routing = ($kasse->config ?? [])['routing'] ?? [])
<div class="card" id="versand">
    <h3 style="margin-top:0;">Versand an die Kasse</h3>
    <p class="muted" style="font-size:12px;">Kein Antrag geht von selbst hinaus: versendet wird nur nach Prüfung und Freigabe durch einen berechtigten Mitarbeiter.</p>
    <p>Empfänger neuer Anträge derzeit: <strong>{{ $empfaengerAntrag ?? 'keiner – Versand per E-Mail nicht möglich' }}</strong></p>
    @can('gkv.manage_contacts')
    <form method="POST" action="{{ route('admin.gkv.kasse.versand', $kasse->id) }}">
        @csrf @method('PUT')
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
            <div class="field"><label>Versandweg</label>
                <select class="eingabe eingabe-sm" name="versandweg">@foreach(\App\Models\Gkv\GkvKrankenkasse::VERSANDWEGE as $w)<option value="{{ $w }}" @selected(old('versandweg', $kasse->versandweg) === $w)>{{ ['email' => 'E-Mail', 'portal' => 'Portal der Kasse', 'post' => 'Post'][$w] ?? $w }}</option>@endforeach</select>
            </div>
            <div class="field"><label>Antrags-Adresse (Rückfall ohne Kontakt)</label><input type="email" name="antrag_email" maxlength="190" value="{{ old('antrag_email', $kasse->antrag_email) }}"></div>
            <div class="field"><label>Portal-Adresse (https)</label><input type="url" name="portal_url" maxlength="255" value="{{ old('portal_url', $kasse->portal_url) }}"></div>
            <div class="field"><label>Zuständig (Arbeitsliste)</label>
                <select class="eingabe eingabe-sm" name="zustaendig_user_id"><option value="">–</option>@foreach($mitarbeiter as $m)<option value="{{ $m->id }}" @selected((int) old('zustaendig_user_id', $kasse->zustaendig_user_id) === $m->id)>{{ $m->name }}</option>@endforeach</select>
            </div>
        </div>
        <h4>Empfänger je Nachrichtenart</h4>
        <table class="table">
            <thead><tr><th>Nachricht</th><th>Kontakt</th><th class="muted">ohne Auswahl</th></tr></thead>
            @foreach(\App\Models\Gkv\GkvKrankenkasse::NACHRICHTENARTEN as $art => $artName)
                <tr>
                    <td>{{ $artName }}</td>
                    <td><select class="eingabe eingabe-sm" name="routing[{{ $art }}]">
                        <option value="">Automatisch nach Rolle</option>
                        @foreach($kontakteAktiv as $c)<option value="{{ $c->id }}" @selected((int) ($routing[$art] ?? 0) === $c->id)>{{ $rollen[$c->rolle] ?? $c->rolle }}: {{ $c->name ?: $c->email }} {{ $c->email ? '<'.$c->email.'>' : '' }}</option>@endforeach
                    </select></td>
                    <td class="muted">Rolle „{{ $rollen[\App\Models\Gkv\GkvKrankenkasse::ROUTING_STANDARD[$art]] ?? '' }}"</td>
                </tr>
            @endforeach
        </table>
        <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
    </form>
    @else
        <table class="table">
            <tr><td class="muted">Versandweg</td><td>{{ ['email' => 'E-Mail', 'portal' => 'Portal der Kasse', 'post' => 'Post'][$kasse->versandweg] ?? $kasse->versandweg }}</td></tr>
            <tr><td class="muted">Portal-Adresse</td><td>{{ $kasse->portal_url ?: '–' }}</td></tr>
        </table>
    @endcan
</div>
