@extends('layouts.app')
@section('title', $title)

@section('content')
<div class="card">
    <div class="card-header py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h1 class="page-title fs-5">{{ $title }}</h1>
        <form class="d-flex gap-2 align-items-center">
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm">
            <span class="small">to</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm">
            <button class="btn btn-sm btn-primary">Run</button>
            <button name="export" value="csv" class="btn btn-sm btn-outline-success text-nowrap"><i class="bi bi-filetype-csv"></i> Export</button>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-sm table-striped mb-0">
        <thead><tr>@foreach ($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $r)<tr>@foreach ($r as $c)<td>{{ $c }}</td>@endforeach</tr>
        @empty <tr><td colspan="{{ count($headers) }}" class="text-center text-muted py-5">No data for this period.</td></tr> @endforelse</tbody>
    </table></div>
    <div class="card-footer bg-white small text-muted">{{ count($rows) }} row(s)</div>
</div>
@endsection
