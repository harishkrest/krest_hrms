<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\LeaveService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LeaveApplicationController extends Controller
{
    public function index(Request $request)
    {
        $cid = $this->companyId();
        return view('leave.index', [
            'applications' => LeaveApplication::with(['employee.department', 'leaveType', 'approvals'])
                ->whereHas('employee', fn ($q) => $q->where('company_id', $cid)
                    ->when($request->department_id, fn ($w, $v) => $w->where('department_id', $v)))
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->leave_type_id, fn ($q, $v) => $q->where('leave_type_id', $v))
                ->latest()->paginate(25)->withQueryString(),
            'types' => LeaveType::where('company_id', $cid)->get(),
            'departments' => Department::where('company_id', $cid)->orderBy('name')->get(),
            'employees' => Employee::where('company_id', $cid)->active()->orderBy('first_name')->get(),
        ]);
    }

    /** HR applies on behalf of an employee (goes through the same workflow). */
    public function store(Request $request, LeaveService $service)
    {
        $data = $request->validate([
            'employee_id' => 'required|tenant_exists:employees',
            'leave_type_id' => 'required|tenant_exists:leave_types',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
            'is_half_day' => 'nullable|boolean',
            'reason' => 'required|string|max:500',
        ]);
        $service->apply(Employee::findOrFail($data['employee_id']), $data);
        return back()->with('success', 'Leave applied and sent for approval.');
    }

    public function cancel(LeaveApplication $leaveApplication, LeaveService $service)
    {
        $service->cancel($leaveApplication);
        return back()->with('success', 'Leave cancelled.');
    }

    /** Team leave calendar for a month. */
    public function calendar(Request $request)
    {
        $month = Carbon::parse($request->input('month', today()->format('Y-m')).'-01');
        $events = LeaveApplication::with(['employee', 'leaveType'])->whereIn('status', ['approved', 'pending'])
            ->whereHas('employee', fn ($q) => $q->where('company_id', $this->companyId()))
            ->whereDate('from_date', '<=', $month->copy()->endOfMonth())
            ->whereDate('to_date', '>=', $month->copy()->startOfMonth())->get();
        return view('leave.calendar', compact('month', 'events'));
    }

    public function balances(Request $request, LeaveService $service)
    {
        $cid = $this->companyId();
        $types = LeaveType::where('company_id', $cid)->where('is_active', true)->get();
        $employees = Employee::with('department')->where('company_id', $cid)->active()->search($request->q)->orderBy('employee_code')->paginate(25)->withQueryString();
        $data = $employees->getCollection()->map(fn ($e) => [
            'employee' => $e,
            'balances' => collect($service->summary($e))->keyBy('id'),
        ]);
        return view('leave.balances', compact('types', 'employees', 'data'));
    }

    public function adjust(Request $request, LeaveService $service)
    {
        $data = $request->validate([
            'employee_id' => 'required|tenant_exists:employees',
            'leave_type_id' => 'required|tenant_exists:leave_types',
            'adjusted' => 'required|numeric|between:-365,365',
        ]);
        $bal = $service->balance(Employee::find($data['employee_id']), LeaveType::find($data['leave_type_id']));
        $bal->increment('adjusted', $data['adjusted']);
        return back()->with('success', 'Leave balance adjusted.');
    }
}
