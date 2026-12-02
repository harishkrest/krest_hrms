@extends('layouts.app')
@section('title', 'Salary Structures')

@section('content')
<div class="row g-3">
    <div class="col-lg-7"><div class="card">
        <div class="card-header d-flex justify-content-between align-items-center py-3">
            <h1 class="page-title fs-5">Salary Structures</h1>
            <a href="{{ route('salary-structures.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New Structure</a>
        </div>
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Code</th><th>Name</th><th>Components</th><th>Default for grades</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($structures as $s)
                <tr><td>{{ $s->code }}</td><td class="fw-medium">{{ $s->name }}</td><td>{{ $s->items_count }}</td>
                    <td>{{ $s->grades->pluck('code')->implode(', ') ?: '-' }}</td>
                    <td><span class="badge bg-{{ $s->is_active ? 'success' : 'secondary' }}-subtle text-{{ $s->is_active ? 'success' : 'secondary' }}">{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="text-end"><a href="{{ route('salary-structures.edit', $s) }}" class="btn btn-sm btn-link"><i class="bi bi-pencil-square"></i></a></td></tr>
            @empty <tr><td colspan="6" class="text-center text-muted py-5">No structures yet.</td></tr> @endforelse</tbody>
        </table>
    </div></div>
    <div class="col-lg-5"><div class="card">
        <div class="card-header py-3">Grade-wise salary mapping</div>
        <table class="table table-sm mb-0">
            <thead><tr><th>Grade</th><th>Band (annual)</th><th>Default structure</th></tr></thead>
            <tbody>@foreach ($grades as $g)
                <tr><td><b>{{ $g->code }}</b> {{ $g->name }}</td><td>₹{{ number_format($g->min_salary) }} - ₹{{ number_format($g->max_salary) }}</td>
                    <td>{{ $g->salaryStructure?->name ?? '-' }}</td></tr>
            @endforeach</tbody>
        </table>
        <div class="card-footer bg-white small text-muted">Change a grade's default structure from <a href="{{ route('grades.index') }}">Grades</a>.</div>
    </div></div>
</div>
@endsection
