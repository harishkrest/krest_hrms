@extends('layouts.app')
@section('title', $employee->full_name)

@section('content')
@php $e = $employee; $current = $e->salaries->first(); @endphp
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-3 align-items-center">
        @if ($e->photo_url)<img src="{{ $e->photo_url }}" class="rounded-circle" style="width:72px;height:72px;object-fit:cover">
        @else<span class="avatar" style="width:72px;height:72px;font-size:1.5rem">{{ strtoupper(substr($e->first_name, 0, 1).substr($e->last_name ?? '', 0, 1)) }}</span>@endif
        <div class="flex-grow-1">
            <h1 class="page-title">{{ $e->full_name }} <span class="badge bg-{{ $e->statusBadge() }}-subtle text-{{ $e->statusBadge() }} fs-6 align-middle">{{ ucfirst($e->status) }}</span></h1>
            <div class="text-muted">{{ $e->employee_code }} · {{ $e->designation?->name }} · {{ $e->department?->name }} · Grade {{ $e->grade?->code }}</div>
            <div class="small text-muted"><i class="bi bi-geo-alt"></i> {{ $e->branch?->name }} &nbsp; <i class="bi bi-person-up"></i> Reports to {{ $e->manager?->full_name ?? '-' }}
                &nbsp; <i class="bi bi-phone"></i> {{ $e->user ? 'App login: '.$e->user->email : 'No app login' }}</div>
        </div>
        <a href="{{ route('employees.edit', $e) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil"></i> Edit</a>
    </div>
</div>

<ul class="nav nav-pills mb-3 gap-1">
    @foreach (['overview' => 'Overview', 'attendance' => 'Attendance', 'leave' => 'Leave', 'salary' => 'Salary', 'documents' => 'Documents', 'history' => 'History'] as $k => $l)
        <li class="nav-item"><button class="nav-link {{ $loop->first ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#p-{{ $k }}">{{ $l }}</button></li>
    @endforeach
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="p-overview"><div class="row g-3">
        @foreach ([
            'Personal' => ['Date of Birth' => $e->date_of_birth?->format('d M Y'), 'Gender' => $e->gender, 'Blood Group' => $e->blood_group,
                           'Mobile' => $e->mobile, 'Official Email' => $e->official_email, 'Address' => $e->current_address,
                           'Emergency Contact' => trim($e->emergency_contact_name.' ('.$e->emergency_contact_relation.') '.$e->emergency_contact_mobile, ' ()')],
            'Employment' => ['Date of Joining' => $e->date_of_joining?->format('d M Y'), 'Category' => config('hrms.employee_categories.'.$e->employee_category),
                             'Probation Ends' => $e->probation_end_date?->format('d M Y'), 'Shift' => $e->shift?->label(),
                             'Notice Period' => ($e->notice_period_days ?? $e->grade?->notice_period_days).' days',
                             'Mobile Attendance' => $e->mobile_attendance ? 'Yes'.($e->selfie_required ? ' (selfie)' : '') : 'No',
                             'Geofence' => $e->is_field_employee ? 'Field employee' : ($e->allow_any_branch ? 'Any branch' : 'Own branch only')],
            'Statutory & Bank' => ['PAN' => $e->maskedPan(), 'UAN' => $e->uan, 'ESIC' => $e->esic_number,
                                   'PF / ESI / PT' => collect(['PF' => $e->pf_applicable, 'ESI' => $e->esi_applicable, 'PT' => $e->pt_applicable])->filter()->keys()->implode(' / '),
                                   'Bank' => $e->bank_name, 'Account' => $e->maskedAccount(), 'IFSC' => $e->bank_ifsc],
        ] as $section => $pairs)
            <div class="col-lg-4"><div class="card h-100"><div class="card-header">{{ $section }}</div>
                <dl class="card-body row mb-0 small">
                    @foreach ($pairs as $k => $v)<dt class="col-5 text-muted fw-normal">{{ $k }}</dt><dd class="col-7">{{ $v ?: '-' }}</dd>@endforeach
                </dl></div></div>
        @endforeach
    </div></div>

    <div class="tab-pane fade" id="p-attendance">
        <div class="card"><div class="card-header">This month</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date</th><th>In</th><th>Out</th><th>Worked</th><th>Late</th><th>Status</th><th>Location</th></tr></thead>
                <tbody>@forelse ($attendance as $a)
                    <tr><td>{{ $a->date->format('d M, D') }}</td><td>{{ $a->check_in_at?->format('h:i A') }}</td><td>{{ $a->check_out_at?->format('h:i A') ?? '-' }}</td>
                        <td>{{ $a->workedHoursLabel() }}</td><td>{{ $a->late_minutes ? $a->late_minutes.' min' : '-' }}</td>
                        <td><span class="badge bg-light text-dark">{{ str_replace('_', ' ', $a->status) }}</span></td>
                        <td>@if ($a->outside_geofence)<span class="text-danger"><i class="bi bi-geo"></i> {{ $a->check_in_distance_m }} m outside</span>@else<span class="text-success">In fence</span>@endif</td></tr>
                @empty <tr><td colspan="7" class="text-muted text-center py-4">No attendance this month.</td></tr> @endforelse</tbody>
            </table></div></div>
    </div>

    <div class="tab-pane fade" id="p-leave"><div class="row g-3">
        @foreach ($leaveSummary as $l)
            <div class="col-md-3"><div class="card"><div class="card-body">
                <div class="small text-muted">{{ $l['name'] }}</div>
                <div class="fs-3 fw-bold" style="color:{{ $l['color'] }}">{{ $l['balance'] }}</div>
                <div class="small text-muted">of {{ $l['total'] }} · used {{ $l['used'] }} · pending {{ $l['pending'] }}</div>
            </div></div></div>
        @endforeach
        <div class="col-12"><div class="card"><div class="card-header">Recent applications</div>
            <table class="table table-sm mb-0"><thead><tr><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Status</th></tr></thead>
                <tbody>@forelse ($leaveHistory as $l)
                    <tr><td>{{ $l->leaveType->name }}</td><td>{{ $l->from_date->format('d M Y') }}</td><td>{{ $l->to_date->format('d M Y') }}</td><td>{{ $l->days }}</td>
                        <td class="text-truncate" style="max-width:240px">{{ $l->reason }}</td><td><span class="badge bg-{{ $l->statusBadge() }}">{{ ucfirst($l->status) }}</span></td></tr>
                @empty <tr><td colspan="6" class="text-muted text-center py-3">No leave applied.</td></tr> @endforelse</tbody></table>
        </div></div>
    </div></div>

    <div class="tab-pane fade" id="p-salary"><div class="row g-3">
        <div class="col-lg-7"><div class="card"><div class="card-header">Salary history (effective-dated, never overwritten)</div>
            <table class="table table-sm mb-0"><thead><tr><th>Effective</th><th>Structure</th><th class="text-end">Monthly Gross</th><th class="text-end">Annual CTC</th><th>Type</th></tr></thead>
                <tbody>@forelse ($e->salaries as $s)
                    <tr class="{{ $loop->first ? 'table-primary' : '' }}"><td>{{ $s->effective_from->format('d M Y') }}</td><td>{{ $s->structure?->name }}</td>
                        <td class="text-end">₹{{ number_format($s->monthly_gross) }}</td><td class="text-end">₹{{ number_format($s->annual_ctc) }}</td><td>{{ ucfirst($s->revision_type) }}</td></tr>
                @empty <tr><td colspan="5" class="text-muted text-center py-3">No salary assigned - payroll will skip this employee.</td></tr> @endforelse</tbody></table>
        </div>
        <div class="card mt-3"><div class="card-header">Payslips</div>
            <table class="table table-sm mb-0"><thead><tr><th>Month</th><th class="text-end">Gross</th><th class="text-end">Net</th><th>Status</th><th></th></tr></thead>
                <tbody>@forelse ($payslips as $p)
                    <tr><td>{{ $p->run->periodLabel() }}</td><td class="text-end">₹{{ number_format($p->gross_earnings) }}</td><td class="text-end">₹{{ number_format($p->net_pay) }}</td>
                        <td>{{ $p->run->status }}</td><td><a href="{{ route('payslips.show', $p) }}" target="_blank">View</a></td></tr>
                @empty <tr><td colspan="5" class="text-muted text-center py-3">No payslips yet.</td></tr> @endforelse</tbody></table>
        </div></div>
        <div class="col-lg-5">
            @if ($breakup)
            <div class="card entry-screen"><div class="entry-head">Current salary breakup <span class="small opacity-75">· {{ $breakup['salary']->structure?->name }} @if ($breakup['salary']->is_customised)<span class="badge bg-warning text-dark">customised</span>@endif</span></div>
                <table class="table table-sm mb-0">
                    @foreach (['earning' => 'Earnings', 'deduction' => 'Deductions', 'employer' => 'Employer contributions'] as $t => $lbl)
                        <tr class="table-light"><th colspan="2">{{ $lbl }}</th></tr>
                        @foreach (collect($breakup['lines'])->where('type', $t) as $l)
                            <tr><td>{{ $l['name'] }} <span class="small text-muted">{{ $l['code'] }}</span></td><td class="text-end">₹{{ number_format($l['amount'], 2) }}</td></tr>
                        @endforeach
                    @endforeach
                    <tr class="fw-bold"><td>Gross / Net take-home</td><td class="text-end">₹{{ number_format($breakup['gross']) }} / ₹{{ number_format($breakup['net']) }}</td></tr>
                    <tr class="fw-bold"><td>Monthly cost to company</td><td class="text-end">₹{{ number_format($breakup['gross'] + $breakup['employer']) }}</td></tr>
                </table>
            </div>
            @endif
        </div>

        @if ($breakup)
        <div class="col-12"><form method="POST" action="{{ route('employees.salary.customise', [$e, $breakup['salary']]) }}" class="card entry-screen">@csrf @method('PUT')
            <div class="entry-head">Customise salary components for {{ $e->full_name }} (current salary record)</div>
            <div class="entry-body">
                <input type="hidden" name="salary_structure_id" value="{{ $breakup['salary']->salary_structure_id }}">
                <input type="hidden" name="monthly_gross" value="{{ $breakup['salary']->monthly_gross }}">
                <input type="hidden" name="annual_ctc" value="{{ $breakup['salary']->annual_ctc }}">
                <input type="hidden" name="branch_id" value="{{ $e->branch_id }}">
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="pf_on_actual_wages" value="1" id="pfa" @checked($breakup['salary']->pf_on_actual_wages)>
                    <label class="form-check-label" for="pfa">PF on actual wages (no ₹15,000 ceiling)</label></div>
                @include('employees._salary_components', ['structures' => $structures->load('items.component'), 'components' => $components,
                    'overrides' => $breakup['salary']->components, 'employeeId' => $e->id, 'formId' => 'salCustom'])
            </div>
            <div class="entry-foot text-end"><button class="btn btn-brass btn-sm"><i class="bi bi-save"></i> Save customisation</button></div>
        </form></div>
        @endif

        <div class="col-12"><form method="POST" action="{{ route('employees.salary.store', $e) }}" class="card entry-screen">@csrf
            <div class="entry-head">Add salary revision (direct)</div>
            <div class="entry-body"><div class="row g-3">
                <x-field name="salary_structure_id" label="Structure" col="3" :value="$current?->salary_structure_id ?? $e->grade?->salary_structure_id" :options="$structures->pluck('name', 'id')->all()" required/>
                <x-field name="monthly_gross" label="Monthly Gross" type="number" step="0.01" col="2" :value="$current?->monthly_gross" required/>
                <x-field name="annual_ctc" label="Annual CTC" type="number" step="0.01" col="2" :value="$current?->annual_ctc" required/>
                <x-field name="effective_from" label="Effective From" type="date" col="2" :value="today()->startOfMonth()" required/>
                <x-field name="revision_type" label="Type" col="3" :value="'increment'" :options="['increment' => 'Increment', 'promotion' => 'Promotion', 'correction' => 'Correction', 'joining' => 'Joining']" required/>
                <x-field name="remarks" label="Remarks" col="9"/>
                <x-field name="pf_on_actual_wages" label="PF on actual wages" type="checkbox" col="3" :value="$current?->pf_on_actual_wages"/>
                <input type="hidden" name="branch_id" value="{{ $e->branch_id }}">
                <div class="col-12 small text-muted">Grade {{ $e->grade?->code }} band: ₹{{ number_format($e->grade?->min_salary) }} - ₹{{ number_format($e->grade?->max_salary) }} p.a.
                    For increments that need approval and arrears, use <a href="{{ route('salary-revisions.index', ['employee_id' => $e->id]) }}">Salary Revisions</a>.</div>
                <div class="col-12">@include('employees._salary_components', ['structures' => $structures->load('items.component'), 'components' => $components,
                    'overrides' => $current?->components, 'employeeId' => $e->id, 'formId' => 'salRevise'])</div>
            </div></div>
            <div class="entry-foot text-end"><button class="btn btn-primary btn-sm">Save revision</button></div>
        </form></div>
    </div></div>

    <div class="tab-pane fade" id="p-documents"><div class="row g-3">
        <div class="col-lg-8"><div class="card"><div class="card-header">Documents</div>
            <table class="table table-sm align-middle mb-0"><thead><tr><th>Category</th><th>Title</th><th>Ver.</th><th>Expiry</th><th>Status</th><th></th></tr></thead>
                <tbody>@forelse ($e->documents as $d)
                    <tr><td>{{ $d->category }}</td><td>{{ $d->title }}</td><td>v{{ $d->version }}</td>
                        <td class="{{ $d->expiry_date?->isPast() ? 'text-danger' : '' }}">{{ $d->expiry_date?->format('d M Y') ?? '-' }}</td>
                        <td><span class="badge bg-{{ ['verified' => 'success', 'rejected' => 'danger'][$d->status] ?? 'warning' }}">{{ $d->status }}</span></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('employees.documents.download', [$e, $d]) }}" class="btn btn-sm btn-link"><i class="bi bi-download"></i></a>
                            @if ($d->status === 'pending')
                                <form method="POST" action="{{ route('employees.documents.verify', [$e, $d]) }}" class="d-inline">@csrf @method('PATCH')
                                    <button name="status" value="verified" class="btn btn-sm btn-link text-success" title="Verify"><i class="bi bi-check-circle"></i></button>
                                    <button name="status" value="rejected" class="btn btn-sm btn-link text-danger" title="Reject"><i class="bi bi-x-circle"></i></button></form>
                            @endif
                        </td></tr>
                @empty <tr><td colspan="6" class="text-muted text-center py-3">No documents uploaded.</td></tr> @endforelse</tbody></table>
        </div></div>
        <div class="col-lg-4"><form method="POST" action="{{ route('employees.documents.store', $e) }}" enctype="multipart/form-data" class="card">@csrf
            <div class="card-header">Upload document</div>
            <div class="card-body row g-3">
                <x-field name="category" label="Category" col="12" required :options="array_combine($c = ['pan', 'aadhaar', 'address_proof', 'education', 'experience_letter', 'relieving_letter', 'offer_letter', 'appointment_letter', 'nda', 'bank_proof', 'other'], array_map(fn ($x) => ucwords(str_replace('_', ' ', $x)), $c))"/>
                <x-field name="title" label="Title" col="12" required/>
                <x-field name="expiry_date" label="Expiry Date" type="date" col="12"/>
                <x-field name="file" label="File (PDF/JPG/PNG/DOC, max 5 MB)" type="file" col="12" required/>
            </div>
            <div class="card-footer bg-white text-end"><button class="btn btn-primary btn-sm">Upload</button></div>
        </form></div>
    </div></div>

    <div class="tab-pane fade" id="p-history"><div class="card"><div class="card-header">Grade / designation / transfer history</div>
        <table class="table table-sm mb-0"><thead><tr><th>Effective</th><th>Type</th><th>Grade</th><th>Designation</th><th>Remarks</th></tr></thead>
            <tbody>@foreach ($e->movements as $m)
                <tr><td>{{ $m->effective_date->format('d M Y') }}</td><td><span class="badge bg-info-subtle text-info">{{ ucfirst($m->type) }}</span></td>
                    <td>{{ $m->fromGrade ? $m->fromGrade->code.' → ' : '' }}{{ $m->toGrade?->code }}</td>
                    <td>{{ $m->toDesignation?->name }}</td><td>{{ $m->remarks }}</td></tr>
            @endforeach</tbody></table>
    </div></div>
</div>
@endsection
