<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $cid = $this->companyId();
        $today = today()->toDateString();

        $total = Employee::where('company_id', $cid)->active()->count();
        $lastMonthTotal = Employee::where('company_id', $cid)->active()->whereDate('date_of_joining', '<', today()->subMonth())->count();

        $present = Attendance::whereDate('date', $today)->whereNotNull('check_in_at')
            ->whereHas('employee', fn ($q) => $q->where('company_id', $cid))->count();

        $onLeave = LeaveApplication::where('status', 'approved')
            ->whereDate('from_date', '<=', $today)->whereDate('to_date', '>=', $today)
            ->whereHas('employee', fn ($q) => $q->where('company_id', $cid))->count();

        $visitorsToday = Visit::whereDate('checked_in_at', $today)->count();
        $visitorsYesterday = Visit::whereDate('checked_in_at', today()->subDay())->count();
        $absent = max(0, $total - $present - $onLeave);

        $late = Attendance::whereDate('date', $today)->where('late_minutes', '>', 0)->count();
        $outsideFence = Attendance::whereDate('date', $today)->where('outside_geofence', true)->count();
        $notCheckedOut = Attendance::whereDate('date', '<', $today)->whereDate('date', '>=', today()->subDays(7))
            ->whereNotNull('check_in_at')->whereNull('check_out_at')->count();

        $deptWise = Department::where('company_id', $cid)
            ->withCount(['employees' => fn ($q) => $q->active()])
            ->orderByDesc('employees_count')->limit(6)->get(['id', 'name']);

        // Recent activity stream (check-ins, leave, visitors).
        $activities = collect()
            ->concat(Attendance::with('employee')->whereDate('date', $today)->whereNotNull('check_in_at')->latest('check_in_at')->limit(5)->get()
                ->map(fn ($a) => ['icon' => 'person-check', 'color' => 'primary', 'text' => "{$a->employee?->full_name} checked in", 'at' => $a->check_in_at]))
            ->concat(LeaveApplication::with('employee')->latest()->limit(5)->get()
                ->map(fn ($l) => ['icon' => 'calendar-event', 'color' => 'warning', 'text' => "{$l->employee?->full_name} applied for leave", 'at' => $l->created_at]))
            ->concat(Visit::with('visitor')->whereNotNull('checked_in_at')->latest('checked_in_at')->limit(5)->get()
                ->map(fn ($v) => ['icon' => 'person-badge', 'color' => 'info', 'text' => "Visitor {$v->visitor?->name} checked in", 'at' => $v->checked_in_at]))
            ->sortByDesc('at')->take(6)->values();

        // 7-day attendance trend.
        $trend = Attendance::select(DB::raw('DATE(date) as d'), DB::raw('COUNT(*) as c'))
            ->whereDate('date', '>=', today()->subDays(6))->whereNotNull('check_in_at')
            ->groupBy('d')->pluck('c', 'd');
        $trendLabels = [];
        $trendData = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = today()->subDays($i);
            $trendLabels[] = $d->format('D');
            $trendData[] = (int) ($trend[$d->toDateString()] ?? 0);
        }

        return view('dashboard', [
            'stats' => [
                'total' => $total,
                'total_change' => $lastMonthTotal ? round(($total - $lastMonthTotal) / $lastMonthTotal * 100, 1) : 0,
                'present' => $present,
                'present_pct' => $total ? round($present / $total * 100) : 0,
                'on_leave' => $onLeave,
                'on_leave_pct' => $total ? round($onLeave / $total * 100) : 0,
                'absent' => $absent,
                'visitors' => $visitorsToday,
                'visitors_change' => $visitorsYesterday ? round(($visitorsToday - $visitorsYesterday) / $visitorsYesterday * 100) : 0,
                'late' => $late,
                'outside_fence' => $outsideFence,
                'not_checked_out' => $notCheckedOut,
                'pending_approvals' => Approval::pendingFor(auth()->user())->count(),
                'visitors_inside' => Visit::where('status', 'inside')->count(),
            ],
            'deptWise' => $deptWise,
            'activities' => $activities,
            'trendLabels' => $trendLabels,
            'trendData' => $trendData,
        ]);
    }
}
