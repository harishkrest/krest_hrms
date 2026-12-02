@extends('layouts.app')
@section('title', 'Payroll '.$run->periodLabel())

@section('content')
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div><h1 class="page-title">Payroll · {{ $run->periodLabel() }} <span class="badge bg-{{ $run->statusBadge() }} fs-6 align-middle">{{ ucfirst($run->status) }}</span></h1>
                <div class="text-muted small">{{ $run->branch?->name ?? 'All branches' }} · {{ str_replace('_', ' ', $run->payment_mode) }}
                    @if ($run->locked_at) · locked {{ $run->locked_at->format('d M Y h:i A') }} @endif</div></div>
            <div class="d-flex gap-2">
                <a href="{{ route('payroll.register', $run) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-spreadsheet"></i> Salary Register</a>
                @if ($run->status === 'locked')
                    <a href="{{ route('payroll.bank-file', $run) }}" class="btn btn-success btn-sm"><i class="bi bi-bank"></i> Bank Transfer File</a>
                @else
                    <form method="POST" action="{{ route('payroll.recalculate', $run) }}">@csrf<button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat"></i> Recalculate</button></form>
                @endif
            </div>
        </div>
        @include('payroll._steps', ['current' => $run->status === 'locked' ? 4 : 2])
        <div class="row g-3 text-center">
            @foreach (['Employees' => $run->employee_count, 'Gross' => '₹'.number_format($run->total_gross), 'Deductions' => '₹'.number_format($run->total_deductions),
                       'Net Pay' => '₹'.number_format($run->total_net), 'Employer Cost' => '₹'.number_format($run->total_employer_cost)] as $k => $v)
                <div class="col"><div class="border rounded-3 py-2"><div class="small text-muted">{{ $k }}</div><div class="fs-5 fw-bold">{{ $v }}</div></div></div>
            @endforeach
        </div>
    </div>
</div>

@if ($exceptions->count() && $run->isEditable())
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i>
        <b>{{ $exceptions->count() }} exception(s):</b> employees with LOP days, zero net pay, missing bank account, or on hold are highlighted below.</div>
@endif

<div class="card mb-3">
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead><tr><th>Emp ID</th><th>Name</th><th>Grade</th><th class="text-end">Paid / Days</th><th class="text-end">LOP</th><th class="text-end">Gross</th>
            <th class="text-end">Other Earn.</th><th class="text-end">Other Ded.</th><th class="text-end">Deductions</th><th class="text-end">Net Pay</th><th>Hold</th><th></th></tr></thead>
        <tbody>@foreach ($slips as $s)
            @php $flag = $exceptions->contains('id', $s->id); @endphp
            <tr class="{{ $flag ? 'table-warning' : '' }}">
                <td>{{ $s->employee->employee_code }}</td>
                <td>{{ $s->employee->full_name }}@if (! $s->employee->bank_account_number)<br><span class="small text-danger">No bank account</span>@endif</td>
                <td>{{ $s->employee->grade?->code }}</td>
                <td class="text-end">{{ $s->paid_days }} / {{ $s->month_days }}</td>
                <td class="text-end {{ $s->lop_days ? 'text-danger fw-semibold' : '' }}">{{ $s->lop_days }}</td>
                <td class="text-end">₹{{ number_format($s->gross_earnings, 2) }}</td>
                @if ($run->isEditable())
                    <td colspan="2"><form method="POST" action="{{ route('payroll.adjust', [$run, $s]) }}" class="d-flex gap-1" id="adj{{ $s->id }}">@csrf
                        <input type="number" step="0.01" min="0" name="other_earnings" value="{{ $s->other_earnings ?: '' }}" class="form-control form-control-sm text-end" style="width:95px" placeholder="0">
                        <input type="number" step="0.01" min="0" name="other_deductions" value="{{ $s->other_deductions ?: '' }}" class="form-control form-control-sm text-end" style="width:95px" placeholder="0">
                    </form></td>
                @else
                    <td class="text-end">{{ $s->other_earnings ? '₹'.number_format($s->other_earnings, 2) : '-' }}</td>
                    <td class="text-end">{{ $s->other_deductions ? '₹'.number_format($s->other_deductions, 2) : '-' }}</td>
                @endif
                <td class="text-end">₹{{ number_format($s->total_deductions, 2) }}</td>
                <td class="text-end fw-semibold">₹{{ number_format($s->net_pay, 2) }}</td>
                <td>@if ($run->isEditable())<input type="checkbox" class="form-check-input" name="is_on_hold" value="1" form="adj{{ $s->id }}" @checked($s->is_on_hold)>@else{{ $s->is_on_hold ? 'Yes' : '' }}@endif</td>
                <td class="text-nowrap text-end">
                    @if ($run->isEditable())<button form="adj{{ $s->id }}" class="btn btn-sm btn-outline-primary py-0" title="Apply"><i class="bi bi-arrow-repeat"></i></button>@endif
                    <a href="{{ route('payslips.show', $s) }}" target="_blank" class="btn btn-sm btn-link py-0" title="Payslip"><i class="bi bi-file-earmark-text"></i></a>
                </td>
            </tr>
        @endforeach</tbody>
    </table></div>
</div>

@if ($run->isEditable())
    <form method="POST" action="{{ route('payroll.process', $run) }}" class="card" data-confirm="Lock payroll for {{ $run->periodLabel() }}? This cannot be undone from the panel.">@csrf
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="form-check flex-grow-1"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm" required>
                <label class="form-check-label" for="confirm">I have reviewed attendance, LOP, adjustments and exceptions for {{ $run->employee_count }} employees.</label></div>
            <button class="btn btn-primary px-4"><i class="bi bi-lock"></i> Process Payroll</button>
        </div>
    </form>
@endif
@endsection
