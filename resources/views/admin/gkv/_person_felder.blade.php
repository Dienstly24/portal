{{-- Personen- und Familienangaben EINES Antrags (gkv_antraege.erfassung). Partner und Beraterwelt. --}}
@php($p = $person ?? [])
@php($fam = array_values($familie ?? []))
@php($sel = fn ($n, $v) => (string) old('person.'.$n, $p[$n] ?? '') === (string) $v)
<h4 style="margin:14px 0 6px;">Person</h4>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
    <div class="field"><label>Vorname *</label><input type="text" name="person[vorname]" required maxlength="190" value="{{ old('person.vorname', $p['vorname'] ?? '') }}"></div>
    <div class="field"><label>Nachname *</label><input type="text" name="person[nachname]" required maxlength="190" value="{{ old('person.nachname', $p['nachname'] ?? '') }}"></div>
    <div class="field"><label>Geburtsdatum *</label><input type="date" name="person[geburtsdatum]" required value="{{ old('person.geburtsdatum', $p['geburtsdatum'] ?? '') }}"></div>
    <div class="field"><label>Geschlecht</label>
        <select name="person[geschlecht]"><option value="">–</option>
            @foreach(['female' => 'weiblich', 'male' => 'männlich', 'diverse' => 'divers'] as $k => $l)<option value="{{ $k }}" @selected($sel('geschlecht', $k))>{{ $l }}</option>@endforeach
        </select>
    </div>
    <div class="field"><label>Geburtsort</label><input type="text" name="person[geburtsort]" maxlength="190" value="{{ old('person.geburtsort', $p['geburtsort'] ?? '') }}"></div>
    <div class="field"><label>Staatsangehörigkeit</label><input type="text" name="person[staatsangehoerigkeit]" maxlength="190" value="{{ old('person.staatsangehoerigkeit', $p['staatsangehoerigkeit'] ?? '') }}" placeholder="z.B. deutsch"></div>
    <div class="field"><label>Familienstand</label><input type="text" name="person[familienstand]" maxlength="190" value="{{ old('person.familienstand', $p['familienstand'] ?? '') }}"></div>
</div>
<h4 style="margin:14px 0 6px;">Anschrift &amp; Kontakt</h4>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
    <div class="field"><label>Straße</label><input type="text" name="person[strasse]" maxlength="190" value="{{ old('person.strasse', $p['strasse'] ?? '') }}"></div>
    <div class="field"><label>Hausnummer</label><input type="text" name="person[hausnummer]" maxlength="20" value="{{ old('person.hausnummer', $p['hausnummer'] ?? '') }}"></div>
    <div class="field"><label>PLZ</label><input type="text" name="person[plz]" maxlength="10" value="{{ old('person.plz', $p['plz'] ?? '') }}"></div>
    <div class="field"><label>Ort</label><input type="text" name="person[ort]" maxlength="190" value="{{ old('person.ort', $p['ort'] ?? '') }}"></div>
    <div class="field"><label>Telefon</label><input type="text" name="person[telefon]" maxlength="190" value="{{ old('person.telefon', $p['telefon'] ?? '') }}"></div>
    <div class="field"><label>E-Mail</label><input type="email" name="person[email]" maxlength="190" value="{{ old('person.email', $p['email'] ?? '') }}"></div>
</div>
<details style="margin-top:8px;">
    <summary style="cursor:pointer;font-weight:600;">Versicherung, Beruf &amp; Bank</summary>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-top:8px;">
        <div class="field"><label>Krankenversichertennummer</label><input type="text" name="person[versichertennummer]" maxlength="30" autocomplete="off" value="{{ old('person.versichertennummer', $p['versichertennummer'] ?? '') }}"></div>
        <div class="field"><label>Rentenversicherungsnummer</label><input type="text" name="person[rentenversicherungsnummer]" maxlength="30" autocomplete="off" value="{{ old('person.rentenversicherungsnummer', $p['rentenversicherungsnummer'] ?? '') }}"></div>
        <div class="field"><label>Beruf</label><input type="text" name="person[beruf]" maxlength="190" value="{{ old('person.beruf', $p['beruf'] ?? '') }}"></div>
        <div class="field"><label>Arbeitgeber</label><input type="text" name="person[arbeitgeber]" maxlength="190" value="{{ old('person.arbeitgeber', $p['arbeitgeber'] ?? '') }}"></div>
        <div class="field"><label>Anschrift des Arbeitgebers</label><input type="text" name="person[arbeitgeber_anschrift]" maxlength="190" value="{{ old('person.arbeitgeber_anschrift', $p['arbeitgeber_anschrift'] ?? '') }}"></div>
        <div class="field"><label>IBAN</label><input type="text" name="person[iban]" maxlength="40" autocomplete="off" value="{{ old('person.iban', $p['iban'] ?? '') }}"></div>
        <div class="field"><label>BIC</label><input type="text" name="person[bic]" maxlength="20" autocomplete="off" value="{{ old('person.bic', $p['bic'] ?? '') }}"></div>
        <div class="field"><label>Kontoinhaber</label><input type="text" name="person[kontoinhaber]" maxlength="190" value="{{ old('person.kontoinhaber', $p['kontoinhaber'] ?? '') }}"></div>
    </div>
</details>
<details style="margin-top:8px;" @if($fam !== [] || old('familie')) open @endif>
    <summary style="cursor:pointer;font-weight:600;">Familienangehörige (Familienversicherung)</summary>
    <p class="muted" style="font-size:12px;margin:6px 0;">Leere Zeilen werden ignoriert. Die Angaben gelten für diesen Antrag.</p>
    <table class="table">
        <thead><tr><th>Rolle</th><th>Vorname</th><th>Nachname</th><th>Geburtsdatum</th><th>Geschlecht</th><th>Versichertennr.</th></tr></thead>
        @for($i = 0; $i < max(3, count($fam) + 1) && $i < \App\Services\Gkv\GkvErfassung::MAX_FAMILIE; $i++)
            @php($m = $fam[$i] ?? [])
            <tr>
                <td><select class="eingabe eingabe-sm" name="familie[{{ $i }}][rolle]">@foreach(\App\Services\Gkv\GkvErfassung::ROLLEN as $k => $l)<option value="{{ $k }}" @selected(old("familie.$i.rolle", $m['rolle'] ?? 'kind') === $k)>{{ $l }}</option>@endforeach</select></td>
                <td><input class="eingabe eingabe-sm" type="text" name="familie[{{ $i }}][vorname]" maxlength="120" value="{{ old("familie.$i.vorname", $m['vorname'] ?? '') }}"></td>
                <td><input class="eingabe eingabe-sm" type="text" name="familie[{{ $i }}][nachname]" maxlength="120" value="{{ old("familie.$i.nachname", $m['nachname'] ?? '') }}"></td>
                <td><input class="eingabe eingabe-sm" type="date" name="familie[{{ $i }}][geburtsdatum]" value="{{ old("familie.$i.geburtsdatum", $m['geburtsdatum'] ?? '') }}"></td>
                <td><select class="eingabe eingabe-sm" name="familie[{{ $i }}][geschlecht]"><option value="">–</option>@foreach(['female' => 'w', 'male' => 'm', 'diverse' => 'd'] as $k => $l)<option value="{{ $k }}" @selected(old("familie.$i.geschlecht", $m['geschlecht'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></td>
                <td><input class="eingabe eingabe-sm" type="text" name="familie[{{ $i }}][versichertennummer]" maxlength="30" autocomplete="off" value="{{ old("familie.$i.versichertennummer", $m['versichertennummer'] ?? '') }}"></td>
            </tr>
        @endfor
    </table>
</details>
