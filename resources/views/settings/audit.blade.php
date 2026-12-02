@extends('layouts.app')
@section('title', 'Audit Log')

@section('content')
<div class="card">
    <div class="card-header py-3 d-flex justify-content-between">
        <h1 class="page-title fs-5">Audit Log</h1>
        <form><select name="action" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All actions</option>
            @foreach (['created', 'updated', 'deleted'] as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ ucfirst($a) }}</option>@endforeach</select></form>
    </div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Changes</th><th>IP</th></tr></thead>
        <tbody>@foreach ($logs as $l)
            <tr><td class="text-nowrap small">{{ $l->created_at->format('d M Y H:i') }}</td><td>{{ $l->user?->name ?? 'system' }}</td>
                <td><span class="badge bg-{{ ['created' => 'success', 'updated' => 'primary', 'deleted' => 'danger'][$l->action] ?? 'secondary' }}">{{ $l->action }}</span></td>
                <td class="small">{{ class_basename($l->auditable_type) }} #{{ $l->auditable_id }}</td>
                <td class="small font-monospace" style="max-width:480px">
                    @foreach (array_slice($l->new_values ?? [], 0, 6, true) as $k => $v)
                        <div class="text-truncate"><b>{{ $k }}</b>: {{ is_scalar($l->old_values[$k] ?? null) ? \Illuminate\Support\Str::limit((string) $l->old_values[$k], 30).' → ' : '' }}{{ is_scalar($v) ? \Illuminate\Support\Str::limit((string) $v, 40) : json_encode($v) }}</div>
                    @endforeach</td>
                <td class="small">{{ $l->ip_address }}</td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $logs->links() }}</div>
</div>
@endsection
