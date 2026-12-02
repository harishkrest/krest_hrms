<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalary extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['annual_ctc' => 'float', 'monthly_gross' => 'float', 'effective_from' => 'date',
        'pf_on_actual_wages' => 'boolean', 'is_customised' => 'boolean'];

    /** Per-employee component overrides (customised structure). */
    public function components(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class)->orderBy('sort_order');
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function structure(): BelongsTo { return $this->belongsTo(SalaryStructure::class, 'salary_structure_id'); }
}
