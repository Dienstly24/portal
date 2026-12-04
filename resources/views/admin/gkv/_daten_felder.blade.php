@php($d = $daten ?? [])
<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
    <div class="field"><label>Versicherungsstatus</label>
        <select name="daten[versicherungsstatus]">
            <option value="">– bitte wählen –</option>
            @foreach(['beschaeftigt' => 'Beschäftigt', 'selbststaendig' => 'Selbstständig', 'student' => 'Student/in', 'rentner' => 'Rentner/in', 'arbeitslos' => 'Arbeitslos', 'familienversichert' => 'Familienversichert', 'sonstiges' => 'Sonstiges'] as $k => $l)
                <option value="{{ $k }}" @selected(($d['versicherungsstatus'] ?? old('daten.versicherungsstatus')) === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="field"><label>Bisherige Kasse</label><input type="text" name="daten[bisherige_kasse]" value="{{ $d['bisherige_kasse'] ?? old('daten.bisherige_kasse') }}" maxlength="500"></div>
    <div class="field"><label>Bisherige Versicherungsart</label><input type="text" name="daten[bisherige_versicherungsart]" value="{{ $d['bisherige_versicherungsart'] ?? old('daten.bisherige_versicherungsart') }}" maxlength="500" placeholder="z.B. pflicht, freiwillig, familienversichert"></div>
    <div class="field"><label>Familienversicherung beantragen</label>
        <select name="daten[familienversicherung]">
            <option value="nein" @selected(($d['familienversicherung'] ?? '') !== 'ja')>Nein</option>
            <option value="ja" @selected(($d['familienversicherung'] ?? '') === 'ja')>Ja</option>
        </select>
    </div>
    <div class="field"><label>Beschäftigt seit</label><input type="date" name="daten[beschaeftigt_seit]" value="{{ $d['beschaeftigt_seit'] ?? old('daten.beschaeftigt_seit') }}"></div>
    <div class="field"><label>Wechselgrund</label><input type="text" name="daten[wechselgrund]" value="{{ $d['wechselgrund'] ?? old('daten.wechselgrund') }}" maxlength="500"></div>
</div>
<div class="field"><label>Bemerkung</label><textarea name="daten[bemerkung]" rows="2" maxlength="500">{{ $d['bemerkung'] ?? old('daten.bemerkung') }}</textarea></div>
