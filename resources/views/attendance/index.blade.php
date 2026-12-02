@extends('layouts.app')
@section('title', 'Attendance')

@section('content')
@include('attendance._tabs')
<div class="row g-3 mb-3">
    @foreach ([['Total', $summary['total'], 'people', 'primary', null], ['Present', $summary['present'], 'check-circle', 'success', 'present'],
               ['Absent', $summary['total'] - $summary['present'], 'x-circle', 'secondary', 'absent'], ['Late', $summary['late'], 'alarm', 'warning', 'late'],
               ['Outside Geofence', $summary['outside'], 'geo', 'danger', 'outside'], ['Not Checked Out', $summary['no_checkout'], 'box-arrow-right', 'info', 'no_checkout']] as [$l, $v, $i, $c, $f])
        <div class="col-6 col-md-2"><a href="{{ request()->fullUrlWithQuery(['filter' => $f]) }}" class="card stat-card text-decoration-none {{ request('filter') === $f ? 'border-primary' : '' }}">
            <div class="card-body py-2"><div class="small text-muted"><i class="bi bi-{{ $i }} text-{{ $c }}"></i> {{ $l }}</div><div class="fs-4 fw-bold text-body">{{ $v }}</div></div></a></div>
    @endforeach
</div>

<div class="card">
    <div class="card-header py-3">
        <form class="row g-2 align-items-center">
            <div class="col-auto"><input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()"></div>
            <div class="col-auto"><select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Departments</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div class="col-auto"><select name="branch_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Branches</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div class="col"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search employee"></div>
            <input type="hidden" name="filter" value="{{ request('filter') }}">
            <div class="col-auto"><button form="otForm" class="btn btn-sm btn-outline-success"><i class="bi bi-check2-square"></i> Approve ticked OT</button></div>
            <div class="col-auto"><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#manualModal"><i class="bi bi-pencil"></i> Manual Entry</button></div>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Employee</th><th>Shift</th><th>Check-in</th><th>Check-out</th><th>Worked</th><th>Late</th><th>OT</th><th>Location</th><th>Source</th><th>Status</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $a = $r['att']; $e = $r['employee']; @endphp
            <tr>
                <td><a href="{{ route('employees.show', $e) }}" class="text-body fw-medium">{{ $e->full_name }}</a><br><span class="small text-muted">{{ $e->employee_code }} · {{ $e->department?->name }}</span></td>
                <td class="small">{{ $e->shift?->name }}</td>
                <td>{{ $a?->check_in_at?->format('h:i A') ?? '-' }}
                    @if ($a?->check_in_selfie)<a href="{{ asset('storage/'.$a->check_in_selfie) }}" target="_blank" title="Selfie"><i class="bi bi-camera"></i></a>@endif</td>
                <td>{{ $a?->check_out_at?->format('h:i A') ?? '-' }}@if ($a?->auto_checked_out) <span class="badge bg-secondary">auto</span>@endif</td>
                <td>{{ $a?->check_out_at ? $a->workedHoursLabel() : '-' }}</td>
                <td>{!! $a?->late_minutes ? '<span class="text-warning fw-medium">'.$a->late_minutes.' min</span>' : '-' !!}</td>
                <td class="small text-nowrap">@if ($a?->overtime_minutes > 0)
                        @if ($a->overtime_approved)<span class="text-success">{{ intdiv($a->overtime_minutes, 60) }}h {{ $a->overtime_minutes % 60 }}m ✓</span>
                        @else<label><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $a->id }}" form="otForm"> {{ intdiv($a->overtime_minutes, 60) }}h {{ $a->overtime_minutes % 60 }}m</label>@endif
                    @else - @endif</td>
                <td class="small">@if ($a?->point)<i class="bi bi-qr-code"></i> {{ $a->point->name }}<br>@endif
                    @if ($a?->device_id)<i class="bi bi-fingerprint"></i> machine<br>@endif
                    @if ($a?->check_in_lat)
                        <a href="https://maps.google.com/?q={{ $a->check_in_lat }},{{ $a->check_in_lng }}" target="_blank" class="{{ $a->outside_geofence ? 'text-danger' : 'text-success' }}">
                            <i class="bi bi-geo-alt"></i> {{ $a->outside_geofence ? $a->check_in_distance_m.' m away' : ($a->checkInBranch?->name ?? 'In fence') }}</a>
                        @if ($a->poor_gps_accuracy)<span class="badge bg-warning text-dark">±{{ (int) $a->check_in_accuracy }}m</span>@endif
                    @else - @endif</td>
                <td class="small">{{ $a?->source ?? '-' }}</td>
                <td>@if ($a?->check_in_at)<span class="badge bg-success-subtle text-success">{{ str_replace('_', ' ', $a->status) }}</span>
                    @else<span class="badge bg-secondary-subtle text-secondary">Not marked</span>@endif</td>
            </tr>
        @empty <tr><td colspan="10" class="text-center text-muted py-5">No employees.</td></tr> @endforelse</tbody>
    </table></div>
</div>

<form id="otForm" method="POST" action="{{ route('attendance.overtime') }}">@csrf</form>

<div class="modal fade" id="manualModal" tabindex="-1"><div class="modal-dialog">
    <form method="POST" action="{{ route('attendance.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Manual attendance (audited)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-3">
            <x-field name="employee_id" label="Employee" col="12" required :options="$rows->mapWithKeys(fn ($r) => [$r['employee']->id => $r['employee']->full_name.' ('.$r['employee']->employee_code.')'])->all()"/>
            <x-field name="date" label="Date" type="date" col="6" :value="$date" required/>
            <x-field name="status" label="Override status" col="6" :options="['present' => 'Present', 'half_day' => 'Half day', 'absent' => 'Absent', 'on_duty' => 'On duty', 'wfh' => 'WFH']"/>
            <x-field name="check_in_at" label="Check-in" type="time" col="6"/>
            <x-field name="check_out_at" label="Check-out" type="time" col="6"/>
            <x-field name="remarks" label="Reason (stored in audit)" col="12" required/>
        </div>
        <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
    </form></div></div>
@endsection
