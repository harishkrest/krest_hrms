<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryComponent;
use App\Models\PayrollInput;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryRevision;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Salary revisions (PRD §10.5): individual, bulk / grade-wise, future- and
 * back-dated, with approval and automatic arrears for months already locked.
 */
class SalaryRevisionService
{
    public function __construct(private ApprovalService $approvals) {}

    public function propose(Employee $e, array $data, ?string $batch = null): SalaryRevision
    {
        $current = $e->salaryOn(today()->max(Carbon::parse($data['effective_from'])));
        $structureId = $data['salary_structure_id'] ?? $current?->salary_structure_id;
        if (! $structureId) throw ValidationException::withMessages(['salary_structure_id' => "{$e->full_name} has no salary structure."]);

        $grade = $e->grade;
        $ctc = (float) ($data['annual_ctc'] ?? $data['monthly_gross'] * 12);
        if ($grade && ! $grade->allowsCtc($ctc)) {
            throw ValidationException::withMessages(['annual_ctc' => sprintf('%s: CTC ₹%s is outside grade %s band.', $e->full_name, number_format($ctc), $grade->code)]);
        }

        $rev = SalaryRevision::create([
            'employee_id' => $e->id, 'from_salary_id' => $current?->id, 'salary_structure_id' => $structureId,
            'old_monthly_gross' => $current?->monthly_gross ?? 0, 'new_monthly_gross' => $data['monthly_gross'], 'new_annual_ctc' => $ctc,
            'effective_from' => $data['effective_from'], 'revision_type' => $data['revision_type'] ?? 'increment',
            'batch' => $batch, 'reason' => $data['reason'] ?? null, 'status' => 'pending', 'created_by' => auth()->id(),
        ]);
        $this->approvals->start($rev, $e->company_id);
        return $rev->fresh();
    }

    /**
     * Grade / department wise increment for many employees.
     *
     * @return array{batch: string, count: int}
     */
    public function bulk(array $filter, string $mode, float $value, string $effective, string $type, ?string $reason): array
    {
        $batch = 'BR'.now()->format('ymdHi').Str::upper(Str::random(3));
        $employees = Employee::active()
            ->when($filter['grade_id'] ?? null, fn ($q, $v) => $q->where('grade_id', $v))
            ->when($filter['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filter['designation_id'] ?? null, fn ($q, $v) => $q->where('designation_id', $v))
            ->when($filter['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))->get();

        $n = 0;
        DB::transaction(function () use ($employees, $mode, $value, $effective, $type, $reason, $batch, &$n) {
            foreach ($employees as $e) {
                $cur = $e->salaryOn($effective) ?? $e->salaries()->first();
                if (! $cur) continue;
                $gross = $mode === 'percent' ? round($cur->monthly_gross * (1 + $value / 100)) : round($cur->monthly_gross + $value);
                $ctc = round($cur->annual_ctc * ($gross / max(1, $cur->monthly_gross)));
                $this->propose($e, ['monthly_gross' => $gross, 'annual_ctc' => $ctc, 'effective_from' => $effective,
                    'revision_type' => $type, 'reason' => $reason, 'salary_structure_id' => $cur->salary_structure_id], $batch);
                $n++;
            }
        });
        return ['batch' => $batch, 'count' => $n];
    }

    /** On final approval: new effective-dated salary + arrears for locked months. */
    public function apply(SalaryRevision $rev): void
    {
        DB::transaction(function () use ($rev) {
            $old = $rev->from_salary_id ? EmployeeSalary::find($rev->from_salary_id) : null;
            $new = EmployeeSalary::create([
                'employee_id' => $rev->employee_id, 'salary_structure_id' => $rev->salary_structure_id,
                'annual_ctc' => $rev->new_annual_ctc, 'monthly_gross' => $rev->new_monthly_gross,
                'effective_from' => $rev->effective_from, 'revision_type' => $rev->revision_type === 'bulk' ? 'increment' : $rev->revision_type,
                'remarks' => $rev->reason, 'status' => 'approved', 'created_by' => $rev->created_by,
                'pf_on_actual_wages' => $old?->pf_on_actual_wages ?? false, 'is_customised' => $old?->is_customised ?? false,
            ]);
            // carry the employee's customised components forward when the structure is unchanged
            if ($old && (int) $old->salary_structure_id === (int) $rev->salary_structure_id) {
                foreach ($old->components as $c) {
                    EmployeeSalaryComponent::create(collect($c->getAttributes())->except(['id', 'employee_salary_id'])->all() + ['employee_salary_id' => $new->id]);
                }
            }

            $arrears = $this->arrears($rev);
            $rev->update(['employee_salary_id' => $new->id, 'arrears_amount' => $arrears['amount']]);
            if ($arrears['amount'] > 0) {
                PayrollInput::create([
                    'employee_id' => $rev->employee_id, 'year' => $arrears['year'], 'month' => $arrears['month'],
                    'code' => 'ARREARS', 'name' => 'Salary Arrears ('.$arrears['months'].' month(s))', 'type' => 'earning',
                    'amount' => $arrears['amount'], 'is_taxable' => true, 'source' => 'arrear', 'remarks' => 'Revision #'.$rev->id,
                ]);
            }
        });
    }

    /** Difference for every locked month on/after the effective date, paid in the next open month. */
    public function arrears(SalaryRevision $rev): array
    {
        $diff = $rev->new_monthly_gross - $rev->old_monthly_gross;
        $from = $rev->effective_from->copy()->startOfMonth();
        $slips = Payslip::with('run')->where('employee_id', $rev->employee_id)
            ->whereHas('run', fn ($q) => $q->where('status', 'locked')->where('run_type', 'regular'))->get()
            ->filter(fn ($s) => $s->run->periodStart()->gte($from));

        $amount = 0.0;
        foreach ($slips as $s) {
            $ratio = $s->month_days ? $s->paid_days / $s->month_days : 1;
            // mid-month effective date: only the days from the effective date
            if ($s->run->periodStart()->isSameMonth($rev->effective_from) && $rev->effective_from->day > 1) {
                $ratio *= ($s->month_days - $rev->effective_from->day + 1) / max(1, $s->month_days);
            }
            $amount += $diff * $ratio;
        }

        $lastLocked = PayrollRun::where('status', 'locked')->where('run_type', 'regular')->orderByDesc('year')->orderByDesc('month')->first();
        $next = $lastLocked ? $lastLocked->periodStart()->addMonth() : today()->startOfMonth();
        return ['amount' => max(0, round($amount)), 'months' => $slips->count(), 'year' => $next->year, 'month' => $next->month];
    }
}
