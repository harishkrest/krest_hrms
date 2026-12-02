<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grade extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = [
        'min_salary' => 'decimal:2', 'max_salary' => 'decimal:2', 'expense_approval_limit' => 'decimal:2',
        'overtime_eligible' => 'boolean', 'bonus_eligible' => 'boolean', 'incentive_eligible' => 'boolean',
        'loan_eligible' => 'boolean', 'is_active' => 'boolean', 'effective_from' => 'date',
    ];

    public function parent(): BelongsTo { return $this->belongsTo(Grade::class, 'parent_id'); }
    public function salaryStructure(): BelongsTo { return $this->belongsTo(SalaryStructure::class); }
    public function designations(): HasMany { return $this->hasMany(Designation::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }

    /** Annual CTC must lie inside the grade band (0 = no limit). */
    public function allowsCtc(float $annualCtc): bool
    {
        $min = (float) $this->min_salary;
        $max = (float) $this->max_salary;
        return ($min <= 0 || $annualCtc >= $min) && ($max <= 0 || $annualCtc <= $max);
    }
}
