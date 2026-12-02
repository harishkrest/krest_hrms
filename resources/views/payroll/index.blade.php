@extends('layouts.app')
@section('title', 'Payroll Processing')

@section('content')
<div class="row g-3">
    <div class="col-lg-5">
        <form method="POST" action="{{ route('payroll.store') }}" class="card">@csrf
            <div class="card-header py-3"><h1 class="page-title fs-5">Payroll Processing</h1></div>
            <div class="card-body">
                @include('payroll._steps', ['current' => 1])
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label small fw-medium">Month &amp; Year</label>
                        <input type="month" name="period" class="form-control" value="{{ old('period', today()->subMonth()->format('Y-m')) }}" max="{{ today()->format('Y-m') }}" required></div>
                    <div class="col-md-6"><label class="form-label small fw-medium">Payment Mode</label>
                        <select name="payment_mode" class="form-select">
                            <option value="bank_transfer">Bank Transfer</option><option value="cheque">Cheque</option><option value="cash">Cash</option>
                        </select></div>
                    <div class="col-md-6"><label class="form-label small fw-medium">Run type</label>
                        <select name="run_type" class="form-select">
                            @foreach (\App\Models\PayrollRun::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="col-md-6"><label class="form-label small fw-medium">Branch / Pay group</label>
                        <select name="branch_id" class="form-select"><option value="">All branches</option>
                            @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                </div>
                <div class="alert alert-light border small mt-3 mb-0">
                    Uses each employee's effective-dated (customised) salary, approved attendance &amp; leave (paid days / LOP / late marks / approved OT),
                    payroll inputs (arrears, incentives), structure formulas and the PF / ESIC / PT / LWF / TDS rules in force. Flow: review → submit → approve → lock → pay.
                    <b>Statutory Bonus</b> run pays the annual bonus for the previous financial year.
                </div>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-primary w-100"><i class="bi bi-calculator"></i> Calculate Payroll</button></div>
        </form>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header py-3">Payroll runs</div>
            <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead><tr><th>Period</th><th>Type</th><th>Branch</th><th class="text-end">Employees</th><th class="text-end">Gross</th><th class="text-end">Net Pay</th><th>Status</th><th></th></tr></thead>
                <tbody>@forelse ($runs as $r)
                    <tr><td class="fw-medium">{{ $r->periodLabel() }}</td><td>{{ \App\Models\PayrollRun::TYPES[$r->run_type] ?? $r->run_type }}</td><td>{{ $r->branch?->name ?? 'All' }}</td><td class="text-end">{{ $r->employee_count }}</td>
                        <td class="text-end">₹{{ number_format($r->total_gross) }}</td><td class="text-end">₹{{ number_format($r->total_net) }}</td>
                        <td><span class="badge bg-{{ $r->statusBadge() }}">{{ $r->statusLabel() }}</span></td>
                        <td class="text-end"><a href="{{ route('payroll.show', $r) }}" class="btn btn-sm btn-outline-primary">Open</a></td></tr>
                @empty <tr><td colspan="8" class="text-center text-muted py-5">No payroll processed yet.</td></tr> @endforelse</tbody>
            </table></div>
            @if ($runs->hasPages())<div class="card-footer bg-white">{{ $runs->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
