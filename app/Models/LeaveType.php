<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = [
        'annual_quota' => 'float', 'max_carry_forward' => 'float',
        'is_paid' => 'boolean', 'carry_forward' => 'boolean', 'encashable' => 'boolean',
        'allow_half_day' => 'boolean', 'allow_backdated' => 'boolean', 'allow_negative' => 'boolean',
        'sandwich_rule' => 'boolean', 'available_in_probation' => 'boolean',
        'requires_document' => 'boolean', 'is_active' => 'boolean', 'grade_ids' => 'array',
        'allow_first_half' => 'boolean', 'allow_second_half' => 'boolean', 'min_days' => 'float',
        'department_ids' => 'array', 'designation_ids' => 'array', 'employee_categories' => 'array',
        'count_holidays_in_leave' => 'boolean',
    ];

    /** Why the leave type is not available to this employee (null = eligible). */
    public function ineligibleReason(Employee $e): ?string
    {
        if (! $this->is_active) return 'This leave type is inactive.';
        if ($this->gender && $e->gender && strcasecmp($this->gender, $e->gender) !== 0) return "Only for {$this->gender} employees.";
        if ($this->grade_ids && ! in_array($e->grade_id, $this->grade_ids)) return 'Not available for your grade.';
        if ($this->department_ids && ! in_array($e->department_id, $this->department_ids)) return 'Not available for your department.';
        if ($this->designation_ids && ! in_array($e->designation_id, $this->designation_ids)) return 'Not available for your designation.';
        if ($this->employee_categories && ! in_array($e->employee_category, $this->employee_categories, true)) return 'Not available for your employment category.';
        if (! $this->available_in_probation && $e->status === 'probation') return 'Not available during probation.';
        if ($this->min_service_months && $e->date_of_joining && $e->date_of_joining->copy()->addMonths($this->min_service_months)->isFuture()) {
            return "Available after {$this->min_service_months} month(s) of service.";
        }
        return null;
    }

    public function appliesTo(Employee $e): bool
    {
        return $this->ineligibleReason($e) === null;
    }

    /** Allowed half-day sessions: [] = full day only. */
    public function halfSessions(): array
    {
        if (! $this->allow_half_day) return [];
        return array_keys(array_filter(['first' => $this->allow_first_half, 'second' => $this->allow_second_half]));
    }
}
