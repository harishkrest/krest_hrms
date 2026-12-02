<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Payslip;
use App\Models\StatutoryRule;
use App\Models\TaxDeclaration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Monthly TDS on salary (sec 192) – projected annual tax spread over the
 * remaining months of the financial year:
 *
 *   annual taxable = YTD taxable (locked payslips) + this month + this month's
 *                    regular taxable × remaining months + previous employer + other income
 *                    − standard deduction − (old regime) HRA / PT / Chapter VI-A
 *   annual tax     = slabs → rebate 87A → + cess
 *   this month TDS = (annual tax − TDS already deducted − previous employer TDS) / months left
 *
 * Slabs, rebate, standard deduction and limits come from the TDS statutory
 * rule (Configuration → Statutory Rules). Surcharge and marginal relief are
 * not computed – review high-income cases manually. ILLUSTRATIVE rates.
 */
class TdsService
{
    public static function financialYear(int $year, int $month): string
    {
        $start = $month >= 4 ? $year : $year - 1;
        return $start.'-'.substr((string) ($start + 1), 2);
    }

    /** Months already gone in the FY before this month (April = 0). */
    private static function monthIndex(int $month): int
    {
        return ($month - 4 + 12) % 12;
    }

    public function monthly(Employee $e, int $year, int $month, float $currentTaxable, Collection $lines, float $monthlyGross, array $vars): ?array
    {
        $fy = self::financialYear($year, $month);
        $fyStart = (int) substr($fy, 0, 4);
        $rule = StatutoryRule::inForce($e->company_id, 'TDS', Carbon::create($year, $month, 1)->endOfMonth()->toDateString());
        if (! $rule) return null;

        $decl = TaxDeclaration::where('employee_id', $e->id)->where('financial_year', $fy)->first();
        $regime = $decl?->regime ?? 'new';
        $cfg = $rule->config['regimes'][$regime] ?? null;
        if (! $cfg) return null;

        // Year-to-date from locked regular/bonus payslips of earlier months in this FY
        $ytd = Payslip::query()->where('employee_id', $e->id)
            ->whereHas('run', fn ($q) => $q->where('status', 'locked')->where(function ($w) use ($fyStart, $year, $month) {
                $w->where(fn ($a) => $a->where('year', $fyStart)->where('month', '>=', 4))
                  ->orWhere(fn ($b) => $b->where('year', $fyStart + 1)->where('month', '<=', 3));
            })->where(fn ($w) => $w->where('year', '<', $year)->orWhere(fn ($x) => $x->where('year', $year)->where('month', '<', $month))))
            ->with('items')->get();

        $ytdTaxable = (float) $ytd->sum('taxable_earnings');
        $ytdTds = (float) $ytd->sum('tds');
        $ytdLine = fn (string $code) => (float) $ytd->flatMap->items->where('code', $code)->sum('amount');

        $remainingAfter = 11 - self::monthIndex($month);
        $oneTime = $lines->where('type', 'earning')->where('taxable', true)->filter(fn ($l) => in_array($l['code'], ['ARREARS', 'BONUS', 'INCENTIVE', 'OTH_EARN', 'OT'], true))->sum('amount');
        $regular = max(0, $currentTaxable - $oneTime);

        $line = fn (string $code) => (float) $lines->where('code', $code)->sum('amount');
        $project = fn (string $code) => $ytdLine($code) + $line($code) * ($remainingAfter + 1);

        $gross = $ytdTaxable + $currentTaxable + $regular * $remainingAfter
            + (float) ($decl?->previous_employer_income ?? 0) + (float) ($decl?->item('other_income') ?? 0);

        $deductions = ['standard_deduction' => (float) ($cfg['standard_deduction'] ?? 0)];
        if ($regime === 'old') {
            $limits = $cfg['limits'] ?? [];
            $basicAnnual = $project('BASIC') + $project('DA');
            $hraAnnual = $project('HRA');
            $rent = (float) ($decl?->item('rent_paid_monthly') ?? 0) * 12;
            $metro = ! empty($decl?->items['metro']);
            $deductions['hra_exemption'] = $rent > 0 ? max(0, min($hraAnnual, $rent - 0.1 * $basicAnnual, ($metro ? 0.5 : 0.4) * $basicAnnual)) : 0;
            $deductions['professional_tax'] = $project('PT');
            $deductions['sec_80c'] = min((float) ($limits['sec_80c'] ?? 150000), (float) ($decl?->item('sec_80c') ?? 0) + $project('EPF'));
            $deductions['sec_80d'] = min((float) ($limits['sec_80d'] ?? 25000), (float) ($decl?->item('sec_80d') ?? 0));
            $deductions['sec_80ccd1b'] = min((float) ($limits['sec_80ccd1b'] ?? 50000), (float) ($decl?->item('sec_80ccd1b') ?? 0));
            $deductions['sec_24b'] = min((float) ($limits['sec_24b'] ?? 200000), (float) ($decl?->item('sec_24b') ?? 0));
            $deductions['sec_80e'] = (float) ($decl?->item('sec_80e') ?? 0);
            $deductions['sec_80g'] = (float) ($decl?->item('sec_80g') ?? 0);
        }

        $taxable = max(0, round($gross - array_sum($deductions), -1));
        $tax = $this->slabTax($taxable, $cfg['slabs'] ?? []);
        $rebate = ($taxable <= (float) ($cfg['rebate_limit'] ?? 0)) ? min($tax, (float) ($cfg['rebate_max'] ?? 0)) : 0;
        $tax -= $rebate;
        $cess = round($tax * (float) ($rule->config['cess_percent'] ?? 4) / 100);
        $annual = round($tax + $cess);

        $balance = max(0, $annual - $ytdTds - (float) ($decl?->previous_employer_tds ?? 0));
        $monthly = round($balance / ($remainingAfter + 1));

        return [
            'financial_year' => $fy, 'regime' => $regime, 'gross_income' => round($gross), 'deductions' => $deductions,
            'taxable_income' => $taxable, 'tax_on_income' => round($tax + $rebate), 'rebate_87a' => round($rebate), 'cess' => $cess,
            'annual_tax' => $annual, 'tds_deducted_ytd' => $ytdTds, 'months_left' => $remainingAfter + 1, 'monthly_tds' => $monthly,
        ];
    }

    /** @param array<int, array{0: float, 1: ?float, 2: float}> $slabs [from, to, rate%] */
    public function slabTax(float $income, array $slabs): float
    {
        $tax = 0.0;
        foreach ($slabs as [$from, $to, $rate]) {
            if ($income <= $from) break;
            $upper = $to === null ? $income : min($income, (float) $to);
            $tax += ($upper - $from) * (float) $rate / 100;
        }
        return round($tax);
    }
}
