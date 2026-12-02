<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalary extends Model
{
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['annual_ctc' => 'float', 'monthly_gross' => 'float', 'effective_from' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function structure(): BelongsTo { return $this->belongsTo(SalaryStructure::class, 'salary_structure_id'); }
}
