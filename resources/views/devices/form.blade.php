@extends('layouts.app')
@section('title', $device->exists ? $device->name : 'Add attendance machine')

@section('content')
@php
    $d = $device;
    $brands = config('devices.brands');
    $conns = config('devices.connections');
    $s = $d->settings ?? [];
@endphp
<form method="POST" action="{{ $d->exists ? route('devices.update', $d) : route('devices.store') }}" class="entry-screen" id="devForm">
    @csrf @if ($d->exists) @method('PUT') @endif
    <div class="entry-head"><h1><i class="bi bi-fingerprint"></i> {{ $d->exists ? 'Machine · '.$d->name : 'Add Attendance Machine' }}</h1>
        <div class="cres-toolbar"><a href="{{ route('devices.index') }}" class="btn btn-light btn-sm">Close</a><button class="btn btn-brass btn-sm"><i class="bi bi-save"></i> Save</button></div></div>
    <div class="entry-body"><div class="row g-3">
        <div class="col-lg-6">
            <fieldset class="cres-group"><legend>1 · Machine</legend><div class="row g-2">
                <x-field name="name" label="Machine name" col="6" :value="$d->name" required placeholder="Main gate biometric"/>
                <x-field name="branch_id" label="Branch / location" col="6" :value="$d->branch_id" :options="$branches->pluck('name', 'id')->all()"/>
                <x-field name="brand" label="Brand" col="6" :value="$d->brand" :options="collect($brands)->map(fn ($b) => $b['label'])->all()" required id="brand"/>
                <x-field name="connection_type" label="Connection type" col="6" :value="$d->connection_type" :options="collect($conns)->map(fn ($c) => $c['label'])->all()" required id="conn"/>
                <x-field name="timezone" label="Machine time zone" col="6" :value="$d->timezone" required/>
                <x-field name="sync_interval_min" label="Sync every (min)" type="number" col="3" :value="$d->sync_interval_min" required/>
                <x-field name="is_active" label="Active" type="checkbox" col="3" :value="$d->is_active"/>
            </div></fieldset>
        </div>
        <div class="col-lg-6">
            <fieldset class="cres-group"><legend>2 · Connection details</legend><div class="row g-2">
                <div class="col-12 conn-help small text-muted" data-for="adms_push">Set the machine's Cloud/ADMS server to <code>{{ $admsServer }}</code> and enter its serial number. The machine pushes punches to HRMS.</div>
                <x-field name="serial_number" label="Serial number (SN)" col="6" :value="$d->serial_number" class="f-adms_push"/>
                <x-field name="ip_address" label="IP address / host / URL" col="6" :value="$d->ip_address" class="f-zk_tcp f-hik_isapi f-http_json"/>
                <x-field name="port" label="Port" type="number" col="3" :value="$d->port" class="f-zk_tcp f-hik_isapi f-http_json"/>
                <x-field name="comm_key" label="Comm key" col="3" :value="$d->comm_key" class="f-zk_tcp" help="Usually 0"/>
                <x-field name="username" label="Username" col="6" :value="$d->username" class="f-hik_isapi f-http_json"/>
                <x-field name="password" label="Password / API token" type="password" col="6" class="f-hik_isapi f-http_json" :placeholder="$d->exists ? '(unchanged)' : ''"/>
            </div></fieldset>
            <fieldset class="cres-group f-http_json f-csv_import"><legend>3 · Data mapping</legend><div class="row g-2">
                <div class="col-12 small text-muted f-http_json">API URL may contain <code>{since}</code> / <code>{since_date}</code>. Field names accept dot paths.</div>
                <x-field name="settings[url]" label="API URL" col="12" :value="$s['url'] ?? ''" class="f-http_json"/>
                <x-field name="settings[auth]" label="Auth" col="4" :value="$s['auth'] ?? 'none'" :options="['none' => 'None', 'basic' => 'Basic', 'bearer' => 'Bearer token']" class="f-http_json"/>
                <x-field name="settings[list_path]" label="List path" col="4" :value="$s['list_path'] ?? ''" class="f-http_json" placeholder="data.punches"/>
                <x-field name="settings[code_field]" label="Employee code field" col="4" :value="$s['code_field'] ?? 'user_id'" class="f-http_json"/>
                <x-field name="settings[time_field]" label="Time field" col="4" :value="$s['time_field'] ?? 'time'" class="f-http_json"/>
                <x-field name="settings[direction_field]" label="Direction field" col="4" :value="$s['direction_field'] ?? ''" class="f-http_json"/>
                <x-field name="settings[time_format]" label="Time format" col="4" :value="$s['time_format'] ?? ''" class="f-http_json" placeholder="auto"/>
                <div class="col-12 small text-muted f-csv_import">CSV columns are detected automatically (Emp Code / User ID, Punch Time or Date + Time, Direction). Override if your export uses other headers:</div>
                <x-field name="settings[csv][code]" label="Code column header" col="4" :value="$s['csv']['code'] ?? ''" class="f-csv_import"/>
                <x-field name="settings[csv][datetime]" label="Date-time header" col="4" :value="$s['csv']['datetime'] ?? ''" class="f-csv_import"/>
                <x-field name="settings[csv][format]" label="Date format" col="4" :value="$s['csv']['format'] ?? ''" class="f-csv_import" placeholder="d/m/Y H:i"/>
            </div></fieldset>
        </div>
    </div></div>
    <div class="entry-foot"><button class="btn btn-brass"><i class="bi bi-save"></i> Save machine</button></div>
</form>

@if ($d->exists)
<div class="row g-3 mt-1">
    <div class="col-md-4"><div class="card h-100"><div class="card-header">Status</div><div class="card-body small">
        <div>Last contact: <b>{{ ($d->last_seen_at ?? $d->last_sync_at)?->format('d M Y h:i A') ?? 'never' }}</b></div>
        <div>Last punch: <b>{{ $d->last_punch_at?->format('d M Y h:i A') ?? '-' }}</b></div>
        @if ($d->last_error)<div class="text-danger mt-1">{{ $d->last_error }}</div>@endif
        <div class="d-flex gap-2 mt-2">
            <form method="POST" action="{{ route('devices.test', $d) }}">@csrf<button class="btn btn-sm btn-outline-primary">Test connection</button></form>
            @if ($conns[$d->connection_type]['pull'])<form method="POST" action="{{ route('devices.sync', $d) }}">@csrf<button class="btn btn-sm btn-primary">Sync now</button></form>@endif
        </div></div></div></div>
    <div class="col-md-5"><form method="POST" action="{{ route('devices.import', $d) }}" enctype="multipart/form-data" class="card h-100">@csrf
        <div class="card-header">Import punches (CSV)</div><div class="card-body">
            <input type="file" name="file" accept=".csv,.txt" class="form-control" required>
            <div class="form-text">Works for any brand: export attendance logs from the machine software.</div></div>
        <div class="card-footer bg-white text-end"><button class="btn btn-sm btn-primary">Import</button></div></form></div>
    <div class="col-md-3"><form method="POST" action="{{ route('devices.destroy', $d) }}" class="card h-100" data-confirm="Remove this machine?">@csrf @method('DELETE')
        <div class="card-header">Remove</div><div class="card-body small">Converted attendance is kept.</div>
        <div class="card-footer bg-white text-end"><button class="btn btn-sm btn-outline-danger">Remove machine</button></div></form></div>
</div>
@endif
@endsection

@push('scripts')
<script>
const brands = @json($brands);
const brandSel = document.getElementById('brand'), connSel = document.getElementById('conn');
function refresh() {
    const allowed = brands[brandSel.value]?.connections ?? [];
    [...connSel.options].forEach(o => { if (o.value) { o.hidden = !allowed.includes(o.value); } });
    if (!allowed.includes(connSel.value)) connSel.value = allowed[0] ?? '';
    const c = connSel.value;
    document.querySelectorAll('[class*="f-"]').forEach(el => {
        const box = el.closest('.col-md-3, .col-md-4, .col-md-6, .col-md-12, fieldset') ?? el;
        const show = [...el.classList].some(k => k === 'f-' + c);
        if ([...el.classList].some(k => k.startsWith('f-'))) box.style.display = show ? '' : 'none';
    });
    document.querySelectorAll('.conn-help').forEach(el => el.style.display = el.dataset.for === c ? '' : 'none');
}
brandSel.addEventListener('change', refresh); connSel.addEventListener('change', refresh); refresh();
</script>
@endpush
