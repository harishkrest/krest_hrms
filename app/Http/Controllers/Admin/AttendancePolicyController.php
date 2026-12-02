<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendancePolicy;
use Illuminate\Http\Request;

/** Configuration → Attendance Policy: verification mode and time-based validations. */
class AttendancePolicyController extends Controller
{
    public function edit()
    {
        return view('attendance.policy', ['policy' => AttendancePolicy::current()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'mobile_mode' => 'required|in:'.implode(',', array_keys(AttendancePolicy::MOBILE_MODES)),
            'gps_max_accuracy_m' => 'required|integer|min:10|max:1000',
            'selfie_mode' => 'required|in:none,check_in,both',
            'qr_rotate_seconds' => 'required|integer|min:10|max:300',
            'check_in_opens_before_min' => 'required|integer|min:0|max:720',
            'check_in_closes_after_min' => 'required|integer|min:0|max:960',
            'after_close_action' => 'required|in:allow,half_day,block',
            'min_work_before_checkout_min' => 'required|integer|min:0|max:720',
            'check_out_closes_after_min' => 'required|integer|min:0|max:960',
            'early_going_grace_min' => 'required|integer|min:0|max:240',
            'late_marks_per_half_day' => 'required|integer|min:0|max:31',
            'early_marks_per_half_day' => 'required|integer|min:0|max:31',
            'overtime_min_minutes' => 'required|integer|min:0|max:600',
            'regularization_days_back' => 'required|integer|min:0|max:90',
            'regularization_monthly_limit' => 'required|integer|min:0|max:31',
            'device_punch_mode' => 'required|in:first_last,in_out_status',
            'duplicate_punch_minutes' => 'required|integer|min:0|max:60',
        ]);
        foreach (['geofence_on_checkout', 'field_staff_bypass_geofence', 'block_poor_accuracy', 'block_mock_location',
                  'allow_weekly_off_punch', 'allow_holiday_punch', 'overtime_requires_approval', 'auto_checkout'] as $b) {
            $data[$b] = $request->boolean($b);
        }
        AttendancePolicy::current()->update($data);
        return back()->with('success', 'Attendance policy saved.');
    }
}
