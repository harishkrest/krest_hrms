<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendanceRegularization;
use App\Services\ApprovalService;
use App\Services\AttendanceService;
use App\Services\GeoFenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends ApiController
{
    /** Geofence the app draws on the map before check-in. */
    public function geofence(Request $request, GeoFenceService $geo)
    {
        $e = $this->employee($request);
        $data = ['branches' => [], 'is_field_employee' => $e->is_field_employee, 'selfie_required' => $e->selfie_required];
        $branches = $e->allow_any_branch ? $e->company->branches()->where('is_active', true)->get() : collect([$e->branch])->filter();
        foreach ($branches as $b) {
            if ($b->hasGeofence()) {
                $data['branches'][] = ['id' => $b->id, 'name' => $b->name, 'latitude' => $b->latitude, 'longitude' => $b->longitude, 'radius_m' => $b->geofence_radius_m];
            }
        }
        if ($request->filled(['latitude', 'longitude'])) {
            $r = $geo->check($e, (float) $request->latitude, (float) $request->longitude);
            $data['current'] = ['within' => $r['within'], 'distance_m' => $r['distance_m'], 'branch' => $r['branch']?->name];
        }
        return $this->ok($data);
    }

    public function checkIn(Request $request, AttendanceService $svc)
    {
        $loc = $this->location($request);
        $r = $svc->checkIn($this->employee($request), $loc, $request->file('selfie'), 'mobile', $request->input('device_info'));
        return $this->ok($this->result($r), 'Checked In');
    }

    public function checkOut(Request $request, AttendanceService $svc)
    {
        $loc = $this->location($request);
        $r = $svc->checkOut($this->employee($request), $loc, $request->file('selfie'));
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
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today|after:'.today()->subDays(30)->toDateString(),
            'type' => 'required|in:missing_in,missing_out,both',
            'check_in_time' => 'nullable|required_if:type,missing_in,both|date_format:H:i',
            'check_out_time' => 'nullable|required_if:type,missing_out,both|date_format:H:i',
            'reason' => 'required|string|max:150',
            'remarks' => 'nullable|string|max:500',
            'proof' => 'nullable|file|max:4096|mimes:jpg,jpeg,png,pdf',
        ]);
        $d = Carbon::parse($data['date']);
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
            'distance_m' => $r['fence']['distance_m'],
            'location_name' => $r['fence']['within'] && $r['fence']['branch'] ? 'You are at '.$r['fence']['branch']->name : 'Outside office location',
        ];
    }
}
