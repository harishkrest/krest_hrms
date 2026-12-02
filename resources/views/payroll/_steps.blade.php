@php $steps = ['Select Month', 'Review', 'Approve', 'Lock', 'Pay']; @endphp
<div class="d-flex mb-3">
    @foreach ($steps as $i => $label)
        <div class="wizard-step {{ $i + 1 < $current ? 'done' : ($i + 1 === $current ? 'current' : '') }}">
            <div class="dot">@if ($i + 1 < $current)<i class="bi bi-check"></i>@else{{ $i + 1 }}@endif</div><div class="small">{{ $label }}</div>
        </div>
    @endforeach
</div>
