<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Employee;

class GeoFenceService
{
    /** Great-circle distance in metres. */
    public function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Finds the nearest permitted branch for this employee and whether the
     * point lies inside its geofence.
     *
     * @return array{branch: ?Branch, distance_m: ?int, within: bool, restricted: bool}
     */
    public function check(Employee $employee, float $lat, float $lng): array
    {
        $branches = $employee->allow_any_branch
            ? Branch::where('company_id', $employee->company_id)->where('is_active', true)->get()
            : collect([$employee->branch])->filter();

        $best = null;
        $bestDistance = null;
        foreach ($branches as $b) {
            if (! $b->hasGeofence()) continue;
            $d = $this->distance($lat, $lng, $b->latitude, $b->longitude);
            if ($bestDistance === null || $d < $bestDistance) {
                $best = $b;
                $bestDistance = $d;
            }
        }

        // No geofenced branch configured -> nothing to restrict against.
        if (! $best) {
            return ['branch' => $employee->branch, 'distance_m' => null, 'within' => true, 'restricted' => false];
        }

        return [
            'branch'     => $best,
            'distance_m' => (int) round($bestDistance),
            'within'     => $bestDistance <= $best->geofence_radius_m,
            'restricted' => ! $employee->is_field_employee,
        ];
    }
}
