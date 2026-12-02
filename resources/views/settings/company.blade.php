@extends('layouts.app')
@section('title', 'Company Settings')

@section('content')
@php $c = $company; @endphp
<form method="POST" action="{{ route('settings.company.update') }}" enctype="multipart/form-data" class="card">@csrf @method('PUT')
    <div class="card-header py-3"><h1 class="page-title fs-5">Company Configuration</h1></div>
    <div class="card-body row g-3">
        <x-field name="name" label="Company Name" :value="$c->name" required col="6"/>
        <x-field name="legal_name" label="Legal Entity Name" :value="$c->legal_name" col="6"/>
        <x-field name="email" label="Email" type="email" :value="$c->email"/>
        <x-field name="phone" label="Phone" :value="$c->phone"/>
        <x-field name="logo" label="Logo" type="file" accept="image/*"/>
        <x-field name="registered_address" label="Registered Office" type="textarea" :value="$c->registered_address" col="6"/>
        <x-field name="corporate_address" label="Corporate Office" type="textarea" :value="$c->corporate_address" col="6"/>
        <div class="col-12"><h6 class="mb-0 mt-2">Statutory registrations</h6></div>
        <x-field name="cin" label="CIN" :value="$c->cin" col="3"/>
        <x-field name="pan" label="PAN" :value="$c->pan" col="3"/>
        <x-field name="tan" label="TAN" :value="$c->tan" col="3"/>
        <x-field name="gstin" label="GSTIN" :value="$c->gstin" col="3"/>
        <x-field name="pf_reg_no" label="PF Registration" :value="$c->pf_reg_no" col="3"/>
        <x-field name="esic_reg_no" label="ESIC Registration" :value="$c->esic_reg_no" col="3"/>
        <x-field name="pt_reg_no" label="Professional Tax Reg." :value="$c->pt_reg_no" col="3"/>
        <x-field name="lwf_reg_no" label="LWF Registration" :value="$c->lwf_reg_no" col="3"/>
        <div class="col-12"><h6 class="mb-0 mt-2">Defaults</h6></div>
        <x-field name="fy_start_month" label="Financial Year Starts" :value="$c->fy_start_month" col="3" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all()" required/>
        <x-field name="timezone" label="Time Zone" :value="$c->timezone" col="3" required/>
        <x-field name="date_format" label="Date Format" :value="$c->date_format" col="3" required/>
        <x-field name="week_start_day" label="Week Starts" :value="$c->week_start_day" col="3" :options="['0' => 'Sunday', '1' => 'Monday']" required/>
    </div>
    <div class="card-footer bg-white text-end"><button class="btn btn-primary">Save</button></div>
</form>
@endsection
