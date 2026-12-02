<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StatutoryChallan;
use App\Models\TaxDeclaration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Statutory returns from locked payroll (PRD §10.8): PF ECR, ESIC monthly
 * contribution, PT and LWF registers, TDS 24Q quarterly deductee data,
 * Form 16 (Part B computation), bonus and gratuity registers, due dates.
 * File layouts follow the portals' published formats; validate on the
 * portal before filing.
 */
class StatutoryReportService
{
    /** @return Collection<int, Payslip> */
    private function slips(PayrollRun $run): Collection
    {
        return $run->payslips()->with(['employee', 'items'])->get()->sortBy(fn ($s) => $s->employee->employee_code)->values();
    }

    private function amt(Payslip $s, string $code): float
    {
        return (float) $s->items->where('code', $code)->sum('amount');
    }

    /** EPFO ECR 2.0 text: UAN#~#NAME#~#GROSS#~#EPF#~#EPS#~#EDLI#~#EE#~#EPS#~#ER-DIFF#~#NCP#~#REFUND */
    public function pfEcr(PayrollRun $run): array
    {
        $lines = [];
        $tot = ['ee' => 0, 'eps' => 0, 'er' => 0, 'members' => 0];
        foreach ($this->slips($run) as $s) {
            $ee = $this->amt($s, 'EPF');
            if ($ee <= 0) continue;
            $w = $s->snapshot['wages'] ?? [];
            $eps = $this->amt($s, 'EPS_ER');
            $er = $this->amt($s, 'EPF_ER');
            $lines[] = implode('#~#', [
                $s->employee->uan ?: 'UAN-MISSING-'.$s->employee->employee_code, strtoupper($s->employee->full_name),
                round($s->gross_earnings), round($w['pf'] ?? 0), round($w['eps'] ?? 0), round($w['edli'] ?? 0),
                round($ee), round($eps), round($er), (int) round($w['ncp_days'] ?? $s->lop_days), 0,
            ]);
            $tot['ee'] += $ee; $tot['eps'] += $eps; $tot['er'] += $er; $tot['members']++;
        }
        return ['lines' => $lines, 'totals' => $tot];
    }

    /** ESIC monthly contribution upload: IP Number, IP Name, Days, Wages, Reason code, Last working day. */
    public function esi(PayrollRun $run): array
    {
        $rows = [['IP Number', 'IP Name', 'No of Days for which wages paid', 'Total Monthly Wages', 'Reason Code for Zero workings days', 'Last Working Day', 'Employee Contribution', 'Employer Contribution']];
        foreach ($this->slips($run) as $s) {
            $ee = $this->amt($s, 'ESIC');
            if ($ee <= 0) continue;
            $rows[] = [$s->employee->esic_number ?: '', $s->employee->full_name, (int) floor($s->paid_days), round($s->snapshot['wages']['esi'] ?? $s->gross_earnings),
                $s->paid_days == 0 ? 1 : '', $s->employee->exit_date?->format('d/m/Y') ?? '', $ee, $this->amt($s, 'ESI_ER')];
        }
        return $rows;
    }

    /** PT / LWF register by state. */
    public function stateRegister(PayrollRun $run, string $code): array
    {
        $erCode = $code === 'LWF' ? 'LWF_ER' : null;
        $rows = [['State', 'Employee Code', 'Name', 'Gross', 'Employee '.$code, $erCode ? 'Employer '.$code : '']];
        $summary = [];
        foreach ($this->slips($run) as $s) {
            $v = $this->amt($s, $code);
            if ($v <= 0) continue;
            $state = $s->snapshot['state'] ?? $s->employee->branch?->state ?? '-';
            $er = $erCode ? $this->amt($s, $erCode) : 0;
            $rows[] = [$state, $s->employee->employee_code, $s->employee->full_name, $s->gross_earnings, $v, $erCode ? $er : ''];
            $summary[$state]['employees'] = ($summary[$state]['employees'] ?? 0) + 1;
            $summary[$state]['amount'] = ($summary[$state]['amount'] ?? 0) + $v + $er;
        }
        return ['rows' => $rows, 'summary' => $summary];
    }

    /** Form 24Q Annexure-I style deductee rows for a quarter (Q1 Apr-Jun ...). */
    public function tdsQuarter(string $fy, int $quarter): array
    {
        $start = (int) substr($fy, 0, 4);
        $months = [1 => [[$start, 4], [$start, 5], [$start, 6]], 2 => [[$start, 7], [$start, 8], [$start, 9]],
                   3 => [[$start, 10], [$start, 11], [$start, 12]], 4 => [[$start + 1, 1], [$start + 1, 2], [$start + 1, 3]]][$quarter];
        $rows = [['Month', 'Employee Code', 'Name', 'PAN', 'Date of Payment', 'Amount Paid / Credited', 'TDS', 'Regime']];
        $total = 0;
        foreach ($months as [$y, $m]) {
            $slips = Payslip::with(['employee', 'run'])->where('tds', '>', 0)
                ->whereHas('run', fn ($q) => $q->where('status', 'locked')->where('year', $y)->where('month', $m))->get();
            foreach ($slips as $s) {
                $rows[] = [Carbon::create($y, $m, 1)->format('M Y'), $s->employee->employee_code, $s->employee->full_name, $s->employee->pan ?: 'PANNOTAVBL',
                    $s->run->payment_date?->format('d/m/Y') ?? $s->run->locked_at?->format('d/m/Y'), $s->taxable_earnings, $s->tds, $s->snapshot['tds']['regime'] ?? 'new'];
                $total += $s->tds;
            }
        }
        return ['rows' => $rows, 'total' => $total];
    }

    /** Form 16 Part B style annual computation for one employee (Part A comes from TRACES). */
    public function form16(Employee $e, string $fy): array
    {
        $start = (int) substr($fy, 0, 4);
        $slips = Payslip::with(['items', 'run'])->where('employee_id', $e->id)
            ->whereHas('run', fn ($q) => $q->where('status', 'locked')->where(fn ($w) => $w->where(fn ($a) => $a->where('year', $start)->where('month', '>=', 4))
                ->orWhere(fn ($b) => $b->where('year', $start + 1)->where('month', '<=', 3))))->get();

        $earnings = $slips->flatMap->items->where('type', 'earning')->groupBy('name')->map(fn ($g) => round($g->sum('amount')));
        $last = $slips->sortBy(fn ($s) => $s->run->year * 100 + $s->run->month)->last();
        return [
            'employee' => $e, 'fy' => $fy, 'months' => $slips->count(),
            'earnings' => $earnings, 'gross' => round($slips->sum('gross_earnings')), 'taxable' => round($slips->sum('taxable_earnings')),
            'pf' => round($slips->flatMap->items->where('code', 'EPF')->sum('amount')),
            'pt' => round($slips->flatMap->items->where('code', 'PT')->sum('amount')),
            'tds' => round($slips->sum('tds')),
            'computation' => $last?->snapshot['tds'] ?? null,
            'declaration' => TaxDeclaration::where('employee_id', $e->id)->where('financial_year', $fy)->first(),
            'monthly' => $slips->sortBy(fn ($s) => $s->run->year * 100 + $s->run->month)->map(fn ($s) => [$s->run->periodLabel(), $s->gross_earnings, $s->tds])->values(),
        ];
    }

    /** Gratuity provision: 15/26 × last (Basic + DA) × completed years (≥ 5 years eligible). */
    public function gratuity(Carbon $asOf): array
    {
        $rows = [['Code', 'Name', 'Date of Joining', 'Service (yrs)', 'Last Basic + DA', 'Eligible', 'Gratuity Liability']];
        $total = 0;
        foreach (Employee::active()->with('salaries.structure')->orderBy('employee_code')->get() as $e) {
            $sal = $e->salaryOn($asOf);
            if (! $sal || ! $e->date_of_joining) continue;
            $years = $e->date_of_joining->diffInDays($asOf) / 365.25;
            $completed = (int) floor($years) + (($years - floor($years)) >= 0.5 ? 1 : 0); // > 6 months rounds up
            $slip = Payslip::with('items')->where('employee_id', $e->id)->latest('id')->first();
            $basicDa = $slip ? (float) $slip->items->whereIn('code', ['BASIC', 'DA'])->sum('full_amount') : $sal->monthly_gross * 0.5;
            $amount = round(15 / 26 * $basicDa * $completed);
            $eligible = $years >= 5;
            $rows[] = [$e->employee_code, $e->full_name, $e->date_of_joining->format('d-m-Y'), round($years, 1), round($basicDa), $eligible ? 'Yes' : 'No (accruing)', $amount];
            $total += $amount;
        }
        return ['rows' => $rows, 'total' => $total];
    }

    /** Upcoming statutory due dates (configurable defaults; PT varies by state). */
    public function dueDates(): array
    {
        $prev = today()->subMonth();
        $defaults = [
            ['PF', 'PF ECR & challan', 15], ['ESI', 'ESIC contribution', 15], ['TDS', 'TDS deposit (salary)', 7],
            ['PT', 'Professional Tax', 20],
        ];
        $out = [];
        foreach ($defaults as [$code, $label, $day]) {
            $due = today()->day <= $day ? today()->copy()->day($day) : today()->copy()->addMonthNoOverflow()->day($day);
            $period = $due->copy()->subMonthNoOverflow();
            $done = StatutoryChallan::where('code', $code)->where('year', $period->year)->where('month', $period->month)->where('payment_status', 'paid')->exists();
            $out[] = ['code' => $code, 'label' => $label, 'period' => $period->format('M Y'), 'due' => $due, 'paid' => $done];
        }
        return $out;
    }
}
