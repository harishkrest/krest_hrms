@extends('layouts.app')
@section('title', 'Attendance Machines')

@section('content')
<div class="entry-screen mb-3">
    <div class="entry-head"><h1><i class="bi bi-fingerprint"></i> Attendance Machines</h1>
        <div class="cres-toolbar">
            <a href="{{ route('devices.mapping') }}" class="btn btn-light btn-sm"><i class="bi bi-person-lines-fill"></i> Map employee codes @if ($unmapped)<span class="badge bg-danger">{{ $unmapped }}</span>@endif</a>
            <a href="{{ route('devices.punches') }}" class="btn btn-light btn-sm"><i class="bi bi-list-ul"></i> Punch log</a>
            <a href="{{ route('devices.create') }}" class="btn btn-brass btn-sm"><i class="bi bi-plus-lg"></i> Add machine</a>
        </div>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Machine</th><th>Brand</th><th>Connection</th><th>Branch</th><th>Last sync / contact</th><th>Today</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($devices as $d)
            <tr>
                <td class="fw-semibold">{{ $d->name }}<br><span class="small text-muted">{{ $d->serial_number ?: $d->ip_address }}{{ $d->port ? ':'.$d->port : '' }}</span></td>
                <td>{{ $d->brandLabel() }}</td><td class="small">{{ $d->connectionLabel() }}</td><td>{{ $d->branch?->name ?? '-' }}</td>
                <td class="small">{{ ($d->last_seen_at ?? $d->last_sync_at)?->diffForHumans() ?? 'never' }}</td>
                <td>{{ $d->today_count }}</td>
                <td>@if (! $d->is_active)<span class="badge bg-secondary">Disabled</span>
                    @elseif ($d->last_status === 'error')<span class="badge bg-danger" title="{{ $d->last_error }}">Error</span>
                    @elseif ($d->isOnline())<span class="badge bg-success">Online</span>@else<span class="badge bg-warning text-dark">Waiting</span>@endif</td>
                <td class="text-nowrap text-end">
                    <form method="POST" action="{{ route('devices.test', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Test</button></form>
                    @if (config('devices.connections.'.$d->connection_type.'.pull'))
                        <form method="POST" action="{{ route('devices.sync', $d) }}" class="d-inline">@csrf<button class="btn btn-sm btn-primary">Sync now</button></form>
                    @endif
                    <a href="{{ route('devices.edit', $d) }}" class="btn btn-sm btn-link"><i class="bi bi-pencil-square"></i></a>
                </td>
            </tr>
        @empty <tr><td colspan="8" class="text-center text-muted py-5">No machines yet. Click <b>Add machine</b> – choose the brand, connection and enter IP / serial. No coding needed.</td></tr> @endforelse</tbody>
    </table></div>
</div>
<div class="row g-3">
    <div class="col-md-6"><div class="card h-100"><div class="card-header">ADMS / Cloud push setup (ZKTeco, eSSL, Biomax, Realtime, Identix …)</div><div class="card-body small">
        <ol class="mb-0">
            <li>On the machine: <b>Menu → COMM → Cloud Server Setting</b> (or ADMS).</li>
            <li>Server address: <code>{{ $admsServer }}</code>, enable domain name if using a hostname, HTTPS if your server uses it.</li>
            <li>Note the machine's <b>Serial Number</b> (Menu → System Info) and enter it in <b>Add machine</b>.</li>
            <li>Punches arrive within seconds; the machine shows a cloud icon when connected.</li>
        </ol></div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-header">Other connections</div><div class="card-body small">
        <ul class="mb-0">
            <li><b>ZK protocol pull</b> – server on the same LAN/VPN reaches the machine IP on port 4370; synced every few minutes.</li>
            <li><b>Hikvision ISAPI</b> – IP, port, admin user &amp; password of the face terminal.</li>
            <li><b>HTTP JSON</b> – Matrix COSEC / BioStar / middleware URL with field names.</li>
            <li><b>CSV upload</b> – export from any machine software and upload.</li>
            <li>Each employee's <b>Biometric code</b> (enrolment ID on the machine) links punches to the employee.</li>
        </ul></div></div></div>
</div>
@endsection
