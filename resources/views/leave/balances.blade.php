@extends('layouts.app')
@section('title', 'Leave Balances')

@section('content')
@include('leave._tabs')
<div class="card">
    <div class="card-header py-3 d-flex justify-content-between">
        <span>Leave balances · {{ now()->year }}</span>
        <form><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search employee"></form>
    </div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Employee</th>@foreach ($types as $t)<th class="text-center">{{ $t->code }}</th>@endforeach<th></th></tr></thead>
        <tbody>@foreach ($data as $row)
            <tr><td>{{ $row['employee']->employee_code }} · {{ $row['employee']->full_name }}</td>
                @foreach ($types as $t)
                    @php $b = $row['balances']->get($t->id); @endphp
                    <td class="text-center">@if ($b)<b>{{ $b['balance'] }}</b><span class="text-muted small">/{{ $b['total'] }}</span>@else<span class="text-muted">n/a</span>@endif</td>
                @endforeach
                <td><button class="btn btn-sm btn-link" data-bs-toggle="modal" data-bs-target="#adjModal" data-emp="{{ $row['employee']->id }}" data-name="{{ $row['employee']->full_name }}"><i class="bi bi-sliders"></i></button></td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $employees->links() }}</div>
</div>

<div class="modal fade" id="adjModal" tabindex="-1"><div class="modal-dialog modal-sm">
    <form method="POST" action="{{ route('leave.balances.adjust') }}" class="modal-content">@csrf
        <div class="modal-header"><h6 class="modal-title">Adjust balance · <span id="adjName"></span></h6></div>
        <div class="modal-body">
            <input type="hidden" name="employee_id" id="adjEmp">
            <select name="leave_type_id" class="form-select mb-2">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
            <input type="number" step="0.5" name="adjusted" class="form-control" placeholder="+2 or -1" required>
        </div>
        <div class="modal-footer"><button class="btn btn-primary btn-sm">Apply</button></div>
    </form></div></div>
@endsection
@push('scripts')
<script>document.getElementById('adjModal').addEventListener('show.bs.modal', e => {
    document.getElementById('adjEmp').value = e.relatedTarget.dataset.emp;
    document.getElementById('adjName').textContent = e.relatedTarget.dataset.name;
});</script>
@endpush
