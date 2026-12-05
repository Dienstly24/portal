{{-- Unterlagen-Regeln der Kasse (UX 05.12.2026: beim Mitgliedsantrag, Einrichtungsschritt 5). --}}
@php($uRegeln = \App\Services\Gkv\GkvUnterlagen::regelnDerKasse($kasse))
@php($uGrenzen = \App\Services\Gkv\GkvUnterlagen::anhangGrenzen($kasse))
<div class="card" id="unterlagen">
    <h3 style="margin-top:0;">Erforderliche Dokumente &amp; Anhänge</h3>
    <p class="muted" style="font-size:12px;">Nur was hier steht, verlangt die Prüfliste vor Freigabe und Versand – ohne Regel wird keine Unterlage verlangt. Die Grenzen gelten für Antragsformular plus Anhänge zusammen.</p>
    @can('gkv.manage_companies')
    <form method="POST" action="{{ route('admin.gkv.kasse.unterlagen', $kasse->id) }}">
        @csrf @method('PUT')
        <table class="table">
            <thead><tr><th>Unterlage</th><th>verlangt …</th></tr></thead>
            @for($i = 0; $i < max(4, count($uRegeln) + 2); $i++)
                <tr>
                    <td><select class="eingabe eingabe-sm" name="regeln[{{ $i }}][typ]"><option value="">–</option>@foreach(\App\Services\Gkv\GkvUnterlagen::TYPEN as $tk => $tl)<option value="{{ $tk }}" @selected(($uRegeln[$i]['typ'] ?? '') === $tk)>{{ $tl }}</option>@endforeach</select></td>
                    <td><select class="eingabe eingabe-sm" name="regeln[{{ $i }}][regel]"><option value="">–</option>@foreach(\App\Services\Gkv\GkvUnterlagen::REGELN as $rk => $rl)<option value="{{ $rk }}" @selected(($uRegeln[$i]['regel'] ?? '') === $rk)>{{ $rl }}</option>@endforeach</select></td>
                </tr>
            @endfor
        </table>
        <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:end;">
            <div class="field" style="margin:0;"><label>Höchstgröße je Versand (MB)</label><input type="number" name="max_mb" min="1" max="50" value="{{ $uGrenzen['max_mb'] }}" style="width:100px;"></div>
            <div class="field" style="margin:0;"><label>Erlaubte Formate</label>
                <div>@foreach(array_keys(\App\Services\Gkv\GkvUnterlagen::FORMATE) as $f)<label style="margin-inline-end:10px;"><input type="checkbox" name="formate[]" value="{{ $f }}" @checked(in_array($f, $uGrenzen['formate'], true))> {{ strtoupper($f) }}</label>@endforeach</div>
            </div>
            <button class="btn btn-primary btn-sm" type="submit">Speichern</button>
        </div>
    </form>
    @else
        <ul>@forelse($uRegeln as $r)<li>{{ \App\Services\Gkv\GkvUnterlagen::TYPEN[$r['typ']] }} – {{ \App\Services\Gkv\GkvUnterlagen::REGELN[$r['regel']] }}</li>@empty<li class="muted">Keine Unterlagen verlangt.</li>@endforelse</ul>
        <p class="muted">Max. {{ $uGrenzen['max_mb'] }} MB · {{ strtoupper(implode(', ', $uGrenzen['formate'])) }}</p>
    @endcan
</div>
