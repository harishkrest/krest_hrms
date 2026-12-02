<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Visit;
use App\Services\GateService;
use Illuminate\Http\Request;

/** Security web panel: visitor register, walk-in entry, check-in/out (PRD §7.1-7.3, 7.7). */
class VisitController extends Controller
{
    public function index(Request $request)
    {
        $date = $request->input('date', today()->toDateString());
        return view('gate.visits.index', [
            'visits' => Visit::with(['visitor', 'host.department'])
                ->when($request->status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where(fn ($w) =>
                    $w->whereDate('created_at', $date)->orWhereDate('expected_at', $date)->orWhere('status', 'inside')))
                ->when($request->q, fn ($q, $t) => $q->whereHas('visitor', fn ($v) => $v->where('name', 'like', "%$t%")->orWhere('mobile', 'like', "%$t%")))
                ->latest()->paginate(25)->withQueryString(),
            'date' => $date,
            'stats' => [
                'inside' => Visit::where('status', 'inside')->count(),
                'expected' => Visit::whereIn('status', ['approved', 'pending'])->whereDate('expected_at', today())->count(),
                'today' => Visit::whereDate('checked_in_at', today())->count(),
                'pending' => Visit::where('status', 'pending')->count(),
            ],
            'hosts' => Employee::where('company_id', $this->companyId())->active()->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request, GateService $gate)
    {
        $data = $request->validate(GateService::visitRules());
        $visit = $gate->registerVisit($data + ['company_id' => $this->companyId()], $request->file('photo'), $request->user(), false);
        return redirect()->route('visits.show', $visit)->with('success', 'Visitor registered. Host has been notified.');
    }

    public function show(Visit $visit)
    {
        return view('gate.visits.show', ['visit' => $visit->load(['visitor', 'host.department', 'approvals'])]);
    }

    public function checkIn(Visit $visit, GateService $gate)
    {
        $gate->checkInVisit($visit, auth()->user());
        return back()->with('success', 'Visitor checked in.');
    }

    public function checkOut(Visit $visit, GateService $gate)
    {
        $gate->checkOutVisit($visit);
        return back()->with('success', 'Visitor checked out.');
    }

    /** Emergency evacuation list: everyone currently inside (PRD §7.8 / §25). */
    public function evacuation()
    {
        return view('gate.evacuation', [
            'visitors' => Visit::with(['visitor', 'host'])->where('status', 'inside')->get(),
            'employees' => \App\Models\Attendance::with('employee.department')->whereDate('date', today())
                ->whereNotNull('check_in_at')->whereNull('check_out_at')->get()
                ->reject(fn ($a) => \App\Models\GatePass::where('employee_id', $a->employee_id)->where('status', 'out')->exists()),
        ]);
    }
}
