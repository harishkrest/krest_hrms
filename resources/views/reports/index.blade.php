@extends('layouts.app')
@section('title', 'Reports')

@section('content')
<h1 class="page-title mb-3">Reports</h1>
<div class="row g-3">
    @foreach ($reports as $group => $items)
        <div class="col-md-4"><div class="card h-100"><div class="card-header">{{ $group }}</div>
            <div class="list-group list-group-flush">
                @foreach ($items as $key => $label)
                    <a href="{{ route('reports.show', $key) }}" class="list-group-item list-group-item-action d-flex justify-content-between">{{ $label }}<i class="bi bi-chevron-right"></i></a>
                @endforeach
            </div></div></div>
    @endforeach
    @if (auth()->user()->canAccess('payroll'))
        <div class="col-md-4"><div class="card h-100"><div class="card-header">Payroll</div><div class="card-body small">
            Salary register and bank transfer file are available on each <a href="{{ route('payroll.index') }}">payroll run</a>.
            Monthly paid-days muster is under <a href="{{ route('attendance.monthly') }}">Attendance → Monthly Muster</a>.</div></div></div>
    @endif
</div>
@endsection
