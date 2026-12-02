@extends('layouts.app')
@section('title', 'Invoices')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between"><span>Subscription invoices</span>
        <form><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>
            @foreach (['pending', 'paid', 'cancelled'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select></form></div>
    <table class="table align-middle mb-0">
        <thead><tr><th>Invoice</th><th>Company</th><th>Plan</th><th>Period</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach ($invoices as $i)
            <tr><td>{{ $i->number }}</td><td>{{ $i->company?->name }} <span class="small text-muted">{{ $i->company?->company_uid }}</span></td>
                <td>{{ $i->plan->name }} ({{ $i->billing_cycle }})</td><td>{{ $i->period_from->format('d M Y') }} – {{ $i->period_to->format('d M Y') }}</td>
                <td class="text-end">₹{{ number_format($i->total, 2) }}</td><td><span class="badge bg-{{ $i->status === 'paid' ? 'success' : 'warning' }}">{{ $i->status }}</span></td>
                <td>@if ($i->status === 'pending')
                    <form method="POST" action="{{ route('platform.invoices.paid', $i) }}" class="d-flex gap-1">@csrf
                        <input name="payment_ref" class="form-control form-control-sm" placeholder="UTR / txn id" style="width:140px">
                        <button class="btn btn-sm btn-success">Mark paid</button></form>@endif</td></tr>
        @endforeach</tbody>
    </table>
    <div class="card-footer bg-white">{{ $invoices->links() }}</div>
</div>
@endsection
