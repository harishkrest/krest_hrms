@extends('layouts.app')
@section('title', 'Statutory & Returns')

@section('content')
<div class="row g-3 mb-3">
    @foreach ($due as $d)
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body">
            <div class="small text-muted">{{ $d['label'] }} · {{ $d['period'] }}</div>
            <div class="value {{ $d['paid'] ? 'text-success' : ((int) today()->diffInDays($d['due']) <= 3 ? 'text-danger' : '') }}">{{ $d['due']->format('d M') }}</div>
            <div class="small">{{ $d['paid'] ? '✓ Paid' : 'Due in '.(int) today()->diffInDays($d['due']).' day(s)' }}</div>
        </div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header">Monthly returns (locked payroll)</div>
        <table class="table table-sm align-middle mb-0"><thead><tr><th>Period</th><th>Type</th><th>Downloads</th></tr></thead>
            <tbody>@forelse ($runs as $r)
                <tr><td><a href="{{ route('statutory.summary', $r) }}">{{ $r->periodLabel() }}</a></td><td>{{ \App\Models\PayrollRun::TYPES[$r->run_type] }}</td>
                    <td class="text-nowrap">
                        <a href="{{ route('statutory.download', [$r, 'pf-ecr']) }}" class="btn btn-sm btn-outline-primary py-0">PF ECR</a>
                        <a href="{{ route('statutory.download', [$r, 'esi']) }}" class="btn btn-sm btn-outline-primary py-0">ESIC</a>
                        <a href="{{ route('statutory.download', [$r, 'pt']) }}" class="btn btn-sm btn-outline-primary py-0">PT</a>
                        <a href="{{ route('statutory.download', [$r, 'lwf']) }}" class="btn btn-sm btn-outline-primary py-0">LWF</a></td></tr>
            @empty <tr><td colspan="3" class="text-muted text-center py-3">Lock a payroll to generate returns.</td></tr> @endforelse</tbody></table></div></div>
    <div class="col-lg-6">
        <div class="entry-screen mb-3"><div class="entry-head"><span class="title">TDS / Form 16 / Gratuity</span></div>
            <div class="entry-body">
                <form action="{{ route('statutory.tds') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-4"><label class="form-label">FY</label><input name="fy" value="{{ $fy }}" class="form-control" pattern="\d{4}-\d{2}"></div>
                    <div class="col-4"><label class="form-label">Quarter</label><select name="quarter" class="form-select">@for ($q = 1; $q <= 4; $q++)<option value="{{ $q }}">Q{{ $q }}</option>@endfor</select></div>
                    <div class="col-4"><button class="btn btn-primary w-100">24Q data (CSV)</button></div>
                </form>
                <form action="{{ route('statutory.form16') }}" target="_blank" class="row g-2 align-items-end mb-3">
                    <div class="col-6"><label class="form-label">Employee</label><select name="employee_id" class="form-select" required>
                        @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_code }} · {{ $e->first_name }} {{ $e->last_name }}</option>@endforeach</select></div>
                    <div class="col-3"><label class="form-label">FY</label><input name="fy" value="{{ $fy }}" class="form-control"></div>
                    <div class="col-3"><button class="btn btn-primary w-100">Form 16 (B)</button></div>
                </form>
                <a href="{{ route('statutory.gratuity') }}" class="btn btn-outline-primary btn-sm">Gratuity liability report</a>
                <a href="{{ route('statutory-rules.index') }}" class="btn btn-outline-secondary btn-sm">Statutory rules &amp; rates</a>
            </div></div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-8"><div class="card"><div class="card-header">Challans &amp; filing status</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Code</th><th>Period</th><th>State</th><th class="text-end">Amount</th><th>Challan</th><th>Paid on</th><th>Payment</th><th>Filing</th><th>Ack</th></tr></thead>
            <tbody>@forelse ($challans as $c)
                <tr><td class="fw-bold">{{ $c->code }}</td><td>{{ $c->periodLabel() }}</td><td>{{ $c->state }}</td><td class="text-end">{{ number_format($c->amount, 2) }}</td>
                    <td>{{ $c->challan_number }}</td><td>{{ $c->paid_on?->format('d M Y') }}</td>
                    <td><span class="badge bg-{{ $c->payment_status === 'paid' ? 'success' : 'warning' }}">{{ $c->payment_status }}</span></td>
                    <td><span class="badge bg-{{ $c->filing_status === 'filed' ? 'success' : 'warning' }}">{{ $c->filing_status }}</span></td><td class="small">{{ $c->acknowledgement }}</td></tr>
            @empty <tr><td colspan="9" class="text-muted text-center py-3">No challans recorded.</td></tr> @endforelse</tbody></table></div></div></div>
    <div class="col-lg-4"><form method="POST" action="{{ route('statutory.challans.store') }}" class="entry-screen">@csrf
        <div class="entry-head"><span class="title">Record challan</span></div>
        <div class="entry-body row g-2">
            <x-field name="code" label="Type" col="6" required :options="['PF' => 'PF', 'ESI' => 'ESIC', 'PT' => 'PT', 'LWF' => 'LWF', 'TDS' => 'TDS']"/>
            <x-field name="period" label="Month" type="month" col="6" :value="today()->subMonth()->format('Y-m')" required/>
            <x-field name="state" label="State (PT/LWF)" col="6"/>
            <x-field name="quarter" label="Quarter (TDS return)" col="6" :options="[1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4']"/>
            <x-field name="amount" label="Amount" type="number" step="0.01" col="6" required/>
            <x-field name="due_date" label="Due date" type="date" col="6"/>
            <x-field name="challan_number" label="Challan / TRRN / BSR" col="6"/>
            <x-field name="paid_on" label="Paid on" type="date" col="6"/>
            <x-field name="payment_status" label="Payment" col="6" :value="'paid'" :options="['pending' => 'Pending', 'paid' => 'Paid']" required/>
            <x-field name="filing_status" label="Return" col="6" :value="'pending'" :options="['pending' => 'Pending', 'filed' => 'Filed']" required/>
            <x-field name="acknowledgement" label="Acknowledgement no." col="12"/>
        </div>
        <div class="entry-foot"><button class="btn btn-brass btn-sm">Save</button></div>
    </form></div>
</div>
@endsection
