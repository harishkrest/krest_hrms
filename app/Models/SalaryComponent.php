<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SalaryComponent extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = [
        'is_taxable' => 'boolean', 'pf_applicable' => 'boolean', 'esi_applicable' => 'boolean',
        'is_prorata' => 'boolean', 'show_on_payslip' => 'boolean', 'is_statutory' => 'boolean',
        'is_active' => 'boolean', 'payable_months' => 'array', 'gratuity_applicable' => 'boolean',
        'bonus_applicable' => 'boolean', 'is_variable' => 'boolean', 'default_value' => 'float', 'effective_from' => 'date',
    ];

    public const STATUTORY_TYPES = [
        'EPF' => 'Provident Fund (EPF / EPS)', 'ESIC' => 'ESIC', 'PT' => 'Professional Tax',
        'LWF' => 'Labour Welfare Fund', 'TDS' => 'Income Tax (TDS)', 'BONUS' => 'Statutory Bonus',
    ];

    public const ROUNDING = ['none' => 'No rounding', 'round' => 'Nearest rupee', 'ceil' => 'Round up', 'floor' => 'Round down', 'round10' => 'Nearest ₹10'];

    public static function applyRounding(float $v, ?string $mode): float
    {
        return match ($mode) {
            'none' => round($v, 2),
            'ceil' => ceil($v),
            'floor' => floor($v),
            'round10' => round($v / 10) * 10,
            default => round($v),
        };
    }

    public const TYPES = [
        'earning' => 'Earning', 'deduction' => 'Deduction',
        'reimbursement' => 'Reimbursement', 'employer' => 'Employer Contribution',
    ];
}
