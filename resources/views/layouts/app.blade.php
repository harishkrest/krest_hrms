<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name', 'Krest HRMS') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --hr-navy:#0b2a5b; --hr-navy-2:#0e3470; --hr-blue:#1f6feb; --hr-bg:#f4f7fc; --sidebar-w:240px; }
        body { font-family: Inter, system-ui, sans-serif; background: var(--hr-bg); font-size: .9rem; color:#1b2433; }
        .sidebar { width: var(--sidebar-w); background: var(--hr-navy); position: fixed; inset: 0 auto 0 0; z-index: 1030;
                   display:flex; flex-direction:column; transition: transform .2s; }
        .sidebar .brand { padding: 1.1rem 1.25rem; color:#fff; font-weight:700; font-size:1.35rem; letter-spacing:.5px; }
        .sidebar .brand i { color:#4ea1ff; }
        .sidebar .nav-scroll { overflow-y:auto; flex:1; padding-bottom:1rem; }
        .sidebar .nav-section { color:#7f97c2; font-size:.68rem; text-transform:uppercase; letter-spacing:.08em; padding:.9rem 1.25rem .3rem; }
        .sidebar a.nav-link { color:#d4def0; padding:.5rem 1.25rem; display:flex; align-items:center; gap:.7rem; border-left:3px solid transparent; }
        .sidebar a.nav-link:hover { background: var(--hr-navy-2); color:#fff; }
        .sidebar a.nav-link.active { background: var(--hr-blue); color:#fff; border-left-color:#9cc7ff; }
        .sidebar .user-box { border-top:1px solid #1f3f75; padding:.8rem 1.25rem; color:#fff; }
        .main { margin-left: var(--sidebar-w); min-height:100vh; }
        .topbar { background:#fff; border-bottom:1px solid #e5eaf3; padding:.65rem 1.5rem; position:sticky; top:0; z-index:1020; }
        .topbar .search { max-width:440px; background:#f4f7fc; border:1px solid #e5eaf3; border-radius:10px; }
        .content { padding:1.5rem; }
        .card { border:1px solid #e5eaf3; border-radius:14px; box-shadow:0 1px 2px rgba(16,24,40,.04); }
        .card-header { background:#fff; border-bottom:1px solid #eef2f8; font-weight:600; border-radius:14px 14px 0 0 !important; }
        .stat-card .icon { width:52px; height:52px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.4rem; }
        .stat-card .value { font-size:1.6rem; font-weight:700; line-height:1.1; }
        .table > :not(caption) > * > * { padding:.6rem .75rem; }
        .table thead th { font-size:.75rem; text-transform:uppercase; letter-spacing:.03em; color:#5b6b85; background:#f8fafd; font-weight:600; }
        .avatar { width:34px; height:34px; border-radius:50%; background:#dbe8ff; color:#1f4fa8; display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.8rem; object-fit:cover; }
        .page-title { font-weight:700; font-size:1.35rem; margin:0; }
        .btn-primary { background: var(--hr-blue); border-color: var(--hr-blue); }
        .wizard-step { display:flex; flex-direction:column; align-items:center; gap:.3rem; flex:1; position:relative; color:#8592a8; }
        .wizard-step .dot { width:30px; height:30px; border-radius:50%; border:2px solid #cfd8e6; display:flex; align-items:center; justify-content:center; background:#fff; font-weight:600; z-index:1; }
        .wizard-step.done .dot, .wizard-step.current .dot { background: var(--hr-blue); border-color: var(--hr-blue); color:#fff; }
        .wizard-step.current { color:#1b2433; font-weight:600; }
        .wizard-step:not(:last-child)::after { content:''; position:absolute; top:15px; left:50%; width:100%; border-top:2px dashed #cfd8e6; }
        @media (max-width: 991px) { .sidebar { transform: translateX(-100%); } .sidebar.show { transform:none; } .main { margin-left:0; } }
        @media print { .sidebar, .topbar, .no-print { display:none !important; } .main { margin:0; } .content { padding:0; } }
    </style>
    @stack('styles')
</head>
<body>
@php
    $u = auth()->user();
    $nav = [
        ['Dashboard', 'dashboard', 'speedometer2', 'dashboard', 'dashboard'],
        ['__', 'People'],
        ['Employees', 'employees.index', 'people', 'employees', 'employees*'],
        ['Attendance', 'attendance.index', 'clock', 'attendance', 'attendance*'],
        ['Leave Management', 'leave.index', 'calendar-check', 'leave', 'leave*'],
        ['Approvals', 'approvals.index', 'check2-square', 'approvals', 'approvals*'],
        ['__', 'Payroll'],
        ['Payroll', 'payroll.index', 'cash-stack', 'payroll', 'payroll*'],
        ['Salary Structures', 'salary-structures.index', 'diagram-3', 'configuration', 'salary-structures*'],
        ['Salary Components', 'salary-components.index', 'list-columns', 'configuration', 'salary-components*'],
        ['Statutory Rules', 'statutory-rules.index', 'bank', 'configuration', 'statutory-rules*'],
        ['__', 'Gate & Security'],
        ['Visitors', 'visits.index', 'person-badge', 'gate', 'visits*'],
        ['Gate Passes', 'gate-passes.index', 'door-open', 'gate', 'gate-passes*'],
        ['Material Passes', 'material-passes.index', 'box-seam', 'gate', 'material-passes*'],
        ['__', 'Configuration'],
        ['Grades', 'grades.index', 'bar-chart-steps', 'configuration', 'grades*'],
        ['Designations', 'designations.index', 'person-vcard', 'configuration', 'designations*'],
        ['Departments', 'departments.index', 'diagram-2', 'organisation', 'departments*'],
        ['Branches', 'branches.index', 'geo-alt', 'organisation', 'branches*'],
        ['Shifts', 'shifts.index', 'clock-history', 'configuration', 'shifts*'],
        ['Leave Types', 'leave-types.index', 'calendar2-week', 'configuration', 'leave-types*'],
        ['Holidays', 'holidays.index', 'calendar-heart', 'organisation', 'holidays*'],
        ['Approval Workflows', 'approval-workflows.index', 'signpost-split', 'configuration', 'approval-workflows*'],
        ['__', 'Insights'],
        ['Reports', 'reports.index', 'file-earmark-bar-graph', 'reports', 'reports*'],
        ['__', 'Administration'],
        ['Company Settings', 'settings.company', 'building-gear', 'admin', 'settings/company*'],
        ['Users & Roles', 'users.index', 'shield-lock', 'admin', 'settings/users*'],
        ['Audit Log', 'audit.index', 'journal-text', 'admin', 'settings/audit*'],
    ];
    // Hide section headers that have no visible links under them.
    $visible = [];
    $pendingHeader = null;
    foreach ($nav as $item) {
        if ($item[0] === '__') { $pendingHeader = $item; continue; }
        if (! $u->canAccess($item[3])) continue;
        if ($pendingHeader) { $visible[] = $pendingHeader; $pendingHeader = null; }
        $visible[] = $item;
    }
@endphp

<aside class="sidebar" id="sidebar">
    <div class="brand"><i class="bi bi-shield-shaded"></i> HRMS</div>
    <nav class="nav-scroll">
        @foreach ($visible as $item)
            @if ($item[0] === '__')
                <div class="nav-section">{{ $item[1] }}</div>
            @else
                <a href="{{ route($item[1]) }}" class="nav-link {{ request()->is($item[4] === 'dashboard' ? '/' : $item[4]) ? 'active' : '' }}">
                    <i class="bi bi-{{ $item[2] }}"></i> {{ $item[0] }}
                    @if ($item[1] === 'approvals.index' && $pendingApprovalCount)
                        <span class="badge rounded-pill bg-danger ms-auto">{{ $pendingApprovalCount }}</span>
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
        <button class="btn btn-light d-lg-none" onclick="document.getElementById('sidebar').classList.toggle('show')"><i class="bi bi-list"></i></button>
        @if ($u->canAccess('employees'))
            <form action="{{ route('employees.index') }}" class="search d-flex align-items-center px-2 flex-grow-1">
                <i class="bi bi-search text-muted"></i>
                <input name="q" class="form-control border-0 bg-transparent shadow-none" placeholder="Search employees..." value="{{ request('q') }}">
            </form>
        @else
            <div class="flex-grow-1"></div>
        @endif
        <span class="text-muted small d-none d-md-inline">{{ $currentCompany?->name }}</span>
        @if ($u->canAccess('approvals'))
            <a href="{{ route('approvals.index') }}" class="btn btn-light position-relative" title="Pending approvals">
                <i class="bi bi-bell"></i>
                @if ($pendingApprovalCount)
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">{{ $pendingApprovalCount }}</span>
                @endif
            </a>
        @endif
        <span class="avatar bg-primary text-white">{{ $u->initials() }}</span>
    </header>

    <main class="content">
        @include('partials.flash')
        @yield('content')
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Confirm destructive actions: <form data-confirm="Delete this?">
    document.addEventListener('submit', e => {
        const msg = e.target.dataset.confirm;
        if (msg && !confirm(msg)) e.preventDefault();
    });
</script>
@stack('scripts')
</body>
</html>
