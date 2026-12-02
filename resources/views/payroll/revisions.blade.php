@extends('layouts.app')
@section('title', 'Salary Revisions')

@section('content')
@php $opt = fn ($c, $l = 'name') => $c->pluck($l, 'id')->all(); @endphp
<div class="row g-3 mb-3">
    <div class="col-lg-6"><form method="POST" action="{{ route('salary-revisions.store') }}" class="entry-screen h-100">@csrf
        <div class="entry-head"><span class="title"><i class="bi bi-person-up"></i> Individual revision</span></div>
        <div class="entry-body row g-2">
            <x-field name="employee_id" label="Employee" col="12" required :options="$employees->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')'])->all()"/>
            <x-field name="monthly_gross" label="New monthly gross" type="number" step="0.01" col="4" required/>
            <x-field name="annual_ctc" label="New annual CTC" type="number" step="0.01" col="4"/>
            <x-field name="effective_from" label="Effective from" type="date" col="4" :value="today()->startOfMonth()" required help="Past dates create arrears"/>
            <x-field name="salary_structure_id" label="Structure (blank = keep)" col="6" :options="$opt($structures)"/>
            <x-field name="revision_type" label="Type" col="6" :value="'increment'" :options="['increment' => 'Increment', 'promotion' => 'Promotion', 'correction' => 'Correction']" required/>
            <x-field name="reason" label="Reason" col="12"/>
        </div>
        <div class="entry-foot"><button class="btn btn-brass btn-sm">Submit for approval</button></div>
    </form></div>
    <div class="col-lg-6"><form method="POST" action="{{ route('salary-revisions.bulk') }}" class="entry-screen h-100" data-confirm="Create revisions for all matching employees?">@csrf
        <div class="entry-head"><span class="title"><i class="bi bi-people"></i> Bulk / grade-wise revision</span></div>
        <div class="entry-body row g-2">
            <x-field name="grade_id" label="Grade" col="3" :options="$opt($grades, 'code')"/>
            <x-field name="department_id" label="Department" col="3" :options="$opt($departments)"/>
            <x-field name="designation_id" label="Designation" col="3" :options="$opt($designations)"/>
            <x-field name="branch_id" label="Branch" col="3" :options="$opt($branches)"/>
            <x-field name="mode" label="Increase by" col="4" :value="'percent'" :options="['percent' => '% of gross', 'amount' => 'Fixed ₹ / month']" required/>
            <x-field name="value" label="Value" type="number" step="0.01" col="4" required/>
            <x-field name="effective_from" label="Effective from" type="date" col="4" :value="today()->startOfMonth()" required/>
            <x-field name="revision_type" label="Type" col="6" :value="'increment'" :options="['increment' => 'Annual increment', 'promotion' => 'Promotion', 'correction' => 'Correction']" required/>
            <x-field name="reason" label="Reason" col="6" placeholder="Annual appraisal 2026"/>
        </div>
        <div class="entry-foot"><button class="btn btn-brass btn-sm">Create batch</button></div>
    </form></div>
</div>
<div class="card">
    <div class="card-header d-flex justify-content-between"><span>Revisions @if (request('batch'))· batch {{ request('batch') }}@endif</span>
        <form><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>
            @foreach (['pending', 'approved', 'rejected'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select></form></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Employee</th><th>Grade</th><th class="text-end">Old gross</th><th class="text-end">New gross</th><th class="text-end">%</th><th>Effective</th><th>Type</th><th class="text-end">Arrears</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($revisions as $r)
            <tr><td>{{ $r->employee->full_name }} <span class="small text-muted">{{ $r->employee->employee_code }}</span></td><td>{{ $r->employee->grade?->code }}</td>
                <td class="text-end">{{ number_format($r->old_monthly_gross) }}</td><td class="text-end fw-semibold">{{ number_format($r->new_monthly_gross) }}</td>
                <td class="text-end">{{ $r->percent() }}</td><td>{{ $r->effective_from->format('d M Y') }}</td><td>{{ $r->revision_type }}{{ $r->batch ? ' · '.$r->batch : '' }}</td>
                <td class="text-end">{{ $r->arrears_amount ? number_format($r->arrears_amount) : '-' }}</td>
                <td><span class="badge bg-{{ ['approved' => 'success', 'rejected' => 'danger'][$r->status] ?? 'warning' }}">{{ $r->status }}</span></td>
                <td>@if ($r->status === 'approved')<a href="{{ route('salary-revisions.letter', $r) }}" target="_blank" class="btn btn-sm btn-link py-0">Letter</a>
                    @elseif ($r->status === 'pending')<a href="{{ route('approvals.index', ['module' => 'salary_revision']) }}" class="small">approve</a>@endif</td></tr>
        @empty <tr><td colspan="10" class="text-center text-muted py-4">No revisions.</td></tr> @endforelse</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $revisions->links() }}</div>
</div>
@endsection
