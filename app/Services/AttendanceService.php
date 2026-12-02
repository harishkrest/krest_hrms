<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePoint;
use App\Models\AttendancePolicy;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Mobile attendance (PRD §6 + v2 requirement):
 *  - Dynamic QR scanned at the store / office main gate, AND
 *  - the phone must be inside that location's geofence.
 * Outside the geofence check-in and check-out are refused.
 * All rules come from the company's AttendancePolicy (Configuration → Attendance Policy).
 */
class AttendanceService
{
    public function __construct(
        private GeoFenceService $geo,
        private AttendanceQrService $qr,
    ) {}

    /** @return array{attendance: Attendance, fence: array} */
    public function checkIn(Employee $e, array $loc, ?UploadedFile $selfie, string $source = 'mobile', ?string $device = null, ?string $qrCode = null): array
    {
        $policy = AttendancePolicy::current();
        $now = now();
        $today = $now->copy()->startOfDay();

        $att = Attendance::where('employee_id', $e->id)->whereDate('date', $today)->first();
        if ($att && $att->check_in_at) {
            throw ValidationException::withMessages(['attendance' => 'You have already checked in today at '.$att->check_in_at->format('h:i A').'.']);
        }

        $fence = $source === 'mobile' ? $this->verifyLocation($e, $policy, $loc, $qrCode, 'in') : $this->noFence($e);
        if ($source === 'mobile') {
            $this->requireSelfie($e, $policy, $selfie, 'in');
        }

        $halfLeave = $this->halfDayLeave($e, $today);
        [$lateAfterClose] = $this->validateCheckInTime($e, $policy, $today, $now, $halfLeave);

        $att ??= new Attendance(['employee_id' => $e->id, 'date' => $today->toDateString(), 'company_id' => $e->company_id]);
        $att->fill([
            'shift_id' => $e->shift_id,
            'check_in_at' => $now,
            'source' => $source,
            'check_in_lat' => $loc['latitude'] ?? null,
            'check_in_lng' => $loc['longitude'] ?? null,
            'check_in_accuracy' => $loc['accuracy'] ?? null,
            'check_in_branch_id' => $fence['branch']?->id,
            'attendance_point_id' => $fence['point']?->id,
            'check_in_distance_m' => $fence['distance_m'],
            'outside_geofence' => ! $fence['within'],
            'poor_gps_accuracy' => $fence['poor_accuracy'],
            'device_info' => $device ? substr($device, 0, 250) : null,
            'half_day_leave' => $halfLeave,
            'late_after_close' => $lateAfterClose,
            'status' => 'present',
        ]);
        if ($selfie) {
            $att->check_in_selfie = $selfie->store('selfies/'.$e->company_id.'/'.now()->format('Y/m'), 'public');
        }
        $att->setRelation('employee', $e);
        $att->recalculate();
        $att->save();

        return ['attendance' => $att, 'fence' => $fence];
    }

    /** @return array{attendance: Attendance, fence: array} */
    public function checkOut(Employee $e, array $loc, ?UploadedFile $selfie, string $source = 'mobile', ?string $qrCode = null): array
    {
        $policy = AttendancePolicy::current();

        // Open record from today, or from yesterday for night shifts crossing midnight.
        $att = Attendance::where('employee_id', $e->id)
            ->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(20))
            ->latest('check_in_at')->first();
        if (! $att) {
            throw ValidationException::withMessages(['attendance' => 'No open check-in found. Check in first or raise a regularisation.']);
        }

        $minutes = (int) $att->check_in_at->diffInMinutes(now());
        if ($minutes < $policy->min_work_before_checkout_min) {
            throw ValidationException::withMessages(['attendance' => "You checked in {$minutes} min ago. Check-out is allowed after {$policy->min_work_before_checkout_min} min."]);
        }
        if ($window = $att->setRelation('employee', $e)->shiftWindow()) {
            $latest = $window[1]->copy()->addMinutes($policy->check_out_closes_after_min);
            if (now()->gt($latest)) {
                throw ValidationException::withMessages(['attendance' => 'Check-out window closed at '.$latest->format('h:i A').'. Please raise a regularisation.']);
            }
        }

        $needFence = $source === 'mobile' && $policy->geofence_on_checkout;
        $fence = $needFence ? $this->verifyLocation($e, $policy, $loc, $qrCode, 'out') : $this->noFence($e);
        if ($source === 'mobile') {
            $this->requireSelfie($e, $policy, $selfie, 'out');
        }

        $att->fill([
            'check_out_at' => now(),
            'check_out_lat' => $loc['latitude'] ?? null,
            'check_out_lng' => $loc['longitude'] ?? null,
            'check_out_accuracy' => $loc['accuracy'] ?? null,
            'check_out_point_id' => $fence['point']?->id,
        ]);
        if (! $fence['within']) $att->outside_geofence = true;
        if ($selfie) {
            $att->check_out_selfie = $selfie->store('selfies/'.$e->company_id.'/'.now()->format('Y/m'), 'public');
        }
        $att->recalculate();
        $att->save();

        return ['attendance' => $att, 'fence' => $fence];
    }

    /**
     * QR (when the policy requires it) + strict geofence + GPS quality checks.
     *
     * @return array{branch: ?Branch, point: ?AttendancePoint, distance_m: ?int, within: bool, poor_accuracy: bool, radius_m: ?int}
     */
    public function verifyLocation(Employee $e, AttendancePolicy $policy, array $loc, ?string $qrCode, string $direction): array
    {
        if ($policy->mobile_mode === 'disabled') {
            throw ValidationException::withMessages(['attendance' => 'Mobile attendance is disabled for your company. Use the attendance machine.']);
        }
        if (! $e->mobile_attendance) {
            throw ValidationException::withMessages(['attendance' => 'Mobile attendance is not enabled for your profile.']);
        }
        if (! isset($loc['latitude'], $loc['longitude'])) {
            throw ValidationException::withMessages(['location' => 'Location is required. Turn on GPS and allow location access.']);
        }
        if ($policy->block_mock_location && ! empty($loc['is_mock'])) {
            throw ValidationException::withMessages(['location' => 'Mock location detected. Disable fake-GPS apps and try again.']);
        }
        $accuracy = isset($loc['accuracy']) ? (float) $loc['accuracy'] : null;
        $poor = $accuracy !== null && $accuracy > $policy->gps_max_accuracy_m;
        if ($poor && $policy->block_poor_accuracy) {
            throw ValidationException::withMessages(['location' => sprintf('GPS accuracy is ±%d m (needs ±%d m or better). Step outside / near a window and retry.', $accuracy, $policy->gps_max_accuracy_m)]);
        }

        $lat = (float) $loc['latitude'];
        $lng = (float) $loc['longitude'];

        if ($policy->requiresQr()) {
            if (! $qrCode) {
                throw ValidationException::withMessages(['qr_code' => 'Scan the attendance QR code displayed at the gate.']);
            }
            $point = $this->qr->verify($qrCode);
            if (! $e->allow_any_branch && $e->branch_id && (int) $point->branch_id !== (int) $e->branch_id) {
                throw ValidationException::withMessages(['qr_code' => "This gate belongs to {$point->branch->name}. You are assigned to {$e->branch?->name}."]);
            }
            if ($point->lat() === null || $point->lng() === null) {
                throw ValidationException::withMessages(['qr_code' => 'This gate has no geofence location configured. Contact HR.']);
            }
            $distance = (int) round($this->geo->distance($lat, $lng, $point->lat(), $point->lng()));
            $radius = $point->radius();
            $within = $distance <= $radius;
            if (! $within) {
                throw ValidationException::withMessages(['location' => sprintf('You are %d m from %s. Attendance is allowed only within %d m of the gate.', $distance, $point->name, $radius)]);
            }
            return ['branch' => $point->branch, 'point' => $point, 'distance_m' => $distance, 'within' => true, 'poor_accuracy' => $poor, 'radius_m' => $radius];
        }

        // Geofence-only mode
        $r = $this->geo->check($e, $lat, $lng);
        if ($r['distance_m'] === null) {
            throw ValidationException::withMessages(['location' => 'No geofence is configured for your branch. Contact HR.']);
        }
        if (! $r['within']) {
            $bypass = $e->is_field_employee && $policy->field_staff_bypass_geofence;
            if (! $bypass) {
                throw ValidationException::withMessages(['location' => sprintf('You are %d m from %s. Attendance is allowed only within %d m.',
                    $r['distance_m'], $r['branch']->name, $r['branch']->geofence_radius_m)]);
            }
        }
        return ['branch' => $r['branch'], 'point' => null, 'distance_m' => $r['distance_m'], 'within' => $r['within'],
                'poor_accuracy' => $poor, 'radius_m' => $r['branch']?->geofence_radius_m];
    }

    private function noFence(Employee $e): array
    {
        return ['branch' => $e->branch, 'point' => null, 'distance_m' => null, 'within' => true, 'poor_accuracy' => false, 'radius_m' => null];
    }

    private function requireSelfie(Employee $e, AttendancePolicy $policy, ?UploadedFile $selfie, string $direction): void
    {
        $needed = $e->selfie_required || $policy->selfie_mode === 'both' || ($policy->selfie_mode === 'check_in' && $direction === 'in');
        if ($needed && ! $selfie) {
            throw ValidationException::withMessages(['selfie' => 'A selfie is required to mark attendance.']);
        }
    }

    /** first / second when an approved half-day leave covers today. */
    public function halfDayLeave(Employee $e, Carbon $date): ?string
    {
        $leave = LeaveApplication::where('employee_id', $e->id)->where('status', 'approved')->where('is_half_day', true)
            ->whereDate('from_date', $date)->first();
        if ($leave) return $leave->half_day_session ?: 'first';

        $full = LeaveApplication::where('employee_id', $e->id)->whereIn('status', ['approved'])->where('is_half_day', false)
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)->exists();
        if ($full) {
            throw ValidationException::withMessages(['attendance' => 'You are on approved leave today. Cancel the leave to mark attendance.']);
        }
        return null;
    }

    /** @return array{0: bool} [checkedInAfterWindowClosed] */
    private function validateCheckInTime(Employee $e, AttendancePolicy $policy, Carbon $today, Carbon $now, ?string $halfLeave): array
    {
        $shift = $e->shift;
        if (! $shift) return [false];

        if ($shift->isWeeklyOff($today) && ! $policy->allow_weekly_off_punch) {
            throw ValidationException::withMessages(['attendance' => 'Today is your weekly off. Attendance is not allowed.']);
        }
        $holiday = Holiday::whereDate('date', $today)->where('is_optional', false)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $e->branch_id))->first();
        if ($holiday && ! $policy->allow_holiday_punch) {
            throw ValidationException::withMessages(['attendance' => "Today is a holiday ({$holiday->name}). Attendance is not allowed."]);
        }
        if ($shift->isWeeklyOff($today) || $holiday) {
            return [false]; // off-day punch -> overtime, no window checks
        }

        $probe = new Attendance(['date' => $today, 'half_day_leave' => $halfLeave]);
        $probe->setRelation('shift', $shift);
        [$start] = $probe->shiftWindow();

        $opens = $start->copy()->subMinutes($policy->check_in_opens_before_min);
        $closes = $start->copy()->addMinutes($policy->check_in_closes_after_min);
        if ($now->lt($opens)) {
            throw ValidationException::withMessages(['attendance' => 'Check-in opens at '.$opens->format('h:i A').' for your shift.']);
        }
        if ($now->gt($closes)) {
            return match ($policy->after_close_action) {
                'block' => throw ValidationException::withMessages(['attendance' => 'Check-in closed at '.$closes->format('h:i A').'. Please apply leave or raise a regularisation.']),
                'half_day' => [true],
                default => [false],
            };
        }
        return [false];
    }
}
