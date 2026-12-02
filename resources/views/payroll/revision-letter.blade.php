<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Salary Revision Letter – {{ $rev->employee->full_name }}</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#eef1f6;font-size:14px}.letter{max-width:800px;margin:24px auto;background:#fff;padding:48px;border-top:6px solid #b8892f}@media print{body{background:#fff}.letter{margin:0;border:0}.no-print{display:none}}</style></head>
<body><div class="letter">
    <div class="d-flex justify-content-between mb-4"><div><h4 class="mb-0">{{ $company->legal_name ?? $company->name }}</h4><div class="text-muted small">{{ $company->registered_address }}</div></div>
        <div class="text-end small">Date: {{ now()->format('d M Y') }}<br>Ref: REV/{{ $rev->id }}<br><button onclick="window.print()" class="btn btn-sm btn-outline-secondary mt-2 no-print">Print</button></div></div>
    <p>To,<br><b>{{ $rev->employee->full_name }}</b><br>{{ $rev->employee->designation?->name }}, {{ $rev->employee->department?->name }}<br>Employee ID: {{ $rev->employee->employee_code }}</p>
    <p class="fw-bold">Subject: Revision of compensation</p>
    <p>Dear {{ $rev->employee->first_name }},</p>
    <p>We are pleased to inform you that, in recognition of your contribution, your compensation has been revised with effect from
        <b>{{ $rev->effective_from->format('d F Y') }}</b> as follows:</p>
    <table class="table table-bordered w-auto"><tbody>
        <tr><th>Previous monthly gross</th><td class="text-end">₹{{ number_format($rev->old_monthly_gross, 2) }}</td></tr>
        <tr><th>Revised monthly gross</th><td class="text-end">₹{{ number_format($rev->new_monthly_gross, 2) }}</td></tr>
        <tr><th>Revised annual CTC</th><td class="text-end">₹{{ number_format($rev->new_annual_ctc, 2) }}</td></tr>
        <tr><th>Increase</th><td class="text-end">{{ $rev->percent() }}%</td></tr>
        @if ($rev->arrears_amount > 0)<tr><th>Arrears payable</th><td class="text-end">₹{{ number_format($rev->arrears_amount, 2) }}</td></tr>@endif
    </tbody></table>
    <p>The component-wise break-up follows the <b>{{ $rev->structure->name }}</b>. All other terms of your employment remain unchanged.
        This information is confidential.</p>
    <p>We wish you continued success.</p>
    <p class="mt-5">For {{ $company->name }}<br><br><br>Authorised Signatory</p>
</div></body></html>
