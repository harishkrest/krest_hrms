@extends('layouts.app')
@section('title', 'Leave Management')

@section('content')
@include('leave._tabs')
<div class="card">
    <div class="card-header py-3">
        <form class="row g-2 align-items-center">
            <div class="col-auto"><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Status</option>
                @foreach (['pending', 'approved', 'rejected', 'cancelled'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
            <div class="col-auto"><select name="leave_type_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Types</option>
                @foreach ($types as $t)<option value="{{ $t->id }}" @selected(request('leave_type_id') == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
            <div class="col-auto"><select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Departments</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div class="col text-end"><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#applyModal"><i class="bi bi-plus-lg"></i> Apply on behalf</button></div>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Employee</th><th>Leave Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Approval</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($applications as $a)
            <tr><td class="fw-medium">{{ $a->employee->full_name }}<br><span class="small text-muted">{{ $a->employee->department?->name }}</span></td>
                <td><span class="badge" style="background:{{ $a->leaveType->color }}">{{ $a->leaveType->code }}</span> {{ $a->leaveType->name }}</td>
                <td>{{ $a->from_date->format('d M Y') }}</td><td>{{ $a->to_date->format('d M Y') }}</td><td>{{ $a->days }}</td>
                <td class="text-truncate" style="max-width:200px" title="{{ $a->reason }}">{{ $a->reason }}</td>
                <td class="small">@foreach ($a->approvals as $ap)<div>L{{ $ap->level }}: {{ $ap->status }}@if ($ap->actor) ({{ $ap->actor->name }})@endif</div>@endforeach</td>
                <td><span class="badge bg-{{ $a->statusBadge() }}">{{ ucfirst($a->status) }}</span></td>
                <td>@if (in_array($a->status, ['pending', 'approved']))
                    <form method="POST" action="{{ route('leave.cancel', $a) }}" data-confirm="Cancel this leave? Balance will be restored.">@csrf
                        <button class="btn btn-sm btn-link text-danger" title="Cancel"><i class="bi bi-x-circle"></i></button></form>@endif</td></tr>
        @empty <tr><td colspan="9" class="text-center text-muted py-5">No leave applications.</td></tr> @endforelse</tbody>
    </table></div>
    @if ($applications->hasPages())<div class="card-footer bg-white">{{ $applications->links() }}</div>@endif
</div>

<div class="modal fade" id="applyModal" tabindex="-1"><div class="modal-dialog">
    <form method="POST" action="{{ route('leave.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Apply leave on behalf</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-3">
            <x-field name="employee_id" label="Employee" col="12" required :options="$employees->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')'])->all()"/>
            <x-field name="leave_type_id" label="Leave Type" col="12" required :options="$types->pluck('name', 'id')->all()"/>
            <x-field name="from_date" label="From" type="date" col="6" required/>
            <x-field name="to_date" label="To" type="date" col="6" required/>
            <x-field name="is_half_day" label="Half day" type="checkbox" col="12"/>
            <x-field name="reason" label="Reason" type="textarea" col="12" required/>
        </div>
        <div class="modal-footer"><button class="btn btn-primary">Submit</button></div>
    </form></div></div>
@endsection
