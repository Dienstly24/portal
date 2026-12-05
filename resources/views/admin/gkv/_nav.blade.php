{{-- Reiter des GKV-Bereichs; Punkte nur, wenn die Rolle sie oeffnen darf. --}}
<div class="tab-row" style="margin-bottom:16px;">
    <a href="{{ route('admin.gkv.index') }}" class="tab {{ request()->routeIs('admin.gkv.index', 'admin.gkv.show', 'admin.gkv.create') ? 'active' : '' }}">Anträge</a>
    @if(in_array(auth()->user()->role, ['admin', 'manager'], true))
        <a href="{{ route('admin.gkv.postfach') }}" class="tab {{ request()->routeIs('admin.gkv.postfach') ? 'active' : '' }}">Kassen-Postfach</a>
    @endif
    @can('provisionen-verwalten')
        <a href="{{ route('admin.gkv.provisionen.index') }}" class="tab {{ request()->routeIs('admin.gkv.provisionen.*') ? 'active' : '' }}">Provisionen</a>
    @endcan
    @if(auth()->user()->role === 'admin')
        <a href="{{ route('admin.gkv.kassen') }}" class="tab {{ request()->routeIs('admin.gkv.kassen', 'admin.gkv.kasse.*') ? 'active' : '' }}">Kassen</a>
        <a href="{{ route('admin.gkv.sicherheit') }}" class="tab {{ request()->routeIs('admin.gkv.sicherheit') ? 'active' : '' }}">Sicherheit</a>
    @endif
</div>
