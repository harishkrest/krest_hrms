<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('leave.index') ? 'active' : '' }}" href="{{ route('leave.index') }}">Applications</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('leave.calendar') ? 'active' : '' }}" href="{{ route('leave.calendar') }}">Team Calendar</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('leave.balances') ? 'active' : '' }}" href="{{ route('leave.balances') }}">Balances</a></li>
    @if (auth()->user()->canAccess('configuration'))<li class="nav-item"><a class="nav-link" href="{{ route('leave-types.index') }}">Leave Types &amp; Policies</a></li>@endif
</ul>
