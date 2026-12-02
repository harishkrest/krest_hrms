<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('attendance.index') ? 'active' : '' }}" href="{{ route('attendance.index') }}">Daily Register</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('attendance.monthly') ? 'active' : '' }}" href="{{ route('attendance.monthly') }}">Monthly Muster</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('attendance.regularizations') ? 'active' : '' }}" href="{{ route('attendance.regularizations') }}">Regularisations</a></li>
</ul>
