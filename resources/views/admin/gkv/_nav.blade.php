{{--
    Bereichs-Navigation der GKV-Zentrale, in drei Gruppen (UX 05.12.2026):
    Taegliche Arbeit | Verwaltung | Erweitert. Jeder Punkt erscheint nur mit
    dem passenden Recht - dieselben Pruefungen wie an der Route; eine leere
    Gruppe verschwindet ganz.
--}}
@php
    $u = auth()->user();
    $istAdmin = $u->role === 'admin';
    $taeglich = array_values(array_filter([
        ['Übersicht', route('admin.gkv.uebersicht'), request()->routeIs('admin.gkv.uebersicht'), true],
        ['Neuer Antrag', route('admin.gkv.create'), request()->routeIs('admin.gkv.create'), $u->can('gkv.create_application')],
        ['Kunden & Anträge', route('admin.gkv.index'), request()->routeIs('admin.gkv.index', 'admin.gkv.show'), true],
        ['Postfach', route('admin.gkv.postfach'), request()->routeIs('admin.gkv.postfach'), $u->can('gkv.manage_postfach')],
    ], fn ($p) => $p[3]));
    $verwaltung = array_values(array_filter([
        ['Krankenkassen', route('admin.gkv.kassen'), request()->routeIs('admin.gkv.kassen', 'admin.gkv.kassen.*', 'admin.gkv.kasse.*'), true],
        ['Kundenzuordnung', route('admin.gkv.zuordnungen'), request()->routeIs('admin.gkv.zuordnungen'), \App\Services\Gkv\GkvKundenerfassungService::darfZuordnungSehen($u)],
        ['Provisionen', route('admin.gkv.provisionen.index'), request()->routeIs('admin.gkv.provisionen.*'), $u->can('gkv.manage_provisions')],
    ], fn ($p) => $p[3]));
    $erweitert = array_values(array_filter([
        ['Formulare & Dokumente', route('admin.gkv.formulare'), request()->routeIs('admin.gkv.formulare'), true],
        ['Berechtigungen', route('admin.gkv.einstellungen'), request()->routeIs('admin.gkv.einstellungen'), $istAdmin],
        ['E-Mail & Versand', route('admin.gkv.versand'), request()->routeIs('admin.gkv.versand'), $u->can('gkv.manage_contacts')],
        ['Sicherheit', route('admin.gkv.sicherheit'), request()->routeIs('admin.gkv.sicherheit'), $istAdmin],
        ['Änderungsverlauf', route('admin.gkv.verlauf'), request()->routeIs('admin.gkv.verlauf'), $u->can('gkv.manage_companies') || $u->can('gkv.manage_vermittler_id')],
    ], fn ($p) => $p[3]));
    $erweitertAktiv = collect($erweitert)->first(fn ($p) => $p[2]);
@endphp
<nav class="bereich-nav" aria-label="GKV-Bereich">
    <div class="bereich-gruppe">
        <span class="bereich-gruppe-titel">Tägliche Arbeit</span>
        <div class="tab-row">
            @foreach($taeglich as [$titel, $url, $aktiv])
                <a href="{{ $url }}" class="tab {{ $aktiv ? 'active' : '' }}">{{ $titel }}</a>
            @endforeach
        </div>
    </div>
    <div class="bereich-gruppe">
        <span class="bereich-gruppe-titel">Verwaltung</span>
        <div class="tab-row">
            @foreach($verwaltung as [$titel, $url, $aktiv])
                <a href="{{ $url }}" class="tab {{ $aktiv ? 'active' : '' }}">{{ $titel }}</a>
            @endforeach
        </div>
    </div>
    @if($erweitert !== [])
        <div class="bereich-gruppe">
            <span class="bereich-gruppe-titel">Erweitert</span>
            <details class="bereich-mehr">
                <summary class="tab-row"><span class="tab {{ $erweitertAktiv ? 'active' : '' }}">{{ $erweitertAktiv[0] ?? 'Einstellungen' }} ▾</span></summary>
                <div class="bereich-mehr-panel">
                    @foreach($erweitert as [$titel, $url, $aktiv])
                        <a href="{{ $url }}" class="{{ $aktiv ? 'active' : '' }}">{{ $titel }}</a>
                    @endforeach
                </div>
            </details>
        </div>
    @endif
</nav>
