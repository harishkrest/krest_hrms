<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Form 16 Part B – {{ $employee->full_name }} – FY {{ $fy }}</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#eef1f6;font-size:13px}.doc{max-width:860px;margin:24px auto;background:#fff;padding:32px;border-top:6px solid #0f2a4a}th{background:#f3f6fb}@media print{body{background:#fff}.doc{margin:0;border:0}.no-print{display:none}}</style></head>
<body><div class="doc">
    <div class="d-flex justify-content-between"><div><h5 class="mb-0">FORM No. 16 – PART B (Annexure)</h5><div class="small text-muted">Details of salary paid and tax deducted · FY {{ $fy }} (AY {{ (int) substr($fy, 0, 4) + 1 }}-{{ substr((string) ((int) substr($fy, 0, 4) + 2), 2) }})</div></div>
        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary no-print">Print / PDF</button></div>
    <table class="table table-sm table-bordered mt-3"><tbody>
        <tr><th>Employer</th><td>{{ $company->legal_name ?? $company->name }}<br><span class="small">{{ $company->registered_address }}</span></td><th>TAN / PAN</th><td>{{ $company->tan }} / {{ $company->pan }}</td></tr>
        <tr><th>Employee</th><td>{{ $employee->full_name }} ({{ $employee->employee_code }})</td><th>PAN</th><td>{{ $employee->pan ?: 'Not available' }}</td></tr>
        <tr><th>Regime</th><td>{{ strtoupper($computation['regime'] ?? $declaration?->regime ?? 'new') }}</td><th>Months</th><td>{{ $months }}</td></tr>
    </tbody></table>
    <div class="row g-3">
        <div class="col-6"><table class="table table-sm table-bordered"><thead><tr><th>1. Gross salary components</th><th class="text-end">₹</th></tr></thead><tbody>
            @foreach ($earnings as $name => $amt)<tr><td>{{ $name }}</td><td class="text-end">{{ number_format($amt) }}</td></tr>@endforeach
            <tr class="fw-bold"><td>Total gross</td><td class="text-end">{{ number_format($gross) }}</td></tr>
            <tr><td>Taxable salary (17(1))</td><td class="text-end">{{ number_format($taxable) }}</td></tr></tbody></table></div>
        <div class="col-6"><table class="table table-sm table-bordered"><thead><tr><th>Computation (latest projection)</th><th class="text-end">₹</th></tr></thead><tbody>
            @if ($computation)
                <tr><td>Gross income incl. previous employer</td><td class="text-end">{{ number_format($computation['gross_income']) }}</td></tr>
                @foreach ($computation['deductions'] as $k => $v)@if ($v)<tr><td>Less: {{ str_replace('_', ' ', $k) }}</td><td class="text-end">{{ number_format($v) }}</td></tr>@endif @endforeach
                <tr class="fw-bold"><td>Total taxable income</td><td class="text-end">{{ number_format($computation['taxable_income']) }}</td></tr>
                <tr><td>Tax on total income</td><td class="text-end">{{ number_format($computation['tax_on_income']) }}</td></tr>
                <tr><td>Rebate u/s 87A</td><td class="text-end">{{ number_format($computation['rebate_87a']) }}</td></tr>
                <tr><td>Health &amp; education cess</td><td class="text-end">{{ number_format($computation['cess']) }}</td></tr>
                <tr class="fw-bold"><td>Tax payable</td><td class="text-end">{{ number_format($computation['annual_tax']) }}</td></tr>
            @else <tr><td colspan="2" class="text-muted">No TDS computation on payslips.</td></tr> @endif
            <tr><td>EPF (80C, included above for old regime)</td><td class="text-end">{{ number_format($pf) }}</td></tr>
            <tr><td>Professional tax 16(iii)</td><td class="text-end">{{ number_format($pt) }}</td></tr>
            <tr class="table-warning fw-bold"><td>TDS deducted in FY</td><td class="text-end">{{ number_format($tds) }}</td></tr></tbody></table></div>
    </div>
    <table class="table table-sm table-bordered"><thead><tr><th>Month</th><th class="text-end">Gross</th><th class="text-end">TDS</th></tr></thead>
        <tbody>@foreach ($monthly as [$m, $g, $t])<tr><td>{{ $m }}</td><td class="text-end">{{ number_format($g) }}</td><td class="text-end">{{ number_format($t) }}</td></tr>@endforeach</tbody></table>
    <p class="small text-muted mb-0">Part A (TDS certificate) must be downloaded from TRACES. This annexure is generated from locked payroll; surcharge and marginal relief are not computed.</p>
</div></body></html>
