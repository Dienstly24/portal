{{-- Formular fuer eine Beschaeftigung (neu: $b = null). --}}
<form method="POST" action="{{ $aktion }}" class="besch-form">
    @csrf
    <label style="grid-column:1/-1;">Arbeitgeber (Name mit Rechtsform) *
        <input type="text" name="arbeitgeber_name" required maxlength="150" class="eingabe" value="{{ $ag?->name }}">
    </label>
    <label>Straße<input type="text" name="arbeitgeber_strasse" maxlength="120" class="eingabe" value="{{ $ag?->strasse }}"></label>
    <label>Hausnummer<input type="text" name="arbeitgeber_hausnummer" maxlength="20" class="eingabe" value="{{ $ag?->hausnummer }}"></label>
    <label>PLZ<input type="text" name="arbeitgeber_plz" inputmode="numeric" pattern="\d{4,5}" class="eingabe" value="{{ $ag?->plz }}"></label>
    <label>Ort<input type="text" name="arbeitgeber_ort" maxlength="100" class="eingabe" value="{{ $ag?->ort }}"></label>
    <label>Betriebsnummer<input type="text" name="arbeitgeber_betriebsnummer" inputmode="numeric" pattern="\d{8}" class="eingabe" value="{{ $ag?->betriebsnummer }}"></label>
    <label>Telefon<input type="text" name="arbeitgeber_telefon" maxlength="40" class="eingabe" value="{{ $ag?->telefon }}"></label>
    <label>E-Mail<input type="email" name="arbeitgeber_email" maxlength="150" class="eingabe" value="{{ $ag?->email }}"></label>
    <label>Beginn<input type="date" name="eintritt" class="eingabe" value="{{ $b?->eintritt?->format('Y-m-d') }}"></label>
    <label>Ende<input type="date" name="austritt" class="eingabe" value="{{ $b?->austritt?->format('Y-m-d') }}"></label>
    <label>Status
        <select name="status" class="eingabe">
            @foreach(\App\Models\Beschaeftigung::STATUS as $wert => $text)
                <option value="{{ $wert }}" @selected(($b?->status ?? 'aktiv') === $wert)>{{ $text }}</option>
            @endforeach
        </select>
    </label>
    <label>Vertragsart
        <select name="vertragsart" class="eingabe">
            <option value="">–</option>
            @foreach(\App\Models\Beschaeftigung::VERTRAGSARTEN as $wert => $text)
                <option value="{{ $wert }}" @selected($b?->vertragsart === $wert)>{{ $text }}</option>
            @endforeach
        </select>
    </label>
    <label>Tätigkeit<input type="text" name="taetigkeit" maxlength="100" class="eingabe" value="{{ $b?->taetigkeit }}"></label>
    <label>Steuerklasse
        <select name="steuerklasse" class="eingabe">
            <option value="">–</option>
            @foreach([1, 2, 3, 4, 5, 6] as $k)
                <option value="{{ $k }}" @selected((string) $b?->steuerklasse === (string) $k)>{{ $k }}</option>
            @endforeach
        </select>
    </label>
    <label>Stunden / Woche<input type="number" step="0.01" min="0" max="80" name="wochenstunden" class="eingabe" value="{{ $b?->wochenstunden }}"></label>
    <label>Stunden / Monat<input type="number" step="0.01" min="0" max="400" name="monatsstunden" class="eingabe" value="{{ $b?->monatsstunden }}"></label>
    <label>Personalnummer<input type="text" name="personalnummer" maxlength="20" class="eingabe" value="{{ $b?->personalnummer }}"></label>
    <div style="grid-column:1/-1;"><button type="submit" class="btn btn-primary">Speichern</button></div>
</form>
