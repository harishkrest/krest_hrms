<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryComponent;
use App\Models\StatutoryRule;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Payroll engine (PRD §10):
 *   Grade -> Salary Structure -> Attendance -> Leave -> Adjustments -> Statutory -> Net
 *
 * Statutory rates are read from statutory_rules (effective-dated), never hardcoded.
 * Have the seeded rules reviewed by a payroll/compliance professional before go-live.
 */
class PayrollService
{
    public function __construct(private FormulaEvaluator $formula) {}

    /** Step 1: create (or reopen) the run and calculate every eligible employee. */
    public function prepare(int $companyId, int $year, int $month, ?int $branchId, string $paymentMode): PayrollRun
    {
        $run = PayrollRun::firstOrCreate(
            ['company_id' => $companyId, 'year' => $year, 'month' => $month, 'branch_id' => $branchId],
            ['payment_mode' => $paymentMode, 'status' => 'draft']
        );

        if (! $run->isEditable()) {
            throw new RuntimeException("Payroll for {$run->periodLabel()} is already {$run->status}.");
        }
        $run->update(['payment_mode' => $paymentMode]);

        $this->calculateRun($run);
        return $run->fresh();
    }

    public function calculateRun(PayrollRun $run): void
    {
        $start = $run->periodStart();
        $end = $run->periodEnd();

        $employees = Employee::with(['branch', 'grade', 'shift', 'designation', 'department'])
            ->where('company_id', $run->company_id)
            ->when($run->branch_id, fn ($q) => $q->where('branch_id', $run->branch_id))
            ->whereDate('date_of_joining', '<=', $end)
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start))
            ->get();

        DB::transaction(function () use ($run, $employees) {
            $keep = [];
            foreach ($employees as $e) {
                $existing = Payslip::where(['payroll_run_id' => $run->id, 'employee_id' => $e->id])->first();
                $slip = $this->calculateEmployee(
                    $run, $e,
                    $existing?->other_earnings ?? 0,
                    $existing?->other_deductions ?? 0,
                    $existing?->is_on_hold ?? false
                );
                if ($slip) $keep[] = $slip->id;
            }
            // Employees no longer eligible (e.g. salary removed) drop out of a draft run.
            Payslip::where('payroll_run_id', $run->id)->whereNotIn('id', $keep)->delete();
            $this->refreshTotals($run);
        });
    }

    /** Recalculate a single employee after the review step changed adjustments. */
    public function calculateEmployee(PayrollRun $run, Employee $e, float $otherEarnings = 0, float $otherDeductions = 0, bool $onHold = false): ?Payslip
    {
        $start = $run->periodStart();
        $end = $run->periodEnd();
        $salary = $e->salaryOn($end);
        if (! $salary || ! $salary->structure) {
            return null;
        }

        $monthDays = $start->daysInMonth;
        [$paidDays] = $this->paidDays($e, $start, $end);
        $lopDays = max(0, $monthDays - $paidDays);
        $ratio = $monthDays > 0 ? $paidDays / $monthDays : 0;

        $vars = [
            'GROSS' => $salary->monthly_gross,
            'CTC' => $salary->annual_ctc,
            'MONTH_DAYS' => $monthDays,
            'PAID_DAYS' => $paidDays,
        ];

        $items = collect();
        $structureItems = $salary->structure->items()->with('component')->get()
            ->filter(fn ($i) => $i->component && $i->component->is_active && ! $i->component->is_statutory);

        // --- 1. Earnings: full-month amounts in structure order, balance items last.
        $earnings = $structureItems->filter(fn ($i) => $i->component->type === 'earning');
        $ordered = $earnings->reject(fn ($i) => $i->calc_type === 'balance')
            ->concat($earnings->filter(fn ($i) => $i->calc_type === 'balance'));

        $fullEarnings = 0.0;
        foreach ($ordered as $it) {
            $full = $it->calc_type === 'balance'
                ? max(0, $salary->monthly_gross - $fullEarnings)
                : $this->amountFor($it, $vars);
            $full = $this->clamp($full, $it->min_amount, $it->max_amount);
            $vars[strtoupper($it->component->code)] = $full;
            $fullEarnings += $full;

            $amount = $it->component->is_prorata ? round($full * $ratio, 2) : $full;
            $items->push($this->line($it->component, $full, $amount, 'earning'));
        }

        if ($otherEarnings > 0) {
            $items->push(['code' => 'OTH_EARN', 'name' => 'Other Earnings', 'type' => 'earning',
                'full_amount' => $otherEarnings, 'amount' => round($otherEarnings, 2), 'sort_order' => 900,
                'pf' => false, 'esi' => true]);
        }

        $gross = round($items->where('type', 'earning')->sum('amount'), 2);

        // --- 2. Non-statutory structure deductions (canteen, transport ...).
        foreach ($structureItems->filter(fn ($i) => $i->component->type === 'deduction') as $it) {
            $full = $this->clamp($this->amountFor($it, $vars + ['EARNED_GROSS' => $gross]), $it->min_amount, $it->max_amount);
            $amount = $it->component->is_prorata ? round($full * $ratio, 2) : $full;
            $items->push($this->line($it->component, $full, $amount, 'deduction'));
        }

        // --- 3. Statutory deductions and employer contributions.
        foreach ($this->statutory($e, $run, $items, $salary->monthly_gross, $gross) as $line) {
            $items->push($line);
        }

        if ($otherDeductions > 0) {
            $items->push(['code' => 'OTH_DED', 'name' => 'Other Deductions', 'type' => 'deduction',
                'full_amount' => $otherDeductions, 'amount' => round($otherDeductions, 2), 'sort_order' => 990]);
        }

        $deductions = round($items->where('type', 'deduction')->sum('amount'), 2);
        $employer = round($items->where('type', 'employer')->sum('amount'), 2);
        $net = max(0, round($gross - $deductions));

        $slip = Payslip::updateOrCreate(
            ['payroll_run_id' => $run->id, 'employee_id' => $e->id],
            [
                'month_days' => $monthDays, 'paid_days' => $paidDays, 'lop_days' => $lopDays,
                'monthly_gross' => $salary->monthly_gross, 'gross_earnings' => $gross,
                'total_deductions' => $deductions, 'net_pay' => $net, 'employer_contribution' => $employer,
                'other_earnings' => $otherEarnings, 'other_deductions' => $otherDeductions,
                'is_on_hold' => $onHold,
                'snapshot' => [
                    'name' => $e->full_name, 'code' => $e->employee_code,
                    'designation' => $e->designation?->name, 'department' => $e->department?->name,
                    'grade' => $e->grade?->code, 'branch' => $e->branch?->name,
                    'date_of_joining' => $e->date_of_joining?->format('d M Y'),
                    'pan' => $e->maskedPan(), 'uan' => $e->uan, 'esic' => $e->esic_number,
                    'bank' => $e->bank_name, 'account' => $e->maskedAccount(), 'ifsc' => $e->bank_ifsc,
                    'structure' => $salary->structure->name, 'annual_ctc' => $salary->annual_ctc,
                ],
            ]
        );

        $slip->items()->delete();
        $slip->items()->createMany($items->map(fn ($i) => collect($i)->only(['code', 'name', 'type', 'full_amount', 'amount', 'sort_order'])->all())->all());

        return $slip;
    }

    /**
     * Paid days for the period (PRD §10.6 steps 3-5). Days before joining or
     * after exit are LOP. Future days in the current month are treated as paid
     * (payroll is normally processed after the attendance cut-off).
     *
     * @return array{0: float, 1: array<string,string>} [paidDays, per-day status]
     */
    public function paidDays(Employee $e, Carbon $start, Carbon $end): array
    {
        $att = Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($a) => $a->date->toDateString());

        $leaves = LeaveApplication::with('leaveType')->where('employee_id', $e->id)->where('status', 'approved')
            ->whereDate('from_date', '<=', $end)->whereDate('to_date', '>=', $start)->get();

        $holidays = Holiday::where('company_id', $e->company_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $e->branch_id))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where('is_optional', false)
            ->pluck('date')->map(fn ($d) => $d->toDateString())->all();

        $paid = 0.0;
        $map = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $key = $day->toDateString();

            if ($day->lt($e->date_of_joining) || ($e->exit_date && $day->gt($e->exit_date))) {
                $map[$key] = 'not_employed';
                continue;
            }
            if ($day->gt(today())) {
                $paid += 1; $map[$key] = 'future';
                continue;
            }

            $a = $att->get($key);
            $leave = $leaves->first(fn ($l) => $day->betweenIncluded($l->from_date, $l->to_date));
            $leavePaid = $leave && $leave->leaveType->is_paid;

            if ($a && in_array($a->status, ['present', 'on_duty', 'wfh'], true)) {
                $paid += 1; $map[$key] = $a->status;
            } elseif ($a && $a->status === 'half_day') {
                $paid += $leave && $leave->is_half_day && $leavePaid ? 1 : 0.5;
                $map[$key] = 'half_day';
            } elseif ($leave) {
                $value = $leave->is_half_day ? 0.5 : 1.0;
                $paid += $leavePaid ? $value : 0;
                $map[$key] = $leavePaid ? 'leave' : 'lwp';
            } elseif (in_array($key, $holidays, true)) {
                $paid += 1; $map[$key] = 'holiday';
            } elseif ($e->shift && $e->shift->isWeeklyOff($day)) {
                $paid += 1; $map[$key] = 'weekly_off';
            } else {
                $map[$key] = 'absent';
            }
        }

        return [$paid, $map];
    }

    private function amountFor($item, array $vars): float
    {
        return match ($item->calc_type) {
            'fixed' => (float) $item->amount,
            'percent_of_gross' => round($vars['GROSS'] * $item->amount / 100, 2),
            'formula' => round($this->formula->evaluate((string) $item->formula, $vars, false), 2),
            default => 0.0,
        };
    }

    private function clamp(float $v, ?float $min, ?float $max): float
    {
        if ($min !== null && $v < $min) $v = $min;
        if ($max !== null && $max > 0 && $v > $max) $v = $max;
        return round($v, 2);
    }

    private function line(SalaryComponent $c, float $full, float $amount, string $type): array
    {
        return [
            'code' => $c->code, 'name' => $c->name, 'type' => $type,
            'full_amount' => $full, 'amount' => $amount, 'sort_order' => $c->sort_order,
            'pf' => $c->pf_applicable, 'esi' => $c->esi_applicable,
        ];
    }

    /** PF, ESI, PT driven by statutory_rules.config. */
    private function statutory(Employee $e, PayrollRun $run, Collection $items, float $monthlyGross, float $earnedGross): array
    {
        $date = $run->periodEnd()->toDateString();
        $lines = [];
        $earnings = $items->where('type', 'earning');

        // ---- Provident Fund
        if ($e->pf_applicable && ($pf = StatutoryRule::inForce($run->company_id, 'PF', $date))) {
            $c = $pf->config;
            $wages = $earnings->where('pf', true)->sum('amount');
            $base = ! empty($c['restrict_to_ceiling']) ? min($wages, (float) $c['wage_ceiling']) : $wages;
            $emp = round($base * (float) $c['employee_rate'] / 100);
            $er = round($base * (float) $c['employer_rate'] / 100);
            if ($emp > 0) {
                $lines[] = ['code' => 'PF', 'name' => 'Provident Fund', 'type' => 'deduction', 'full_amount' => $emp, 'amount' => $emp, 'sort_order' => 500];
                $lines[] = ['code' => 'PF_ER', 'name' => 'Employer PF', 'type' => 'employer', 'full_amount' => $er, 'amount' => $er, 'sort_order' => 800];
            }
        }

        // ---- ESI (eligibility on full monthly gross, contribution on earned wages)
        if ($e->esi_applicable && ($esi = StatutoryRule::inForce($run->company_id, 'ESI', $date))) {
            $c = $esi->config;
            if ($monthlyGross <= (float) $c['gross_limit']) {
                $wages = $earnings->where('esi', true)->sum('amount');
                $emp = ceil($wages * (float) $c['employee_rate'] / 100);
                $er = ceil($wages * (float) $c['employer_rate'] / 100);
                if ($emp > 0) {
                    $lines[] = ['code' => 'ESI', 'name' => 'ESI', 'type' => 'deduction', 'full_amount' => $emp, 'amount' => $emp, 'sort_order' => 510];
                    $lines[] = ['code' => 'ESI_ER', 'name' => 'Employer ESI', 'type' => 'employer', 'full_amount' => $er, 'amount' => $er, 'sort_order' => 810];
                }
            }
        }

        // ---- Professional Tax (state slabs, optional month override e.g. February)
        $state = $e->branch?->state;
        if ($e->pt_applicable && $state && ($e->branch?->pt_applicable ?? true)
            && ($pt = StatutoryRule::inForce($run->company_id, 'PT', $date, $state))) {
            $c = $pt->config;
            $amount = 0;
            foreach ($c['slabs'] ?? [] as $slab) {
                $min = (float) ($slab['min'] ?? 0);
                $max = isset($slab['max']) && $slab['max'] !== null ? (float) $slab['max'] : PHP_FLOAT_MAX;
                if ($earnedGross >= $min && $earnedGross <= $max) {
                    $amount = (float) $slab['amount'];
                    $override = $slab['month_amounts'][(string) $run->month] ?? null;
                    if ($override !== null) $amount = (float) $override;
                    break;
                }
            }
            if ($amount > 0) {
                $lines[] = ['code' => 'PT', 'name' => 'Professional Tax', 'type' => 'deduction', 'full_amount' => $amount, 'amount' => $amount, 'sort_order' => 520];
            }
        }

        return $lines;
    }

    public function refreshTotals(PayrollRun $run): void
    {
        $q = Payslip::where('payroll_run_id', $run->id);
        $run->update([
            'employee_count' => (clone $q)->count(),
            'total_gross' => (clone $q)->sum('gross_earnings'),
            'total_deductions' => (clone $q)->sum('total_deductions'),
            'total_net' => (clone $q)->sum('net_pay'),
            'total_employer_cost' => (clone $q)->sum(DB::raw('gross_earnings + employer_contribution')),
        ]);
    }

    /** Step 3: finalise. Locked runs can no longer be recalculated. */
    public function process(PayrollRun $run, int $userId): void
    {
        if (! $run->isEditable()) {
            throw new RuntimeException('Payroll has already been processed.');
        }
        $run->update([
            'status' => 'locked', 'processed_by' => $userId, 'processed_at' => now(),
            'locked_by' => $userId, 'locked_at' => now(),
        ]);
        Payslip::where('payroll_run_id', $run->id)->where('is_on_hold', false)->update(['payment_status' => 'processed']);
        Payslip::where('payroll_run_id', $run->id)->where('is_on_hold', true)->update(['payment_status' => 'on_hold']);
    }

    /** Bank transfer file (generic CSV - map columns to your bank's upload format). */
    public function bankFileRows(PayrollRun $run): array
    {
        $rows = [['Employee Code', 'Employee Name', 'Bank', 'Account Number', 'IFSC', 'Net Pay', 'Narration']];
        $slips = $run->payslips()->with('employee')->where('is_on_hold', false)->where('net_pay', '>', 0)->get();
        foreach ($slips as $s) {
            $rows[] = [
                $s->employee->employee_code, $s->employee->full_name, $s->employee->bank_name,
                $s->employee->bank_account_number, $s->employee->bank_ifsc,
                number_format($s->net_pay, 2, '.', ''), 'Salary '.$run->periodLabel(),
            ];
        }
        return $rows;
    }
}
