@extends('layouts.app')
@section('title', 'Companies')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><span>Companies</span>
        <form><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, Company ID, email"></form></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Company ID</th><th>Company</th><th>Plan</th><th>Seats</th><th>Ends</th><th>Subscription</th><th>Manage</th></tr></thead>
        <tbody>@foreach ($companies as $c)
            @php $sub = $c->subscription(); @endphp
            <tr>
                <td class="fw-bold">{{ $c->company_uid }}</td>
                <td>{{ $c->name }}<br><span class="small text-muted">{{ $c->email }} · {{ $c->industry }}</span></td>
                <td>{{ $sub?->plan?->name ?? '-' }}</td>
                <td>{{ $seats[$c->id] ?? 0 }} / {{ $sub?->employee_limit ?? 0 }}</td>
                <td>{{ $sub?->ends_on?->format('d M Y') }}</td>
                <td>@if ($sub)<span class="badge bg-{{ $sub->statusBadge() }}">{{ $sub->status }}</span>@endif
                    <span class="badge bg-{{ $c->status === 'active' ? 'light text-dark' : 'danger' }}">{{ $c->status }}</span></td>
                <td>
                    <form method="POST" action="{{ route('platform.companies.update', $c) }}" class="d-flex gap-1 flex-wrap">@csrf @method('PUT')
                        <select name="status" class="form-select form-select-sm" style="width:110px">@foreach (['active', 'suspended', 'closed'] as $s)<option @selected($c->status === $s)>{{ $s }}</option>@endforeach</select>
                        <select name="plan_id" class="form-select form-select-sm" style="width:120px"><option value="">Plan…</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                        <input type="date" name="ends_on" class="form-control form-control-sm" style="width:140px" title="Extend to">
                        <input type="number" name="employee_limit" class="form-control form-control-sm" style="width:90px" placeholder="Seats">
                        <button class="btn btn-sm btn-primary">Save</button>
                    </form>
                </td>
            </tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $companies->links() }}</div>
</div>
@endsection
