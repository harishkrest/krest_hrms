@extends('layouts.app')
@section('title', 'Statutory Rules')

@section('content')
<div class="alert alert-warning small"><i class="bi bi-shield-exclamation"></i>
    Rates and slabs are data, not code. The seeded values are illustrative - have them reviewed by a qualified payroll/compliance professional,
    and add a new effective-dated row when a rate changes so past payroll stays reproducible.</div>
<div class="row g-3">
    <div class="col-lg-8"><div class="card">
        <div class="card-header py-3"><h1 class="page-title fs-5">Statutory Rules (PF / ESI / PT / LWF)</h1></div>
        <table class="table align-middle mb-0">
            <thead><tr><th>Code</th><th>State</th><th>Effective</th><th>Config</th><th>Status</th><th></th></tr></thead>
            <tbody>@foreach ($rules as $r)
                <tr><td class="fw-bold">{{ $r->code }}</td><td>{{ $r->state ?? 'All' }}</td>
                    <td>{{ $r->effective_from->format('d M Y') }}{{ $r->effective_to ? ' → '.$r->effective_to->format('d M Y') : '' }}</td>
                    <td><code class="small">{{ \Illuminate\Support\Str::limit(json_encode($r->config), 90) }}</code></td>
                    <td>{{ $r->is_active ? 'Active' : 'Inactive' }}</td>
                    <td><button class="btn btn-sm btn-link" data-bs-toggle="collapse" data-bs-target="#edit{{ $r->id }}"><i class="bi bi-pencil-square"></i></button></td></tr>
                <tr class="collapse" id="edit{{ $r->id }}"><td colspan="6">
                    <form method="POST" action="{{ route('statutory-rules.update', $r) }}" class="row g-2">@csrf @method('PUT')
                        <input type="hidden" name="code" value="{{ $r->code }}">
                        <div class="col-md-3"><input name="state" value="{{ $r->state }}" class="form-control form-control-sm" placeholder="State"></div>
                        <div class="col-md-3"><input type="date" name="effective_from" value="{{ $r->effective_from->toDateString() }}" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><input type="date" name="effective_to" value="{{ $r->effective_to?->toDateString() }}" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><div class="form-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($r->is_active)> Active</div></div>
                        <div class="col-12"><textarea name="config" rows="4" class="form-control form-control-sm font-monospace">{{ json_encode($r->config, JSON_PRETTY_PRINT) }}</textarea></div>
                        <div class="col-12 text-end"><button class="btn btn-sm btn-primary">Update</button></div>
                    </form></td></tr>
            @endforeach</tbody>
        </table>
    </div></div>
    <div class="col-lg-4"><form method="POST" action="{{ route('statutory-rules.store') }}" class="card">@csrf
        <div class="card-header">Add rule</div>
        <div class="card-body row g-2">
            <x-field name="code" label="Code" col="6" :options="['PF' => 'PF', 'ESI' => 'ESI', 'PT' => 'PT', 'LWF' => 'LWF']" required/>
            <x-field name="state" label="State (PT/LWF)" col="6"/>
            <x-field name="effective_from" label="Effective From" type="date" col="6" required/>
            <x-field name="effective_to" label="Effective To" type="date" col="6"/>
            <x-field name="config" label="Config (JSON)" type="textarea" col="12" required class="font-monospace" rows="6"/>
            <div class="col-12 small text-muted">
                PF: <code>{"employee_rate":12,"employer_rate":12,"wage_ceiling":15000,"restrict_to_ceiling":true}</code><br>
                ESI: <code>{"employee_rate":0.75,"employer_rate":3.25,"gross_limit":21000}</code><br>
                PT: <code>{"slabs":[{"min":0,"max":24999,"amount":0},{"min":25000,"max":null,"amount":200,"month_amounts":{"2":300}}]}</code>
            </div>
        </div>
        <div class="card-footer bg-white text-end"><button class="btn btn-primary btn-sm">Save</button></div>
    </form></div>
</div>
@endsection
