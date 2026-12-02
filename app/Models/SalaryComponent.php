<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SalaryComponent extends Model
{
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = [
        'is_taxable' => 'boolean', 'pf_applicable' => 'boolean', 'esi_applicable' => 'boolean',
        'is_prorata' => 'boolean', 'show_on_payslip' => 'boolean', 'is_statutory' => 'boolean',
        'is_active' => 'boolean',
    ];

    public const TYPES = [
        'earning' => 'Earning', 'deduction' => 'Deduction',
        'reimbursement' => 'Reimbursement', 'employer' => 'Employer Contribution',
    ];
}
