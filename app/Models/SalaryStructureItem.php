<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryStructureItem extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float', 'min_amount' => 'float', 'max_amount' => 'float'];

    public const CALC_TYPES = [
        'fixed'            => 'Fixed amount',
        'percent_of_gross' => '% of monthly gross',
        'formula'          => 'Formula',
        'balance'          => 'Balancing figure (Gross - other earnings)',
        'statutory'        => 'Statutory engine (EPF / ESIC / PT / LWF / TDS / Bonus rules)',
    ];

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }

    public function ruleLabel(): string
    {
        return match ($this->calc_type) {
            'fixed' => '₹'.number_format($this->amount, 2),
            'percent_of_gross' => rtrim(rtrim(number_format($this->amount, 2), '0'), '.').'% of Gross',
            'formula' => $this->formula,
            'balance' => 'Balance of Gross',
            'statutory' => 'Statutory'.($this->formula ? ' on '.$this->formula : ''),
            default => '-',
        };
    }
}
