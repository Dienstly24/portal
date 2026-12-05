@php($felder = \App\Services\Gkv\GkvStammdatenAbgleich::FELDER + ['logo' => 'Logo'])
@php($zustandBadge = ['geprueft' => 'badge-active', 'abweichend' => 'badge-pending', 'vorschlag' => 'badge-waiting', 'manuell' => 'badge-open', 'fehlt' => 'badge-danger'])
@php($zustandText = ['geprueft' => 'geprüft', 'abweichend' => 'abweichend', 'vorschlag' => 'Vorschlag', 'manuell' => 'von Hand', 'fehlt' => 'fehlt'])
<div class="card" id="offiziell">
    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start;">
        <div>
            <h3 style="margin-top:0;">Offizielle Unternehmensdaten</h3>
            <p class="muted" style="font-size:12px;margin:0 0 8px;max-width:720px;">
                Werden bei eingeschalteter Beschaffung von der offiziellen Website (Startseite und Impressum) geholt. Als „geprüft" gilt nur, was dort beschriftet steht.
                Von Hand eingetragene Werte werden nie überschrieben - eine abweichende offizielle Angabe erscheint zum Übernehmen.
                Vermittler-ID und Ansprechpartner pflegen Sie selbst; sie werden nie automatisch geändert.
            </p>
        </div>
        @if($kasse->auto_abgleich && (auth()->user()->can('gkv.manage_companies') || auth()->user()->can('gkv.manage_forms')))
            <form method="POST" action="{{ route('admin.gkv.kasse.pruefen', $kasse->id) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">Jetzt prüfen</button></form>
        @endif
    </div>
    @php($abgleich = $kasse->abgleich ?? [])
    @if(! empty($abgleich['stammdaten']['meldung']) || ! empty($abgleich['dokumente']['meldung']))
        <p class="muted" style="font-size:12px;margin:0 0 8px;">Letztes Ergebnis: {{ $abgleich['stammdaten']['meldung'] ?? '' }} {{ $abgleich['dokumente']['meldung'] ?? '' }}</p>
    @endif
    <table class="table pruefstand">
        <thead><tr><th>Angabe</th><th>Eingetragen</th><th>Prüfstand</th><th>Quelle / Abruf</th><th></th></tr></thead>
        @foreach($felder as $feld => $label)
            @php($p = $pruefstaende[$feld])
            <tr>
                <td>{{ $label }}</td>
                <td>{{ $feld === 'logo' ? ($kasse->logo_pfad ? 'vorhanden' : '–') : ($kasse->{$feld} ?: '–') }}</td>
                <td><span class="badge {{ $zustandBadge[$p['zustand']] }}">{{ $zustandText[$p['zustand']] }}</span>
                    <br><span class="muted">{{ $p['text'] }}</span>
                    @if($p['vorschlag'])<br><strong>{{ $p['vorschlag'] }}</strong>@endif</td>
                <td class="muted">@if($p['quelle'])<span style="word-break:break-all;">{{ $p['quelle'] }}</span>@endif
                    @if($p['stand'])<br>{{ \Illuminate\Support\Carbon::parse($p['stand'])->lokal()->format('d.m.Y H:i') }}@endif</td>
                <td>
                    @if($p['vorschlag'] && $feld !== 'logo')
                        @can('gkv.manage_companies')
                            <form method="POST" action="{{ route('admin.gkv.kasse.vorschlag', [$kasse->id, $feld]) }}">@csrf
                                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="{{ $label }} auf „{{ $p['vorschlag'] }}" setzen?">Übernehmen</button>
                            </form>
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
    @include('admin.gkv._kasse_automatik_status', ['k' => $kasse, 'dok' => $kasse->auto_abgleich ? \App\Services\Gkv\GkvKassenAutomatik::dokumentStatus($kasse) : null])
</div>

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
            <tr><td class="muted">Fax</td><td>{{ $kasse->fax ?: '–' }}</td></tr>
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
