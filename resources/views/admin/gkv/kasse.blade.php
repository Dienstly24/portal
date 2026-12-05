@extends('layouts.admin')
@section('content')
<h1 class="page-title">{{ $kasse->name }}</h1>
<div class="page-sub">Stammdaten, Kontakte, Vermittler-IDs, Rechte, Tarife und Formulare.</div>
@include('admin.gkv._nav')

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:16px;align-items:start;">
<div class="card">
    <h3 style="margin-top:0;">Stammdaten</h3>
    <form method="POST" action="{{ route('admin.gkv.kasse.update', $kasse->id) }}">
        @csrf @method('PUT')
        <div class="field"><label>Name *</label><input type="text" name="name" required maxlength="150" value="{{ old('name', $kasse->name) }}"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="field"><label>Kurzname</label><input type="text" name="kurzname" maxlength="50" value="{{ old('kurzname', $kasse->kurzname) }}"></div>
            <div class="field"><label>IK-Nummer</label><input type="text" name="ik_nummer" maxlength="9" value="{{ old('ik_nummer', $kasse->ik_nummer) }}"></div>
            <div class="field"><label>Versandweg</label>
                <select name="versandweg">@foreach(\App\Models\Gkv\GkvKrankenkasse::VERSANDWEGE as $w)<option value="{{ $w }}" @selected($kasse->versandweg === $w)>{{ $w }}</option>@endforeach</select>
            </div>
            <div class="field"><label>Zuständig (Queue)</label>
                <select name="zustaendig_user_id"><option value="">–</option>@foreach($alleMitarbeiter as $m)<option value="{{ $m->id }}" @selected($kasse->zustaendig_user_id === $m->id)>{{ $m->name }}</option>@endforeach</select>
            </div>
        </div>
        <div class="field"><label>Antrags-Adresse (Rückfall, wenn kein Kontakt „Antragseingang")</label><input type="email" name="antrag_email" maxlength="255" value="{{ old('antrag_email', $kasse->antrag_email) }}"></div>
        <div class="field"><label>Portal-URL</label><input type="url" name="portal_url" maxlength="255" value="{{ old('portal_url', $kasse->portal_url) }}"></div>
        <div class="field"><label>Konfiguration (JSON, z.B. provision_spalten, provision_regex)</label><textarea name="config" rows="3" style="font-family:monospace;font-size:12px;">{{ old('config', $kasse->config ? json_encode($kasse->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') }}</textarea></div>
        <label style="display:flex;gap:8px;align-items:center;margin-bottom:12px;"><input type="checkbox" name="aktiv" value="1" @checked($kasse->aktiv)> Aktiv (für neue Anträge wählbar)</label>
        <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0;">Kontakte</h3>
    <table class="table">
        @forelse($kontakte as $c)
            <tr style="{{ $c->aktiv ? '' : 'opacity:.5;' }}">
                <td><strong>{{ \App\Models\Gkv\GkvKassenKontakt::ROLLEN[$c->rolle] ?? $c->rolle }}</strong><br><span class="muted">{{ $c->name }} {{ $c->region ? '· '.$c->region : '' }}</span></td>
                <td>{{ $c->email }}<br><span class="muted">{{ $c->telefon }}</span></td>
                <td><form method="POST" action="{{ route('admin.gkv.kasse.kontakt.umschalten', [$kasse->id, $c->id]) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $c->aktiv ? 'Deaktivieren' : 'Aktivieren' }}</button></form></td>
            </tr>
        @empty
            <tr><td class="muted">Noch keine Kontakte.</td></tr>
        @endforelse
    </table>
    <form method="POST" action="{{ route('admin.gkv.kasse.kontakt', $kasse->id) }}" style="margin-top:10px;">
        @csrf
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <select name="rolle">@foreach(\App\Models\Gkv\GkvKassenKontakt::ROLLEN as $r => $l)<option value="{{ $r }}">{{ $l }}</option>@endforeach</select>
            <input type="text" name="name" maxlength="150" placeholder="Name">
            <input type="email" name="email" maxlength="255" placeholder="E-Mail">
            <input type="text" name="telefon" maxlength="50" placeholder="Telefon">
            <input type="text" name="region" maxlength="100" placeholder="Region">
            <input type="text" name="notiz" maxlength="500" placeholder="Notiz">
        </div>
        <button class="btn btn-ghost btn-sm" type="submit" style="margin-top:8px;">Kontakt hinzufügen</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0;">Vermittler-IDs</h3>
    <p class="muted" style="font-size:12px;">Reihenfolge: eigene ID des Nutzers → Firmen-ID → GKV_VERMITTLER_ID_DEFAULT. Eine Änderung gilt nur für NEUE Anträge.</p>
    <table class="table">
        @forelse($nummern as $n)
            <tr style="{{ $n->aktiv ? '' : 'opacity:.5;' }}">
                <td>{{ $n->inhaber_type }} {{ $n->inhaber_id ? '#'.$n->inhaber_id : '' }}</td>
                <td><code>{{ $n->vermittler_id }}</code></td>
                <td><form method="POST" action="{{ route('admin.gkv.kasse.nummer.umschalten', [$kasse->id, $n->id]) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $n->aktiv ? 'Deaktivieren' : 'Aktivieren' }}</button></form></td>
            </tr>
        @empty
            <tr><td class="muted">Keine eigene ID hinterlegt.</td></tr>
        @endforelse
    </table>
    <form method="POST" action="{{ route('admin.gkv.kasse.nummer', $kasse->id) }}" style="margin-top:10px;display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;">
        @csrf
        <select name="inhaber_type">@foreach(\App\Models\Gkv\GkvVermittlernummer::TYPEN as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
        <select name="inhaber_id"><option value="">(Firma)</option>
            @foreach($alleMitarbeiter as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
            @foreach($partnerKonten as $m)<option value="{{ $m->id }}">Partner: {{ $m->name }}</option>@endforeach
        </select>
        <input type="text" name="vermittler_id" required maxlength="100" placeholder="ID">
        <button class="btn btn-ghost btn-sm" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0;">Rechte je Mitarbeiter</h3>
    <p class="muted" style="font-size:12px;">Admins dürfen immer alles. Ohne Haken: kein Zugriff auf Anträge dieser Kasse anlegen/senden/genehmigen.</p>
    <form method="POST" action="{{ route('admin.gkv.kasse.rechte', $kasse->id) }}">
        @csrf
        <table class="table">
            <thead><tr><th>Mitarbeiter</th><th>erstellen</th><th>senden</th><th>genehmigen</th></tr></thead>
            @foreach($mitarbeiter as $m)
                @php($r = $rechte[$m->id] ?? null)
                <tr>
                    <td>{{ $m->name }} <span class="muted">{{ $m->role }}</span></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][erstellen]" value="1" @checked($r?->darf_erstellen)></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][senden]" value="1" @checked($r?->darf_senden)></td>
                    <td><input type="checkbox" name="rechte[{{ $m->id }}][genehmigen]" value="1" @checked($r?->darf_genehmigen)></td>
                </tr>
            @endforeach
        </table>
        <button class="btn btn-primary btn-sm" type="submit">Rechte speichern</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0;">Tarife</h3>
    <table class="table">
        @forelse($tarife as $t)
            <tr style="{{ $t->aktiv ? '' : 'opacity:.5;' }}">
                <td>{{ $t->name }}</td>
                <td>{{ $t->zusatzbeitrag_prozent !== null ? number_format((float) $t->zusatzbeitrag_prozent, 2, ',', '.').' %' : '–' }}</td>
                <td class="muted">{{ $t->gueltig_ab?->format('d.m.Y') }} – {{ $t->gueltig_bis?->format('d.m.Y') }}</td>
                <td><form method="POST" action="{{ route('admin.gkv.kasse.tarif.umschalten', [$kasse->id, $t->id]) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $t->aktiv ? 'Deaktivieren' : 'Aktivieren' }}</button></form></td>
            </tr>
        @empty
            <tr><td class="muted">Keine Tarife.</td></tr>
        @endforelse
    </table>
    <form method="POST" action="{{ route('admin.gkv.kasse.tarif', $kasse->id) }}" style="margin-top:10px;display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:8px;">
        @csrf
        <input type="text" name="name" required maxlength="150" placeholder="Tarifname">
        <input type="number" step="0.01" min="0" max="10" name="zusatzbeitrag_prozent" placeholder="Zusatzbeitrag %">
        <input type="date" name="gueltig_ab">
        <input type="date" name="gueltig_bis">
        <button class="btn btn-ghost btn-sm" type="submit">Anlegen</button>
    </form>
</div>
</div>

<div class="card">
    <h3 style="margin-top:0;">Formulare &amp; Fassungen</h3>
    <p class="muted" style="font-size:12px;">Ablauf: Fassung hochladen → Probelauf (Musterdaten) herunterladen und prüfen → Test als „ok" erfassen → aktivieren. Ohne bestandenen Test keine Aktivierung. Laufende Anträge behalten ihre Fassung.</p>
    @foreach($formulare as $f)
        <h4>{{ $f->bezeichnung }} <span class="muted">({{ $f->form_type }})</span></h4>
        <table class="table">
            <thead><tr><th>Fassung</th><th>Typ</th><th>Stand</th><th>Letzter Test</th><th>Aktionen</th></tr></thead>
            @foreach($f->versionen as $v)
                @php($test = $v->tests->first())
                <tr>
                    <td>v{{ $v->version_nr }} @if($f->aktive_version_id === $v->id)<span class="badge badge-active">aktiv</span>@endif</td>
                    <td>{{ $v->pdf_typ }}</td>
                    <td class="muted">{{ $v->version_date?->format('d.m.Y') }}</td>
                    <td>@if($test){{ $test->ergebnis }} <span class="muted">{{ $test->created_at?->lokal()->format('d.m.Y H:i') }}</span>@else <span class="muted">kein Test</span>@endif</td>
                    <td style="display:flex;gap:6px;flex-wrap:wrap;">
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.probelauf', [$kasse->id, $v->id]) }}">Probelauf</a>
                        <form method="POST" action="{{ route('admin.gkv.kasse.test', [$kasse->id, $v->id]) }}" style="display:flex;gap:4px;">@csrf
                            <select name="ergebnis"><option value="ok">ok</option><option value="fehler">fehler</option></select>
                            <input type="text" name="notiz" maxlength="2000" placeholder="Notiz">
                            <button class="btn btn-ghost btn-sm" type="submit">Test erfassen</button>
                        </form>
                        @if($f->aktive_version_id !== $v->id)
                        <form method="POST" action="{{ route('admin.gkv.kasse.aktivieren', [$kasse->id, $v->id]) }}">@csrf<button class="btn btn-primary btn-sm" type="submit" data-confirm="Fassung v{{ $v->version_nr }} für neue Anträge aktivieren?">Aktivieren</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    @endforeach
    <form method="POST" action="{{ route('admin.gkv.kasse.formular', $kasse->id) }}" enctype="multipart/form-data" style="margin-top:12px;">
        @csrf
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;">
            <input type="text" name="bezeichnung" required maxlength="150" placeholder="Bezeichnung, z.B. Mitgliedsantrag" value="{{ old('bezeichnung') }}">
            <input type="text" name="form_type" maxlength="40" placeholder="mitgliedsantrag" value="{{ old('form_type') }}">
            <select name="pdf_typ">@foreach(\App\Models\Gkv\GkvFormularVersion::TYPEN as $t => $l)<option value="{{ $t }}">{{ $l }}</option>@endforeach</select>
            <input type="date" name="version_date" value="{{ old('version_date') }}">
            <input type="file" name="pdf" accept="application/pdf" required>
        </div>
        <div class="field" style="margin-top:8px;"><label>Feld-Mapping (JSON) – siehe docs/GKV_MODUL_PHASE2.md</label>
            <textarea name="field_mapping" rows="6" required style="font-family:monospace;font-size:12px;" placeholder='{"felder":[{"quelle":"kunde.nachname","acro":"Name"}]}'>{{ old('field_mapping') }}</textarea></div>
        <input type="text" name="notiz" maxlength="500" placeholder="Notiz" style="margin-bottom:8px;">
        <button class="btn btn-primary btn-sm" type="submit">Neue Fassung hochladen</button>
    </form>
</div>
@endsection
