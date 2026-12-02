@extends('layouts.app')
@section('title', 'Visitor Pass')

@section('content')
@include('gate._tabs')
<div class="row justify-content-center"><div class="col-lg-6">
    <div class="card text-center">
        <div class="card-body p-4">
            @if ($visit->visitor->photo_url)<img src="{{ $visit->visitor->photo_url }}" class="rounded-circle mb-2" style="width:88px;height:88px;object-fit:cover">@endif
            <h4 class="mb-0">{{ $visit->visitor->name }}</h4>
            <div class="text-muted">{{ $visit->visitor->company_name }} · {{ $visit->visitor->mobile }}</div>
            <div class="my-3" id="qr"></div>
            <div class="font-monospace small text-muted mb-2">{{ $visit->qr_token }}</div>
            <span class="badge bg-{{ $visit->statusBadge() }} fs-6">{{ strtoupper($visit->status) }}</span>
            <dl class="row text-start small mt-3 mb-0">
                <dt class="col-4 text-muted fw-normal">Purpose</dt><dd class="col-8">{{ $visit->purpose }}</dd>
                <dt class="col-4 text-muted fw-normal">Host</dt><dd class="col-8">{{ $visit->host?->full_name }} ({{ $visit->host?->department?->name }})</dd>
                <dt class="col-4 text-muted fw-normal">Check-in</dt><dd class="col-8">{{ $visit->checked_in_at?->format('d M Y h:i A') ?? '-' }}</dd>
                <dt class="col-4 text-muted fw-normal">Check-out</dt><dd class="col-8">{{ $visit->checked_out_at?->format('d M Y h:i A') ?? '-' }}</dd>
                <dt class="col-4 text-muted fw-normal">Duration</dt><dd class="col-8">{{ $visit->durationLabel() }}</dd>
                <dt class="col-4 text-muted fw-normal">Host decision</dt><dd class="col-8">@foreach ($visit->approvals as $a){{ $a->status }} {{ $a->acted_at?->format('h:i A') }}@endforeach</dd>
            </dl>
        </div>
        <div class="card-footer bg-white d-flex gap-2 justify-content-center no-print">
            <button onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> Print badge</button>
            @if ($visit->status === 'approved')<form method="POST" action="{{ route('visits.check-in', $visit) }}">@csrf<button class="btn btn-success">Check in</button></form>@endif
            @if ($visit->status === 'inside')<form method="POST" action="{{ route('visits.check-out', $visit) }}">@csrf<button class="btn btn-danger">Check out</button></form>@endif
        </div>
    </div>
</div></div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>new QRCode(document.getElementById('qr'), { text: @json($visit->qr_token), width: 180, height: 180 });
document.querySelector('#qr img, #qr canvas') && (document.getElementById('qr').style.display = 'inline-block');</script>
@endpush
