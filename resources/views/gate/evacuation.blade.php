@extends('layouts.app')
@section('title', 'Emergency Evacuation List')

@section('content')
@include('gate._tabs')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="page-title text-danger"><i class="bi bi-fire"></i> Emergency Evacuation List · {{ now()->format('d M Y h:i A') }}</h1>
    <button onclick="window.print()" class="btn btn-danger no-print"><i class="bi bi-printer"></i> Print</button>
</div>
<div class="row g-3">
    <div class="col-md-7"><div class="card"><div class="card-header">Employees on premises ({{ $employees->count() }})</div>
        <table class="table table-sm mb-0"><thead><tr><th>#</th><th>Employee</th><th>Department</th><th>Checked in</th><th>Mobile</th><th>Safe ✓</th></tr></thead>
            <tbody>@foreach ($employees as $a)<tr><td>{{ $loop->iteration }}</td><td>{{ $a->employee->full_name }}</td><td>{{ $a->employee->department?->name }}</td>
                <td>{{ $a->check_in_at->format('h:i A') }}</td><td>{{ $a->employee->mobile }}</td><td><input type="checkbox" class="form-check-input"></td></tr>@endforeach</tbody></table></div></div>
    <div class="col-md-5"><div class="card"><div class="card-header">Visitors inside ({{ $visitors->count() }})</div>
        <table class="table table-sm mb-0"><thead><tr><th>#</th><th>Visitor</th><th>Host</th><th>Mobile</th><th>Safe ✓</th></tr></thead>
            <tbody>@foreach ($visitors as $v)<tr><td>{{ $loop->iteration }}</td><td>{{ $v->visitor->name }} ({{ $v->visitor_count }})</td><td>{{ $v->host?->full_name }}</td>
                <td>{{ $v->visitor->mobile }}</td><td><input type="checkbox" class="form-check-input"></td></tr>@endforeach</tbody></table></div></div>
</div>
@endsection
