@extends('layouts.app')
@section('title', 'Platform')

@section('content')
<h1 class="page-title mb-3">Platform Overview</h1>
<div class="row g-3 mb-3">
    @foreach ([['Companies', $stats['companies'], 'buildings', 'primary'], ['Active subscriptions', $stats['active'], 'patch-check', 'success'],
               ['On trial', $stats['trials'], 'hourglass-split', 'warning'], ['Expired', $stats['expired'], 'x-octagon', 'danger'],
               ['Employees (all tenants)', number_format($stats['employees']), 'people', 'info'], ['MRR', '₹'.number_format($stats['mrr']), 'currency-rupee', 'success'],
               ['Pending invoices', $stats['pending_invoices'], 'receipt', 'warning']] as [$l, $v, $i, $c])
        <div class="col-6 col-lg-3"><div class="card stat-card"><div class="card-body d-flex gap-3 align-items-center">
            <div class="icon bg-{{ $c }}-subtle text-{{ $c }}"><i class="bi bi-{{ $i }}"></i></div>
            <div><div class="small text-muted">{{ $l }}</div><div class="value">{{ $v }}</div></div></div></div></div>
    @endforeach
</div>
<div class="card"><div class="card-header">Recently registered</div>
    <table class="table table-hover mb-0"><thead><tr><th>Company ID</th><th>Company</th><th>Email</th><th>Registered</th><th>Status</th></tr></thead>
        <tbody>@foreach ($recent as $c)<tr><td class="fw-bold">{{ $c->company_uid }}</td><td>{{ $c->name }}</td><td>{{ $c->email }}</td>
            <td>{{ $c->created_at->format('d M Y') }}</td><td><span class="badge bg-{{ $c->status === 'active' ? 'success' : 'danger' }}">{{ $c->status }}</span></td></tr>@endforeach</tbody></table>
</div>
@endsection
