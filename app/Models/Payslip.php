<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = [
        'paid_days' => 'float', 'lop_days' => 'float', 'monthly_gross' => 'float',
        'gross_earnings' => 'float', 'total_deductions' => 'float', 'net_pay' => 'float',
        'employer_contribution' => 'float', 'other_earnings' => 'float', 'other_deductions' => 'float',
        'is_on_hold' => 'boolean', 'snapshot' => 'array',
    ];

    public function run(): BelongsTo { return $this->belongsTo(PayrollRun::class, 'payroll_run_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class)->withTrashed(); }
    public function items(): HasMany { return $this->hasMany(PayslipItem::class)->orderBy('sort_order'); }

    public function toApiArray(bool $withItems = false): array
    {
        $data = [
            'id' => $this->id,
            'period' => $this->run->periodLabel(),
            'year' => $this->run->year,
            'month' => $this->run->month,
            'month_days' => $this->month_days,
            'paid_days' => $this->paid_days,
            'lop_days' => $this->lop_days,
            'gross_earnings' => $this->gross_earnings,
            'total_deductions' => $this->total_deductions,
            'net_pay' => $this->net_pay,
            'payment_status' => $this->payment_status,
        ];
        if ($withItems) {
            $data['earnings'] = $this->items->where('type', 'earning')->values()->map(fn ($i) => ['name' => $i->name, 'amount' => (float) $i->amount]);
            $data['deductions'] = $this->items->where('type', 'deduction')->values()->map(fn ($i) => ['name' => $i->name, 'amount' => (float) $i->amount]);
            $data['employee'] = $this->snapshot;
        }
        return $data;
    }
}
