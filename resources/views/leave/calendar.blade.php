@extends('layouts.app')
@section('title', 'Team Leave Calendar')

@section('content')
@include('leave._tabs')
@php
    $start = $month->copy()->startOfMonth()->startOfWeek(\Carbon\Carbon::MONDAY);
    $end = $month->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);
@endphp
<div class="card">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <a href="?month={{ $month->copy()->subMonth()->format('Y-m') }}" class="btn btn-sm btn-light"><i class="bi bi-chevron-left"></i></a>
        <h1 class="page-title fs-5">{{ $month->format('F Y') }}</h1>
        <a href="?month={{ $month->copy()->addMonth()->format('Y-m') }}" class="btn btn-sm btn-light"><i class="bi bi-chevron-right"></i></a>
    </div>
    <table class="table table-bordered mb-0" style="table-layout:fixed">
        <thead><tr>@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<th class="text-center">{{ $d }}</th>@endforeach</tr></thead>
        <tbody>
        @for ($d = $start->copy(); $d->lte($end);)
            <tr>@for ($i = 0; $i < 7; $i++, $d->addDay())
                <td style="height:96px;vertical-align:top" class="{{ $d->month !== $month->month ? 'bg-light text-muted' : '' }} {{ $d->isToday() ? 'border-primary border-2' : '' }}">
                    <div class="small fw-semibold">{{ $d->day }}</div>
                    @foreach ($events->filter(fn ($ev) => $d->betweenIncluded($ev->from_date, $ev->to_date)) as $ev)
                        <div class="badge w-100 text-start text-truncate mb-1 {{ $ev->status === 'pending' ? 'opacity-50' : '' }}" style="background:{{ $ev->leaveType->color }}"
                             title="{{ $ev->employee->full_name }} - {{ $ev->leaveType->name }} ({{ $ev->status }})">{{ $ev->employee->first_name }} · {{ $ev->leaveType->code }}</div>
                    @endforeach
                </td>
            @endfor</tr>
        @endfor
        </tbody>
    </table>
    <div class="card-footer bg-white small text-muted">Faded = pending approval.</div>
</div>
@endsection
