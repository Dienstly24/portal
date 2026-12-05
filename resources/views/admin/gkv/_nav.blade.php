{{-- Bereichs-Navigation der GKV-Zentrale; jeder Punkt nur mit dem passenden Recht. --}}
<div class="tab-row" style="margin-bottom:16px;">
    <a href="{{ route('admin.gkv.uebersicht') }}" class="tab {{ request()->routeIs('admin.gkv.uebersicht') ? 'active' : '' }}">Übersicht</a>
    <a href="{{ route('admin.gkv.kassen') }}" class="tab {{ request()->routeIs('admin.gkv.kassen', 'admin.gkv.kassen.*', 'admin.gkv.kasse.*') ? 'active' : '' }}">Krankenkassen</a>
    <a href="{{ route('admin.gkv.index') }}" class="tab {{ request()->routeIs('admin.gkv.index', 'admin.gkv.show', 'admin.gkv.create') ? 'active' : '' }}">Kunden &amp; Anträge</a>
    @can('gkv.manage_postfach')
        <a href="{{ route('admin.gkv.postfach') }}" class="tab {{ request()->routeIs('admin.gkv.postfach') ? 'active' : '' }}">Postfach</a>
    @endcan
    <a href="{{ route('admin.gkv.formulare') }}" class="tab {{ request()->routeIs('admin.gkv.formulare') ? 'active' : '' }}">Formulare &amp; Dokumente</a>
    @can('gkv.manage_provisions')
        <a href="{{ route('admin.gkv.provisionen.index') }}" class="tab {{ request()->routeIs('admin.gkv.provisionen.*') ? 'active' : '' }}">Provisionen</a>
    @endcan
    @if(\App\Services\Gkv\GkvKundenerfassungService::darfZuordnungSehen(auth()->user()))
        <a href="{{ route('admin.gkv.zuordnungen') }}" class="tab {{ request()->routeIs('admin.gkv.zuordnungen') ? 'active' : '' }}">Kundenzuordnung</a>
    @endif
    @if(auth()->user()->role === 'admin')
        <a href="{{ route('admin.gkv.einstellungen') }}" class="tab {{ request()->routeIs('admin.gkv.einstellungen') ? 'active' : '' }}">Einstellungen</a>
        <a href="{{ route('admin.gkv.sicherheit') }}" class="tab {{ request()->routeIs('admin.gkv.sicherheit') ? 'active' : '' }}">Sicherheit</a>
    @endif
</div>
