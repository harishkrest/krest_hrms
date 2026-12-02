<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Web / mobile check-in & check-out with GPS, geofence and selfie (PRD §6.1-6.2).
 */
class AttendanceService
{
    public function __construct(private GeoFenceService $geo, private NotificationService $notify) {}

    public function checkIn(Employee $e, array $loc, ?UploadedFile $selfie, string $source = 'mobile', ?string $device = null): array
    {
        $this->guardMobile($e, $source, $selfie);

        $today = today()->toDateString();
        $att = Attendance::where('employee_id', $e->id)->whereDate('date', $today)->first();
        if ($att && $att->check_in_at) {
            throw ValidationException::withMessages(['attendance' => 'You have already checked in today at '.$att->check_in_at->format('h:i A').'.']);
        }

        $fence = $this->evaluateLocation($e, $loc);

        $att ??= new Attendance(['employee_id' => $e->id, 'date' => $today]);
        $att->fill([
            'shift_id'            => $e->shift_id,
            'check_in_at'         => now(),
            'source'              => $source,
            'check_in_lat'        => $loc['latitude'] ?? null,
            'check_in_lng'        => $loc['longitude'] ?? null,
            'check_in_accuracy'   => $loc['accuracy'] ?? null,
            'check_in_branch_id'  => $fence['branch']?->id,
            'check_in_distance_m' => $fence['distance_m'],
            'outside_geofence'    => ! $fence['within'],
            'poor_gps_accuracy'   => $fence['poor_accuracy'],
            'device_info'         => $device ? substr($device, 0, 250) : null,
            'status'              => 'present',
        ]);
        if ($selfie) {
            $att->check_in_selfie = $selfie->store('selfies/'.now()->format('Y/m'), 'public');
        }
        $att->setRelation('employee', $e);
        $att->recalculate();
        $att->save();

        if (! $fence['within'] && $e->manager?->user) {
            $this->notify->send($e->manager->user, 'Check-in outside geofence',
                "{$e->full_name} checked in {$fence['distance_m']} m from {$fence['branch']?->name}.", 'geofence');
        }

        return ['attendance' => $att, 'fence' => $fence];
    }

    public function checkOut(Employee $e, array $loc, ?UploadedFile $selfie, string $source = 'mobile'): array
    {
        $this->guardMobile($e, $source, $selfie);

        // Open record from today, or from yesterday for night shifts crossing midnight.
        $att = Attendance::where('employee_id', $e->id)
            ->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(20))
            ->latest('check_in_at')->first();

        if (! $att) {
            throw ValidationException::withMessages(['attendance' => 'No open check-in found. Please check in first or raise a regularisation.']);
        }

        $fence = $this->evaluateLocation($e, $loc);
        $att->fill([
            'check_out_at'       => now(),
            'check_out_lat'      => $loc['latitude'] ?? null,
            'check_out_lng'      => $loc['longitude'] ?? null,
            'check_out_accuracy' => $loc['accuracy'] ?? null,
        ]);
        if (! $fence['within']) {
            $att->outside_geofence = true;
        }
        if ($selfie) {
            $att->check_out_selfie = $selfie->store('selfies/'.now()->format('Y/m'), 'public');
        }
        $att->setRelation('employee', $e);
        $att->recalculate();
        $att->save();

        return ['attendance' => $att, 'fence' => $fence];
    }

    private function guardMobile(Employee $e, string $source, ?UploadedFile $selfie): void
    {
        if ($source === 'mobile' && ! $e->mobile_attendance) {
            throw ValidationException::withMessages(['attendance' => 'Mobile attendance is not enabled for your profile.']);
        }
        if ($source === 'mobile' && $e->selfie_required && ! $selfie) {
            throw ValidationException::withMessages(['selfie' => 'A selfie is required to mark attendance.']);
        }
    }

    /** @return array{branch:?\App\Models\Branch, distance_m:?int, within:bool, poor_accuracy:bool} */
    private function evaluateLocation(Employee $e, array $loc): array
    {
        if (! isset($loc['latitude'], $loc['longitude'])) {
            // Web punches from the admin panel have no GPS.
            return ['branch' => $e->branch, 'distance_m' => null, 'within' => true, 'poor_accuracy' => false];
        }

        if (! empty($loc['is_mock'])) {
            throw ValidationException::withMessages(['location' => 'Mock location detected. Disable fake GPS apps and try again.']);
        }

        $r = $this->geo->check($e, (float) $loc['latitude'], (float) $loc['longitude']);
        $poor = isset($loc['accuracy']) && (float) $loc['accuracy'] > config('hrms.gps.min_accuracy_m');

        if (! $r['within'] && $r['restricted'] && config('hrms.gps.block_outside_geofence')) {
            throw ValidationException::withMessages([
                'location' => sprintf('You are %d m away from %s. Allowed radius is %d m.',
                    $r['distance_m'], $r['branch']->name, $r['branch']->geofence_radius_m),
            ]);
        }

        return ['branch' => $r['branch'], 'distance_m' => $r['distance_m'], 'within' => $r['within'], 'poor_accuracy' => $poor];
    }
}
