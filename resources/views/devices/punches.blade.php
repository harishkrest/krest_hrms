@extends('layouts.app')
@section('title', 'Punch Log')

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center"><span>Machine punch log</span>
        <form class="d-flex gap-2">
            <select name="device_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All machines</option>
                @foreach ($devices as $d)<option value="{{ $d->id }}" @selected(request('device_id') == $d->id)>{{ $d->name }}</option>@endforeach</select>
            <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm" onchange="this.form.submit()">
            <div class="form-check text-nowrap"><input class="form-check-input" type="checkbox" name="unmapped" value="1" @checked(request('unmapped')) onchange="this.form.submit()"> Unmapped only</div>
        </form></div>
    <div class="table-responsive"><table class="table table-sm table-hover mb-0">
        <thead><tr><th>Time</th><th>Machine</th><th>User code</th><th>Employee</th><th>Dir.</th><th>Verify</th><th>Note</th></tr></thead>
        <tbody>@forelse ($punches as $p)
            <tr class="{{ ! $p->employee_id && $p->processed ? 'table-warning' : '' }}"><td>{{ $p->punched_at->format('d M Y h:i:s A') }}</td><td>{{ $p->device?->name }}</td>
                <td class="font-monospace">{{ $p->user_code }}</td><td>{{ $p->employee?->full_name ?? '-' }}</td><td>{{ $p->direction ?? 'auto' }}</td><td>{{ $p->verify_type }}</td><td class="small">{{ $p->note }}</td></tr>
        @empty <tr><td colspan="7" class="text-center text-muted py-4">No punches.</td></tr> @endforelse</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $punches->links() }}</div>
</div>
@endsection
