@extends('layouts.app')
@section('title', 'Employee Management')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center py-3">
        <h1 class="page-title fs-5">Employee Management</h1>
        <a href="{{ route('employees.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add Employee</a>
    </div>
    <div class="card-body border-bottom">
        <form class="row g-2">
            <div class="col-md-4"><div class="input-group"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input name="q" value="{{ request('q') }}" class="form-control" placeholder="Search by name, emp id, mobile..."></div></div>
            <div class="col-md-2"><select name="department_id" class="form-select" onchange="this.form.submit()">
                <option value="">All Departments</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="branch_id" class="form-select" onchange="this.form.submit()">
                <option value="">All Branches</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="grade_id" class="form-select" onchange="this.form.submit()">
                <option value="">All Grades</option>
                @foreach ($grades as $g)<option value="{{ $g->id }}" @selected(request('grade_id') == $g->id)>{{ $g->code }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">All Status</option>
                @foreach (['active', 'probation', 'notice', 'inactive', 'exited'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach
            </select></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Emp ID</th><th>Name</th><th>Department</th><th>Designation</th><th>Grade</th><th>Branch</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @forelse ($employees as $e)
                <tr>
                    <td class="fw-medium">{{ $e->employee_code }}</td>
                    <td>
                        <a href="{{ route('employees.show', $e) }}" class="d-flex align-items-center gap-2 text-decoration-none text-body">
                            @if ($e->photo_url)<img src="{{ $e->photo_url }}" class="avatar">@else<span class="avatar">{{ strtoupper(substr($e->first_name, 0, 1).substr($e->last_name ?? '', 0, 1)) }}</span>@endif
                            <span><span class="fw-medium">{{ $e->full_name }}</span><br><span class="small text-muted">{{ $e->mobile }}</span></span>
                        </a>
                    </td>
                    <td>{{ $e->department?->name }}</td>
                    <td>{{ $e->designation?->name }}</td>
                    <td><span class="badge bg-primary-subtle text-primary">{{ $e->grade?->code }}</span></td>
                    <td>{{ $e->branch?->name }}</td>
                    <td><span class="badge bg-{{ $e->statusBadge() }}-subtle text-{{ $e->statusBadge() }}">{{ ucfirst($e->status) }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('employees.edit', $e) }}" class="btn btn-sm btn-link" title="Edit"><i class="bi bi-pencil-square"></i></a>
                        <form method="POST" action="{{ route('employees.destroy', $e) }}" class="d-inline" data-confirm="Deactivate {{ $e->full_name }}? Their mobile login will be disabled.">
                            @csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger" title="Deactivate"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">No employees match the filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <span class="small text-muted">{{ $employees->total() }} employee(s)</span>
        {{ $employees->links() }}
    </div>
</div>
@endsection
