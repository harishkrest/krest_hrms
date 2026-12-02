<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendancePoint;
use App\Models\AttendancePolicy;
use App\Models\AttendanceRegularization;
use App\Models\Branch;
use App\Services\ApprovalService;
use App\Services\AttendanceService;
use App\Services\GeoFenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends ApiController
{
    /**
     * What the app needs before check-in: policy mode (QR + geofence), the
     * permitted gates/branches to draw on the map and the current distance.
     */
    public function geofence(Request $request, GeoFenceService $geo)
    {
        $e = $this->employee($request);
        $policy = AttendancePolicy::current();
        $data = [
            'mode' => $policy->mobile_mode,                 // qr_geofence | geofence | disabled
            'qr_required' => $policy->requiresQr(),
            'geofence_on_checkout' => $policy->geofence_on_checkout,
            'selfie_mode' => $e->selfie_required ? 'both' : $policy->selfie_mode,
            'selfie_required' => $e->selfie_required || $policy->selfie_mode !== 'none',
            'gps_max_accuracy_m' => $policy->gps_max_accuracy_m,
            'is_field_employee' => $e->is_field_employee,
            'branches' => [],
            'current' => null,
        ];

        $branchIds = $e->allow_any_branch ? Branch::where('is_active', true)->pluck('id') : collect([$e->branch_id])->filter();
        if ($policy->requiresQr()) {
            foreach (AttendancePoint::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get() as $p) {
                if ($p->lat() === null) continue;
                $data['branches'][] = ['id' => $p->id, 'name' => $p->branch->name.' · '.$p->name, 'latitude' => $p->lat(), 'longitude' => $p->lng(), 'radius_m' => $p->radius()];
            }
        } else {
            foreach (Branch::whereIn('id', $branchIds)->get() as $b) {
                if ($b->hasGeofence()) {
                    $data['branches'][] = ['id' => $b->id, 'name' => $b->name, 'latitude' => $b->latitude, 'longitude' => $b->longitude, 'radius_m' => $b->geofence_radius_m];
                }
            }
        }

        if ($request->filled(['latitude', 'longitude']) && $data['branches']) {
            $lat = (float) $request->latitude;
            $lng = (float) $request->longitude;
            $nearest = collect($data['branches'])->map(fn ($f) => $f + ['d' => (int) round($geo->distance($lat, $lng, $f['latitude'], $f['longitude']))])->sortBy('d')->first();
            $data['current'] = ['within' => $nearest['d'] <= $nearest['radius_m'], 'distance_m' => $nearest['d'], 'branch' => $nearest['name'], 'radius_m' => $nearest['radius_m']];
        }
        return $this->ok($data);
    }

    public function checkIn(Request $request, AttendanceService $svc)
    {
        $loc = $this->location($request);
        $r = $svc->checkIn($this->employee($request), $loc, $request->file('selfie'), 'mobile', $request->input('device_info'), $request->input('qr_code'));
        return $this->ok($this->result($r), 'Checked In');
    }

    public function checkOut(Request $request, AttendanceService $svc)
    {
        $loc = $this->location($request);
        $r = $svc->checkOut($this->employee($request), $loc, $request->file('selfie'), 'mobile', $request->input('qr_code'));
        return $this->ok($this->result($r), 'Checked Out');
    }

    public function history(Request $request)
    {
        $month = Carbon::parse(($request->input('month') ?: today()->format('Y-m')).'-01');
        $rows = Attendance::with('checkInBranch')->where('employee_id', $this->employee($request)->id)
            ->whereBetween('date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderByDesc('date')->get();
        return $this->ok([
            'month' => $month->format('Y-m'),
            'present' => $rows->whereIn('status', ['present', 'on_duty', 'wfh'])->count(),
            'half_day' => $rows->where('status', 'half_day')->count(),
            'late' => $rows->where('late_minutes', '>', 0)->count(),
            'records' => $rows->map->toApiArray()->values(),
        ]);
    }

    public function regularize(Request $request, ApprovalService $approvals)
    {
        $e = $this->employee($request);
        $policy = AttendancePolicy::current();
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today|after_or_equal:'.today()->subDays($policy->regularization_days_back)->toDateString(),
            'type' => 'required|in:missing_in,missing_out,both',
            'check_in_time' => 'nullable|required_if:type,missing_in,both|date_format:H:i',
            'check_out_time' => 'nullable|required_if:type,missing_out,both|date_format:H:i',
            'reason' => 'required|string|max:150',
            'remarks' => 'nullable|string|max:500',
            'proof' => 'nullable|file|max:4096|mimes:jpg,jpeg,png,pdf',
        ]);
        $d = Carbon::parse($data['date']);
        $used = AttendanceRegularization::where('employee_id', $e->id)->whereIn('status', ['pending', 'approved'])
            ->whereYear('date', $d->year)->whereMonth('date', $d->month)->count();
        if ($policy->regularization_monthly_limit && $used >= $policy->regularization_monthly_limit) {
            return $this->fail("Monthly regularisation limit ({$policy->regularization_monthly_limit}) reached.");
        }
        $reg = AttendanceRegularization::create([
            'employee_id' => $e->id, 'date' => $d, 'type' => $data['type'],
            'requested_check_in' => ! empty($data['check_in_time']) ? $d->copy()->setTimeFromTimeString($data['check_in_time']) : null,
            'requested_check_out' => ! empty($data['check_out_time']) ? $d->copy()->setTimeFromTimeString($data['check_out_time']) : null,
            'reason' => $data['reason'], 'remarks' => $data['remarks'] ?? null,
            'proof_path' => $request->file('proof')?->store('regularizations', 'public'),
        ]);
        $approvals->start($reg, $e->company_id);
        return $this->ok(['id' => $reg->id, 'status' => $reg->fresh()->status], 'Regularisation submitted', 201);
    }

    private function location(Request $request): array
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'is_mock' => 'nullable|boolean',
            'qr_code' => 'nullable|string|max:120',
            'selfie' => 'nullable|image|max:4096',
        ]);
        return [
            'latitude' => (float) $request->latitude,
            'longitude' => (float) $request->longitude,
            'accuracy' => $request->filled('accuracy') ? (float) $request->accuracy : null,
            'is_mock' => $request->boolean('is_mock'),
        ];
    }

    private function result(array $r): array
    {
        $a = $r['attendance']->load('checkInBranch');
        return $a->toApiArray() + [
            'within_geofence' => $r['fence']['within'],
            'gate' => $r['fence']['point']?->name,
            'distance_m' => $r['fence']['distance_m'],
            'location_name' => $r['fence']['point'] ? 'Verified at '.$r['fence']['branch']->name.' · '.$r['fence']['point']->name
                : ($r['fence']['within'] && $r['fence']['branch'] ? 'You are at '.$r['fence']['branch']->name : 'Outside office location'),
        ];
    }
}
