@extends('layouts.app')
@section('title', 'Payroll '.$run->periodLabel())

@section('content')
@php
    $step = match (true) { (bool) $run->payment_date => 6, $run->status === 'locked' => 5, $run->status === 'approved' => 4, $run->status === 'submitted' => 3, default => 2 };
    $editable = $run->isEditable();
@endphp
<div class="entry-screen mb-3">
    <div class="entry-head">
        <div><h1>Payroll · {{ $run->periodLabel() }} @if ($run->run_type !== 'regular')<span class="badge bg-warning text-dark">{{ \App\Models\PayrollRun::TYPES[$run->run_type] }}</span>@endif
            <span class="badge bg-{{ $run->statusBadge() }}">{{ $run->statusLabel() }}</span></h1>
            <div class="meta">{{ $run->branch?->name ?? 'All branches' }} · {{ str_replace('_', ' ', $run->payment_mode) }}
                @if ($run->reopen_count) · reopened {{ $run->reopen_count }}× ({{ $run->reopen_reason }}) @endif</div></div>
        <div class="cres-toolbar">
            <a href="{{ route('payroll.register', $run) }}" class="btn btn-light btn-sm"><i class="bi bi-file-earmark-spreadsheet"></i> Register</a>
            <a href="{{ route('payroll.variance', $run) }}" class="btn btn-light btn-sm"><i class="bi bi-arrow-left-right"></i> Variance</a>
            <a href="{{ route('payroll.journal', $run) }}" class="btn btn-light btn-sm"><i class="bi bi-journal-text"></i> Journal</a>
            @if ($run->status === 'locked')
                <a href="{{ route('payroll.bank-file', $run) }}" class="btn btn-light btn-sm"><i class="bi bi-bank"></i> Bank file</a>
                @if (auth()->user()->canAccess('statutory'))<a href="{{ route('statutory.summary', $run) }}" class="btn btn-light btn-sm"><i class="bi bi-journal-check"></i> Statutory</a>@endif
            @endif
            @if ($editable)<form method="POST" action="{{ route('payroll.recalculate', $run) }}">@csrf<button class="btn btn-light btn-sm"><i class="bi bi-arrow-repeat"></i> Recalculate</button></form>@endif
        </div>
    </div>
    <div class="entry-body">
        @include('payroll._steps', ['current' => $step])
        <div class="row g-2 text-center">
            @foreach (['Employees' => $run->employee_count, 'Gross' => '₹'.number_format($run->total_gross), 'Deductions' => '₹'.number_format($run->total_deductions),
                       'Net Pay' => '₹'.number_format($run->total_net), 'Employer Cost' => '₹'.number_format($run->total_employer_cost)] as $k => $v)
                <div class="col"><div class="border rounded py-2 bg-white"><div class="small text-muted">{{ $k }}</div><div class="fs-5 fw-bold">{{ $v }}</div></div></div>
            @endforeach
        </div>
    </div>
    <div class="entry-foot flex-wrap">
        @if ($editable)
            <form method="POST" action="{{ route('payroll.submit', $run) }}" data-confirm="Submit payroll {{ $run->periodLabel() }} for approval?">@csrf
                <button class="btn btn-brass"><i class="bi bi-send-check"></i> Submit for approval</button></form>
        @elseif ($run->status === 'submitted')
            <span class="me-auto small">Waiting for approval: @foreach ($approvals->where('status', 'pending') as $a)L{{ $a->level }} ({{ $a->approver_role ? config('hrms.roles.'.$a->approver_role) : 'user' }}) @endforeach
                @if (auth()->user()->canAccess('approvals'))<a href="{{ route('approvals.index', ['module' => 'payroll']) }}">open approvals</a>@endif</span>
        @elseif ($run->status === 'approved')
            <form method="POST" action="{{ route('payroll.lock', $run) }}" class="d-flex gap-2 align-items-center" data-confirm="Lock payroll? Payslips will be published.">@csrf
                <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="cf" required><label class="form-check-label small" for="cf">Reviewed &amp; approved</label></div>
                <button class="btn btn-brass"><i class="bi bi-lock"></i> Lock &amp; publish payslips</button></form>
        @elseif ($run->status === 'locked' && ! $run->payment_date)
            <form method="POST" action="{{ route('payroll.pay', $run) }}" class="d-flex gap-2 align-items-center">@csrf
                <input type="date" name="payment_date" value="{{ today()->toDateString() }}" class="form-control form-control-sm" required>
                <input name="payment_ref" class="form-control form-control-sm" placeholder="Bank batch / UTR">
                <button class="btn btn-success btn-sm"><i class="bi bi-cash-coin"></i> Record payment</button></form>
        @elseif ($run->payment_date)
            <span class="me-auto small text-success"><i class="bi bi-check-circle"></i> Paid on {{ $run->payment_date->format('d M Y') }} {{ $run->payment_ref }}</span>
        @endif
        @if (in_array($run->status, ['submitted', 'approved', 'locked']) && ! $run->payment_date)
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#reopen"><i class="bi bi-unlock"></i> Reopen</button>
        @endif
    </div>
    <form method="POST" action="{{ route('payroll.reopen', $run) }}" class="collapse entry-foot" id="reopen">@csrf
        <input name="reason" class="form-control form-control-sm" placeholder="Reason for reopening (audited)" required minlength="5">
        <button class="btn btn-danger btn-sm text-nowrap">Confirm reopen</button></form>
</div>

@if ($exceptions->count() && $editable)
    <div class="alert alert-warning small py-2"><i class="bi bi-exclamation-triangle"></i> <b>{{ $exceptions->count() }} exception(s)</b> highlighted: LOP days, zero net pay, missing bank account or salary on hold.</div>
@endif

<div class="card mb-3">
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead><tr><th>Emp ID</th><th>Name</th><th>Grade</th><th class="text-end">Paid/Days</th><th class="text-end">LOP</th><th class="text-end">OT h</th><th class="text-end">Late</th>
            <th class="text-end">Gross</th><th class="text-end">Other Earn.</th><th class="text-end">Other Ded.</th><th class="text-end">EPF</th><th class="text-end">ESIC</th>
            <th class="text-end">PT</th><th class="text-end">TDS</th><th class="text-end">Deductions</th><th class="text-end">Net Pay</th><th>Hold</th><th></th></tr></thead>
        <tbody>@foreach ($slips as $s)
            @php $flag = $exceptions->contains('id', $s->id); $it = fn ($c) => $s->items->where('code', $c)->sum('amount'); @endphp
            <tr class="{{ $flag ? 'table-warning' : '' }}">
                <td>{{ $s->employee->employee_code }}</td>
                <td>{{ $s->employee->full_name }}@if (! $s->employee->bank_account_number)<br><span class="small text-danger">No bank a/c</span>@endif</td>
                <td>{{ $s->employee->grade?->code }}</td>
                <td class="text-end">{{ $s->paid_days }}/{{ $s->month_days }}</td>
                <td class="text-end {{ $s->lop_days ? 'text-danger fw-semibold' : '' }}">{{ $s->lop_days }}</td>
                <td class="text-end">{{ $s->ot_hours + 0 }}</td>
                <td class="text-end">{{ $s->late_marks }}</td>
                <td class="text-end">{{ number_format($s->gross_earnings, 2) }}</td>
                @if ($editable)
                    <td colspan="2"><form method="POST" action="{{ route('payroll.adjust', [$run, $s]) }}" class="d-flex gap-1" id="adj{{ $s->id }}">@csrf
                        <input type="number" step="0.01" min="0" name="other_earnings" value="{{ $s->other_earnings ?: '' }}" class="form-control form-control-sm text-end" style="width:85px" placeholder="0">
                        <input type="number" step="0.01" min="0" name="other_deductions" value="{{ $s->other_deductions ?: '' }}" class="form-control form-control-sm text-end" style="width:85px" placeholder="0">
                    </form></td>
                @else
                    <td class="text-end">{{ $s->other_earnings ? number_format($s->other_earnings, 2) : '-' }}</td>
                    <td class="text-end">{{ $s->other_deductions ? number_format($s->other_deductions, 2) : '-' }}</td>
                @endif
                <td class="text-end">{{ number_format($it('EPF')) }}</td><td class="text-end">{{ number_format($it('ESIC')) }}</td>
                <td class="text-end">{{ number_format($it('PT')) }}</td><td class="text-end">{{ number_format($s->tds) }}</td>
                <td class="text-end">{{ number_format($s->total_deductions, 2) }}</td>
                <td class="text-end fw-semibold">{{ number_format($s->net_pay, 2) }}</td>
                <td>@if ($editable)<input type="checkbox" class="form-check-input" name="is_on_hold" value="1" form="adj{{ $s->id }}" @checked($s->is_on_hold)>
                    @elseif ($s->is_on_hold && $run->status === 'locked')
                        <form method="POST" action="{{ route('payroll.release', $s) }}" class="d-flex gap-1">@csrf<input type="hidden" name="payment_date" value="{{ today()->toDateString() }}">
                            <button class="btn btn-sm btn-outline-success py-0" title="Release & mark paid">Release</button></form>
                    @else {{ $s->is_on_hold ? 'Yes' : '' }} @endif</td>
                <td class="text-nowrap text-end">
                    @if ($editable)<button form="adj{{ $s->id }}" class="btn btn-sm btn-outline-primary py-0" title="Apply"><i class="bi bi-arrow-repeat"></i></button>@endif
                    <a href="{{ route('payslips.show', $s) }}" target="_blank" class="btn btn-sm btn-link py-0" title="Payslip"><i class="bi bi-file-earmark-text"></i></a>
                </td>
            </tr>
        @endforeach</tbody>
    </table></div>
</div>

<div class="row g-3">
    <div class="col-lg-7"><div class="card">
        <div class="card-header">Payroll inputs · {{ $run->periodLabel() }} (arrears, incentives, reimbursements, recoveries)</div>
        <table class="table table-sm mb-0"><thead><tr><th>Employee</th><th>Code</th><th>Description</th><th>Type</th><th class="text-end">Amount</th><th>Source</th><th></th></tr></thead>
            <tbody>@forelse ($inputs as $i)
                <tr><td>{{ $i->employee?->full_name }}</td><td>{{ $i->code }}</td><td>{{ $i->name }}</td><td>{{ $i->type }}</td><td class="text-end">{{ number_format($i->amount, 2) }}</td>
                    <td class="small">{{ $i->source }}{{ $i->payroll_run_id ? ' · paid' : '' }}</td>
                    <td>@unless ($i->payroll_run_id)<form method="POST" action="{{ route('payroll.inputs.destroy', $i) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger py-0"><i class="bi bi-x-lg"></i></button></form>@endunless</td></tr>
            @empty <tr><td colspan="7" class="text-muted text-center py-3">No inputs for this month.</td></tr> @endforelse</tbody></table>
    </div></div>
    <div class="col-lg-5"><form method="POST" action="{{ route('payroll.inputs.store') }}" class="entry-screen">@csrf
        <div class="entry-head"><span class="title">Add input</span></div>
        <div class="entry-body row g-2">
            <input type="hidden" name="period" value="{{ $run->periodStart()->format('Y-m') }}">
            <x-field name="employee_id" label="Employee" col="12" required :options="$employees->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')'])->all()"/>
            <x-field name="type" label="Type" col="4" :value="'earning'" :options="['earning' => 'Earning', 'deduction' => 'Deduction']" required/>
            <x-field name="code" label="Code" col="4" required placeholder="INCENTIVE"/>
            <x-field name="amount" label="Amount" type="number" step="0.01" col="4" required/>
            <x-field name="name" label="Payslip text" col="8" required placeholder="Sales incentive"/>
            <x-field name="is_taxable" label="Taxable" type="checkbox" col="4" :value="true"/>
            <x-field name="remarks" label="Remarks" col="12"/>
        </div>
        <div class="entry-foot"><button class="btn btn-primary btn-sm">Add</button></div>
    </form></div>
</div>
@endsection
