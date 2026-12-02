@extends('layouts.app')
@section('title', 'Employee Gate Pass')

@section('content')
@include('gate._tabs')
<div class="card">
    <div class="card-header py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div><span class="fw-semibold">Employee Gate Passes</span>
            <span class="badge bg-warning text-dark ms-2">{{ $outside }} outside</span>
            @if ($overdue)<span class="badge bg-danger ms-1">{{ $overdue }} overdue</span>@endif</div>
        <form class="d-flex gap-2">
            <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm" onchange="this.form.submit()">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>
                @foreach (['pending', 'approved', 'out', 'returned', 'rejected', 'cancelled'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Pass</th><th>Employee</th><th>Type</th><th>Out</th><th>Expected Return</th><th>Actual</th><th>Reason</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($passes as $p)
            @php $late = $p->status === 'out' && $p->expected_return_at?->isPast(); @endphp
            <tr class="{{ $late ? 'table-danger' : '' }}"><td class="font-monospace small">{{ $p->pass_number }}</td>
                <td>{{ $p->employee->full_name }}<br><span class="small text-muted">{{ $p->employee->department?->name }}</span></td>
                <td>{{ $p->typeLabel() }}</td><td>{{ $p->out_time->format('d M h:i A') }}</td>
                <td>{{ $p->expected_return_at?->format('h:i A') ?? '-' }}</td>
                <td class="small">{{ $p->actual_out_at?->format('h:i A') ?? '' }}{{ $p->actual_return_at ? ' → '.$p->actual_return_at->format('h:i A') : '' }}</td>
                <td class="text-truncate" style="max-width:180px">{{ $p->reason }}</td>
                <td><span class="badge bg-{{ $p->statusBadge() }}">{{ $p->status }}</span></td>
                <td>@if ($p->status === 'approved')<form method="POST" action="{{ route('gate-passes.out', $p) }}">@csrf<button class="btn btn-sm btn-warning">Mark out</button></form>
                    @elseif ($p->status === 'out')<form method="POST" action="{{ route('gate-passes.return', $p) }}">@csrf<button class="btn btn-sm btn-success">Mark return</button></form>@endif</td></tr>
        @empty <tr><td colspan="9" class="text-center text-muted py-5">No gate passes. Employees request them from the mobile app.</td></tr> @endforelse</tbody>
    </table></div>
    @if ($passes->hasPages())<div class="card-footer bg-white">{{ $passes->links() }}</div>@endif
</div>
@endsection
