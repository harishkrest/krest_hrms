@extends('layouts.app')
@section('title', 'Map Biometric Codes')

@section('content')
<form method="POST" action="{{ route('devices.mapping') }}" class="entry-screen">@csrf
    <div class="entry-head"><h1><i class="bi bi-person-lines-fill"></i> Employee ↔ Machine user code</h1>
        <div class="cres-toolbar"><a href="{{ route('devices.index') }}" class="btn btn-light btn-sm">Close</a><button class="btn btn-brass btn-sm">Save &amp; re-process</button></div></div>
    <div class="entry-body">
        @if ($unknown->count())
            <div class="alert alert-warning small">Unknown codes received from machines: <b class="font-monospace">{{ $unknown->implode(', ') }}</b> – enter them against the right employees below.</div>
        @endif
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Emp ID</th><th>Name</th><th>Department</th><th style="width:220px">Biometric / enrolment code</th></tr></thead>
            <tbody>@foreach ($employees as $e)
                <tr><td>{{ $e->employee_code }}</td><td>{{ $e->full_name }}</td><td>{{ $e->department?->name }}</td>
                    <td><input name="codes[{{ $e->id }}]" value="{{ $e->biometric_code }}" class="form-control form-control-sm font-monospace" list="unknownCodes" placeholder="{{ $e->employee_code }}"></td></tr>
            @endforeach</tbody>
        </table></div>
        <datalist id="unknownCodes">@foreach ($unknown as $c)<option value="{{ $c }}">@endforeach</datalist>
        <div class="small text-muted mt-2">If blank, the Employee ID itself is matched against the machine code.</div>
    </div>
</form>
@endsection
