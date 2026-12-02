<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-employee override of one component in their salary structure. */
class EmployeeSalaryComponent extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float', 'min_amount' => 'float', 'max_amount' => 'float', 'is_excluded' => 'boolean'];

    public function component(): BelongsTo { return $this->belongsTo(SalaryComponent::class, 'salary_component_id'); }
}
