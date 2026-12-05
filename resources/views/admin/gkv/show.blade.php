@extends('layouts.admin')
@section('content')
@php($k = $antrag->customer)
<div class="page-header">
    <h1 class="page-title">{{ $antrag->vorgangsnummer }} <span class="badge {{ \App\Models\Gkv\GkvAntrag::STATUS_BADGE[$antrag->status] ?? '' }}" style="vertical-align:middle;">{{ \App\Models\Gkv\GkvAntrag::statusText($antrag->status) }}</span></h1>
    <div class="page-sub">{{ $antrag->krankenkasse?->name }} ·
        @if($akteSichtbar)
            Kunde <a href="{{ route('admin.customer', $antrag->customer_id) }}">{{ $k?->user?->name }}</a> ({{ $k?->customer_number }})
        @else
            {{-- Ohne Akteneinsicht: nur die selbst erfassten Daten (Abschnitt 29) --}}
            Person {{ $antrag->kundenNameFuer(auth()->user()) }}
        @endif
    </div>
</div>
@include('admin.gkv._nav')

<div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:16px;align-items:start;">
<div>
    <div class="card">
        <h3 style="margin-top:0;">Antrag</h3>
        <table class="table">
            <tr><th style="width:40%;">Vermittler-ID (eingefroren)</th><td>{{ $antrag->vermittler_id_used }}</td></tr>
            <tr><th>Tarif</th><td>{{ $antrag->tarif?->name ?? '–' }}</td></tr>
            <tr><th>Beginn</th><td>{{ $antrag->beginn_datum?->format('d.m.Y') ?? '–' }}</td></tr>
            <tr><th>Mitgliedsnummer</th><td>{{ $antrag->mitgliedsnummer ?? '–' }}</td></tr>
            <tr><th>Formularfassung</th><td>{{ $antrag->vorlage ? 'v'.$antrag->vorlage->version_nr : 'noch keine' }}</td></tr>
            <tr><th>Angelegt von</th><td>{{ $antrag->ersteller?->name ?? 'Partner' }} am {{ $antrag->created_at?->lokal()->format('d.m.Y H:i') }}</td></tr>
            <tr><th>Bearbeiter</th><td>{{ $antrag->bearbeiter?->name ?? '–' }}</td></tr>
            @if($antrag->email_versendet_at)<tr><th>Versendet</th><td>{{ $antrag->email_versendet_at->lokal()->format('d.m.Y H:i') }}</td></tr>@endif
            @if($antrag->abgelehnt_grund)<tr><th>Ablehnungsgrund</th><td>{{ $antrag->abgelehnt_grund }}</td></tr>@endif
        </table>

        <details style="margin-top:12px;">
            <summary style="cursor:pointer;font-weight:600;">Antragsdaten bearbeiten</summary>
            <form method="POST" action="{{ route('admin.gkv.daten', $antrag->uuid) }}" style="margin-top:12px;">
                @csrf
                @if($antrag->status === 'entwurf')
                    <div class="field"><label>Versicherungsbeginn</label><input type="date" name="beginn_datum" value="{{ $antrag->beginn_datum?->format('Y-m-d') }}"></div>
                    @if($antrag->erfassung)
                        @include('admin.gkv._person_felder', ['person' => (array) $antrag->erfassung, 'familie' => ((array) $antrag->erfassung)['familie'] ?? []])
                        <h4 style="margin:14px 0 6px;">Antragsangaben</h4>
                    @endif
                    @include('admin.gkv._daten_felder', ['daten' => (array) $antrag->antrag_daten])
                @else
                    <p class="muted" style="font-size:13px;">Antragsdaten sind nur im Entwurf änderbar.</p>
                @endif
                <div class="field"><label>Mitgliedsnummer (von der Kasse)</label><input type="text" name="mitgliedsnummer" maxlength="30" value="{{ $antrag->mitgliedsnummer }}"></div>
                <button type="submit" class="btn btn-ghost btn-sm">Speichern</button>
            </form>
        </details>
    </div>

    @if($antrag->erfassung)
    @php($e = (array) $antrag->erfassung)
    <div class="card">
        <h3 style="margin-top:0;">Erfasste Angaben</h3>
        <p class="muted" style="font-size:12px;">Quelle des Antragsformulars. Die Kundenakte wird dadurch nicht geändert.</p>
        <table class="table">
            @foreach(\App\Services\Gkv\GkvErfassung::PERSON as $f => $label)
                @if(($e[$f] ?? '') !== '')
                    <tr><th style="width:40%;">{{ $label }}</th><td>{{ in_array($f, ['iban', 'versichertennummer', 'rentenversicherungsnummer'], true) ? '••• '.mb_substr((string) $e[$f], -4) : ($f === 'geburtsdatum' ? \Illuminate\Support\Carbon::parse($e[$f])->format('d.m.Y') : $e[$f]) }}</td></tr>
                @endif
            @endforeach
            @foreach($e['familie'] ?? [] as $m)
                <tr><th>{{ \App\Services\Gkv\GkvErfassung::ROLLEN[$m['rolle'] ?? 'kind'] ?? 'Angehörige/r' }}</th><td>{{ trim(($m['vorname'] ?? '').' '.($m['nachname'] ?? '')) }} @if(!empty($m['geburtsdatum']))· {{ \Illuminate\Support\Carbon::parse($m['geburtsdatum'])->format('d.m.Y') }}@endif</td></tr>
            @endforeach
        </table>
        @if($abweichungen !== [])
            <details style="margin-top:8px;"><summary style="cursor:pointer;font-weight:600;">Abweichungen zur Kundenakte ({{ count($abweichungen) }})</summary>
                <p class="muted" style="font-size:12px;">Die Kundenakte wird nicht automatisch angepasst - Änderungen bitte bewusst in der Akte vornehmen.</p>
                <table class="table"><thead><tr><th>Feld</th><th>Kundenakte</th><th>Antrag</th></tr></thead>
                    @foreach($abweichungen as $ab)<tr><td>{{ $ab['label'] }}</td><td>{{ $ab['akte'] }}</td><td>{{ $ab['antrag'] }}</td></tr>@endforeach
                </table>
            </details>
        @endif
    </div>
    @endif

    <div class="card">
        <h3 style="margin-top:0;">Prüfung vor Freigabe &amp; Versand</h3>
        @if($pruefung['vollstaendig'])
            <p style="color:var(--status-success);font-weight:600;margin:0 0 8px;">✓ Vollständig - keine offenen Punkte.</p>
        @else
            <ul style="margin:0 0 8px;padding-inline-start:18px;">
                @foreach($pruefung['probleme'] as $pr)<li>{{ $pr }}</li>@endforeach
            </ul>
        @endif
        <h4 style="margin:10px 0 4px;">Von der Kasse verlangte Unterlagen</h4>
        @if($pruefung['unterlagen'] === [])
            <p class="muted" style="font-size:13px;">Für diesen Antrag verlangt die Kasse keine zusätzlichen Unterlagen (Regeln unter Krankenkassen → E-Mail &amp; Versand).</p>
        @else
            <table class="table">
                @foreach($pruefung['unterlagen'] as $u)
                    <tr><td>{{ $u['label'] }}</td><td class="muted" style="font-size:12px;">{{ $u['grund'] }}</td>
                        <td>@if($u['geprueft'])<span class="badge badge-active">geprüft</span>@elseif($u['erfuellt'])<span class="badge badge-pending">vorhanden, ungeprüft</span>@else<span class="badge badge-danger">fehlt</span>@endif</td></tr>
                @endforeach
            </table>
        @endif
        <h4 style="margin:10px 0 4px;">Was an die Kasse geht</h4>
        <table class="table">
            @forelse($pruefung['versand']['dateien'] as $d)
                <tr><td>{{ $d['name'] }}</td><td class="muted">{{ strtoupper($d['format']) }}</td><td class="muted">{{ number_format($d['bytes'] / 1024, 0, ',', '.') }} KB</td></tr>
            @empty
                <tr><td class="muted">Noch keine Dateien (Antrags-PDF erzeugen, Unterlagen prüfen).</td></tr>
            @endforelse
        </table>
        <div class="muted" style="font-size:12px;">Zusammen {{ number_format($pruefung['versand']['bytes'] / 1048576, 1, ',', '.') }} MB von höchstens {{ $pruefung['versand']['max_mb'] }} MB · erlaubt: {{ strtoupper(implode(', ', $pruefung['versand']['formate'])) }} · Versandweg: {{ $pruefung['versand']['weg'] }}
            @if($pruefung['versand']['weg'] !== 'email') - die Kasse nimmt keine E-Mail an: Antrag und Anhänge im Portal/per Post einreichen und danach als „versendet" vermerken. @endif
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Unterlagen</h3>
        <p class="muted" style="font-size:12px;">Hochgeladene Dateien liegen automatisch in der Kundenakte und bleiben mit diesem Antrag verknüpft. Erkannte Inhalte sind Vorschläge - übernommen wird nur, was Sie bestätigen.</p>
        <table class="table">
            <thead><tr><th>Datei</th><th>Typ</th><th>Status</th><th>Hinweise</th><th></th></tr></thead>
            @forelse($anhaenge as $z)
                @php($an = $z['anhang'])
                <tr>
                    <td>
                        <a href="{{ \App\Services\Gkv\GkvDokumentService::link($an, auth()->user(), true) }}" target="_blank" rel="noopener">{{ $an->dokument->file_name }}</a>
                        <div class="muted" style="font-size:11px;">{{ $an->created_at?->lokal()->format('d.m.Y H:i') }} · {{ $an->hinzugefuegtVon?->name ?? 'Partner' }} · {{ number_format(((int) $an->dokument->file_size) / 1024, 0, ',', '.') }} KB @if($an->versendet_at)· versendet {{ $an->versendet_at->lokal()->format('d.m.Y') }}@endif</div>
                    </td>
                    <td>{{ \App\Services\Gkv\GkvUnterlagen::TYPEN[$an->dokumenttyp] ?? '–' }}</td>
                    <td><span class="badge {{ ['geprueft' => 'badge-active', 'abgelehnt' => 'badge-rejected'][$an->status] ?? 'badge-pending' }}">{{ \App\Models\Gkv\GkvAntragDokument::STATUS[$an->status] }}</span>@if(!$an->mitsenden)<div class="muted" style="font-size:11px;">nicht mitsenden</div>@endif</td>
                    <td class="muted" style="font-size:12px;">{{ implode(' · ', $z['warnungen']) }}</td>
                    <td>
                        @if(in_array($antrag->status, \App\Services\Gkv\GkvDokumentService::AENDERBAR_IN, true))
                        <details><summary style="cursor:pointer;">{{ $akteSichtbar ? 'Prüfen' : 'Bearbeiten' }}</summary>
                            @if($akteSichtbar)
                            <form method="POST" action="{{ route('admin.gkv.unterlagen.pruefen', [$antrag->uuid, $an->id]) }}" style="margin-top:6px;display:grid;gap:6px;min-width:240px;">
                                @csrf
                                <select class="eingabe eingabe-sm" name="dokumenttyp"><option value="">Typ wählen …</option>@foreach(\App\Services\Gkv\GkvUnterlagen::TYPEN as $tk => $tl)<option value="{{ $tk }}" @selected($an->dokumenttyp === $tk)>{{ $tl }}</option>@endforeach</select>
                                <label class="muted" style="font-size:12px;">Gültig bis <input class="eingabe eingabe-sm" type="date" name="gueltig_bis" value="{{ $an->dokument->gueltig_bis?->format('Y-m-d') }}"></label>
                                <label style="font-size:12px;"><input type="checkbox" name="mitsenden" value="1" @checked($an->mitsenden)> an die Kasse mitsenden</label>
                                <input class="eingabe eingabe-sm" type="text" name="notiz" maxlength="1000" placeholder="Notiz (optional)" value="{{ $an->notiz }}">
                                <div style="display:flex;gap:6px;">
                                    <button class="btn btn-primary btn-sm" name="status" value="geprueft" type="submit">Geprüft</button>
                                    <button class="btn btn-ghost btn-sm" name="status" value="abgelehnt" type="submit">Ablehnen</button>
                                </div>
                            </form>
                            @endif
                            <form method="POST" action="{{ route('admin.gkv.unterlagen.entfernen', [$antrag->uuid, $an->id]) }}" style="margin-top:6px;">@csrf
                                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Anhang vom Antrag entfernen? Das Dokument bleibt in der Kundenakte.">Vom Antrag entfernen</button>
                            </form>
                        </details>
                        @endif
                    </td>
                </tr>
                @php($vgl = \App\Services\Gkv\GkvDokumentService::vergleich($antrag, $an->dokument))
                @if($vgl !== [])
                <tr><td colspan="5" style="background:var(--surface-soft);">
                    <form method="POST" action="{{ route('admin.gkv.unterlagen.uebernehmen', [$antrag->uuid, $an->id]) }}">
                        @csrf
                        <div class="muted" style="font-size:12px;margin-bottom:4px;">Im Dokument erkannt ({{ $an->dokument->ai_source === 'ai' ? 'KI' : 'Texterkennung' }}) - bitte prüfen:</div>
                        <table class="table" style="margin:0;">
                            @foreach($vgl as $v)
                                <tr>
                                    <td style="width:28px;">@if(!$v['gleich'] && $antrag->status === 'entwurf')<input type="checkbox" name="felder[]" value="{{ $v['feld'] }}">@endif</td>
                                    <td>{{ $v['label'] }}</td><td>{{ $v['erkannt'] }}</td>
                                    <td class="muted">@if($v['gleich'])✓ stimmt mit dem Antrag überein @elseif($v['erfasst'] === null) im Antrag leer @else Antrag: {{ $v['erfasst'] }} @endif</td>
                                </tr>
                            @endforeach
                        </table>
                        @if($antrag->status === 'entwurf' && collect($vgl)->contains('gleich', false))<button class="btn btn-ghost btn-sm" type="submit" style="margin-top:6px;">Ausgewählte Werte übernehmen</button>@endif
                    </form>
                </td></tr>
                @endif
            @empty
                <tr><td colspan="5" class="muted">Noch keine Unterlagen.</td></tr>
            @endforelse
        </table>
        @unless($akteSichtbar)<p class="muted" style="font-size:12px;">Sie sehen hier Ihre eigenen Uploads. Die Prüfung der Unterlagen übernimmt der Innendienst von Dienstly24.</p>@endunless

        @if(in_array($antrag->status, \App\Services\Gkv\GkvDokumentService::AENDERBAR_IN, true))
        @can('gkv.edit_application')
        <form method="POST" action="{{ route('admin.gkv.unterlagen', $antrag->uuid) }}" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:10px;">
            @csrf
            <div class="field" style="margin:0;"><label>Dateien vom Computer (PDF, JPG, PNG · je max. 15 MB)</label><input type="file" name="dateien[]" multiple required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>
            <div class="field" style="margin:0;"><label>Unterlagentyp</label><select class="eingabe eingabe-sm" name="dokumenttyp"><option value="">später wählen</option>@foreach(\App\Services\Gkv\GkvUnterlagen::TYPEN as $tk => $tl)<option value="{{ $tk }}">{{ $tl }}</option>@endforeach</select></div>
            <button class="btn btn-primary btn-sm" type="submit">Hochladen</button>
        </form>
        @if($vorhandene->isNotEmpty())
        <details style="margin-top:10px;"><summary style="cursor:pointer;font-weight:600;">Vorhandene Dokumente wiederverwenden ({{ $vorhandene->count() }})</summary>
            <p class="muted" style="font-size:12px;">Ein gespeichertes Dokument gilt nicht automatisch als aktuell - bitte Aktualität prüfen.</p>
            <table class="table">
                @foreach($vorhandene as $doc)
                    <tr>
                        <td>{{ $doc->file_name }}<div class="muted" style="font-size:11px;">{{ $doc->created_at?->lokal()->format('d.m.Y') }} · {{ \App\Services\Gkv\GkvUnterlagen::TYPEN[$doc->nachweis_typ] ?? (\App\Models\Document::AI_TYPES[$doc->ai_type]['label'] ?? 'Typ unbekannt') }}</div></td>
                        <td class="muted" style="font-size:12px;">{{ implode(' · ', \App\Services\Gkv\GkvDokumentService::warnungen($doc)) }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.gkv.unterlagen.zuordnen', $antrag->uuid) }}" style="display:flex;gap:6px;">@csrf
                                <input type="hidden" name="document_id" value="{{ $doc->id }}">
                                <select class="eingabe eingabe-sm" name="dokumenttyp"><option value="">Typ …</option>@foreach(\App\Services\Gkv\GkvUnterlagen::TYPEN as $tk => $tl)<option value="{{ $tk }}" @selected($doc->nachweis_typ === $tk)>{{ $tl }}</option>@endforeach</select>
                                <button class="btn btn-ghost btn-sm" type="submit">Verwenden</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </table>
        </details>
        @endif
        @endcan
        @endif
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Formular &amp; Versand</h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            @if(in_array($antrag->status, \App\Services\Gkv\GkvAntragPdfService::ERLAUBT_IN, true))
            <form method="POST" action="{{ route('admin.gkv.pdf', $antrag->uuid) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">PDF erzeugen</button></form>
            @endif
            @if($downloadUrl)
                <a class="btn btn-ghost btn-sm" href="{{ $downloadUrl }}">PDF herunterladen (Link 5 Min. gültig)</a>
            @endif
            @if($antrag->status === 'genehmigt' && $darfSenden && ($antrag->krankenkasse?->versandweg ?? 'email') === 'email')
            <form method="POST" action="{{ route('admin.gkv.senden', $antrag->uuid) }}">@csrf
                <button class="btn btn-primary btn-sm" type="submit" data-confirm="Antrag jetzt an {{ $empfaenger ?? 'die Kasse' }} senden?">An die Kasse senden</button>
            </form>
            @endif
        </div>
        <div class="muted" style="font-size:12px;margin-top:8px;">Empfänger: {{ $empfaenger ?? 'keine Antrags-Adresse hinterlegt' }} · Versandweg: {{ $antrag->krankenkasse?->versandweg }}</div>
    </div>

    @if($akteSichtbar)
    <div class="card">
        <h3 style="margin-top:0;">Nachrichten (Kassen-Postfach)</h3>
        <p class="muted" style="font-size:12px;">Eingehende Mails ändern NIE den Status. Antworten schreibt und sendet ein Mensch.</p>
        @forelse($nachrichten as $n)
            <div class="item-row" style="padding:8px 0;border-bottom:1px solid var(--line);">
                <strong>{{ $n->richtung === 'eingehend' ? '⬅ Eingang' : '➡ Ausgang' }}</strong>
                <span class="muted">{{ $n->created_at?->lokal()->format('d.m.Y H:i') }} · {{ $n->zuordnung }}</span>
                <div>{{ $n->betreff }}</div>
                @if($n->richtung === 'eingehend' && $n->email)
                    <div class="muted" style="font-size:12px;">von {{ $n->email->from_address }}</div>
                    <div style="white-space:pre-wrap;font-size:13px;max-height:180px;overflow:auto;">{{ \Illuminate\Support\Str::limit((string) $n->email->body_text, 2000) }}</div>
                @elseif($n->richtung === 'ausgehend')
                    <div class="muted" style="font-size:12px;">an {{ $n->an_email }}</div>
                @endif
            </div>
        @empty
            <p class="muted">Noch keine Nachrichten.</p>
        @endforelse
        @if($darfSenden)
        <details style="margin-top:12px;">
            <summary style="cursor:pointer;font-weight:600;">Antwort an die Kasse schreiben</summary>
            <form method="POST" action="{{ route('admin.gkv.antworten', $antrag->uuid) }}" style="margin-top:10px;">
                @csrf
                <div class="field"><label>An</label><input type="email" name="an" required value="{{ $antrag->nachrichten->firstWhere('richtung', 'eingehend')?->email?->from_address ?? $empfaenger }}"></div>
                <div class="field"><label>Betreff</label><input type="text" name="betreff" required maxlength="200" value="Rückfrage {{ $antrag->vorgangsnummer }}"></div>
                <div class="field"><label>Text</label><textarea name="text" rows="6" required></textarea></div>
                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Nachricht jetzt senden?">Senden</button>
            </form>
        </details>
        @endif
    </div>
    @endif
</div>

<div>
    <div class="card">
        <h3 style="margin-top:0;">Status</h3>
        @if($moeglich === [])
            <p class="muted">Keine weiteren Schritte möglich.</p>
        @else
        <form method="POST" action="{{ route('admin.gkv.status', $antrag->uuid) }}">
            @csrf
            <div class="field"><label>Neuer Status</label>
                <select name="status">@foreach($moeglich as $s)<option value="{{ $s }}">{{ \App\Models\Gkv\GkvAntrag::statusText($s) }}</option>@endforeach</select>
            </div>
            <div class="field"><label>Notiz (Pflicht bei abgelehnt/zurückgezogen)</label><textarea name="notiz" rows="2" maxlength="2000"></textarea></div>
            <button class="btn btn-primary btn-sm" type="submit">Status setzen</button>
        </form>
        @endif
    </div>

    @if($mitarbeiter->isNotEmpty())
    <div class="card">
        <h3 style="margin-top:0;">Neu zuweisen</h3>
        <form method="POST" action="{{ route('admin.gkv.zuweisen', $antrag->uuid) }}">
            @csrf
            <div class="field"><select name="user_id">@foreach($mitarbeiter as $m)<option value="{{ $m->id }}" @selected($antrag->assigned_to === $m->id)>{{ $m->name }}</option>@endforeach</select></div>
            <div class="field"><input type="text" name="notiz" maxlength="500" placeholder="Notiz (optional)"></div>
            <button class="btn btn-ghost btn-sm" type="submit">Zuweisen</button>
        </form>
    </div>
    @endif

    @if($zuordnungSichtbar && $zuordnungen->isNotEmpty())
    <div class="card" style="border-left:4px solid var(--gold);">
        <h3 style="margin-top:0;">Kundenzuordnung (intern)</h3>
        <p class="muted" style="font-size:12px;">Nur für berechtigte interne Mitarbeiter sichtbar - nie für den Erfasser.</p>
        @foreach($zuordnungen as $z)
            <div style="font-size:13px;padding:4px 0;">
                <strong>{{ \App\Models\Gkv\GkvKundenzuordnung::ARTEN[$z->art] ?? $z->art }}</strong>
                <div class="muted">erfasst von {{ $z->erfasser?->name ?? '–' }} am {{ $z->created_at?->lokal()->format('d.m.Y H:i') }}</div>
                @if($z->status === 'offen')<a href="{{ route('admin.gkv.zuordnungen') }}" class="badge badge-pending">Prüfung offen</a>@endif
                @if($z->entscheidung)<div>{{ \App\Models\Gkv\GkvKundenzuordnung::ENTSCHEIDUNGEN[$z->entscheidung] }} · {{ $z->entscheider?->name }} · {{ $z->entschieden_at?->lokal()->format('d.m.Y') }}</div>@endif
            </div>
        @endforeach
    </div>
    @endif

    @if($akteSichtbar)
    @can('gkv.edit_application')
    <div class="card">
        <h3 style="margin-top:0;">Rückmeldung an den Erfasser</h3>
        <p class="muted" style="font-size:12px;">Nur dieser Text erscheint beim Erfasser (Mitarbeiter ohne Akteneinsicht bzw. Partner). Interne Notizen und Verlaufseinträge bleiben intern - keine Bestandsdaten oder Hinweise auf frühere Vorgänge hineinschreiben.</p>
        <form method="POST" action="{{ route('admin.gkv.rueckmeldung', $antrag->uuid) }}">
            @csrf
            <div class="field"><textarea name="text" rows="3" maxlength="2000" required placeholder="z. B. Bitte die Rückseite des Ausweises nachreichen."></textarea></div>
            <button class="btn btn-ghost btn-sm" type="submit">Rückmeldung speichern</button>
        </form>
    </div>
    @endcan
    @endif

    <div class="card">
        <h3 style="margin-top:0;">Verlauf</h3>
        @foreach($verlauf as $v)
            <div style="font-size:13px;padding:6px 0;border-bottom:1px solid var(--line);@if($v['rueckmeldung'])border-left:3px solid var(--status-info);padding-inline-start:8px;@endif">
                <span class="muted">{{ $v['at']?->lokal()->format('d.m.Y H:i') }}</span>
                <strong>{{ $v['rueckmeldung'] ? 'Rückmeldung' : $v['aktion'] }}</strong>
                @if($v['zu']) {{ $v['von'] ? \App\Models\Gkv\GkvAntrag::statusText($v['von']) : '–' }} → {{ \App\Models\Gkv\GkvAntrag::statusText($v['zu']) }} @endif
                @if($v['notiz'])<div class="muted">{{ $v['notiz'] }}</div>@endif
            </div>
        @endforeach
    </div>
</div>
</div>
@endsection
