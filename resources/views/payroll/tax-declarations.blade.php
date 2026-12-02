@extends('layouts.app')
@section('title', 'Tax Declarations')

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center"><span>Income-tax declarations · FY {{ $fy }}</span>
        <form class="d-flex gap-2"><input name="fy" value="{{ $fy }}" class="form-control form-control-sm" style="width:100px" pattern="\d{4}-\d{2}">
            <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search employee"><button class="btn btn-sm btn-primary">Go</button></form></div>
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead><tr><th>Emp ID</th><th>Name</th><th>Department</th><th>Regime</th><th class="text-end">80C</th><th class="text-end">Rent / month</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach ($employees as $e)
            @php $d = $decls->get($e->id); @endphp
            <tr><td>{{ $e->employee_code }}</td><td>{{ $e->full_name }}</td><td>{{ $e->department?->name }}</td>
                <td>{{ $d ? strtoupper($d->regime) : 'NEW (default)' }}</td><td class="text-end">{{ $d ? number_format($d->item('sec_80c')) : '-' }}</td>
                <td class="text-end">{{ $d ? number_format($d->item('rent_paid_monthly')) : '-' }}</td>
                <td>@if ($d)<span class="badge bg-{{ $d->status === 'verified' ? 'success' : 'warning' }}">{{ $d->status }}</span>@else<span class="badge bg-secondary">none</span>@endif</td>
                <td><a href="{{ route('tax-declarations.edit', [$e, 'fy' => $fy]) }}" class="btn btn-sm btn-outline-primary py-0">Open</a></td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $employees->links() }}</div>
</div>
@endsection
