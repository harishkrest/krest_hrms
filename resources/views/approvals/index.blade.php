@extends('layouts.app')
@section('title', 'Approvals')

@section('content')
@php $modules = \App\Models\ApprovalWorkflow::MODULES; @endphp
<div class="row g-3">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('approvals.bulk') }}" class="card" id="bulkForm">@csrf
            <div class="card-header py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h1 class="page-title fs-5">Pending Approvals</h1>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" onchange="location='?module='+this.value">
                        <option value="">All modules</option>@foreach ($modules as $k => $l)<option value="{{ $k }}" @selected(request('module') === $k)>{{ $l }}</option>@endforeach</select>
                    <button name="decision" value="approved" class="btn btn-sm btn-success text-nowrap">Approve selected</button>
                </div>
            </div>
            <ul class="list-group list-group-flush">
                @forelse ($pending as $a)
                    @php $item = $a->approvable; $emp = $item?->approvalRequester(); @endphp
                    @continue(! $item)
                    <li class="list-group-item d-flex gap-3 align-items-center">
                        <input type="checkbox" name="ids[]" value="{{ $a->id }}" class="form-check-input">
                        <span class="avatar">{{ $item instanceof \App\Models\Visit ? 'V' : strtoupper(substr($emp?->first_name ?? '?', 0, 1).substr($emp?->last_name ?? '', 0, 1)) }}</span>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $item instanceof \App\Models\Visit ? $item->visitor->name : $emp?->full_name }}
                                <span class="badge bg-light text-dark border ms-1">{{ $modules[$a->module] ?? $a->module }} · L{{ $a->level }}</span></div>
                            <div class="small">{{ $item->approvalTitle() }} · {{ $item->approvalSubtitle() }}</div>
                            <div class="small text-muted">{{ $item->reason ?? $item->purpose ?? '' }} · {{ $a->created_at->diffForHumans() }}</div>
                        </div>
                        <div class="d-flex gap-1">
                            <button type="submit" form="act{{ $a->id }}a" class="btn btn-sm btn-success">Approve</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#rej{{ $a->id }}">Reject</button>
                        </div>
                    </li>
                    <li class="list-group-item collapse bg-light" id="rej{{ $a->id }}">
                        <div class="d-flex gap-2"><input name="remarks" form="act{{ $a->id }}r" class="form-control form-control-sm" placeholder="Reason for rejection" required>
                            <button form="act{{ $a->id }}r" class="btn btn-sm btn-danger">Confirm reject</button></div>
                    </li>
                @empty
                    <li class="list-group-item text-center text-muted py-5"><i class="bi bi-check2-all fs-3 d-block"></i>Nothing waiting for you.</li>
                @endforelse
            </ul>
            @if ($pending->hasPages())<div class="card-footer bg-white">{{ $pending->links() }}</div>@endif
        </form>
        {{-- individual action forms live outside the bulk form (no nesting) --}}
        @foreach ($pending as $a)
            <form method="POST" action="{{ route('approvals.act', $a) }}" id="act{{ $a->id }}a">@csrf<input type="hidden" name="decision" value="approved"></form>
            <form method="POST" action="{{ route('approvals.act', $a) }}" id="act{{ $a->id }}r">@csrf<input type="hidden" name="decision" value="rejected"></form>
        @endforeach
    </div>
    <div class="col-lg-4"><div class="card">
        <div class="card-header py-3">My recent decisions</div>
        <ul class="list-group list-group-flush small">
            @forelse ($history as $h)
                <li class="list-group-item d-flex justify-content-between">
                    <span>{{ $h->approvable?->approvalTitle() }}<br><span class="text-muted">{{ $h->approvable instanceof \App\Models\Visit ? $h->approvable->visitor?->name : $h->approvable?->approvalRequester()?->full_name }}</span></span>
                    <span class="badge align-self-start bg-{{ $h->status === 'approved' ? 'success' : 'danger' }}">{{ $h->status }}</span></li>
            @empty <li class="list-group-item text-muted">No decisions yet.</li> @endforelse
        </ul>
    </div></div>
</div>
@endsection
