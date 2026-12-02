@extends('layouts.app')
@section('title', 'Regularisations')

@section('content')
@include('attendance._tabs')
<div class="card">
    <div class="card-header py-3 d-flex justify-content-between">
        <span>Attendance regularisation requests</span>
        <form><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>
            @foreach (['pending', 'approved', 'rejected'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></form>
    </div>
    <table class="table align-middle mb-0">
        <thead><tr><th>Employee</th><th>Date</th><th>Type</th><th>Requested In / Out</th><th>Reason</th><th>Original</th><th>Status</th></tr></thead>
        <tbody>@forelse ($items as $r)
            <tr><td>{{ $r->employee->full_name }}<br><span class="small text-muted">{{ $r->employee->employee_code }}</span></td>
                <td>{{ $r->date->format('d M Y') }}</td><td>{{ str_replace('_', ' ', $r->type) }}</td>
                <td>{{ $r->requested_check_in?->format('h:i A') ?? '-' }} / {{ $r->requested_check_out?->format('h:i A') ?? '-' }}</td>
                <td>{{ $r->reason }}@if ($r->proof_path) <a href="{{ asset('storage/'.$r->proof_path) }}" target="_blank"><i class="bi bi-paperclip"></i></a>@endif</td>
                <td class="small text-muted">{{ $r->original_values ? json_encode($r->original_values) : '-' }}</td>
                <td><span class="badge bg-{{ ['approved' => 'success', 'rejected' => 'danger'][$r->status] ?? 'warning' }}">{{ $r->status }}</span>
                    @if ($r->status === 'pending')<a href="{{ route('approvals.index', ['module' => 'regularization']) }}" class="small">act</a>@endif</td></tr>
        @empty <tr><td colspan="7" class="text-center text-muted py-5">No requests.</td></tr> @endforelse</tbody>
    </table>
    @if ($items->hasPages())<div class="card-footer bg-white">{{ $items->links() }}</div>@endif
</div>
@endsection
