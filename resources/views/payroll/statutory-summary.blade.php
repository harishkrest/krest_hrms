@extends('layouts.app')
@section('title', 'Statutory · '.$run->periodLabel())

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="page-title">Statutory summary · {{ $run->periodLabel() }}</h1>
    <div class="cres-toolbar no-print">
        @foreach (['pf-ecr' => 'PF ECR (.txt)', 'esi' => 'ESIC (.csv)', 'pt' => 'PT (.csv)', 'lwf' => 'LWF (.csv)'] as $k => $l)
            <a href="{{ route('statutory.download', [$run, $k]) }}" class="btn btn-sm btn-outline-primary">{{ $l }}</a>
        @endforeach
        <button onclick="window.print()" class="btn btn-sm btn-light">Print</button>
    </div>
</div>
<div class="row g-3 mb-3 text-center">
    @foreach (['PF members' => $pf['totals']['members'], 'EPF (employee)' => '₹'.number_format($pf['totals']['ee']), 'EPS (employer)' => '₹'.number_format($pf['totals']['eps']),
               'EPF diff (employer)' => '₹'.number_format($pf['totals']['er']), 'ESIC rows' => count($esi) - 1, 'TDS' => '₹'.number_format($tds)] as $k => $v)
        <div class="col"><div class="card"><div class="card-body py-2"><div class="small text-muted">{{ $k }}</div><div class="fs-5 fw-bold">{{ $v }}</div></div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-6"><div class="card"><div class="card-header">ESIC contribution</div>
        <table class="table table-sm mb-0"><thead><tr>@foreach ([0, 1, 2, 3, 6, 7] as $i)<th>{{ $esi[0][$i] }}</th>@endforeach</tr></thead>
            <tbody>@foreach (array_slice($esi, 1) as $r)<tr>@foreach ([0, 1, 2, 3, 6, 7] as $i)<td>{{ $r[$i] }}</td>@endforeach</tr>@endforeach</tbody></table></div></div>
    <div class="col-lg-3"><div class="card"><div class="card-header">Professional Tax by state</div>
        <table class="table table-sm mb-0"><thead><tr><th>State</th><th>Emp.</th><th class="text-end">₹</th></tr></thead>
            <tbody>@forelse ($pt['summary'] as $s => $v)<tr><td>{{ $s }}</td><td>{{ $v['employees'] }}</td><td class="text-end">{{ number_format($v['amount']) }}</td></tr>
            @empty <tr><td colspan="3" class="text-muted">None</td></tr> @endforelse</tbody></table></div></div>
    <div class="col-lg-3"><div class="card"><div class="card-header">LWF by state</div>
        <table class="table table-sm mb-0"><thead><tr><th>State</th><th>Emp.</th><th class="text-end">₹ (EE+ER)</th></tr></thead>
            <tbody>@forelse ($lwf['summary'] as $s => $v)<tr><td>{{ $s }}</td><td>{{ $v['employees'] }}</td><td class="text-end">{{ number_format($v['amount']) }}</td></tr>
            @empty <tr><td colspan="3" class="text-muted">Not a deduction month</td></tr> @endforelse</tbody></table></div></div>
</div>
<div class="card mt-3"><div class="card-header">PF ECR preview</div><pre class="card-body small mb-0" style="max-height:240px;overflow:auto">{{ implode("\n", $pf['lines']) ?: 'No PF members.' }}</pre></div>
<p class="small text-muted mt-2">Validate the files on the EPFO / ESIC portals before filing. UAN / IP numbers missing on the employee master are flagged in the file.</p>
@endsection
