<?php

namespace App\Services\Devices;

use App\Models\Attendance;
use App\Models\AttendancePolicy;
use App\Models\DevicePunch;
use App\Models\Employee;
use Illuminate\Support\Carbon;

/**
 * Converts raw machine punches into daily attendance:
 *  - first_last   : first punch of the day = check-in, last = check-out
 *  - in_out_status: use the machine's IN / OUT key when provided
 * Punches within the duplicate window are ignored. Machines are physically
 * at the location, so no geofence check applies (source = biometric).
 */
class PunchProcessor
{
    public function process(int $companyId): int
    {
        $policy = AttendancePolicy::where('company_id', $companyId)->first();
        $dupMin = $policy?->duplicate_punch_minutes ?? 2;
        $mode = $policy?->device_punch_mode ?? 'first_last';

        $employees = Employee::withoutGlobalScopes()->with('shift')->where('company_id', $companyId)->get();
        $byCode = [];
        foreach ($employees as $e) {
            if ($e->biometric_code) $byCode[strtolower($e->biometric_code)] = $e;
            $byCode[strtolower($e->employee_code)] ??= $e;
        }

        $done = 0;
        DevicePunch::withoutGlobalScopes()->where('company_id', $companyId)->where('processed', false)
            ->orderBy('punched_at')->chunkById(500, function ($punches) use ($byCode, $dupMin, $mode, &$done) {
                foreach ($punches as $p) {
                    $e = $byCode[strtolower($p->user_code)] ?? null;
                    if (! $e) {
                        $p->update(['processed' => true, 'note' => 'Unknown user code - map it on the employee (Biometric code).']);
                        continue;
                    }
                    $this->apply($e, $p, $dupMin, $mode);
                    $p->update(['processed' => true, 'employee_id' => $e->id, 'note' => null]);
                    $done++;
                }
            });
        return $done;
    }

    private function apply(Employee $e, DevicePunch $p, int $dupMin, string $mode): void
    {
        $at = $p->punched_at;
        $date = $at->copy()->startOfDay();
        // Night shift: early-morning punches belong to the previous day's shift.
        if ($e->shift?->is_night_shift && $at->format('H:i:s') < $e->shift->end_time) {
            $date->subDay();
        }

        $att = Attendance::withoutGlobalScopes()->firstOrNew(['employee_id' => $e->id, 'date' => $date->toDateString()]);
        $att->company_id = $e->company_id;
        $att->shift_id ??= $e->shift_id;
        $att->device_id = $p->device_id;
        if (! $att->exists) {
            $att->source = 'biometric';
            $att->check_in_branch_id = $p->device?->branch_id ?? $e->branch_id;
        }

        $isOut = $mode === 'in_out_status' ? $p->direction === 'out' : null;

        if (! $att->check_in_at || ($isOut !== true && $at->lt($att->check_in_at))) {
            if ($att->check_in_at && ! $att->check_out_at && $at->lt($att->check_in_at)) {
                $att->check_out_at = $att->check_in_at;
            }
            $att->check_in_at = $at;
        } elseif ($at->diffInMinutes($att->check_in_at, true) >= $dupMin && $isOut !== false) {
            if (! $att->check_out_at || $at->gt($att->check_out_at)) {
                $att->check_out_at = $at;
            }
        }

        $att->setRelation('employee', $e);
        $att->recalculate();
        $att->save();
    }
}
