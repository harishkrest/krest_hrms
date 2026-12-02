<?php

namespace App\Http\Controllers\Api;

use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Services\ApprovalService;
use Illuminate\Http\Request;

/** Manager / HR mobile screens (PRD §11.3): Team Overview + Pending Approvals. */
class ManagerController extends ApiController
{
    public function team(Request $request)
    {
        $user = $request->user();
        $me = $user->employee;

        // HR & super admin see the whole company; managers see direct reports.
        $team = Employee::with(['designation', 'department'])->active()
            ->when($user->hasRole('hr_manager', 'super_admin'),
                fn ($q) => $q->where('company_id', $me?->company_id ?? \App\Models\Company::current()->id),
                fn ($q) => $q->where('reporting_manager_id', $me?->id ?? 0))
            ->orderBy('first_name')->get();

        $ids = $team->pluck('id');
        $att = Attendance::whereDate('date', today())->whereIn('employee_id', $ids)->get()->keyBy('employee_id');
        $leave = LeaveApplication::where('status', 'approved')->whereIn('employee_id', $ids)
            ->whereDate('from_date', '<=', today())->whereDate('to_date', '>=', today())->pluck('employee_id')->all();

        $members = $team->map(function ($e) use ($att, $leave) {
            $a = $att->get($e->id);
            $status = $a?->check_in_at ? ($a->late_minutes > 0 ? 'late' : 'present') : (in_array($e->id, $leave) ? 'on_leave' : 'absent');
            return [
                'id' => $e->id, 'name' => $e->full_name, 'employee_code' => $e->employee_code,
                'designation' => $e->designation?->name, 'photo_url' => $e->photo_url,
                'status' => $status, 'check_in_time' => $a?->check_in_at?->format('h:i A'),
                'check_out_time' => $a?->check_out_at?->format('h:i A'),
                'outside_geofence' => (bool) $a?->outside_geofence,
            ];
        })->values();

        $present = $members->whereIn('status', ['present', 'late'])->count();
        return $this->ok([
            'team_members' => $members->count(),
            'present_today' => $present,
            'on_leave' => $members->where('status', 'on_leave')->count(),
            'absent' => $members->where('status', 'absent')->count(),
            'late' => $members->where('status', 'late')->count(),
            'present_percent' => $members->count() ? (int) round($present / $members->count() * 100) : 0,
            'members' => $members,
        ]);
    }

    public function pending(Request $request)
    {
        $rows = Approval::with('approvable')->pendingFor($request->user())
            ->when($request->module, fn ($q, $m) => $q->where('module', $m))
            ->latest()->limit(100)->get()->filter(fn ($a) => $a->approvable !== null);

        return $this->ok([
            'counts' => (object) $rows->countBy('module')->all(),
            'items' => $rows->map->toApiArray()->values(),
        ]);
    }

    public function act(Request $request, Approval $approval, ApprovalService $svc, string $decision)
    {
        $data = $request->validate(['remarks' => 'nullable|string|max:500']);
        $svc->act($approval, $request->user(), $decision === 'approve' ? 'approved' : 'rejected', $data['remarks'] ?? null);
        return $this->ok(null, $decision === 'approve' ? 'Approved' : 'Rejected');
    }
}
