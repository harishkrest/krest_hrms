<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Payslip {{ $slip->snapshot['code'] ?? '' }} {{ $slip->run->periodLabel() }}</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{font-size:13px;background:#f4f7fc}.slip{max-width:820px;background:#fff;margin:24px auto;padding:28px;border:1px solid #dfe5ee;border-radius:8px}
.slip th{background:#f3f6fb}@media print{body{background:#fff}.slip{border:0;margin:0}.no-print{display:none}}</style></head>
<body>
@php $snap = $slip->snapshot ?? []; $earn = $slip->items->where('type', 'earning'); $ded = $slip->items->where('type', 'deduction'); @endphp
<div class="slip">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
        <div>@if ($company->logo_path)<img src="{{ asset('storage/'.$company->logo_path) }}" style="height:42px" class="mb-1"><br>@endif
            <h5 class="mb-0">{{ $company->legal_name ?? $company->name }}</h5><div class="text-muted small">{{ $company->registered_address }}</div></div>
        <div class="text-end"><h5 class="mb-0">Payslip</h5><div class="text-muted">{{ $slip->run->periodStart()->format('F Y') }}</div>
            <button onclick="window.print()" class="btn btn-sm btn-outline-secondary mt-2 no-print">Print / Save PDF</button></div>
    </div>
    <table class="table table-sm table-bordered mb-3"><tbody>
        <tr><th>Employee</th><td>{{ $snap['name'] ?? '' }}</td><th>Employee ID</th><td>{{ $snap['code'] ?? '' }}</td></tr>
        <tr><th>Designation</th><td>{{ $snap['designation'] ?? '' }}</td><th>Department</th><td>{{ $snap['department'] ?? '' }}</td></tr>
        <tr><th>Grade</th><td>{{ $snap['grade'] ?? '' }}</td><th>Date of Joining</th><td>{{ $snap['date_of_joining'] ?? '' }}</td></tr>
        <tr><th>PAN</th><td>{{ $snap['pan'] ?? '-' }}</td><th>UAN</th><td>{{ $snap['uan'] ?? '-' }}</td></tr>
        <tr><th>Bank</th><td>{{ $snap['bank'] ?? '' }} {{ $snap['account'] ?? '' }}</td><th>Paid Days / LOP</th><td>{{ $slip->paid_days }} / {{ $slip->lop_days }} (of {{ $slip->month_days }})</td></tr>
    </tbody></table>
    <div class="row g-0">
        <div class="col-6 pe-2"><table class="table table-sm table-bordered"><thead><tr><th>Earnings</th><th class="text-end">Full Month</th><th class="text-end">Earned</th></tr></thead><tbody>
            @foreach ($earn as $i)<tr><td>{{ $i->name }}</td><td class="text-end">{{ number_format($i->full_amount, 2) }}</td><td class="text-end">{{ number_format($i->amount, 2) }}</td></tr>@endforeach
            <tr class="fw-bold"><td>Gross Earnings</td><td class="text-end">{{ number_format($slip->monthly_gross, 2) }}</td><td class="text-end">{{ number_format($slip->gross_earnings, 2) }}</td></tr>
        </tbody></table></div>
        <div class="col-6 ps-2"><table class="table table-sm table-bordered"><thead><tr><th>Deductions</th><th class="text-end">Amount</th></tr></thead><tbody>
            @forelse ($ded as $i)<tr><td>{{ $i->name }}</td><td class="text-end">{{ number_format($i->amount, 2) }}</td></tr>@empty<tr><td colspan="2" class="text-muted">None</td></tr>@endforelse
            <tr class="fw-bold"><td>Total Deductions</td><td class="text-end">{{ number_format($slip->total_deductions, 2) }}</td></tr>
        </tbody></table></div>
    </div>
    @php
        $f = class_exists(\NumberFormatter::class) ? new \NumberFormatter('en_IN', \NumberFormatter::SPELLOUT) : null;
    @endphp
    <div class="border rounded p-3 d-flex justify-content-between align-items-center bg-light">
        <div><div class="text-muted small">Net Pay</div>@if ($f)<div class="small">Rupees {{ ucwords($f->format($slip->net_pay)) }} only</div>@endif</div>
        <div class="fs-4 fw-bold">₹{{ number_format($slip->net_pay, 2) }}</div>
    </div>
    @if ($slip->employer_contribution > 0)
        <div class="small text-muted mt-2">Employer contributions (not deducted): ₹{{ number_format($slip->employer_contribution, 2) }}
            ({{ $slip->items->where('type', 'employer')->map(fn ($i) => $i->name.' ₹'.number_format($i->amount))->implode(', ') }})</div>
    @endif
    <p class="text-center text-muted small mt-4 mb-0">This is a computer-generated payslip and does not require a signature.</p>
</div>
</body></html>
