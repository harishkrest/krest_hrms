@extends('layouts.app')
@section('title', 'Attendance Policy')

@section('content')
@php $p = $policy; @endphp
<form method="POST" action="{{ route('attendance-policy.update') }}" class="entry-screen">
    @csrf @method('PUT')
    <div class="entry-head">
        <h1><i class="bi bi-sliders"></i> Attendance Policy</h1>
        <div class="cres-toolbar"><a href="{{ route('attendance-points.index') }}" class="btn btn-light btn-sm"><i class="bi bi-qr-code-scan"></i> QR Gates</a>
            <a href="{{ route('shifts.index') }}" class="btn btn-light btn-sm"><i class="bi bi-clock-history"></i> Shifts</a>
            <button class="btn btn-brass btn-sm"><i class="bi bi-save"></i> Save</button></div>
    </div>
    <div class="entry-body">
        <div class="row g-3">
            <div class="col-lg-6">
                <fieldset class="cres-group"><legend>Mobile attendance verification</legend><div class="row g-2">
                    <x-field name="mobile_mode" label="Mode" col="12" :value="$p->mobile_mode" :options="\App\Models\AttendancePolicy::MOBILE_MODES" required/>
                    <div class="col-12 small text-muted">
                        <b>Dynamic QR + geofence:</b> the employee scans the rotating QR shown on the gate/store kiosk screen in the app, and the phone's GPS must be inside that gate's geofence.
                        Outside the geofence, check-in and check-out are refused.
                    </div>
                    <x-field name="qr_rotate_seconds" label="QR rotates every (sec)" type="number" col="4" :value="$p->qr_rotate_seconds" required/>
                    <x-field name="gps_max_accuracy_m" label="Max GPS error (m)" type="number" col="4" :value="$p->gps_max_accuracy_m" required/>
                    <x-field name="selfie_mode" label="Selfie" col="4" :value="$p->selfie_mode" :options="['none' => 'Not required', 'check_in' => 'At check-in', 'both' => 'Check-in & out']" required/>
                    <x-field name="geofence_on_checkout" label="Geofence also on check-out" type="checkbox" col="6" :value="$p->geofence_on_checkout"/>
                    <x-field name="block_poor_accuracy" label="Block poor GPS accuracy" type="checkbox" col="6" :value="$p->block_poor_accuracy"/>
                    <x-field name="block_mock_location" label="Block fake-GPS / mock location" type="checkbox" col="6" :value="$p->block_mock_location"/>
                    <x-field name="field_staff_bypass_geofence" label="Field staff may punch outside (GPS-only mode)" type="checkbox" col="6" :value="$p->field_staff_bypass_geofence"/>
                </div></fieldset>

                <fieldset class="cres-group"><legend>Attendance machines</legend><div class="row g-2">
                    <x-field name="device_punch_mode" label="Punch interpretation" col="6" :value="$p->device_punch_mode" :options="['first_last' => 'First punch = IN, last = OUT', 'in_out_status' => 'Use machine IN / OUT keys']" required/>
                    <x-field name="duplicate_punch_minutes" label="Ignore repeat punch within (min)" type="number" col="6" :value="$p->duplicate_punch_minutes" required/>
                </div></fieldset>
            </div>
            <div class="col-lg-6">
                <fieldset class="cres-group"><legend>Time-based validations (relative to shift)</legend><div class="row g-2">
                    <x-field name="check_in_opens_before_min" label="Check-in opens (min before start)" type="number" col="6" :value="$p->check_in_opens_before_min" required/>
                    <x-field name="check_in_closes_after_min" label="Check-in closes (min after start)" type="number" col="6" :value="$p->check_in_closes_after_min" required/>
                    <x-field name="after_close_action" label="After check-in window closes" col="6" :value="$p->after_close_action" :options="['allow' => 'Allow (late)', 'half_day' => 'Allow, mark half day', 'block' => 'Block check-in']" required/>
                    <x-field name="min_work_before_checkout_min" label="Min minutes before check-out" type="number" col="6" :value="$p->min_work_before_checkout_min" required/>
                    <x-field name="check_out_closes_after_min" label="Check-out closes (min after end)" type="number" col="6" :value="$p->check_out_closes_after_min" required/>
                    <x-field name="early_going_grace_min" label="Early-going grace (min)" type="number" col="6" :value="$p->early_going_grace_min" required/>
                    <x-field name="late_marks_per_half_day" label="Late marks per ½-day LOP (0 = off)" type="number" col="6" :value="$p->late_marks_per_half_day" required/>
                    <x-field name="early_marks_per_half_day" label="Early-going marks per ½-day LOP" type="number" col="6" :value="$p->early_marks_per_half_day" required/>
                    <x-field name="allow_weekly_off_punch" label="Allow punch on weekly off (OT)" type="checkbox" col="6" :value="$p->allow_weekly_off_punch"/>
                    <x-field name="allow_holiday_punch" label="Allow punch on holiday (OT)" type="checkbox" col="6" :value="$p->allow_holiday_punch"/>
                    <x-field name="auto_checkout" label="Auto check-out at shift end" type="checkbox" col="6" :value="$p->auto_checkout"/>
                    <div class="col-12 small text-muted">Half-day leave: with first-half leave the shift is treated as starting mid-shift; with second-half leave it ends mid-shift. Grace and half-day minutes come from the shift.</div>
                </div></fieldset>
                <fieldset class="cres-group"><legend>Overtime & regularisation</legend><div class="row g-2">
                    <x-field name="overtime_min_minutes" label="Min OT minutes" type="number" col="6" :value="$p->overtime_min_minutes" required/>
                    <x-field name="overtime_requires_approval" label="OT needs approval before payroll" type="checkbox" col="6" :value="$p->overtime_requires_approval"/>
                    <x-field name="regularization_days_back" label="Regularise up to (days back)" type="number" col="6" :value="$p->regularization_days_back" required/>
                    <x-field name="regularization_monthly_limit" label="Regularisations per month" type="number" col="6" :value="$p->regularization_monthly_limit" required/>
                </div></fieldset>
            </div>
        </div>
    </div>
    <div class="entry-foot"><button class="btn btn-brass"><i class="bi bi-save"></i> Save Policy</button></div>
</form>
@endsection
