<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Maps a salary structure to grade / designation / department / branch / category. */
class SalaryStructureRule extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];

    public function structure(): BelongsTo { return $this->belongsTo(SalaryStructure::class, 'salary_structure_id'); }
    public function grade(): BelongsTo { return $this->belongsTo(Grade::class); }
    public function designation(): BelongsTo { return $this->belongsTo(Designation::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    /** Number of criteria that match (null when any criterion conflicts). */
    public function score(Employee $e): ?int
    {
        $n = 0;
        foreach (['grade_id', 'designation_id', 'department_id', 'branch_id'] as $col) {
            if ($this->{$col} === null) continue;
            if ((int) $this->{$col} !== (int) $e->{$col}) return null;
            $n++;
        }
        if ($this->employee_category) {
            if ($this->employee_category !== $e->employee_category) return null;
            $n++;
        }
        return $n;
    }

    public function describe(): string
    {
        return collect([
            $this->grade ? 'Grade '.$this->grade->code : null,
            $this->designation?->name, $this->department?->name, $this->branch?->name,
            $this->employee_category ? config('hrms.employee_categories.'.$this->employee_category) : null,
        ])->filter()->implode(' + ') ?: 'Everyone';
    }
}
