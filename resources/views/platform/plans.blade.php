@extends('layouts.app')
@section('title', 'Plans')

@section('content')
@php $mods = config('hrms.plan_module_labels'); @endphp
<div class="row g-3">
    @foreach ($plans->push(new \App\Models\Plan(['modules' => ['core'], 'is_active' => true, 'is_public' => true, 'trial_days' => 14])) as $p)
        <div class="col-lg-6">
            <form method="POST" action="{{ $p->exists ? route('platform.plans.update', $p) : route('platform.plans.store') }}" class="entry-screen h-100">
                @csrf @if ($p->exists) @method('PUT') @endif
                <div class="entry-head"><span class="title">{{ $p->exists ? $p->name : 'New plan' }}</span><span class="meta">{{ $p->code }}</span></div>
                <div class="entry-body row g-2">
                    <x-field name="code" label="Code" :value="$p->code" col="3" required/>
                    <x-field name="name" label="Name" :value="$p->name" col="5" required/>
                    <x-field name="max_employees" label="Max employees" type="number" :value="$p->max_employees" col="4" required/>
                    <x-field name="price_monthly" label="₹ / month" type="number" step="0.01" :value="$p->price_monthly" col="3" required/>
                    <x-field name="price_yearly" label="₹ / year" type="number" step="0.01" :value="$p->price_yearly" col="3" required/>
                    <x-field name="max_branches" label="Max branches" type="number" :value="$p->max_branches" col="3"/>
                    <x-field name="trial_days" label="Trial days" type="number" :value="$p->trial_days" col="3" required/>
                    <x-field name="description" label="Description" :value="$p->description" col="9"/>
                    <x-field name="sort_order" label="Order" type="number" :value="$p->sort_order" col="3"/>
                    <div class="col-12"><label class="form-label">Modules</label><div class="row">
                        @foreach ($mods as $k => $l)<div class="col-md-6"><div class="form-check">
                            <input class="form-check-input" type="checkbox" name="modules[]" value="{{ $k }}" @checked(in_array($k, $p->modules ?? [])) @disabled($k === 'core') id="m{{ $p->id }}{{ $k }}">
                            <label class="form-check-label small" for="m{{ $p->id }}{{ $k }}">{{ $l }}</label></div></div>@endforeach
                        <input type="hidden" name="modules[]" value="core">
                    </div></div>
                    <x-field name="is_public" label="Shown on sign-up" type="checkbox" :value="$p->is_public" col="6"/>
                    <x-field name="is_active" label="Active" type="checkbox" :value="$p->is_active" col="6"/>
                </div>
                <div class="entry-foot"><button class="btn btn-primary btn-sm">Save plan</button></div>
            </form>
        </div>
    @endforeach
</div>
@endsection
