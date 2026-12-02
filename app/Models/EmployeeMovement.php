<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeMovement extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['effective_date' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function fromGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'from_grade_id'); }
    public function toGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'to_grade_id'); }
    public function fromDesignation(): BelongsTo { return $this->belongsTo(Designation::class, 'from_designation_id'); }
    public function toDesignation(): BelongsTo { return $this->belongsTo(Designation::class, 'to_designation_id'); }
}
