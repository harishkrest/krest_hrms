<?php

namespace App\Http\Controllers\Api;

use App\Models\Employee;
use App\Models\Visit;
use App\Services\GateService;
use Illuminate\Http\Request;

/** Employee side: invite (pre-register) visitors and see own visitors (PRD §7.2). */
class VisitorController extends ApiController
{
    public function index(Request $request)
    {
        $rows = Visit::with(['visitor', 'host'])->where('host_employee_id', $this->employee($request)->id)
            ->latest()->limit(50)->get();
        return $this->ok($rows->map->toApiArray()->values());
    }

    public function invite(Request $request, GateService $gate)
    {
        $e = $this->employee($request);
        $request->merge(['host_employee_id' => $e->id]);
        $rules = GateService::visitRules();
        $rules['expected_at'] = 'required|date|after_or_equal:today';
        $data = $request->validate($rules);
        $visit = $gate->registerVisit($data, $request->file('photo'), $request->user(), true);
        return $this->ok($visit->toApiArray(), 'Invitation created. Share the QR code with your visitor.', 201);
    }

    /** Host lookup for the security app. */
    public function hosts(Request $request)
    {
        $company = $request->user()->employee?->company_id ?? \App\Models\Company::current()->id;
        $rows = Employee::with('department')->where('company_id', $company)->active()->search($request->q)
            ->orderBy('first_name')->limit(30)->get();
        return $this->ok($rows->map(fn ($e) => [
            'id' => $e->id, 'name' => $e->full_name, 'employee_code' => $e->employee_code, 'department' => $e->department?->name,
        ]));
    }
}
