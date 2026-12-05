{{-- Stammdaten-Felder einer Kasse (Anlegen + Bearbeiten). $kasse darf null sein. --}}
<div class="field"><label>Name *</label><input type="text" name="name" required maxlength="150" value="{{ old('name', $kasse?->name) }}"></div>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
    <div class="field"><label>Kurzname</label><input type="text" name="kurzname" maxlength="40" value="{{ old('kurzname', $kasse?->kurzname) }}"></div>
    <div class="field"><label>IK-Nummer (9 Ziffern)</label><input type="text" name="ik_nummer" inputmode="numeric" maxlength="9" value="{{ old('ik_nummer', $kasse?->ik_nummer) }}"></div>
    <div class="field"><label>Telefon</label><input type="text" name="telefon" maxlength="50" value="{{ old('telefon', $kasse?->telefon) }}"></div>
    <div class="field"><label>Fax</label><input type="text" name="fax" maxlength="60" value="{{ old('fax', $kasse?->fax) }}"></div>
    <div class="field"><label>Allgemeine E-Mail</label><input type="email" name="email_allgemein" maxlength="190" value="{{ old('email_allgemein', $kasse?->email_allgemein) }}"></div>
</div>
<div class="field"><label>Anschrift</label><input type="text" name="anschrift" maxlength="255" value="{{ old('anschrift', $kasse?->anschrift) }}"></div>
<div class="field"><label>Website (https)</label><input type="url" name="website" maxlength="255" value="{{ old('website', $kasse?->website) }}"></div>
<div class="field"><label>Logo (PNG, JPG oder WebP, max. 1 MB - wird neu kodiert, SVG nicht erlaubt)</label><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></div>
<div class="field"><label>Interne Notiz</label><textarea name="notiz_intern" rows="3" maxlength="5000">{{ old('notiz_intern', $kasse?->notiz_intern) }}</textarea></div>
<details style="margin-bottom:12px;">
    <summary class="muted" style="cursor:pointer;">Erweiterte Konfiguration (JSON, z.B. provision_spalten)</summary>
    @php($cfg = $kasse?->config ?? [])
    @php(\Illuminate\Support\Arr::forget($cfg, 'routing'))
    <textarea name="config" rows="4" style="font-family:monospace;font-size:12px;margin-top:6px;">{{ old('config', $cfg ? json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') }}</textarea>
</details>
