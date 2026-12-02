<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ $currentCompany?->name ?? config('app.name', 'Krest HRMS') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/cres.css') }}?v=2" rel="stylesheet">
    @stack('styles')
</head>
<body>
@php
    $u = auth()->user();
    $platform = $u->isPlatformAdmin();
    $nav = $platform ? [
        ['Dashboard', 'platform.dashboard', 'speedometer2', null, 'platform'],
        ['__', 'SaaS'],
        ['Companies', 'platform.companies', 'buildings', null, 'platform/companies*'],
        ['Plans', 'platform.plans', 'tags', null, 'platform/plans*'],
        ['Invoices', 'platform.invoices', 'receipt', null, 'platform/invoices*'],
    ] : [
        ['Dashboard', 'dashboard', 'speedometer2', 'dashboard', 'dashboard'],
        ['__', 'People'],
        ['Employees', 'employees.index', 'people', 'employees', 'employees*'],
        ['Attendance', 'attendance.index', 'clock', 'attendance', 'attendance*'],
        ['Leave Management', 'leave.index', 'calendar-check', 'leave', 'leave*'],
        ['Approvals', 'approvals.index', 'check2-square', 'approvals', 'approvals*'],
        ['__', 'Payroll'],
        ['Payroll Processing', 'payroll.index', 'cash-stack', 'payroll', 'payroll*'],
        ['Salary Revisions', 'salary-revisions.index', 'graph-up-arrow', 'payroll', 'salary-revisions*'],
        ['Tax Declarations', 'tax-declarations.index', 'receipt-cutoff', 'payroll', 'tax-declarations*'],
        ['Statutory & Returns', 'statutory.index', 'bank', 'statutory', 'statutory*'],
        ['__', 'Gate & Security'],
        ['Visitors', 'visits.index', 'person-badge', 'gate', 'visits*'],
        ['Gate Passes', 'gate-passes.index', 'door-open', 'gate', 'gate-passes*'],
        ['Material Passes', 'material-passes.index', 'box-seam', 'gate', 'material-passes*'],
        ['__', 'Configuration'],
        ['Attendance Policy', 'attendance-policy.edit', 'sliders', 'configuration', 'attendance-policy*'],
        ['QR Gates (Kiosk)', 'attendance-points.index', 'qr-code-scan', 'configuration', 'attendance-points*'],
        ['Attendance Machines', 'devices.index', 'fingerprint', 'devices', 'devices*'],
        ['Shifts', 'shifts.index', 'clock-history', 'configuration', 'shifts*'],
        ['Leave Types & Policy', 'leave-types.index', 'calendar2-week', 'configuration', 'leave-types*'],
        ['Holidays', 'holidays.index', 'calendar-heart', 'organisation', 'holidays*'],
        ['Approval Workflows', 'approval-workflows.index', 'signpost-split', 'configuration', 'approval-workflows*'],
        ['Grades', 'grades.index', 'bar-chart-steps', 'configuration', 'grades*'],
        ['Designations', 'designations.index', 'person-vcard', 'configuration', 'designations*'],
        ['Departments', 'departments.index', 'diagram-2', 'organisation', 'departments*'],
        ['Branches', 'branches.index', 'geo-alt', 'organisation', 'branches*'],
        ['Salary Components', 'salary-components.index', 'list-columns', 'configuration', 'salary-components*'],
        ['Salary Structures', 'salary-structures.index', 'diagram-3', 'configuration', 'salary-structures*'],
        ['Statutory Rules', 'statutory-rules.index', 'journal-check', 'configuration', 'statutory-rules*'],
        ['__', 'Insights'],
        ['Reports', 'reports.index', 'file-earmark-bar-graph', 'reports', 'reports*'],
        ['__', 'Administration'],
        ['Company Settings', 'settings.company', 'building-gear', 'admin', 'settings/company*'],
        ['Users & Roles', 'users.index', 'shield-lock', 'admin', 'settings/users*'],
        ['Subscription', 'subscription.show', 'stars', 'admin', 'settings/subscription*'],
        ['Audit Log', 'audit.index', 'journal-text', 'admin', 'settings/audit*'],
    ];
    $visible = [];
    $pendingHeader = null;
    foreach ($nav as $item) {
        if ($item[0] === '__') { $pendingHeader = $item; continue; }
        if (! $platform && ! $u->canAccess($item[3])) continue;
        if ($pendingHeader) { $visible[] = $pendingHeader; $pendingHeader = null; }
        $visible[] = $item;
    }
@endphp

<aside class="sidebar" id="sidebar">
    <div class="brand"><i class="bi bi-gem"></i> KREST <span class="accent">HRMS</span>
        <small>{{ $platform ? 'Platform administration' : ($currentCompany?->name ?? '') }}</small></div>
    <nav class="nav-scroll">
        @foreach ($visible as $item)
            @if ($item[0] === '__')
                <div class="nav-section">{{ $item[1] }}</div>
            @else
                <a href="{{ route($item[1]) }}" class="nav-link {{ request()->is($item[4]) ? 'active' : '' }}">
                    <i class="bi bi-{{ $item[2] }}"></i> {{ $item[0] }}
                    @if ($item[1] === 'approvals.index' && $pendingApprovalCount)
                        <span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $pendingApprovalCount }}</span>
                    @endif
                </a>
            @endif
        @endforeach
    </nav>
    <div class="user-box d-flex align-items-center gap-2">
        <span class="avatar">{{ $u->initials() }}</span>
        <div class="small lh-sm flex-grow-1">
            <div class="fw-semibold">{{ $u->name }}</div>
            <div class="text-white-50">{{ $u->roleLabel() }}</div>
        </div>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <button class="btn btn-sm btn-link text-white-50" title="Sign out"><i class="bi bi-box-arrow-right"></i></button>
        </form>
    </div>
</aside>

<div class="main">
    <header class="topbar d-flex align-items-center gap-3">
        <button class="btn btn-light btn-sm d-lg-none" onclick="document.getElementById('sidebar').classList.toggle('show')"><i class="bi bi-list"></i></button>
        @if (! $platform && $u->canAccess('employees'))
            <form action="{{ route('employees.index') }}" class="search d-flex align-items-center px-2 flex-grow-1">
                <i class="bi bi-search"></i>
                <input name="q" class="form-control form-control-sm border-0 bg-transparent shadow-none" placeholder="Search employees..." value="{{ request('q') }}">
            </form>
        @else
            <div class="flex-grow-1"></div>
        @endif
        @if ($currentCompany)
            <span class="company-chip d-none d-md-inline" title="Company ID used to sign in"><i class="bi bi-building"></i> {{ $currentCompany->company_uid }}</span>
            @if ($currentSubscription)
                <a href="{{ route('subscription.show') }}" class="small text-white-50 text-decoration-none d-none d-lg-inline">
                    {{ $currentSubscription->plan->name }} · {{ \App\Services\SubscriptionService::usedSeats() }}/{{ $currentSubscription->employee_limit }} employees
                </a>
            @endif
        @endif
        @if (! $platform && $u->canAccess('approvals'))
            <a href="{{ route('approvals.index') }}" class="btn btn-light btn-sm position-relative" title="Pending approvals">
                <i class="bi bi-bell"></i>
                @if ($pendingApprovalCount)<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark">{{ $pendingApprovalCount }}</span>@endif
            </a>
        @endif
    </header>

    <main class="content">
        @if ($currentSubscription && $currentSubscription->status === 'trial')
            <div class="alert alert-warning py-2 small d-flex justify-content-between align-items-center no-print">
                <span><i class="bi bi-hourglass-split"></i> Trial: {{ $currentSubscription->daysLeft() }} day(s) left on the {{ $currentSubscription->plan->name }} plan.</span>
                @if ($u->isSuperAdmin())<a href="{{ route('subscription.show') }}" class="btn btn-sm btn-brass">Choose a plan</a>@endif
            </div>
        @endif
        @include('partials.flash')
        @yield('content')
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('submit', e => {
        const msg = e.target.dataset.confirm;
        if (msg && !confirm(msg)) e.preventDefault();
    });
</script>
@stack('scripts')
</body>
</html>
