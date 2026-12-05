@php($arten = \App\Models\Gkv\GkvFormular::ARTEN)
<div class="card">
    <h3 style="margin-top:0;">Mitgliedsantrag &amp; weitere Formulare</h3>
    <p class="muted" style="font-size:12px;">
        Eine hochgeladene PDF ist noch NICHT einsatzbereit. Ablauf: Fassung hochladen → Probelauf mit Musterdaten herunterladen und prüfen → Test erfassen → freigeben.
        Ohne bestandenen Test keine Freigabe. Das Original bleibt unverändert gespeichert (Prüfsumme). Laufende Anträge behalten ihre Fassung.
        Flache oder gescannte PDFs werden über Koordinaten befüllt - eine automatische Felderkennung per Texterkennung gibt es nicht.
    </p>
</div>

@foreach($arten as $art => $artName)
    @php($f = $formulare[$art] ?? null)
    <div class="card">
        <h4 style="margin-top:0;">{{ $artName }} @if($f)<span class="muted" style="font-weight:400;">– {{ $f->bezeichnung }}</span>@endif</h4>
        @if(! $f || $f->versionen->isEmpty())
            <p class="muted" style="margin:0;">Keine Fassung hochgeladen.</p>
        @else
            <table class="table">
                <thead><tr><th>Fassung</th><th>Datei / Typ</th><th>Gültig</th><th>Hochgeladen</th><th>Letzter Test</th><th>Aktionen</th></tr></thead>
                @foreach($f->versionen as $v)
                    @php($test = $v->tests->first())
                    <tr>
                        <td>v{{ $v->version_nr }}
                            @if($f->aktive_version_id === $v->id)<span class="badge badge-active">freigegeben</span>@endif
                            @if($v->abgelaufen())<span class="badge badge-danger">abgelaufen</span>@endif
                        </td>
                        <td>{{ $v->dateiname ?: '–' }}<br><span class="muted">{{ \App\Models\Gkv\GkvFormularVersion::TYPEN[$v->pdf_typ] ?? $v->pdf_typ }} · <code title="SHA-256 des Originals">{{ substr($v->pdf_hash, 0, 12) }}</code></span></td>
                        <td class="muted">{{ $v->gueltig_ab?->format('d.m.Y') ?? 'offen' }} – {{ $v->gueltig_bis?->format('d.m.Y') ?? 'offen' }}</td>
                        <td class="muted">{{ $v->created_at?->lokal()->format('d.m.Y H:i') }}<br>{{ $v->ersteller?->name }}</td>
                        <td>
                            @if($test)
                                <span class="badge {{ $test->ergebnis === 'ok' ? 'badge-active' : 'badge-danger' }}">{{ $test->ergebnis === 'ok' ? 'bestanden' : 'Fehler' }}</span>
                                <br><span class="muted">{{ $test->created_at?->lokal()->format('d.m.Y H:i') }} · {{ $test->user?->name }}</span>
                                @if($test->notiz)<br><span class="muted">{{ $test->notiz }}</span>@endif
                                @if(! empty($test->leere_felder))<br><span class="muted">Leere Felder: {{ implode(', ', (array) $test->leere_felder) }}</span>@endif
                            @else
                                <span class="muted">kein Test</span>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.formular.vorschau', [$kasse->id, $v->id]) }}" target="_blank" rel="noopener">Vorschau</a>
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.formular.original', [$kasse->id, $v->id]) }}">Original</a>
                                @can('gkv.manage_forms')
                                    <a class="btn btn-ghost btn-sm" href="{{ route('admin.gkv.kasse.probelauf', [$kasse->id, $v->id]) }}">Probelauf</a>
                                    @if($f->aktive_version_id !== $v->id && ! $v->abgelaufen())
                                        <form method="POST" action="{{ route('admin.gkv.kasse.fassung.freigeben', [$kasse->id, $v->id]) }}">@csrf
                                            <button class="btn btn-primary btn-sm" type="submit" @disabled($test?->ergebnis !== 'ok') data-confirm="Fassung v{{ $v->version_nr }} für neue Anträge freigeben?">Freigeben</button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                            @can('gkv.manage_forms')
                                <form method="POST" action="{{ route('admin.gkv.kasse.test', [$kasse->id, $v->id]) }}" style="display:flex;gap:4px;margin-top:6px;flex-wrap:wrap;">@csrf
                                    <select class="eingabe eingabe-sm" name="ergebnis" aria-label="Testergebnis"><option value="ok">bestanden</option><option value="fehler">Fehler</option></select>
                                    <input class="eingabe eingabe-sm" type="text" name="notiz" maxlength="2000" placeholder="Was wurde geprüft? (bei Fehler Pflicht)">
                                    <button class="btn btn-ghost btn-sm" type="submit">Test erfassen</button>
                                </form>
                                <details style="margin-top:6px;">
                                    <summary class="muted" style="cursor:pointer;font-size:12px;">Mapping ansehen / ändern (erzeugt eine neue Fassung)</summary>
                                    <form method="POST" action="{{ route('admin.gkv.kasse.formular.mapping', [$kasse->id, $v->id]) }}" style="margin-top:6px;">@csrf
                                        <textarea class="eingabe" name="field_mapping" rows="6" required style="font-family:monospace;font-size:12px;width:100%;">{{ json_encode($v->field_mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
                                        <input class="eingabe eingabe-sm" type="text" name="notiz" maxlength="1000" placeholder="Was wurde geändert?">
                                        <button class="btn btn-ghost btn-sm" type="submit">Als neue Fassung speichern</button>
                                    </form>
                                </details>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
@endforeach

@can('gkv.manage_forms')
<div class="card">
    <h3 style="margin-top:0;">Neue Fassung hochladen</h3>
    <form method="POST" action="{{ route('admin.gkv.kasse.formular', $kasse->id) }}" enctype="multipart/form-data">
        @csrf
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
            <div class="field"><label>Formularart *</label><select name="form_type">@foreach($arten as $a => $l)<option value="{{ $a }}" @selected(old('form_type') === $a)>{{ $l }}</option>@endforeach</select></div>
            <div class="field"><label>Bezeichnung *</label><input type="text" name="bezeichnung" required maxlength="150" value="{{ old('bezeichnung') }}"></div>
            <div class="field"><label>PDF-Typ *</label><select name="pdf_typ">@foreach(\App\Models\Gkv\GkvFormularVersion::TYPEN as $t => $l)<option value="{{ $t }}" @selected(old('pdf_typ') === $t)>{{ $l }}</option>@endforeach</select></div>
            <div class="field"><label>Gültig ab</label><input type="date" name="gueltig_ab" value="{{ old('gueltig_ab') }}"></div>
            <div class="field"><label>Gültig bis</label><input type="date" name="gueltig_bis" value="{{ old('gueltig_bis') }}"></div>
            <div class="field"><label>PDF (max. 20 MB) *</label><input type="file" name="pdf" accept="application/pdf" required></div>
        </div>
        <div class="field"><label>Feld-Mapping (JSON) * – Aufbau siehe docs/GKV_MODUL_PHASE2.md</label>
            <textarea class="eingabe" name="field_mapping" rows="6" required style="font-family:monospace;font-size:12px;" placeholder='{"felder":[{"quelle":"kunde.nachname","acro":"Name"}]}'>{{ old('field_mapping') }}</textarea></div>
        <div class="field"><label>Notiz</label><input type="text" name="notiz" maxlength="1000" value="{{ old('notiz') }}"></div>
        <button class="btn btn-primary btn-sm" type="submit">Fassung hochladen</button>
    </form>
</div>
@endcan

@include('admin.gkv.kasse.unterlagen')
