@extends('layouts.app')
@section('title', 'Material Gate Pass')

@section('content')
@include('gate._tabs')
<div class="row g-3">
    <div class="col-lg-7"><div class="card">
        <div class="card-header py-3 d-flex justify-content-between">
            <span class="fw-semibold">Material Passes @if ($pendingReturn)<span class="badge bg-warning text-dark ms-1">{{ $pendingReturn }} returnable pending</span>@endif</span>
            <form><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>
                @foreach (['pending', 'approved', 'dispatched', 'returned', 'completed', 'rejected'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></form>
        </div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Pass</th><th>Type</th><th>Items</th><th>Responsible</th><th>Return</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse ($passes as $p)
                <tr><td class="font-monospace small">{{ $p->pass_number }}<br><span class="text-muted">{{ $p->created_at->format('d M') }}</span></td>
                    <td>{{ config('hrms.material_pass_types.'.$p->pass_type) }}</td>
                    <td class="small">@foreach ($p->items as $i)<div>{{ $i->quantity + 0 }} {{ $i->unit }} · {{ $i->description }}{{ $i->serial_number ? ' (SN '.$i->serial_number.')' : '' }}</div>@endforeach</td>
                    <td>{{ $p->employee?->full_name }}<br><span class="small text-muted">{{ $p->vendor_name }}</span></td>
                    <td>{{ $p->is_returnable ? $p->expected_return_date?->format('d M Y') : 'Non-returnable' }}</td>
                    <td><span class="badge bg-{{ ['approved' => 'primary', 'dispatched' => 'warning', 'returned' => 'success', 'completed' => 'success', 'rejected' => 'danger'][$p->status] ?? 'secondary' }}">{{ $p->status }}</span></td>
                    <td>@if ($p->status === 'approved')<form method="POST" action="{{ route('material-passes.verify', $p) }}">@csrf<button class="btn btn-sm btn-primary">Verify at gate</button></form>
                        @elseif ($p->status === 'dispatched')<form method="POST" action="{{ route('material-passes.returned', $p) }}" class="d-flex gap-1">@csrf
                            <input name="condition" class="form-control form-control-sm" placeholder="Condition" style="width:90px"><button class="btn btn-sm btn-success">Returned</button></form>@endif</td></tr>
            @empty <tr><td colspan="7" class="text-center text-muted py-5">No material passes.</td></tr> @endforelse</tbody>
        </table></div>
        @if ($passes->hasPages())<div class="card-footer bg-white">{{ $passes->links() }}</div>@endif
    </div></div>
    <div class="col-lg-5"><form method="POST" action="{{ route('material-passes.store') }}" class="card">@csrf
        <div class="card-header py-3">New Material Pass</div>
        <div class="card-body row g-2">
            <x-field name="pass_type" label="Type" col="6" required :options="config('hrms.material_pass_types')"/>
            <x-field name="branch_id" label="Branch" col="6" :options="$branches->pluck('name', 'id')->all()"/>
            <x-field name="employee_id" label="Employee responsible" col="12" required :options="$employees->mapWithKeys(fn ($e) => [$e->id => $e->full_name])->all()"/>
            <x-field name="vendor_name" label="Vendor" col="6"/>
            <x-field name="vehicle_number" label="Vehicle No." col="6"/>
            <x-field name="destination" label="Destination" col="12"/>
            <x-field name="is_returnable" label="Returnable" type="checkbox" col="6"/>
            <x-field name="expected_return_date" label="Expected return" type="date" col="6"/>
            <div class="col-12"><label class="form-label small fw-medium">Items</label>
                <div id="items">
                    <div class="row g-1 mb-1 item">
                        <div class="col-5"><input name="items[0][description]" class="form-control form-control-sm" placeholder="Description" required></div>
                        <div class="col-2"><input name="items[0][quantity]" type="number" step="0.01" value="1" class="form-control form-control-sm"></div>
                        <div class="col-2"><input name="items[0][unit]" value="Nos" class="form-control form-control-sm"></div>
                        <div class="col-3"><input name="items[0][serial_number]" class="form-control form-control-sm" placeholder="Serial / tag"></div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-link px-0" onclick="addItem()">+ add item</button>
            </div>
            <x-field name="remarks" label="Remarks" col="12"/>
        </div>
        <div class="card-footer bg-white"><button class="btn btn-primary w-100">Create &amp; send for approval</button></div>
    </form></div>
</div>
@endsection
@push('scripts')
<script>function addItem() {
    const wrap = document.getElementById('items'), n = wrap.children.length, row = wrap.children[0].cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.name = i.name.replace('[0]', `[${n}]`); if (!['Nos', '1'].includes(i.value)) i.value = ''; });
    wrap.appendChild(row);
}</script>
@endpush
