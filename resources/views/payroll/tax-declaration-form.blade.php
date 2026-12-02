@extends('layouts.app')
@section('title', 'Tax Declaration · '.$employee->full_name)

@section('content')
<div class="row g-3">
    <div class="col-lg-7"><form method="POST" action="{{ route('tax-declarations.update', $employee) }}" class="entry-screen">@csrf @method('PUT')
        <div class="entry-head"><h1>Tax declaration · {{ $employee->full_name }}</h1><span class="meta">FY {{ $fy }} · {{ $employee->employee_code }}</span></div>
        <div class="entry-body">
            <input type="hidden" name="financial_year" value="{{ $fy }}">
            <fieldset class="cres-group"><legend>Regime</legend><div class="row g-2">
                <x-field name="regime" label="Tax regime" col="6" :value="$decl->regime" :options="['new' => 'New regime (default)', 'old' => 'Old regime (with exemptions)']" required/>
                <x-field name="status" label="Status" col="6" :value="$decl->status ?? 'submitted'" :options="['draft' => 'Draft', 'submitted' => 'Submitted by employee', 'verified' => 'Verified with proofs']" required/>
            </div></fieldset>
            <fieldset class="cres-group"><legend>Declarations (annual ₹, old regime)</legend><div class="row g-2">
                @foreach (\App\Models\TaxDeclaration::ITEMS as $k => $l)
                    <x-field name="items[{{ $k }}]" :label="$l" type="number" step="0.01" col="6" :value="$decl->items[$k] ?? null"/>
                @endforeach
                <x-field name="metro" label="Lives in a metro city (50% HRA rule)" type="checkbox" col="12" :value="! empty($decl->items['metro'])"/>
            </div></fieldset>
            <fieldset class="cres-group"><legend>Previous employer (this FY)</legend><div class="row g-2">
                <x-field name="previous_employer_income" label="Taxable salary" type="number" step="0.01" col="6" :value="$decl->previous_employer_income"/>
                <x-field name="previous_employer_tds" label="TDS deducted" type="number" step="0.01" col="6" :value="$decl->previous_employer_tds"/>
            </div></fieldset>
        </div>
        <div class="entry-foot"><a href="{{ route('tax-declarations.index', ['fy' => $fy]) }}" class="btn btn-light btn-sm">Close</a><button class="btn btn-brass btn-sm">Save</button></div>
    </form></div>
    <div class="col-lg-5"><div class="card"><div class="card-header">Projected tax (this month)</div><div class="card-body small">
        @if ($projection)
            <table class="table table-sm mb-0"><tbody>
                <tr><th>Regime</th><td class="text-end">{{ strtoupper($projection['regime']) }}</td></tr>
                <tr><th>Projected gross income</th><td class="text-end">₹{{ number_format($projection['gross_income']) }}</td></tr>
                @foreach ($projection['deductions'] as $k => $v)@if ($v)<tr><td>− {{ str_replace('_', ' ', $k) }}</td><td class="text-end">₹{{ number_format($v) }}</td></tr>@endif @endforeach
                <tr><th>Taxable income</th><td class="text-end">₹{{ number_format($projection['taxable_income']) }}</td></tr>
                <tr><td>Tax on income</td><td class="text-end">₹{{ number_format($projection['tax_on_income']) }}</td></tr>
                <tr><td>− Rebate 87A</td><td class="text-end">₹{{ number_format($projection['rebate_87a']) }}</td></tr>
                <tr><td>+ Cess</td><td class="text-end">₹{{ number_format($projection['cess']) }}</td></tr>
                <tr><th>Annual tax</th><td class="text-end fw-bold">₹{{ number_format($projection['annual_tax']) }}</td></tr>
                <tr><td>TDS deducted so far</td><td class="text-end">₹{{ number_format($projection['tds_deducted_ytd']) }}</td></tr>
                <tr class="table-warning"><th>TDS this month ({{ $projection['months_left'] }} months left)</th><td class="text-end fw-bold">₹{{ number_format($projection['monthly_tds']) }}</td></tr>
            </tbody></table>
            <div class="text-muted mt-2">Illustrative: surcharge and marginal relief are not computed. Slabs come from Statutory Rules → TDS.</div>
        @else
            <span class="text-muted">Save a declaration (and ensure the employee's salary structure includes TDS) to see the projection.</span>
        @endif
    </div></div></div>
</div>
@endsection
