@extends('layouts.app')
@section('title', 'Monthly Muster')

@section('content')
@include('attendance._tabs')
@php
    $codes = ['present' => ['P', 'success'], 'on_duty' => ['OD', 'success'], 'wfh' => ['WH', 'primary'], 'half_day' => ['½', 'warning'],
              'leave' => ['L', 'info'], 'lwp' => ['LW', 'danger'], 'holiday' => ['H', 'secondary'], 'weekly_off' => ['WO', 'light'],
              'absent' => ['A', 'danger'], 'future' => ['', 'white'], 'not_employed' => ['-', 'white']];
@endphp
<div class="card">
    <div class="card-header py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <form class="d-flex gap-2">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="form-control form-control-sm" onchange="this.form.submit()">
            <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All Departments</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select>
        </form>
        <div class="small">@foreach (array_slice($codes, 0, 9) as $k => [$c, $col])<span class="badge bg-{{ $col }} {{ $col === 'light' ? 'text-dark border' : '' }} me-1">{{ $c }}</span>{{ str_replace('_', ' ', $k) }} &nbsp;@endforeach</div>
    </div>
    <div class="table-responsive"><table class="table table-sm table-bordered mb-0 text-center" style="font-size:.75rem">
        <thead><tr><th class="text-start">Employee</th>
            @for ($d = $start->copy(); $d->lte($end); $d->addDay())<th class="{{ $d->isWeekend() ? 'bg-light' : '' }}">{{ $d->day }}<br><span class="fw-normal">{{ $d->format('D')[0] }}</span></th>@endfor
            <th>Paid</th></tr></thead>
        <tbody>@foreach ($grid as $row)
            <tr><td class="text-start text-nowrap">{{ $row['employee']->employee_code }} {{ $row['employee']->first_name }}</td>
                @foreach ($row['days'] as $date => $st)
                    @php [$c, $col] = $codes[$st] ?? ['?', 'white']; @endphp
                    <td class="p-0 align-middle"><span class="badge bg-{{ $col }} {{ in_array($col, ['light', 'white']) ? 'text-dark' : '' }} w-100 rounded-0">{{ $c }}</span></td>
                @endforeach
                <td class="fw-bold">{{ $row['paid'] }}</td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white small text-muted">Paid days use the same rules as payroll: present, paid leave, holidays and weekly offs are paid; absences and LWP are LOP.</div>
</div>
@endsection
