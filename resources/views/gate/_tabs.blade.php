<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('visits.index', 'visits.show') ? 'active' : '' }}" href="{{ route('visits.index') }}"><i class="bi bi-person-badge"></i> Visitors</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('gate-passes.*') ? 'active' : '' }}" href="{{ route('gate-passes.index') }}"><i class="bi bi-door-open"></i> Employee Gate Pass</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('material-passes.*') ? 'active' : '' }}" href="{{ route('material-passes.index') }}"><i class="bi bi-box-seam"></i> Material Pass</a></li>
    <li class="nav-item ms-auto"><a class="nav-link text-danger {{ request()->routeIs('visits.evacuation') ? 'active bg-danger text-white' : '' }}" href="{{ route('visits.evacuation') }}"><i class="bi bi-fire"></i> Evacuation List</a></li>
</ul>
