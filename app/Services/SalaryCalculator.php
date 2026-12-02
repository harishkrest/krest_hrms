<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\StatutoryRule;
use Illuminate\Support\Collection;

/**
 * One salary engine for payroll, the employee salary screen and previews.
 *
 *   structure items (grade/designation/department rule) + employee overrides
 *   -> earnings (fixed / % gross / formula / balance, conditions, rounding, pro-rata)
 *   -> variable inputs (OT, arrears, incentives, bonus)
 *   -> deductions (formula) -> statutory EPF, ESIC, PT, LWF -> TDS -> net
 *
 * Statutory rates come from effective-dated StatutoryRule rows, never code.
 */
class SalaryCalculator
{
    public function __construct(private FormulaEvaluator $f, private TdsService $tds) {}

    /**
     * Normalised component list for a salary assignment: structure items with
     * the employee's overrides applied (override replaces, excluded removes,
     * employee-only components are added).
     *
     * @return Collection<int, array>
     */
    public function effectiveItems(SalaryStructure $structure, ?EmployeeSalary $salary = null, ?array $overrides = null): Collection
    {
        $items = $structure->items()->with('component')->get()->filter(fn ($i) => $i->component?->is_active)
            ->mapWithKeys(fn ($i) => [$i->salary_component_id => [
                'component' => $i->component, 'calc_type' => $i->calc_type, 'amount' => (float) $i->amount,
                'formula' => $i->formula, 'condition' => $i->condition, 'min' => $i->min_amount, 'max' => $i->max_amount,
                'rounding' => $i->rounding ?: $i->component->rounding, 'sort' => $i->sort_order, 'customised' => false,
            ]]);

        $rows = $overrides ?? ($salary ? $salary->components()->with('component')->get()->map(fn ($o) => $o->toArray() + ['component_model' => $o->component])->all() : []);
        foreach ($rows as $o) {
            $cid = (int) $o['salary_component_id'];
            if (! empty($o['is_excluded'])) { $items->forget($cid); continue; }
            $comp = $o['component_model'] ?? SalaryComponent::find($cid);
            if (! $comp) continue;
            $items[$cid] = [
                'component' => $comp, 'calc_type' => $o['calc_type'], 'amount' => (float) ($o['amount'] ?? 0),
                'formula' => $o['formula'] ?? null, 'condition' => $o['condition'] ?? null,
                'min' => isset($o['min_amount']) && $o['min_amount'] !== '' ? (float) $o['min_amount'] : null,
                'max' => isset($o['max_amount']) && $o['max_amount'] !== '' ? (float) $o['max_amount'] : null,
                'rounding' => $comp->rounding, 'sort' => $o['sort_order'] ?? ($items[$cid]['sort'] ?? $comp->sort_order), 'customised' => true,
            ];
        }
        return $items->sortBy('sort')->values();
    }

    /**
     * @param array $ctx month_days, paid_days, lop_days, ot_hours, late_marks, year, month,
     *                   inputs[] (code,name,type,amount,is_taxable), other_earnings, other_deductions,
     *                   with_tds (bool), state, payroll_run_id
     * @return array{lines: array, gross: float, taxable: float, deductions: float, employer: float, net: float, wages: array, tds: ?array}
     */
    public function compute(Employee $e, float $monthlyGross, float $annualCtc, Collection $items, array $ctx, bool $pfOnActual = false): array
    {
        $monthDays = (int) ($ctx['month_days'] ?? 30);
        $paidDays = (float) ($ctx['paid_days'] ?? $monthDays);
        $ratio = $monthDays > 0 ? min(1, $paidDays / $monthDays) : 0;
        $month = (int) ($ctx['month'] ?? now()->month);
        $year = (int) ($ctx['year'] ?? now()->year);
        $date = \Illuminate\Support\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $vars = [
            'GROSS' => $monthlyGross, 'CTC' => $annualCtc, 'MONTH_DAYS' => $monthDays, 'PAID_DAYS' => $paidDays,
            'LOP_DAYS' => max(0, $monthDays - $paidDays), 'OT_HOURS' => (float) ($ctx['ot_hours'] ?? 0),
            'LATE_MARKS' => (int) ($ctx['late_marks'] ?? 0), 'MONTH' => $month,
            'SERVICE_YEARS' => $e->date_of_joining ? round($e->date_of_joining->diffInDays(now()) / 365.25, 2) : 0,
            'AGE' => $e->date_of_birth ? $e->date_of_birth->age : 0,
            'IS_FEMALE' => strcasecmp((string) $e->gender, 'Female') === 0 ? 1 : 0,
        ];

        $lines = [];
        $add = function (SalaryComponent|array $c, string $type, float $full, float $amount, array $extra = []) use (&$lines) {
            $isModel = $c instanceof SalaryComponent;
            $lines[] = array_merge([
                'code' => $isModel ? $c->code : $c['code'], 'name' => $isModel ? $c->name : $c['name'], 'type' => $type,
                'full_amount' => round($full, 2), 'amount' => round($amount, 2), 'sort_order' => $isModel ? $c->sort_order : ($c['sort'] ?? 900),
                'taxable' => $isModel ? $c->is_taxable : ($c['taxable'] ?? true), 'pf' => $isModel && $c->pf_applicable,
                'esi' => $isModel ? $c->esi_applicable : ($c['esi'] ?? false), 'bonus' => $isModel && $c->bonus_applicable,
                'show' => $isModel ? $c->show_on_payslip : true,
            ], $extra);
        };

        $payable = fn (SalaryComponent $c) => ! $c->payable_months || in_array($month, array_map('intval', $c->payable_months), true);

        // ---- 1. earnings: everything except balance & statutory, then balance
        $earn = $items->filter(fn ($i) => $i['component']->type === 'earning' && $i['calc_type'] !== 'statutory');
        $ordered = $earn->reject(fn ($i) => $i['calc_type'] === 'balance')->concat($earn->filter(fn ($i) => $i['calc_type'] === 'balance'));
        $fullTotal = 0.0;
        foreach ($ordered as $i) {
            $c = $i['component'];
            $code = strtoupper($c->code);
            $vars[$code] = $vars[$code.'_EARNED'] = 0.0;
            if (! $payable($c) || ! $this->f->test($i['condition'], $vars)) continue;

            $full = $i['calc_type'] === 'balance' ? max(0, $monthlyGross - $fullTotal) : $this->value($i, $vars);
            $full = $this->clamp($full, $i['min'], $i['max']);
            $full = SalaryComponent::applyRounding($full, $i['rounding']);
            if (! $c->is_variable) $fullTotal += $full;
            $earned = $c->is_prorata ? SalaryComponent::applyRounding($full * $ratio, $i['rounding']) : $full;
            $vars[$code] = $full;
            $vars[$code.'_EARNED'] = $earned;
            if ($full > 0 || $earned > 0) $add($c, 'earning', $full, $earned);
        }

        // ---- 2. variable inputs (arrears, incentive, reimbursement ...) and review-step adjustments
        foreach ($ctx['inputs'] ?? [] as $in) {
            if ($in['type'] !== 'earning') continue;
            $add(['code' => $in['code'], 'name' => $in['name'], 'sort' => 800, 'taxable' => (bool) ($in['is_taxable'] ?? true), 'esi' => false], 'earning', $in['amount'], $in['amount']);
        }
        if (($ctx['other_earnings'] ?? 0) > 0) {
            $add(['code' => 'OTH_EARN', 'name' => 'Other Earnings', 'sort' => 890, 'taxable' => true, 'esi' => true], 'earning', $ctx['other_earnings'], $ctx['other_earnings']);
        }

        // ---- 3. statutory bonus (monthly payout)
        $statutory = $items->filter(fn ($i) => $i['calc_type'] === 'statutory')->keyBy(fn ($i) => $i['component']->statutory_type ?: strtoupper($i['component']->code));
        if ($statutory->has('BONUS') && ($rule = StatutoryRule::inForce($e->company_id, 'BONUS', $date))) {
            $cfg = $rule->config;
            $i = $statutory['BONUS'];
            if ($monthlyGross <= (float) ($cfg['eligibility_limit'] ?? PHP_FLOAT_MAX)) {
                $base = $this->f->evaluate($i['formula'] ?: ($cfg['base'] ?? 'BASIC_EARNED + DA_EARNED'), $vars, false);
                $ceiling = (float) ($cfg['wage_ceiling'] ?? 0) * $ratio;
                $amt = SalaryComponent::applyRounding(min($base, $ceiling > 0 ? $ceiling : $base) * (float) $cfg['rate'] / 100, $i['rounding']);
                if ($amt > 0) $add($i['component'], 'earning', $amt, $amt);
            }
        }

        $earnings = collect($lines)->where('type', 'earning');
        $gross = round($earnings->sum('amount'), 2);
        $vars['EARNED_GROSS'] = $gross;

        // ---- 4. formula / fixed deductions (canteen, transport, recoveries ...)
        foreach ($items->filter(fn ($i) => $i['component']->type === 'deduction' && $i['calc_type'] !== 'statutory') as $i) {
            $c = $i['component'];
            if (! $payable($c) || ! $this->f->test($i['condition'], $vars)) continue;
            $full = SalaryComponent::applyRounding($this->clamp($this->value($i, $vars), $i['min'], $i['max']), $i['rounding']);
            $amt = $c->is_prorata ? SalaryComponent::applyRounding($full * $ratio, $i['rounding']) : $full;
            if ($amt > 0) $add($c, 'deduction', $full, $amt);
            $vars[strtoupper($c->code)] = $amt;
        }

        // ---- 5. statutory EPF / ESIC / PT / LWF
        $wages = ['pf' => 0, 'eps' => 0, 'edli' => 0, 'esi' => 0, 'ncp_days' => max(0, $monthDays - $paidDays)];

        if ($statutory->has('EPF') && $e->pf_applicable && ($rule = StatutoryRule::inForce($e->company_id, 'PF', $date))) {
            $cfg = $rule->config;
            $i = $statutory['EPF'];
            $base = $i['formula'] ? $this->f->evaluate($this->earnedFormula($i['formula']), $vars, false) : $earnings->where('pf', true)->sum('amount');
            $ceiling = (float) ($cfg['wage_ceiling'] ?? 15000);
            $pfWages = (! empty($cfg['restrict_to_ceiling']) && ! $pfOnActual) ? min($base, $ceiling) : $base;
            $epsWages = min($base, (float) ($cfg['eps_ceiling'] ?? $ceiling));
            if (($e->date_of_birth?->age ?? 0) >= 58) $epsWages = 0; // EPS stops at 58
            $emp = round($pfWages * (float) $cfg['employee_rate'] / 100);
            $eps = round($epsWages * (float) ($cfg['eps_rate'] ?? 8.33) / 100);
            $erTotal = round($pfWages * (float) ($cfg['employee_rate'] ?? 12) / 100);
            $wages['pf'] = round($pfWages); $wages['eps'] = round($epsWages); $wages['edli'] = round(min($base, $ceiling));
            if ($emp > 0) {
                $add($i['component'], 'deduction', $emp, $emp);
                $add(['code' => 'EPS_ER', 'name' => 'Employer EPS (8.33%)', 'sort' => 800, 'taxable' => false], 'employer', $eps, $eps);
                $add(['code' => 'EPF_ER', 'name' => 'Employer EPF', 'sort' => 801, 'taxable' => false], 'employer', $erTotal - $eps, $erTotal - $eps);
                foreach (['edli_rate' => ['EDLI_ER', 'EDLI'], 'admin_rate' => ['PFADM_ER', 'PF Admin Charges']] as $k => [$code, $name]) {
                    if (! empty($cfg[$k])) {
                        $v = round(($k === 'edli_rate' ? $wages['edli'] : $pfWages) * (float) $cfg[$k] / 100);
                        $add(['code' => $code, 'name' => $name, 'sort' => 802, 'taxable' => false], 'employer', $v, $v);
                    }
                }
            }
        }

        if ($statutory->has('ESIC') && $e->esi_applicable && ($rule = StatutoryRule::inForce($e->company_id, 'ESI', $date))) {
            $cfg = $rule->config;
            $i = $statutory['ESIC'];
            if ($monthlyGross <= (float) $cfg['gross_limit']) {
                $base = $i['formula'] ? $this->f->evaluate($this->earnedFormula($i['formula']), $vars, false) : $earnings->where('esi', true)->sum('amount');
                $wages['esi'] = round($base);
                $emp = ceil($base * (float) $cfg['employee_rate'] / 100);
                $er = ceil($base * (float) $cfg['employer_rate'] / 100);
                if ($emp > 0) {
                    $add($i['component'], 'deduction', $emp, $emp);
                    $add(['code' => 'ESI_ER', 'name' => 'Employer ESIC', 'sort' => 810, 'taxable' => false], 'employer', $er, $er);
                }
            }
        }

        $state = $ctx['state'] ?? $e->branch?->state;
        if ($statutory->has('PT') && $e->pt_applicable && $state && ($e->branch?->pt_applicable ?? true)
            && ($rule = StatutoryRule::inForce($e->company_id, 'PT', $date, $state))) {
            $i = $statutory['PT'];
            $base = $i['formula'] ? $this->f->evaluate($this->earnedFormula($i['formula']), $vars, false) : $gross;
            foreach ($rule->config['slabs'] ?? [] as $slab) {
                $max = isset($slab['max']) && $slab['max'] !== null ? (float) $slab['max'] : PHP_FLOAT_MAX;
                if ($base >= (float) ($slab['min'] ?? 0) && $base <= $max) {
                    $amt = (float) ($slab['month_amounts'][(string) $month] ?? $slab['amount']);
                    if ($amt > 0) $add($i['component'], 'deduction', $amt, $amt);
                    break;
                }
            }
        }

        if ($statutory->has('LWF') && $state && ($e->branch?->lwf_applicable ?? true)
            && ($rule = StatutoryRule::inForce($e->company_id, 'LWF', $date, $state))) {
            $cfg = $rule->config;
            if (in_array($month, array_map('intval', $cfg['deduct_months'] ?? []), true) && $gross >= (float) ($cfg['min_gross'] ?? 0)) {
                $add($statutory['LWF']['component'], 'deduction', (float) $cfg['employee'], (float) $cfg['employee']);
                $add(['code' => 'LWF_ER', 'name' => 'Employer LWF', 'sort' => 820, 'taxable' => false], 'employer', (float) $cfg['employer'], (float) $cfg['employer']);
            }
        }

        // ---- 6. other deductions from inputs / review step
        foreach ($ctx['inputs'] ?? [] as $in) {
            if ($in['type'] === 'deduction') {
                $add(['code' => $in['code'], 'name' => $in['name'], 'sort' => 950, 'taxable' => false], 'deduction', $in['amount'], $in['amount']);
            }
        }
        if (($ctx['other_deductions'] ?? 0) > 0) {
            $add(['code' => 'OTH_DED', 'name' => 'Other Deductions', 'sort' => 990, 'taxable' => false], 'deduction', $ctx['other_deductions'], $ctx['other_deductions']);
        }

        // ---- 7. TDS (projected annual tax, spread over remaining months)
        $taxable = round(collect($lines)->where('type', 'earning')->where('taxable', true)->sum('amount'), 2);
        $tdsCalc = null;
        if ($statutory->has('TDS') && ($ctx['with_tds'] ?? true)) {
            $tdsCalc = $this->tds->monthly($e, $year, $month, $taxable, collect($lines), $monthlyGross, $vars);
            if ($tdsCalc && $tdsCalc['monthly_tds'] > 0) {
                $add($statutory['TDS']['component'], 'deduction', $tdsCalc['monthly_tds'], $tdsCalc['monthly_tds']);
            }
        }

        $col = collect($lines);
        $deductions = round($col->where('type', 'deduction')->sum('amount'), 2);
        return [
            'lines' => $col->sortBy('sort_order')->values()->all(),
            'gross' => $gross,
            'taxable' => $taxable,
            'deductions' => $deductions,
            'employer' => round($col->where('type', 'employer')->sum('amount'), 2),
            'net' => max(0, round($gross - $deductions)),
            'wages' => $wages,
            'tds' => $tdsCalc,
        ];
    }

    private function value(array $i, array $vars): float
    {
        return match ($i['calc_type']) {
            'fixed' => (float) $i['amount'],
            'percent_of_gross' => $vars['GROSS'] * (float) $i['amount'] / 100,
            'formula' => $this->f->evaluate((string) $i['formula'], $vars, false),
            default => 0.0,
        };
    }

    /** Statutory base formulas refer to earned amounts: BASIC -> BASIC_EARNED unless already suffixed. */
    private function earnedFormula(string $formula): string
    {
        return preg_replace_callback('/\b([A-Za-z][A-Za-z0-9_]*)\b/', function ($m) {
            $t = strtoupper($m[1]);
            if (in_array($t, ['MIN', 'MAX', 'ROUND', 'FLOOR', 'CEIL', 'ABS', 'IF', 'AND', 'OR', 'NOT', 'GROSS', 'CTC', 'MONTH_DAYS', 'PAID_DAYS', 'EARNED_GROSS',
                    'LOP_DAYS', 'OT_HOURS', 'LATE_MARKS', 'SERVICE_YEARS', 'AGE', 'MONTH', 'IS_FEMALE'], true)
                || str_ends_with($t, '_EARNED')) {
                return $m[1];
            }
            return $m[1].'_EARNED';
        }, $formula);
    }

    private function clamp(float $v, ?float $min, ?float $max): float
    {
        if ($min !== null && $v < $min) $v = $min;
        if ($max !== null && $max > 0 && $v > $max) $v = $max;
        return $v;
    }
}
