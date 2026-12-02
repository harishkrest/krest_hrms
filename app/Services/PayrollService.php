<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Models\Attendance;
use App\Models\AttendancePolicy;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\PayrollInput;
use App\Models\PayrollRun;
use App\Models\Payslip;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Payroll engine (PRD §10.6 / §10.7):
 *  select month → paid days / LOP / late marks / OT → variable inputs → salary
 *  calculator (structure + overrides + statutory + TDS) → review → submit for
 *  approval → approve → lock → payment → reports. Locked runs can be reopened
 *  (before payment) with a reason, which is audited.
 */
class PayrollService
{
    public function __construct(private SalaryCalculator $calc, private ApprovalService $approvals) {}

    public function prepare(int $companyId, int $year, int $month, ?int $branchId, string $paymentMode, string $runType = 'regular'): PayrollRun
    {
        $run = PayrollRun::firstOrCreate(
            ['company_id' => $companyId, 'year' => $year, 'month' => $month, 'branch_id' => $branchId, 'run_type' => $runType],
            ['payment_mode' => $paymentMode, 'status' => 'draft']
        );
        if (! $run->isEditable()) {
            throw new RuntimeException("Payroll for {$run->periodLabel()} is already {$run->status}.");
        }
        $run->update(['payment_mode' => $paymentMode]);

        $runType === 'bonus' ? app(BonusService::class)->calculateRun($run) : $this->calculateRun($run);
        return $run->fresh();
    }

    public function calculateRun(PayrollRun $run): void
    {
        $start = $run->periodStart();
        $end = $run->periodEnd();
        $employees = Employee::with(['branch', 'grade', 'shift', 'designation', 'department'])
            ->when($run->branch_id, fn ($q) => $q->where('branch_id', $run->branch_id))
            ->whereDate('date_of_joining', '<=', $end)
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start))
            ->get();

        DB::transaction(function () use ($run, $employees) {
            $keep = [];
            foreach ($employees as $e) {
                $existing = Payslip::where(['payroll_run_id' => $run->id, 'employee_id' => $e->id])->first();
                $slip = $this->calculateEmployee($run, $e, $existing?->other_earnings ?? 0, $existing?->other_deductions ?? 0, $existing?->is_on_hold ?? false);
                if ($slip) $keep[] = $slip->id;
            }
            Payslip::where('payroll_run_id', $run->id)->whereNotIn('id', $keep)->delete();
            $this->refreshTotals($run);
        });
    }

    public function calculateEmployee(PayrollRun $run, Employee $e, float $otherEarnings = 0, float $otherDeductions = 0, bool $onHold = false): ?Payslip
    {
        $start = $run->periodStart();
        $end = $run->periodEnd();
        $salary = $e->salaryOn($end);
        if (! $salary || ! $salary->structure) return null;

        $monthDays = $start->daysInMonth;
        [$paidDays, , $stats] = $this->paidDays($e, $start, $end);
        $inputs = PayrollInput::where('employee_id', $e->id)->where('year', $run->year)->where('month', $run->month)
            ->where(fn ($q) => $q->whereNull('payroll_run_id')->orWhere('payroll_run_id', $run->id))->get();

        $items = $this->calc->effectiveItems($salary->structure, $salary);
        $r = $this->calc->compute($e, $salary->monthly_gross, $salary->annual_ctc, $items, [
            'month_days' => $monthDays, 'paid_days' => $paidDays, 'year' => $run->year, 'month' => $run->month,
            'ot_hours' => $stats['ot_hours'], 'late_marks' => $stats['late_marks'],
            'inputs' => $inputs->map(fn ($i) => $i->only(['code', 'name', 'type', 'amount', 'is_taxable']))->all(),
            'other_earnings' => $otherEarnings, 'other_deductions' => $otherDeductions,
        ], $salary->pf_on_actual_wages);

        $slip = Payslip::updateOrCreate(
            ['payroll_run_id' => $run->id, 'employee_id' => $e->id],
            [
                'company_id' => $run->company_id,
                'month_days' => $monthDays, 'paid_days' => $paidDays, 'lop_days' => max(0, $monthDays - $paidDays),
                'ot_hours' => $stats['ot_hours'], 'late_marks' => $stats['late_marks'],
                'monthly_gross' => $salary->monthly_gross, 'gross_earnings' => $r['gross'], 'taxable_earnings' => $r['taxable'],
                'tds' => collect($r['lines'])->where('code', 'TDS')->sum('amount'),
                'total_deductions' => $r['deductions'], 'net_pay' => $r['net'], 'employer_contribution' => $r['employer'],
                'other_earnings' => $otherEarnings, 'other_deductions' => $otherDeductions, 'is_on_hold' => $onHold,
                'snapshot' => [
                    'name' => $e->full_name, 'code' => $e->employee_code, 'designation' => $e->designation?->name,
                    'department' => $e->department?->name, 'grade' => $e->grade?->code, 'branch' => $e->branch?->name,
                    'state' => $e->branch?->state, 'date_of_joining' => $e->date_of_joining?->format('d M Y'),
                    'pan' => $e->maskedPan(), 'uan' => $e->uan, 'esic' => $e->esic_number,
                    'bank' => $e->bank_name, 'account' => $e->maskedAccount(), 'ifsc' => $e->bank_ifsc,
                    'structure' => $salary->structure->name, 'annual_ctc' => $salary->annual_ctc,
                    'wages' => $r['wages'], 'tds' => $r['tds'],
                ],
            ]
        );
        $slip->items()->delete();
        $slip->items()->createMany(collect($r['lines'])->map(fn ($l) => collect($l)->only(['code', 'name', 'type', 'full_amount', 'amount', 'sort_order'])->all())->all());
        return $slip;
    }

    /**
     * Paid days (PRD §10.6 steps 3-5) + late-mark deduction from the attendance policy.
     *
     * @return array{0: float, 1: array<string,string>, 2: array{late_marks:int, ot_hours:float, late_deduction:float}}
     */
    public function paidDays(Employee $e, Carbon $start, Carbon $end): array
    {
        $att = Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($a) => $a->date->toDateString());
        $leaves = LeaveApplication::with('leaveType')->where('employee_id', $e->id)->where('status', 'approved')
            ->whereDate('from_date', '<=', $end)->whereDate('to_date', '>=', $start)->get();
        $holidays = Holiday::where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $e->branch_id))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->where('is_optional', false)
            ->pluck('date')->map(fn ($d) => $d->toDateString())->all();
        $policy = AttendancePolicy::where('company_id', $e->company_id)->first();

        $paid = 0.0;
        $map = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $key = $day->toDateString();
            if ($day->lt($e->date_of_joining) || ($e->exit_date && $day->gt($e->exit_date))) { $map[$key] = 'not_employed'; continue; }
            if ($day->gt(today())) { $paid += 1; $map[$key] = 'future'; continue; }

            $a = $att->get($key);
            $dayLeaves = $leaves->filter(fn ($l) => $day->betweenIncluded($l->from_date, $l->to_date));
            $paidLeave = $dayLeaves->filter(fn ($l) => $l->leaveType->is_paid)->sum(fn ($l) => $l->is_half_day ? 0.5 : 1.0);
            $anyLeave = $dayLeaves->sum(fn ($l) => $l->is_half_day ? 0.5 : 1.0);

            if ($a && in_array($a->status, ['present', 'on_duty', 'wfh'], true)) {
                $paid += 1; $map[$key] = $a->status;
            } elseif ($a && $a->status === 'half_day') {
                $paid += min(1, 0.5 + min(0.5, $paidLeave)); $map[$key] = 'half_day';
            } elseif ($anyLeave > 0) {
                $paid += min(1, $paidLeave); $map[$key] = $paidLeave > 0 ? 'leave' : 'lwp';
            } elseif (in_array($key, $holidays, true)) {
                $paid += 1; $map[$key] = 'holiday';
            } elseif ($e->shift && $e->shift->isWeeklyOff($day)) {
                $paid += 1; $map[$key] = 'weekly_off';
            } else {
                $map[$key] = 'absent';
            }
        }

        $lateMarks = $att->where('late_minutes', '>', 0)->count();
        $earlyMarks = $att->where('early_minutes', '>', 0)->count();
        $lateDeduction = 0.0;
        if ($policy?->late_marks_per_half_day) $lateDeduction += intdiv($lateMarks, $policy->late_marks_per_half_day) * 0.5;
        if ($policy?->early_marks_per_half_day) $lateDeduction += intdiv($earlyMarks, $policy->early_marks_per_half_day) * 0.5;
        $paid = max(0, $paid - $lateDeduction);

        $otMinutes = $att->filter(fn ($a) => ! $policy?->overtime_requires_approval || $a->overtime_approved)->sum('overtime_minutes');

        return [$paid, $map, ['late_marks' => $lateMarks, 'ot_hours' => round($otMinutes / 60, 2), 'late_deduction' => $lateDeduction]];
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

    /** Step: send the reviewed payroll for approval (approval_workflows module "payroll"). */
    public function submit(PayrollRun $run): void
    {
        if (! $run->isEditable()) throw new RuntimeException('Only draft / reviewed payroll can be submitted.');
        if ($run->employee_count === 0) throw new RuntimeException('Payroll has no employees.');
        $run->update(['status' => 'submitted']);
        $this->approvals->start($run, $run->company_id);
    }

    /** Lock after approval: payslips become visible; inputs are consumed. */
    public function lock(PayrollRun $run, int $userId): void
    {
        if ($run->status !== 'approved') throw new RuntimeException('Payroll must be approved before it is locked.');
        DB::transaction(function () use ($run, $userId) {
            $run->update(['status' => 'locked', 'processed_by' => $userId, 'processed_at' => now(), 'locked_by' => $userId, 'locked_at' => now()]);
            Payslip::where('payroll_run_id', $run->id)->update(['payment_status' => DB::raw("CASE WHEN is_on_hold = 1 THEN 'on_hold' ELSE 'processed' END")]);
            $ids = Payslip::where('payroll_run_id', $run->id)->pluck('employee_id');
            PayrollInput::whereIn('employee_id', $ids)->where('year', $run->year)->where('month', $run->month)->whereNull('payroll_run_id')
                ->update(['payroll_run_id' => $run->id]);
        });
    }

    /** Reopen a locked / approved run that has not been paid (audited). */
    public function reopen(PayrollRun $run, string $reason): void
    {
        if (! in_array($run->status, ['submitted', 'approved', 'locked'], true)) throw new RuntimeException('Nothing to reopen.');
        if ($run->payment_date) throw new RuntimeException('Payroll has been paid; post corrections in next month (arrears / recovery).');
        DB::transaction(function () use ($run, $reason) {
            $this->approvals->cancel($run);
            PayrollInput::where('payroll_run_id', $run->id)->update(['payroll_run_id' => null]);
            Payslip::where('payroll_run_id', $run->id)->update(['payment_status' => 'pending']);
            $run->update(['status' => 'draft', 'reopen_reason' => $reason, 'reopen_count' => $run->reopen_count + 1, 'locked_at' => null, 'approved_at' => null]);
        });
    }

    /** Record bank payment (whole run). Held salaries stay unpaid until released. */
    public function markPaid(PayrollRun $run, string $date, ?string $ref): void
    {
        if ($run->status !== 'locked') throw new RuntimeException('Lock the payroll before recording payment.');
        $run->update(['payment_date' => $date, 'payment_ref' => $ref, 'status' => 'locked']);
        Payslip::where('payroll_run_id', $run->id)->where('is_on_hold', false)->update(['payment_status' => 'paid', 'paid_on' => $date, 'payment_ref' => $ref]);
    }

    public function releaseHold(Payslip $slip, string $date, ?string $ref): void
    {
        $slip->update(['is_on_hold' => false, 'payment_status' => 'paid', 'paid_on' => $date, 'payment_ref' => $ref]);
    }

    /** Bank transfer file (generic CSV - map columns to your bank's upload format). */
    public function bankFileRows(PayrollRun $run): array
    {
        $rows = [['Employee Code', 'Employee Name', 'Bank', 'Account Number', 'IFSC', 'Net Pay', 'Narration']];
        foreach ($run->payslips()->with('employee')->where('is_on_hold', false)->where('net_pay', '>', 0)->get() as $s) {
            $rows[] = [$s->employee->employee_code, $s->employee->full_name, $s->employee->bank_name, $s->employee->bank_account_number,
                $s->employee->bank_ifsc, number_format($s->net_pay, 2, '.', ''), 'Salary '.$run->periodLabel()];
        }
        return $rows;
    }
}
