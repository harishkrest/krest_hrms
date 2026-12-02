<?php

namespace App\Http\Controllers\Api;

use App\Models\Payslip;
use Illuminate\Http\Request;

/** Only payslips of locked payroll runs are visible to employees. */
class PayslipController extends ApiController
{
    public function index(Request $request)
    {
        $rows = Payslip::with('run')->where('employee_id', $this->employee($request)->id)
            ->whereHas('run', fn ($q) => $q->where('status', 'locked'))
            ->get()->sortByDesc(fn ($p) => $p->run->year * 100 + $p->run->month)->values();
        return $this->ok($rows->map(fn ($p) => $p->toApiArray()));
    }

    public function show(Request $request, Payslip $payslip)
    {
        abort_unless($payslip->employee_id == $this->employee($request)->id && $payslip->run->status === 'locked', 404);
        $payslip->load('items');
        return $this->ok($payslip->toApiArray(true));
    }
}
