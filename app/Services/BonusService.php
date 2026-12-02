<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StatutoryRule;

/**
 * Annual statutory bonus run (Payment of Bonus Act style, configurable):
 * bonus = rate% × Σ monthly min(BASIC+DA earned, wage ceiling) for the
 * financial year, for employees within the eligibility limit, minus any
 * bonus already paid monthly. Rates from the BONUS statutory rule.
 */
class BonusService
{
    public function calculateRun(PayrollRun $run): void
    {
        $fy = TdsService::financialYear($run->year, $run->month);
        $fyStart = (int) substr($fy, 0, 4);
        // Bonus is computed on the FY that ended before the payout month (e.g. paid in Oct for last FY)
        $calcFyStart = $fyStart - 1;
        $rule = StatutoryRule::inForce($run->company_id, 'BONUS', sprintf('%d-03-31', $calcFyStart + 1));
        if (! $rule) throw new \RuntimeException('No BONUS statutory rule configured.');
        $cfg = $rule->config;

        $slips = Payslip::with(['items', 'run'])->whereHas('run', fn ($q) => $q->where('status', 'locked')->where('run_type', 'regular')
            ->where(fn ($w) => $w->where(fn ($a) => $a->where('year', $calcFyStart)->where('month', '>=', 4))
                ->orWhere(fn ($b) => $b->where('year', $calcFyStart + 1)->where('month', '<=', 3))))->get()->groupBy('employee_id');

        $keep = [];
        foreach ($slips as $employeeId => $rows) {
            $e = Employee::find($employeeId);
            if (! $e) continue;
            if ($rows->max('monthly_gross') > (float) ($cfg['eligibility_limit'] ?? PHP_FLOAT_MAX)) continue;
            if ($rows->sum('paid_days') < (float) ($cfg['min_days_worked'] ?? 30)) continue;

            $base = $rows->sum(fn ($s) => min((float) $s->items->whereIn('code', ['BASIC', 'DA'])->sum('amount'),
                (float) ($cfg['wage_ceiling'] ?? PHP_FLOAT_MAX) * ($s->month_days ? $s->paid_days / $s->month_days : 1)));
            $bonus = round($base * (float) $cfg['rate'] / 100);
            $paid = (float) $rows->sum(fn ($s) => $s->items->where('code', 'BONUS')->sum('amount'));
            $due = max(0, $bonus - $paid);
            if ($due <= 0) continue;

            $slip = Payslip::updateOrCreate(['payroll_run_id' => $run->id, 'employee_id' => $e->id], [
                'company_id' => $run->company_id, 'month_days' => 0, 'paid_days' => $rows->sum('paid_days'), 'lop_days' => 0,
                'monthly_gross' => 0, 'gross_earnings' => $due, 'taxable_earnings' => $due, 'total_deductions' => 0,
                'net_pay' => $due, 'employer_contribution' => 0,
                'snapshot' => ['name' => $e->full_name, 'code' => $e->employee_code, 'designation' => $e->designation?->name,
                    'department' => $e->department?->name, 'bonus_base' => round($base), 'bonus_rate' => $cfg['rate'], 'bonus_fy' => $calcFyStart.'-'.substr((string) ($calcFyStart + 1), 2),
                    'bank' => $e->bank_name, 'account' => $e->maskedAccount(), 'ifsc' => $e->bank_ifsc],
            ]);
            $slip->items()->delete();
            $slip->items()->create(['code' => 'BONUS', 'name' => 'Statutory Bonus FY '.$calcFyStart.'-'.substr((string) ($calcFyStart + 1), 2),
                'type' => 'earning', 'full_amount' => $bonus, 'amount' => $due, 'sort_order' => 110]);
            $keep[] = $slip->id;
        }
        Payslip::where('payroll_run_id', $run->id)->whereNotIn('id', $keep)->delete();
        app(PayrollService::class)->refreshTotals($run);
    }
}
