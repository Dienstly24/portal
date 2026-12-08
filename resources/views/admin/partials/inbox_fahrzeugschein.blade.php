{{-- Fahrzeugschein im Dokumenten-Eingang (KI-149, Betreiber-Vorgabe
     08.12.2026): nur die Fahrzeugfelder, Suche ueber die FIN, Zuordnung erst
     nach Bestaetigung. Erwartet: $doc, $extracted, $match. --}}
@php
    $kfz = is_array($extracted['kfz'] ?? null) ? $extracted['kfz'] : [];
    $felder = \App\Services\Ai\TemplateParsers\FahrzeugscheinParser::BESCHRIFTUNGEN;
    $wert = function (string $feld) use ($kfz) {
        $v = $kfz[$feld] ?? null;
        if ($v === null || $v === '') {
            return null;
        }
        return match ($feld) {
            'first_registration' => \Illuminate\Support\Carbon::parse($v)->format('d.m.Y'),
            'fuel_type' => \App\Models\ContractVehicleDetail::FUEL_TYPES[$v] ?? $v,
            'transmission' => \App\Models\ContractVehicleDetail::TRANSMISSIONS[$v] ?? $v,
            default => (string) $v,
        };
    };
    $fin = $kfz['vin'] ?? null;
    $exakt = $match && ! ($match['out_of_portfolio'] ?? false) && ($match['via'] ?? null) === 'fin';
    $aehnlich = $match && ! ($match['out_of_portfolio'] ?? false) && ($match['via'] ?? null) === 'fin_aehnlich';
@endphp
<div class="fzs" data-fzs="{{ $doc->id }}">
    <table class="fzs-tabelle">
        <tbody>
        @foreach($felder as $feld => $label)
            <tr><th scope="row">{{ $label }}</th><td>{{ $wert($feld) ?? '—' }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if($exakt)
        <div class="fzs-box fzs-treffer">
            <div>✅ Fahrzeugschein stimmt überein mit Kunde: <strong>{{ $match['name'] ?? $match['customer_number'] ?? '—' }}</strong> — FIN: <strong>{{ $fin }}</strong></div>
            <div style="margin-top:6px;">Soll das Fahrzeug diesem Kunden zugeordnet werden?</div>
            <div class="fzs-knoepfe">
                <button type="button" class="btn btn-emerald btn-sm" data-h-click="fzs-ja"
                    data-url="{{ route('admin.documents.fahrzeugschein_zuordnen', $doc->id) }}" data-kunde="{{ $match['customer_id'] }}">Ja, zuordnen</button>
                <button type="button" class="btn btn-ghost btn-sm" data-h-click="inbox-zuordnen" data-doc="{{ $doc->id }}">Nein, anderen Kunden wählen</button>
            </div>
            <div class="fzs-meldung" role="status"></div>
        </div>
    @elseif($match && ($match['out_of_portfolio'] ?? false))
        <div class="fzs-box">Ein Kunde mit dieser FIN liegt außerhalb Ihres Portfolios. Bitte an Admin/Manager übergeben.</div>
    @else
        <div class="fzs-box">
            @if($aehnlich)
                <div style="margin-bottom:6px;">⚠️ Ähnliche FIN beim Kunden <strong>{{ $match['name'] ?? '—' }}</strong> ({{ $match['customer_number'] ?? '—' }}) – ein Zeichen weicht ab. Bitte im Dokument prüfen und ggf. manuell zuordnen.</div>
            @endif
            <div>Kein passender Kunde gefunden. Neues Fahrzeug anlegen oder manuell zuordnen?</div>
            <div class="fzs-knoepfe">
                <button type="button" class="btn btn-emerald btn-sm" data-h-click="fzs-neu-oeffnen">Neues Fahrzeug anlegen</button>
                <button type="button" class="btn btn-ghost btn-sm" data-h-click="inbox-zuordnen" data-doc="{{ $doc->id }}">Manuell zuordnen</button>
            </div>
            <div class="fzs-suche" hidden>
                <label class="fzs-label" for="fzs-q-{{ $doc->id }}">Für welchen Kunden soll das Fahrzeug angelegt werden?</label>
                <input id="fzs-q-{{ $doc->id }}" type="search" class="eingabe" autocomplete="off" placeholder="Name oder Kundennummer"
                    data-h-input="fzs-suchen" data-such-url="{{ route('admin.customers.search') }}"
                    data-url="{{ route('admin.documents.fahrzeug_anlegen', $doc->id) }}">
                <ul class="fzs-liste"></ul>
            </div>
            <div class="fzs-meldung" role="status"></div>
        </div>
    @endif
</div>

@pushOnce('cspScripts')
<style @cspNonce>
.fzs { margin-top:10px; }
.fzs-tabelle { border-collapse:collapse; font-size:13px; width:100%; max-width:520px; }
.fzs-tabelle th { text-align:start; font-weight:500; color:var(--ink-soft); padding:3px 12px 3px 0; white-space:nowrap; width:1%; }
.fzs-tabelle td { padding:3px 0; overflow-wrap:anywhere; }
.fzs-box { margin-top:10px; border:1px solid var(--line); background:#F7F5EF; border-radius:10px; padding:10px 12px; font-size:13px; }
.fzs-treffer { border-color:var(--emerald); background:var(--emerald-soft); }
.fzs-knoepfe { display:flex; gap:8px; flex-wrap:wrap; margin-top:8px; }
.fzs-suche { margin-top:10px; max-width:420px; }
.fzs-label { display:block; font-size:12.5px; margin-bottom:4px; }
.fzs-liste { list-style:none; margin:6px 0 0; padding:0; }
.fzs-liste button { width:100%; text-align:start; }
.fzs-liste li + li { margin-top:4px; }
.fzs-meldung:not(:empty) { margin-top:8px; font-size:12.5px; }
</style>
<script @cspNonce>
window.__h = window.__h || {};
(function () {
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function melde(el, text, fehler) {
        var box = el.closest('.fzs-box').querySelector('.fzs-meldung');
        box.textContent = text;
        box.style.color = fehler ? '#B3261E' : '';
    }
    function senden(el, url, kundeId) {
        el.disabled = true;
        return fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ customer_id: kundeId })
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (!r.ok) { throw new Error(d.message || 'Fehler ' + r.status); }
                return d;
            });
        }).catch(function (e) { el.disabled = false; melde(el, e.message, true); throw e; });
    }
    window.__h["fzs-ja"] = function () {
        var el = this;
        senden(el, el.dataset.url, el.dataset.kunde).then(function (d) {
            melde(el, (d.message || 'Zugeordnet.') + ' ', false);
            var a = document.createElement('a');
            a.href = d.customer_url; a.textContent = 'Zur Kundenakte';
            el.closest('.fzs-box').querySelector('.fzs-meldung').appendChild(a);
            el.closest('.fzs-knoepfe').hidden = true;
        }).catch(function () {});
    };
    window.__h["fzs-neu-oeffnen"] = function () {
        var s = this.closest('.fzs-box').querySelector('.fzs-suche');
        s.hidden = false;
        s.querySelector('input').focus();
    };
    var timer = null;
    window.__h["fzs-suchen"] = function () {
        var input = this, q = input.value.trim(), liste = input.parentNode.querySelector('.fzs-liste');
        clearTimeout(timer);
        if (q.length < 2) { liste.textContent = ''; return; }
        timer = setTimeout(function () {
            fetch(input.dataset.suchUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    liste.textContent = '';
                    (d.customers || []).forEach(function (k) {
                        var li = document.createElement('li'), b = document.createElement('button');
                        b.type = 'button'; b.className = 'btn btn-ghost btn-sm';
                        // Kundennamen sind Fremddaten: nur textContent.
                        b.textContent = k.name + (k.number ? ' (' + k.number + ')' : '');
                        b.addEventListener('click', function () {
                            senden(b, input.dataset.url, k.id).then(function (r) { window.location.href = r.redirect; }).catch(function () {});
                        });
                        li.appendChild(b); liste.appendChild(li);
                    });
                    if (!liste.children.length) { var li = document.createElement('li'); li.textContent = 'Kein Kunde gefunden.'; liste.appendChild(li); }
                }).catch(function () {});
        }, 250);
    };
})();
</script>
@endPushOnce
