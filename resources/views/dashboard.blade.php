@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="page-title">Dashboard</h1>
    <span class="text-muted"><i class="bi bi-calendar3 me-1"></i>{{ now()->format('D, d M Y') }}</span>
</div>

@php
    $cards = [
        ['Total Employees', number_format($stats['total']), 'people-fill', 'primary', $stats['total_change'], 'vs last month'],
        ['Present Today', number_format($stats['present']), 'calendar-check-fill', 'success', $stats['present_pct'], 'of workforce'],
        ['On Leave', number_format($stats['on_leave']), 'calendar-x-fill', 'warning', $stats['on_leave_pct'], 'of workforce'],
        ['Visitors Today', number_format($stats['visitors']), 'person-badge-fill', 'info', $stats['visitors_change'], 'vs yesterday'],
    ];
@endphp
<div class="row g-3 mb-3">
    @foreach ($cards as [$label, $value, $icon, $color, $pct, $hint])
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
                <div class="icon bg-{{ $color }}-subtle text-{{ $color }}"><i class="bi bi-{{ $icon }}"></i></div>
                <div>
                    <div class="text-muted small">{{ $label }}</div>
                    <div class="value">{{ $value }}</div>
                    <div class="small {{ $pct >= 0 ? 'text-success' : 'text-danger' }}">
                        <i class="bi bi-arrow-{{ $pct >= 0 ? 'up' : 'down' }}"></i> {{ abs($pct) }}% <span class="text-muted">{{ $hint }}</span>
                    </div>
                </div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">Attendance Overview</div>
            <div class="card-body d-flex align-items-center gap-3">
                <div style="width:170px;height:170px;position:relative">
                    <canvas id="attDonut"></canvas>
                    <div class="position-absolute top-50 start-50 translate-middle text-center">
                        <div class="fs-3 fw-bold">{{ $stats['present_pct'] }}%</div><div class="small text-muted">Present</div>
                    </div>
                </div>
                <ul class="list-unstyled small mb-0 flex-grow-1">
                    <li class="d-flex justify-content-between mb-2"><span><i class="bi bi-circle-fill text-success me-1"></i>Present</span><b>{{ $stats['present'] }}</b></li>
                    <li class="d-flex justify-content-between mb-2"><span><i class="bi bi-circle-fill text-primary me-1"></i>Absent</span><b>{{ $stats['absent'] }}</b></li>
                    <li class="d-flex justify-content-between"><span><i class="bi bi-circle-fill text-warning me-1"></i>On Leave</span><b>{{ $stats['on_leave'] }}</b></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between">Department Wise Employees
                <a href="{{ route('departments.index') }}" class="small">Manage</a></div>
            <div class="card-body"><canvas id="deptBar" height="190"></canvas></div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card h-100">
            <div class="card-header">Today's Activities</div>
            <ul class="list-group list-group-flush">
                @forelse ($activities as $a)
                    <li class="list-group-item d-flex gap-2">
                        <span class="avatar bg-{{ $a['color'] }}-subtle text-{{ $a['color'] }}"><i class="bi bi-{{ $a['icon'] }}"></i></span>
                        <div class="small"><div class="fw-medium">{{ $a['text'] }}</div><div class="text-muted">{{ $a['at']?->format('h:i A') }}</div></div>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">No activity yet today.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">Check-ins · last 7 days</div>
            <div class="card-body"><canvas id="trendLine" height="110"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">Attention needed</div>
            <div class="list-group list-group-flush">
                <a href="{{ route('attendance.index', ['filter' => 'late']) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><i class="bi bi-alarm text-warning me-2"></i>Late arrivals today</span><b>{{ $stats['late'] }}</b></a>
                <a href="{{ route('attendance.index', ['filter' => 'outside']) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><i class="bi bi-geo text-danger me-2"></i>Outside geofence</span><b>{{ $stats['outside_fence'] }}</b></a>
                <a href="{{ route('reports.show', 'missing-punch') }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><i class="bi bi-exclamation-circle text-danger me-2"></i>Missing check-out (7 days)</span><b>{{ $stats['not_checked_out'] }}</b></a>
                <a href="{{ route('approvals.index') }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><i class="bi bi-hourglass-split text-primary me-2"></i>Pending approvals</span><b>{{ $stats['pending_approvals'] }}</b></a>
                <a href="{{ route('visits.index', ['status' => 'inside']) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><i class="bi bi-person-badge text-info me-2"></i>Visitors inside now</span><b>{{ $stats['visitors_inside'] }}</b></a>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    new Chart(document.getElementById('attDonut'), {
        type: 'doughnut',
        data: { labels: ['Present', 'Absent', 'On Leave'],
                datasets: [{ data: [{{ $stats['present'] }}, {{ $stats['absent'] }}, {{ $stats['on_leave'] }}],
                             backgroundColor: ['#22c55e', '#1f6feb', '#f59e0b'], borderWidth: 0 }] },
        options: { cutout: '72%', plugins: { legend: { display: false } } }
    });
    new Chart(document.getElementById('deptBar'), {
        type: 'bar',
        data: { labels: @json($deptWise->pluck('name')),
                datasets: [{ data: @json($deptWise->pluck('employees_count')), backgroundColor: '#4f8ff7', borderRadius: 6, maxBarThickness: 42 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
    });
    new Chart(document.getElementById('trendLine'), {
        type: 'line',
        data: { labels: @json($trendLabels),
                datasets: [{ data: @json($trendData), borderColor: '#1f6feb', backgroundColor: 'rgba(31,111,235,.12)', fill: true, tension: .35 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
</script>
@endpush
