@extends('layouts.admin')
@section('content')
<div class="page-header">
    <div class="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">🏠</a><span class="breadcrumb-sep">›</span>
        <a href="{{ route('admin.customers') }}">Kunden</a><span class="breadcrumb-sep">›</span>
        <a href="{{ route('admin.customer', $customer->id) }}">{{ $customer->user?->name }}</a><span class="breadcrumb-sep">›</span>
        <span>Bearbeiten</span>
    </div>
    <h1 class="page-title">{{ $customer->user?->name }} bearbeiten</h1>
</div>

@if($errors->any())
<div style="background:#F9E3E3;border:1px solid #F0A0A0;border-radius:10px;padding:16px;margin-bottom:20px;max-width:800px;">
    <div style="font-weight:700;color:#A32D2D;margin-bottom:8px;">Bitte korrigieren Sie folgende Fehler:</div>
    @foreach($errors->all() as $error)
    <div style="font-size:13px;color:#A32D2D;">• {{ $error }}</div>
    @endforeach
</div>
@endif

<form method="POST" action="{{ route('admin.customer.update', $customer->id) }}" data-aenderungen-warnen>
@csrf @method('PUT')
{{-- Tabs --}}
<div style="display:flex;gap:0;border-bottom:2px solid var(--line);margin-bottom:24px;">
    <button type="button" data-h-click="1256420201" id="tab-basis" style="padding:11px 18px;border:none;background:none;cursor:pointer;font-size:13.5px;font-weight:700;color:var(--graphite);border-bottom:2px solid var(--graphite);margin-bottom:-2px;">Basisdaten</button>
    <button type="button" data-h-click="07455f39cc" id="tab-familie" style="padding:11px 18px;border:none;background:none;cursor:pointer;font-size:13.5px;font-weight:500;color:var(--ink-soft);border-bottom:2px solid transparent;margin-bottom:-2px;">Familie</button>
    <button type="button" data-h-click="ff2fed20ee" id="tab-portal" style="padding:11px 18px;border:none;background:none;cursor:pointer;font-size:13.5px;font-weight:500;color:var(--ink-soft);border-bottom:2px solid transparent;margin-bottom:-2px;">Portal-Zugang</button>
</div>

{{-- Tab: Basisdaten --}}
<div id="section-basis" class="card" style="max-width:760px;">
    <div class="card-title" style="margin-bottom:20px;">Persönliche Daten</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        @php $__np = explode(' ', trim($customer->user?->name ?? ''), 2); @endphp
        <div class="field"><label>Vorname *</label><input type="text" name="first_name" required value="{{ $__np[0] ?? '' }}" aria-label="Vorname"></div>
        <div class="field"><label>Nachname *</label><input type="text" name="last_name" required value="{{ $__np[1] ?? '' }}" aria-label="Nachname"></div>
        <div class="field"><label>Geburtsdatum</label><input type="date" name="birth_date" value="{{ old('birth_date', $customer->birth_date) }}" aria-label="Geburtsdatum"></div>
        <div class="field"><label>Geburtsort <span class="muted-2xs">(optional)</span></label><input type="text" name="birth_place" value="{{ old('birth_place', $customer->birth_place) }}" placeholder="z.B. Damaskus" aria-label="Geburtsort"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Geburtsland <span class="muted-2xs">(optional)</span></label><input type="text" name="birth_country" value="{{ old('birth_country', $customer->birth_country) }}" placeholder="z.B. Syrien" aria-label="Geburtsland"></div>
        <div class="field"><label>Staatsangehörigkeit (Code) <span class="muted-2xs">(3 Buchstaben, leer = automatisch)</span></label><input type="text" name="nationality_code" maxlength="3" value="{{ old('nationality_code', $customer->nationality_code) }}" placeholder="z.B. SYR" aria-label="Staatsangehörigkeit (Code)" style="text-transform:uppercase;"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Nationalität *</label><input type="text" name="nationality" required value="{{ old('nationality', $customer->nationality) }}" placeholder="z.B. Deutsch, Syrisch" aria-label="Nationalität"></div>
        <div class="field"><label>Beruf</label><input type="text" name="occupation" value="{{ old('occupation', $customer->occupation) }}" placeholder="z.B. Ingenieur" aria-label="Beruf"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Arbeitgeber</label><input type="text" name="employer_name" value="{{ old('employer_name', $customer->employer_name) }}" placeholder="z.B. DF Bau GmbH" aria-label="Arbeitgeber"></div>
        <div class="field"><label>Arbeitgeber-Anschrift</label><input type="text" name="employer_address" value="{{ old('employer_address', $customer->employer_address) }}" placeholder="z.B. Beethovenstraße 31, 66126 Saarbrücken" aria-label="Arbeitgeber-Anschrift"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="field"><label>Geschlecht</label>
            <select name="gender" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Geschlecht">
                <option value="">— Nicht angegeben —</option>
                @foreach(\App\Models\Customer::GENDERS as $gkey => $glabel)
                <option value="{{ $gkey }}" {{ $customer->gender === $gkey ? 'selected' : '' }}>{{ $glabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="field"><label>Familienstand</label>
            <select name="marital_status" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Familienstand">
                <option value="">—</option>
                @foreach(['ledig','verheiratet','geschieden','verwitwet'] as $ms)
                <option value="{{ $ms }}" {{ $customer->marital_status === $ms ? 'selected' : '' }}>{{ ucfirst($ms) }}</option>
                @endforeach
            </select>
        </div>
        <div class="field"><label>Sprache</label>
            <select name="preferred_lang" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Sprache">
                <option value="de" {{ $customer->preferred_lang === 'de' ? 'selected' : '' }}>Deutsch</option>
                <option value="ar" {{ $customer->preferred_lang === 'ar' ? 'selected' : '' }}>Arabisch</option>
            </select>
        </div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Kundentyp</label>
            <select name="customer_type" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Kundentyp">
                <option value="privat" {{ $customer->customer_type === 'privat' ? 'selected' : '' }}>👤 Privatkunde</option>
                <option value="firma" {{ $customer->customer_type === 'firma' ? 'selected' : '' }}>🏢 Firmenkunde</option>
            </select>
        </div>
        <div class="field"><label>Vertriebspartner (Partnerportal)</label>
            <select name="partner_id" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Vertriebspartner (Partnerportal)">
                <option value="">— Kein Partner —</option>
                @foreach($partners as $p)
                <option value="{{ $p->id }}" {{ $customer->partner_id === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div style="border-top:1px solid var(--line);padding-top:20px;margin-top:4px;">
        <div class="card-title" style="margin-bottom:16px;">Bankverbindung</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>IBAN (Haupt)</label><input type="text" name="iban" value="{{ old('iban', $customer->iban) }}" placeholder="DE89 3704 0044 ..." aria-label="IBAN (Haupt)"></div>
            <div class="field"><label>IBAN 2 (Alternativ)</label><input type="text" name="iban2" value="{{ $customer->iban2 }}" placeholder="Optional" aria-label="IBAN 2 (Alternativ)"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Kontoinhaber (falls abweichend)</label><input type="text" name="account_holder" value="{{ old('account_holder', $customer->account_holder) }}" placeholder="Optional" aria-label="Kontoinhaber (falls abweichend)"></div>
            <div class="field"><label>BIC (optional)</label><input type="text" name="bic" value="{{ old('bic', $customer->bic) }}" placeholder="Optional - bei deutschen IBAN meist ableitbar" aria-label="BIC (optional)"></div>
        </div>
    </div>
<div style="border-top:1px solid var(--line);margin-top:20px;"></div>
    <div class="card-title" style="margin-bottom:20px;">E-Mail & Telefon</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field">
            <label>E-Mail (Haupt)</label>
            {{-- Platzhalter-/leere Adressen werden als LEER angezeigt, damit der
                 Mitarbeiter sieht, dass die echte E-Mail noch fehlt. --}}
            <input type="email" name="email" value="{{ $customer->user?->hasRealEmail() ? $customer->user->email : '' }}"
                placeholder="hauptemail@beispiel.de" aria-label="hauptemail@beispiel.de">
            @if(!$customer->user?->hasRealEmail())
                <div style="font-size:12px;color:#8A5A00;background:#FEF6E7;border:1px solid #E4A11B;border-radius:7px;padding:6px 9px;margin-top:5px;">
                    ⚠ E-Mail fehlt – bitte die echte Adresse eintragen (aktiviert den Portal-Zugang).
                </div>
            @else
                <div style="font-size:11px;color:var(--ink-soft);margin-top:4px;">⚠ Login-E-Mail — Änderung betrifft den Portal-Zugang</div>
            @endif
        </div>
        <div class="field"><label>E-Mail 2 (Alternativ)</label><input type="email" name="email2" value="{{ $customer->email2 }}" placeholder="alternativ@beispiel.de" aria-label="E-Mail 2 (Alternativ)"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Telefon</label><input type="tel" name="phone" value="{{ old('phone', $customer->phone) }}" placeholder="+49 40 ..." aria-label="Telefon"></div>
        <div class="field"><label>Mobil</label><input type="tel" name="mobile" value="{{ old('mobile', $customer->mobile) }}" placeholder="+49 176 ..." aria-label="Mobil"></div>
    </div>
    <div style="border-top:1px solid var(--line);padding-top:20px;margin-top:4px;">
        <div class="card-title" style="margin-bottom:16px;">Adressen</div>
        <div style="display:grid;grid-template-columns:3fr 1fr;gap:16px;">
            <div class="field"><label>Straße</label><input type="text" name="street" value="{{ $addr['street'] ?? '' }}" placeholder="Musterstraße" aria-label="Straße"></div>
            <div class="field"><label>Nr.</label><input type="text" name="street_nr" value="{{ $addr['street_nr'] ?? '' }}" placeholder="12" aria-label="Nr."></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 2fr 1fr;gap:16px;">
            <div class="field"><label>PLZ</label><input type="text" name="plz" value="{{ $addr['plz'] ?? '' }}" placeholder="20095" aria-label="PLZ"></div>
            <div class="field"><label>Ort</label><input type="text" name="city" value="{{ $addr['city'] ?? '' }}" placeholder="Hamburg" aria-label="Ort"></div>
            <div class="field"><label>Land</label><input type="text" name="country" value="{{ $addr['country'] ?? '' }}" placeholder="Deutschland" aria-label="Land"></div>
        </div>
        <div class="field"><label>Adresse 2 (Zweitwohnsitz / Postadresse)</label><input type="text" name="address2" value="{{ $customer->address2 }}" placeholder="Optional" aria-label="Adresse 2 (Zweitwohnsitz / Postadresse)"></div>
    </div>
    <div style="border-top:1px solid var(--line);padding-top:20px;margin-top:4px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
            <div class="card-title" style="margin-bottom:0;">🏥 Kranken-, Renten- & Steuerdaten</div>
            <span style="font-size:11.5px;background:#EAF2FB;color:#185FA5;border:1px solid #CFE2F5;padding:3px 10px;border-radius:999px;">🔐 Verschlüsselt gespeichert</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Versicherungsart</label>
                <select name="health_insurance_type" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Versicherungsart">
                    <option value="">— Nicht angegeben —</option>
                    <option value="gesetzlich" {{ $customer->health_insurance_type === 'gesetzlich' ? 'selected' : '' }}>Gesetzlich</option>
                    <option value="privat" {{ $customer->health_insurance_type === 'privat' ? 'selected' : '' }}>Privat</option>
                </select>
            </div>
            <div class="field"><label>Krankenkasse</label><input type="text" name="health_insurance_company" value="{{ old('health_insurance_company', $customer->health_insurance_company) }}" placeholder="z.B. TK, AOK" aria-label="Krankenkasse"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Krankenversicherungsnummer</label><input type="text" name="health_insurance_number" value="{{ old('health_insurance_number', $customer->health_insurance_number) }}" placeholder="KV-Nummer" aria-label="Krankenversicherungsnummer"></div>
            <div class="field"><label>SV-/Rentenversicherungsnummer</label><input type="text" name="pension_insurance_number" value="{{ old('pension_insurance_number', $customer->pension_insurance_number) }}" placeholder="z.B. 65 170439 K 001" aria-label="Rentenversicherungsnummer"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Steuer-ID (optional)</label><input type="text" name="tax_id" value="{{ old('tax_id', $customer->tax_id) }}" placeholder="11-stellige Steuer-ID" aria-label="Steuer-ID (optional)"></div>
            <div class="field"><label>KV-Status</label>
                <select name="health_insurance_status" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="KV-Status">
                    <option value="">—</option>
                    @foreach(\App\Models\CustomerFamily::HEALTH_STATUS as $kvKey => $kvLabel)
                    <option value="{{ $kvKey }}" {{ old('health_insurance_status', $customer->health_insurance_status) === $kvKey ? 'selected' : '' }}>{{ $kvLabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Versicherungsbeginn</label><input type="date" name="health_insurance_start" value="{{ old('health_insurance_start', $customer->health_insurance_start ? \Carbon\Carbon::parse($customer->health_insurance_start)->format('Y-m-d') : '') }}" aria-label="Versicherungsbeginn"></div>
            <div></div>
        </div>
    </div>

</div>

{{-- Tab: Familie & Fahrzeuge --}}
<div id="section-familie" class="card" style="max-width:760px;display:none;">
    <div class="card-title" style="margin-bottom:20px;">Familie & Kinder</div>
    @php $family = $customer->family ?? collect(); @endphp
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;">
    @forelse($family as $f)
        @include('admin.partials.family_member_card', ['f' => $f, 'showDelete' => true])
    @empty
    <div style="grid-column:1/-1;text-align:center;padding:12px;color:var(--ink-soft);font-size:13px;">Keine Familienmitglieder vorhanden</div>
    @endforelse
</div>

    <div style="border:1px dashed var(--line);border-radius:10px;padding:16px;margin-top:16px;">
        <div style="font-size:13px;font-weight:600;margin-bottom:12px;">+ Neues Familienmitglied hinzufügen</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Name *</label><input type="text" name="family_name[]" placeholder="Vor- und Nachname" aria-label="Name"></div>
            <div class="field"><label>Verwandtschaft</label>
                <select name="family_relation[]" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Verwandtschaft">
                    <option>Kind</option><option>Ehepartner</option><option>Elternteil</option><option>Geschwister</option><option>Sonstige</option>
                </select>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Geburtsdatum</label><input type="date" name="family_birth[]" aria-label="Geburtsdatum"></div>
            <div class="field"><label>Krankenversicherungsnr.</label><input type="text" name="family_kv_nr[]" placeholder="z.B. A123456789" aria-label="Krankenversicherungsnr."></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Krankenkasse</label><input type="text" name="family_kv_company[]" placeholder="z.B. TK, AOK" aria-label="Krankenkasse"></div>
            <div class="field"><label>KV-Status</label>
                <select name="family_kv_status[]" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="KV-Status">
                    <option value="">—</option>
                    <option value="mitglied">Mitglied</option>
                    <option value="familienversichert">Familienversichert</option>
                </select>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="field"><label>Versicherungsbeginn</label><input type="date" name="family_kv_start[]" aria-label="Versicherungsbeginn"></div>
            <div class="field"><label>Steuernummer / Steuer-ID</label><input type="text" name="family_steuer[]" placeholder="z.B. 12 345 678 901" aria-label="Steuernummer / Steuer-ID"></div>
            <div class="field"><label>Familienstand</label>
                <select name="family_familienstand[]" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Familienstand">
                    <option value="">—</option>
                    @foreach(['ledig','verheiratet','geschieden','verwitwet'] as $ms)
                    <option value="{{ $ms }}">{{ ucfirst($ms) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field"><label>Staatsangehörigkeit</label><input type="text" name="family_nationalitaet[]" placeholder="z.B. Syrien" aria-label="Staatsangehörigkeit"></div>
            <div class="field"><label>Geschlecht</label>
                <select name="family_geschlecht[]" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Geschlecht">
                    <option value="">—</option>
                    @foreach(\App\Models\CustomerFamily::GENDERS as $gkey => $glabel)
                    <option value="{{ $gkey }}">{{ $glabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div style="font-size:12px;color:var(--ink-soft);margin-top:10px;">💡 Neue Einträge werden beim Klick auf „Speichern“ übernommen.</div>
    {{-- Familienmitglieder mit EIGENER Kundenakte (z. B. aus einer eigenen
         Gesundheitskarte entstanden) werden nicht hier erfasst, sondern im
         Kundenprofil verknuepft - dort bleibt ihr Datensatz vollstaendig
         erhalten. Die Bedienung liegt bewusst dort, weil dieses Formular ein
         einziges grosses Formular ist und ein Formular im Formular ungueltig
         waere. --}}
    <div style="border:1px solid var(--line);border-radius:10px;padding:14px;margin-top:16px;background:var(--surface-soft,#F7F5EF);">
        <div style="font-size:13px;font-weight:600;margin-bottom:6px;">👪 Familienmitglied mit eigener Kundenakte?</div>
        <div style="font-size:12.5px;color:var(--ink-soft);margin-bottom:10px;">
            Existiert das Familienmitglied bereits als eigener Kunde (z. B. über eine eigene Gesundheitskarte angelegt),
            wird es <strong>verknüpft statt neu angelegt</strong> – der bestehende Datensatz mit Verträgen, Dokumenten und Historie bleibt erhalten.
        </div>
        <a href="{{ route('admin.customer', $customer->id) }}#familie" class="btn btn-ghost" style="font-size:12.5px;">Bestehenden Kunden verknüpfen →</a>
    </div>
</div>

{{-- Tab: Firma --}}
<div id="section-firma" class="card" style="max-width:760px;display:none;">
    <div class="card-title" style="margin-bottom:20px;">Firmendaten</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="field"><label>Firmenname</label><input type="text" name="company_name" value="{{ old('company_name', $customer->company_name) }}" placeholder="Firmenname GmbH" aria-label="Firmenname"></div>
        <div class="field"><label>Rechtsform</label>
            <select name="company_type" style="width:100%;padding:10px 13px;border:1px solid var(--line);border-radius:8px;font-size:14px;" aria-label="Rechtsform">
                <option value="">—</option>
                @foreach(['Einzelunternehmen','GmbH','UG (haftungsbeschränkt)','AG','GbR','OHG','KG','GmbH & Co. KG','e.K.','e.V.'] as $t)
                <option value="{{ $t }}" {{ $customer->company_type === $t ? 'selected' : '' }}>{{ $t }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>

{{-- Tab: Portal --}}
<div id="section-portal" class="card" style="max-width:760px;display:none;">
    <div class="card-title" style="margin-bottom:20px;">Portal-Zugang</div>
    @php
        $hasPortalAccess = !str_contains($customer->user?->email ?? '', '@dienstly24.internal');
        $psEdit = $customer->portalStatus();
    @endphp
    <div style="padding:16px;border-radius:10px;background:{{ $psEdit['bg'] }};margin-bottom:20px;">
        <div style="font-weight:600;font-size:14px;color:{{ $psEdit['color'] }};">{{ $psEdit['label'] }}</div>
        <div style="font-size:12.5px;margin-top:6px;color:var(--ink-soft);">
            Einladung: {{ $customer->user?->invitation_sent_at?->lokal()->format('d.m.Y') ?? '—' }}
            · Passwort gesetzt: {{ $customer->user?->portal_password_set_at ? 'Ja' : 'Nein' }}
            · Erster Login: {{ $customer->user?->first_login_at?->lokal()->format('d.m.Y') ?? '—' }}
            · Letzter Login: {{ $customer->user?->last_login_at?->lokal()->format('d.m.Y') ?? '—' }}
        </div>
        <div style="font-size:12px;margin-top:6px;color:var(--ink-soft);">Aktionen (Einladung, Reset, Deaktivieren) finden Sie in der Kundenakte.</div>
    </div>
    @if(!$hasPortalAccess)
    <div class="field">
        <label>Echte E-Mail-Adresse eingeben (aktiviert Portal-Zugang)</label>
        <input type="email" name="portal_email" placeholder="kunde@beispiel.de" aria-label="Echte E-Mail-Adresse eingeben (aktiviert Portal-Zugang)">
        <div style="font-size:11px;color:var(--ink-soft);margin-top:4px;">Nach dem Speichern wird automatisch eine Einladungs-E-Mail an den Kunden gesendet.</div>
    </div>
    @endif
    <div class="field">
        <label>Neues Passwort setzen (optional)</label>
        <input type="password" name="new_password" placeholder="Leer lassen = kein Wechsel" aria-label="Neues Passwort setzen (optional)">
    </div>
</div>

<div class="aktionsleiste aktionsleiste-frei" style="max-width:760px;justify-content:flex-start;">
    <button type="submit" class="btn btn-emerald">
        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        Speichern
    </button>
    <a href="{{ route('admin.customer', $customer->id) }}" class="btn btn-ghost">Abbrechen</a>
    <span class="ungespeichert-hinweis" data-ungespeichert-hinweis role="status"></span>
</div>
</form>

{{-- Loesch-Formulare der Familienmitglieder: bewusst AUSSERHALB des
     Bearbeiten-Formulars. Ein Formular im Formular ist ungueltiges HTML - der
     Browser verwirft das innere, der Klick auf "Entfernen" schickte dann das
     Kunden-Formular ab (samt _method=DELETE) statt das Mitglied zu loeschen.
     Die Knoepfe in den Karten verweisen per form-Attribut hierher. --}}
@foreach(($customer->family ?? collect()) as $f)
<form method="POST" id="family-delete-{{ $f->id }}" action="{{ route('admin.customer.family.delete', $f->id) }}" style="display:none;">
    @csrf @method('DELETE')
</form>
@endforeach

<script @cspNonce>
window.IS_FIRMA = {{ ($customer->customer_type ?? 'privat') === 'firma' ? 'true' : 'false' }};
function showTab(tab) {
    ['basis','familie','portal'].forEach(t => {
        document.getElementById('section-' + t).style.display = t === tab ? 'block' : 'none';
        const btn = document.getElementById('tab-' + t);
        btn.style.fontWeight = t === tab ? '700' : '500';
        btn.style.color = t === tab ? 'var(--graphite)' : 'var(--ink-soft)';
        btn.style.borderBottomColor = t === tab ? 'var(--graphite)' : 'transparent';
    });
    var f = document.getElementById('section-firma');
    if (f) { f.style.display = (tab === 'basis' && window.IS_FIRMA) ? 'block' : 'none'; }
}
// Direktsprung per URL-Anker (z. B. aus der Kundenakte: ...bearbeiten#familie)
(function () {
    var h = (window.location.hash || '').replace('#', '');
    showTab(['familie', 'portal'].includes(h) ? h : 'basis');
})();
</script>
@include('admin.partials.phone_hints')
@endsection

{{-- Ereignis-Handler dieser Vorlage (Audit SEC-4): frueher
     onclick="…"-Attribute. Ein Attribut kann keinen CSP-Nonce
     tragen; dieses <script @cspNonce> kann es. Verdrahtet wird ueber
     data-h-<ereignis> in resources/js/ui.js. --}}
@pushOnce('cspScripts')
<script @cspNonce>
window.__h = window.__h || {};
window.__h["1256420201"] = function (event) { showTab('basis') };
window.__h["07455f39cc"] = function (event) { showTab('familie') };
window.__h["ff2fed20ee"] = function (event) { showTab('portal') };
</script>
@endPushOnce
