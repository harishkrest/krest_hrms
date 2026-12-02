<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'annual_quota' => 'float', 'max_carry_forward' => 'float',
        'is_paid' => 'boolean', 'carry_forward' => 'boolean', 'encashable' => 'boolean',
        'allow_half_day' => 'boolean', 'allow_backdated' => 'boolean', 'allow_negative' => 'boolean',
        'sandwich_rule' => 'boolean', 'available_in_probation' => 'boolean',
        'requires_document' => 'boolean', 'is_active' => 'boolean', 'grade_ids' => 'array',
    ];

    public function appliesTo(Employee $e): bool
    {
        if (! $this->is_active) return false;
        if ($this->gender && $e->gender && strcasecmp($this->gender, $e->gender) !== 0) return false;
        if ($this->grade_ids && ! in_array($e->grade_id, $this->grade_ids)) return false;
        if (! $this->available_in_probation && $e->status === 'probation') return false;
        return true;
    }
}
