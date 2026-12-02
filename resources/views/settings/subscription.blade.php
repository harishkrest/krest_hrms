@extends('layouts.app')
@section('title', 'Subscription')

@section('content')
@php $limit = $subscription?->employee_limit ?? 0; $pct = $limit ? min(100, round($used / $limit * 100)) : 0; @endphp
<div class="row g-3">
    <div class="col-lg-5">
        <div class="entry-screen">
            <div class="entry-head"><span class="title"><i class="bi bi-stars"></i> Current subscription</span><span class="meta">Company ID {{ $company->company_uid }}</span></div>
            <div class="entry-body">
                @if ($subscription)
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div><div class="fs-4 fw-bold">{{ $subscription->plan->name }}</div>
                            <div class="small text-muted">{{ ucfirst($subscription->billing_cycle) }} · {{ $subscription->starts_on->format('d M Y') }} – {{ $subscription->ends_on->format('d M Y') }}</div></div>
                        <span class="badge bg-{{ $subscription->statusBadge() }} fs-6">{{ strtoupper($subscription->status) }}</span>
                    </div>
                    <label class="form-label mt-2">Employees used</label>
                    <div class="progress" style="height:22px"><div class="progress-bar {{ $pct >= 90 ? 'bg-danger' : 'bg-primary' }}" style="width:{{ $pct }}%">{{ $used }} / {{ $limit }}</div></div>
                    <div class="small text-muted mt-1">Active, probation and notice-period employees count. Adding employees stops at the limit.</div>
                    <label class="form-label mt-3">Modules included</label>
                    <div>@foreach ($subscription->plan->modules as $m)<span class="badge bg-light text-dark border me-1 mb-1">{{ config('hrms.plan_module_labels.'.$m, $m) }}</span>@endforeach</div>
                    @if (! $subscription->isUsable())<div class="alert alert-danger mt-3 mb-0">Subscription expired. HR screens and the mobile app are blocked until it is renewed.</div>@endif
                @else
                    <div class="alert alert-warning mb-0">No subscription. Choose a plan.</div>
                @endif
            </div>
        </div>
        <div class="card mt-3"><div class="card-header">Invoices</div>
            <table class="table table-sm mb-0"><thead><tr><th>No.</th><th>Plan</th><th>Period</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                <tbody>@forelse ($invoices as $i)<tr><td>{{ $i->number }}</td><td>{{ $i->plan->name }}</td><td class="small">{{ $i->period_from->format('d M y') }} – {{ $i->period_to->format('d M y') }}</td>
                    <td class="text-end">₹{{ number_format($i->total, 2) }}</td><td><span class="badge bg-{{ $i->status === 'paid' ? 'success' : 'warning' }}">{{ $i->status }}</span></td></tr>
                @empty <tr><td colspan="5" class="text-muted text-center">No invoices yet.</td></tr> @endforelse</tbody></table></div>
    </div>
    <div class="col-lg-7">
        <div class="row g-3">
            @foreach ($plans as $p)
                <div class="col-md-6"><form method="POST" action="{{ route('subscription.request') }}" class="card h-100 {{ $subscription?->plan_id === $p->id ? 'border-primary border-2' : '' }}">@csrf
                    <input type="hidden" name="plan_id" value="{{ $p->id }}">
                    <div class="card-header d-flex justify-content-between">{{ $p->name }} @if ($subscription?->plan_id === $p->id)<span class="badge bg-primary">Current</span>@endif</div>
                    <div class="card-body">
                        <div class="fs-4 fw-bold">₹{{ number_format($p->price_monthly) }}<span class="fs-6 text-muted">/month</span></div>
                        <div class="small text-muted mb-2">or ₹{{ number_format($p->price_yearly) }}/year · + GST</div>
                        <div class="mb-2"><i class="bi bi-people"></i> Up to <b>{{ number_format($p->max_employees) }}</b> employees</div>
                        <ul class="small ps-3 mb-0">@foreach ($p->modules as $m)<li>{{ config('hrms.plan_module_labels.'.$m, $m) }}</li>@endforeach</ul>
                    </div>
                    @if (auth()->user()->isSuperAdmin())
                    <div class="card-footer bg-white d-flex gap-2">
                        <select name="billing_cycle" class="form-select form-select-sm"><option value="monthly">Monthly</option><option value="yearly">Yearly</option></select>
                        <button class="btn btn-sm btn-brass text-nowrap" @disabled($p->max_employees < $used)>{{ $subscription?->plan_id === $p->id ? 'Renew' : 'Switch' }}</button>
                    </div>
                    @endif
                </form></div>
            @endforeach
        </div>
        <p class="small text-muted mt-2">An invoice is raised for the selected plan; it activates when payment is confirmed (payment gateway webhook or by the platform team).</p>
    </div>
</div>
@endsection
