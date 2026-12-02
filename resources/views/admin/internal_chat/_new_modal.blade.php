<div class="d24-modal dialog-hinter" id="new-conv-modal" style="display:none;" role="dialog" aria-modal="true">
    <div class="dialog dialog-einfach" style="max-width:520px;">
        <button data-h-click="1d8410cb3f" type="button" class="dialog-zu dialog-zu-fest" aria-label="Schließen">✕</button>
        <div class="dialog-titel dialog-titel-einfach">Neue interne Unterhaltung</div>
        <form method="POST" action="{{ route('admin.chat.store') }}">
            @csrf
            <div class="field"><label>Betreff *</label><input type="text" name="subject" required maxlength="255" aria-label="Betreff"></div>
            <div class="field"><label>Team einladen (optional)</label>
                <select name="team" aria-label="Team einladen (optional)">
                    <option value="">— Kein ganzes Team —</option>
                    <option value="support">Gesamter Support</option>
                    <option value="manager">Alle Manager</option>
                    <option value="admin">Alle Admins</option>
                    <option value="all">Alle Mitarbeiter</option>
                </select>
            </div>
            <div class="field"><label>Teilnehmer *</label>
                <div style="max-height:200px;overflow-y:auto;border:1px solid var(--line);border-radius:8px;padding:10px;">
                    @foreach($staff as $u)
                    <label style="display:flex;align-items:center;gap:8px;padding:5px 0;font-size:13.5px;cursor:pointer;">
                        <input type="checkbox" name="participants[]" value="{{ $u->id }}" style="width:auto;">
                        {{ $u->name }} <span style="font-size:11px;color:var(--ink-soft);">({{ ['admin'=>'Admin','manager'=>'Manager','support'=>'Support','employee'=>'Mitarbeiter'][$u->role] ?? $u->role }})</span>
                    </label>
                    @endforeach
                </div>
                <p style="font-size:11.5px;color:var(--ink-soft);margin-top:6px;">Nur Mitarbeiter – Kunden erscheinen hier nie.</p>
            </div>
            <div class="field"><label>Erste Nachricht *</label><textarea name="body" required maxlength="5000" style="width:100%;min-height:80px;padding:10px;border:1px solid var(--line);border-radius:8px;font-family:inherit;" aria-label="Erste Nachricht"></textarea></div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Unterhaltung starten</button>
        </form>
    </div>
</div>

{{-- Ereignis-Handler dieser Vorlage (Audit SEC-4): frueher
     onclick="…"-Attribute. Ein Attribut kann keinen CSP-Nonce
     tragen; dieses <script @cspNonce> kann es. Verdrahtet wird ueber
     data-h-<ereignis> in resources/js/ui.js. --}}
@pushOnce('cspScripts')
<script @cspNonce>
window.__h = window.__h || {};
window.__h["1d8410cb3f"] = function (event) { document.getElementById('new-conv-modal').style.display='none' };
</script>
@endPushOnce
