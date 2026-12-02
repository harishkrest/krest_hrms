@extends('layouts.app')
@section('title', 'Visitor Management')

@section('content')
@include('gate._tabs')
<div class="row g-3 mb-3">
    @foreach ([['Inside now', $stats['inside'], 'person-check', 'success', 'inside'], ['Expected today', $stats['expected'], 'calendar-event', 'primary', 'approved'],
               ['Checked in today', $stats['today'], 'box-arrow-in-right', 'info', null], ['Awaiting host', $stats['pending'], 'hourglass-split', 'warning', 'pending']] as [$l, $v, $i, $c, $s])
        <div class="col-6 col-md-3"><a href="{{ route('visits.index', ['status' => $s]) }}" class="card stat-card text-decoration-none"><div class="card-body d-flex align-items-center gap-3">
            <div class="icon bg-{{ $c }}-subtle text-{{ $c }}"><i class="bi bi-{{ $i }}"></i></div>
            <div><div class="small text-muted">{{ $l }}</div><div class="value text-body">{{ $v }}</div></div></div></a></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-8"><div class="card">
        <div class="card-header py-3">
            <form class="row g-2">
                <div class="col-auto"><input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm" onchange="this.form.submit()"></div>
                <div class="col-auto"><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">Today</option>
                    @foreach (['pending', 'approved', 'inside', 'completed', 'rejected'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
                <div class="col"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Visitor name or mobile"></div>
            </form>
        </div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Visitor</th><th>Purpose</th><th>Host</th><th>In</th><th>Out</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($visits as $v)
                <tr><td><a href="{{ route('visits.show', $v) }}" class="fw-medium text-body">{{ $v->visitor->name }}</a>@if ($v->visitor->is_blacklisted) <span class="badge bg-danger">blacklisted</span>@endif
                        <br><span class="small text-muted">{{ $v->visitor->mobile }} · {{ $v->visitor->company_name }}</span></td>
                    <td>{{ $v->purpose }}<br><span class="small text-muted">{{ config('hrms.visitor_types.'.$v->visitor_type) }}</span></td>
                    <td>{{ $v->host?->full_name }}<br><span class="small text-muted">{{ $v->host?->department?->name }}</span></td>
                    <td>{{ $v->checked_in_at?->format('h:i A') ?? ($v->expected_at ? 'exp. '.$v->expected_at->format('h:i A') : '-') }}</td>
                    <td>{{ $v->checked_out_at?->format('h:i A') ?? '-' }}</td>
                    <td><span class="badge bg-{{ $v->statusBadge() }}">{{ $v->status }}</span></td>
                    <td class="text-nowrap">
                        @if ($v->status === 'approved')<form method="POST" action="{{ route('visits.check-in', $v) }}" class="d-inline">@csrf<button class="btn btn-sm btn-success">Check in</button></form>@endif
                        @if ($v->status === 'inside')<form method="POST" action="{{ route('visits.check-out', $v) }}" class="d-inline">@csrf<button class="btn btn-sm btn-danger">Check out</button></form>@endif
                    </td></tr>
            @empty <tr><td colspan="7" class="text-center text-muted py-5">No visitors.</td></tr> @endforelse</tbody>
        </table></div>
        @if ($visits->hasPages())<div class="card-footer bg-white">{{ $visits->links() }}</div>@endif
    </div></div>
    <div class="col-lg-4"><form method="POST" action="{{ route('visits.store') }}" enctype="multipart/form-data" class="card">@csrf
        <div class="card-header py-3">Walk-in Visitor Registration</div>
        <div class="card-body row g-2">
            <x-field name="name" label="Visitor Name" col="12" required/>
            <x-field name="mobile" label="Mobile Number" col="6" required/>
            <x-field name="company_name" label="Company" col="6"/>
            <x-field name="visitor_type" label="Visitor Type" col="6" :options="config('hrms.visitor_types')" :value="'guest'"/>
            <x-field name="visitor_count" label="No. of visitors" type="number" col="6" :value="1"/>
            <x-field name="purpose" label="Purpose" col="12" required/>
            <x-field name="host_employee_id" label="Person to meet" col="12" required :options="$hosts->mapWithKeys(fn ($h) => [$h->id => $h->full_name.' ('.$h->employee_code.')'])->all()"/>
            <x-field name="id_proof_type" label="ID Proof" col="6" :options="['Driving Licence' => 'Driving Licence', 'Voter ID' => 'Voter ID', 'PAN' => 'PAN', 'Passport' => 'Passport', 'Company ID' => 'Company ID']"/>
            <x-field name="id_proof_last4" label="ID last 4 digits" col="6" help="Only last 4 are stored"/>
            <x-field name="vehicle_number" label="Vehicle No." col="6"/>
            <x-field name="material_carried" label="Material carried" col="6"/>
            <x-field name="photo" label="Photo" type="file" col="12" accept="image/*" capture="user"/>
        </div>
        <div class="card-footer bg-white"><button class="btn btn-primary w-100"><i class="bi bi-qr-code"></i> Register &amp; notify host</button></div>
    </form></div>
</div>
@endsection
