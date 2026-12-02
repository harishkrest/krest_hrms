@extends('layouts.app')
@section('title', 'Payroll Variance')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between"><span>Variance · {{ $run->periodLabel() }} vs {{ $prev?->periodLabel() ?? 'no previous run' }}</span>
        <a href="{{ route('payroll.show', $run) }}" class="small">Back to payroll</a></div>
    <div class="table-responsive"><table class="table table-sm table-hover mb-0">
        <thead><tr><th>Emp ID</th><th>Name</th><th class="text-end">Prev Net</th><th class="text-end">Net</th><th class="text-end">Change</th><th class="text-end">%</th><th>Paid days</th><th>Note</th></tr></thead>
        <tbody>@foreach ($rows as $r)
            @php $big = $r['pct'] !== null && abs($r['pct']) >= 10; @endphp
            <tr class="{{ $big ? 'table-warning' : '' }}"><td>{{ $r['slip']->employee->employee_code }}</td><td>{{ $r['slip']->employee->full_name }}</td>
                <td class="text-end">{{ $r['prev'] ? number_format($r['prev']->net_pay) : '-' }}</td><td class="text-end">{{ number_format($r['slip']->net_pay) }}</td>
                <td class="text-end {{ $r['diff'] < 0 ? 'text-danger' : 'text-success' }}">{{ number_format($r['diff']) }}</td>
                <td class="text-end">{{ $r['pct'] !== null ? $r['pct'].'%' : 'new' }}</td>
                <td>{{ $r['prev']?->paid_days ?? '-' }} → {{ $r['slip']->paid_days }}</td>
                <td class="small">{{ ! $r['prev'] ? 'New joiner / first salary' : ($big ? 'Check: ≥10% change' : '') }}</td></tr>
        @endforeach
        @foreach ($left as $p)<tr class="table-danger"><td>{{ $p->employee?->employee_code }}</td><td>{{ $p->employee?->full_name }}</td><td class="text-end">{{ number_format($p->net_pay) }}</td>
            <td class="text-end">-</td><td colspan="4" class="small">Not in this month's payroll (exit / no salary)</td></tr>@endforeach</tbody>
    </table></div>
</div>
@endsection
