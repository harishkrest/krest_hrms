<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceRegularization;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    /** Daily register with filters (PRD §6.5). */
    public function index(Request $request)
    {
        $cid = $this->companyId();
        $date = Carbon::parse($request->input('date', today()->toDateString()));

        $employees = Employee::with(['department', 'branch', 'shift'])
            ->where('company_id', $cid)->active()
            ->when($request->department_id, fn ($q, $v) => $q->where('department_id', $v))
            ->when($request->branch_id, fn ($q, $v) => $q->where('branch_id', $v))
            ->search($request->q)->orderBy('first_name')->get();

        $records = Attendance::with('checkInBranch')->whereDate('date', $date)
            ->whereIn('employee_id', $employees->pluck('id'))->get()->keyBy('employee_id');

        $filter = $request->input('filter');
        $rows = $employees->map(fn ($e) => ['employee' => $e, 'att' => $records->get($e->id)])
            ->filter(function ($r) use ($filter) {
                return match ($filter) {
                    'present' => $r['att']?->check_in_at !== null,
                    'absent' => ! $r['att']?->check_in_at,
                    'late' => ($r['att']?->late_minutes ?? 0) > 0,
                    'outside' => (bool) $r['att']?->outside_geofence,
                    'no_checkout' => $r['att']?->check_in_at && ! $r['att']?->check_out_at,
                    default => true,
                };
            });

        return view('attendance.index', [
            'date' => $date,
            'rows' => $rows,
            'summary' => [
                'total' => $employees->count(),
                'present' => $records->whereNotNull('check_in_at')->count(),
                'late' => $records->where('late_minutes', '>', 0)->count(),
                'outside' => $records->where('outside_geofence', true)->count(),
                'no_checkout' => $records->whereNotNull('check_in_at')->whereNull('check_out_at')->count(),
            ],
            'departments' => Department::where('company_id', $cid)->orderBy('name')->get(),
            'branches' => Branch::where('company_id', $cid)->orderBy('name')->get(),
        ]);
    }

    /** Month grid: P / A / L / H / WO per day per employee, with paid-day totals. */
    public function monthly(Request $request, PayrollService $payroll)
    {
        $cid = $this->companyId();
        $month = Carbon::parse($request->input('month', today()->format('Y-m')).'-01');
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $employees = Employee::with('shift')->where('company_id', $cid)->active()
            ->when($request->department_id, fn ($q, $v) => $q->where('department_id', $v))
            ->orderBy('employee_code')->get();

        $grid = $employees->map(function ($e) use ($payroll, $start, $end) {
            [$paid, $map] = $payroll->paidDays($e, $start, $end);
            return ['employee' => $e, 'paid' => $paid, 'days' => $map];
        });

        return view('attendance.monthly', [
            'month' => $month, 'start' => $start, 'end' => $end, 'grid' => $grid,
            'departments' => Department::where('company_id', $cid)->orderBy('name')->get(),
        ]);
    }

    /** HR manual punch / correction with audit trail. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|tenant_exists:employees',
            'date' => 'required|date|before_or_equal:today',
            'check_in_at' => 'nullable|date_format:H:i',
            'check_out_at' => 'nullable|date_format:H:i',
            'status' => 'nullable|in:present,half_day,absent,on_duty,wfh',
            'remarks' => 'required|string|max:255',
        ]);

        $att = Attendance::firstOrNew(['employee_id' => $data['employee_id'], 'date' => $data['date']]);
        $original = $att->exists ? $att->only(['check_in_at', 'check_out_at', 'status']) : null;
        $d = Carbon::parse($data['date']);
        $att->shift_id ??= Employee::find($data['employee_id'])->shift_id;
        $att->check_in_at = $data['check_in_at'] ? $d->copy()->setTimeFromTimeString($data['check_in_at']) : $att->check_in_at;
        $att->check_out_at = $data['check_out_at'] ? $d->copy()->setTimeFromTimeString($data['check_out_at']) : $att->check_out_at;
        $att->source = 'manual';
        $att->is_regularised = true;
        $att->remarks = $data['remarks'].($original ? ' | was: '.json_encode($original) : '');
        $att->recalculate();
        if ($data['status'] ?? null) $att->status = $data['status'];
        $att->save();

        return back()->with('success', 'Attendance saved.');
    }

    /** Approve overtime so it is paid through the OT component (when the policy requires approval). */
    public function approveOvertime(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);
        $n = Attendance::whereIn('id', $data['ids'])->where('overtime_minutes', '>', 0)->update(['overtime_approved' => true]);
        return back()->with('success', "{$n} overtime record(s) approved.");
    }

    public function regularizations(Request $request)
    {
        return view('attendance.regularizations', [
            'items' => AttendanceRegularization::with(['employee', 'approvals'])
                ->whereHas('employee', fn ($q) => $q->where('company_id', $this->companyId()))
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(25)->withQueryString(),
        ]);
    }
}
