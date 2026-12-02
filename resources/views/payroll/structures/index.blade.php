@extends('layouts.app')
@section('title', 'Salary Structures')

@section('content')
<div class="row g-3">
    <div class="col-lg-6"><div class="entry-screen">
        <div class="entry-head"><h1><i class="bi bi-diagram-3"></i> Salary Structures</h1>
            <a href="{{ route('salary-structures.create') }}" class="btn btn-brass btn-sm"><i class="bi bi-plus-lg"></i> New Structure</a></div>
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Code</th><th>Name</th><th>Components</th><th>Grade default</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($structures as $s)
                <tr><td>{{ $s->code }}</td><td class="fw-medium">{{ $s->name }}</td><td>{{ $s->items_count }}</td>
                    <td>{{ $s->grades->pluck('code')->implode(', ') ?: '-' }}</td>
                    <td><span class="badge bg-{{ $s->is_active ? 'success' : 'secondary' }}">{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="text-end"><a href="{{ route('salary-structures.edit', $s) }}" class="btn btn-sm btn-link"><i class="bi bi-pencil-square"></i></a></td></tr>
            @empty <tr><td colspan="6" class="text-center text-muted py-5">No structures yet.</td></tr> @endforelse</tbody>
        </table>
    </div></div>
    <div class="col-lg-6"><div class="entry-screen">
        <div class="entry-head"><span class="title"><i class="bi bi-signpost-2"></i> Structure assignment (grade / designation / department / branch)</span></div>
        <div class="entry-body small text-muted pb-0">When an employee is created, the rule matching the most criteria (then highest priority) picks the structure. Admins can still customise every component per employee.</div>
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Applies to</th><th>Structure</th><th>Priority</th><th></th></tr></thead>
            <tbody>@forelse ($rules as $r)
                <tr><td>{{ $r->describe() }}</td><td>{{ $r->structure?->name }}</td><td>{{ $r->priority }}</td>
                    <td><form method="POST" action="{{ route('salary-structure-rules.destroy', $r) }}" data-confirm="Remove mapping?">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-link text-danger py-0"><i class="bi bi-x-lg"></i></button></form></td></tr>
            @empty <tr><td colspan="4" class="text-muted text-center">No mapping – grade default structure is used.</td></tr> @endforelse</tbody>
        </table>
        <form method="POST" action="{{ route('salary-structure-rules.store') }}" class="entry-foot flex-wrap">@csrf
            <select name="salary_structure_id" class="form-select form-select-sm" style="width:160px" required><option value="">Structure…</option>@foreach ($structures as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
            <select name="grade_id" class="form-select form-select-sm" style="width:90px"><option value="">Grade</option>@foreach ($grades as $g)<option value="{{ $g->id }}">{{ $g->code }}</option>@endforeach</select>
            <select name="designation_id" class="form-select form-select-sm" style="width:130px"><option value="">Designation</option>@foreach ($designations as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            <select name="department_id" class="form-select form-select-sm" style="width:130px"><option value="">Department</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            <select name="branch_id" class="form-select form-select-sm" style="width:120px"><option value="">Branch</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            <select name="employee_category" class="form-select form-select-sm" style="width:120px"><option value="">Category</option>@foreach (config('hrms.employee_categories') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <input type="number" name="priority" value="10" class="form-control form-control-sm" style="width:70px" title="Priority">
            <button class="btn btn-primary btn-sm">Add</button>
        </form>
    </div></div>
</div>
@endsection
