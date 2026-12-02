<?php

namespace App\Http\Controllers\Admin;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Grade;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Model;

class LeaveTypeController extends MasterController
{
    protected string $icon = 'calendar2-week';
    protected ?string $description = 'Leave policy per type: entitlement, accrual, carry forward, half-day, sandwich rule and grade eligibility.';

    protected function model(): string { return LeaveType::class; }
    protected function title(): string { return 'Leave Type'; }
    protected function routeBase(): string { return 'leave-types'; }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Code', 'rules' => 'required|string|max:10|unique:leave_types,code', 'col' => 3],
            'name' => ['label' => 'Leave Name', 'rules' => 'required|string|max:60', 'col' => 6],
            'color' => ['label' => 'Colour', 'type' => 'color', 'rules' => 'nullable|string|max:9', 'col' => 3],
            'annual_quota' => ['label' => 'Annual Entitlement', 'type' => 'number', 'step' => '0.5', 'rules' => 'required|numeric|min:0', 'col' => 3],
            'accrual' => ['label' => 'Accrual', 'type' => 'select', 'rules' => 'required', 'col' => 3,
                'options' => ['yearly' => 'Yearly', 'half_yearly' => 'Half-yearly', 'quarterly' => 'Quarterly', 'monthly' => 'Monthly']],
            'max_carry_forward' => ['label' => 'Max Carry Forward', 'type' => 'number', 'step' => '0.5', 'rules' => 'nullable|numeric|min:0', 'col' => 3],
            'min_days' => ['label' => 'Min Days / Application', 'type' => 'number', 'step' => '0.5', 'rules' => 'nullable|numeric|min:0.5', 'col' => 3],
            'max_consecutive_days' => ['label' => 'Max Days / Application', 'type' => 'number', 'rules' => 'nullable|integer|min:1', 'col' => 3],
            'advance_notice_days' => ['label' => 'Min Notice (days before)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3],
            'max_advance_days' => ['label' => 'Apply at most (days ahead)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3, 'help' => 'Blank = no limit'],
            'max_backdated_days' => ['label' => 'Apply up to (days after leave)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3, 'help' => 'Needs "Backdated allowed"'],
            'max_applications_per_month' => ['label' => 'Max Applications / Month', 'type' => 'number', 'rules' => 'nullable|integer|min:1', 'col' => 3],
            'min_service_months' => ['label' => 'Min Service (months)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3],
            'gender' => ['label' => 'Gender', 'type' => 'select', 'rules' => 'nullable', 'col' => 3, 'options' => ['Male' => 'Male only', 'Female' => 'Female only']],
            'grade_ids' => ['label' => 'Eligible Grades (blank = all)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 3,
                'options' => Grade::orderBy('level')->pluck('code', 'id')->all()],
            'department_ids' => ['label' => 'Eligible Departments (blank = all)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 3,
                'options' => Department::orderBy('name')->pluck('name', 'id')->all()],
            'designation_ids' => ['label' => 'Eligible Designations (blank = all)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 3,
                'options' => Designation::orderBy('name')->pluck('name', 'id')->all()],
            'employee_categories' => ['label' => 'Eligible Categories (blank = all)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 3,
                'options' => config('hrms.employee_categories')],
            'is_paid' => ['label' => 'Paid leave', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'carry_forward' => ['label' => 'Carry forward', 'type' => 'checkbox', 'col' => 3],
            'encashable' => ['label' => 'Encashable', 'type' => 'checkbox', 'col' => 3],
            'allow_half_day' => ['label' => 'Half-day allowed', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_first_half' => ['label' => 'First-half leave', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_second_half' => ['label' => 'Second-half leave', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_backdated' => ['label' => 'Backdated allowed', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_negative' => ['label' => 'Negative balance', 'type' => 'checkbox', 'col' => 3],
            'sandwich_rule' => ['label' => 'Sandwich rule (count offs between leave)', 'type' => 'checkbox', 'col' => 3],
            'available_in_probation' => ['label' => 'Allowed in probation', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'requires_document' => ['label' => 'Document required', 'type' => 'checkbox', 'col' => 3],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function beforeSave(array $data, ?Model $model): array
    {
        foreach (['grade_ids', 'department_ids', 'designation_ids'] as $k) {
            $data[$k] = ! empty($data[$k]) ? array_map('intval', $data[$k]) : null;
        }
        $data['employee_categories'] = ! empty($data['employee_categories']) ? array_values($data['employee_categories']) : null;
        $data['min_days'] ??= 0.5;
        $data['min_service_months'] ??= 0;
        $data['max_carry_forward'] ??= 0;
        $data['advance_notice_days'] ??= 0;
        $data['color'] ??= '#0d6efd';
        return $data;
    }

    protected function columns(): array
    {
        return [
            'Code' => fn ($r) => $r->code,
            'Leave Type' => fn ($r) => $r->name,
            'Quota' => fn ($r) => $r->annual_quota.' / yr ('.str_replace('_', '-', $r->accrual).')',
            'Paid' => fn ($r) => self::badge($r->is_paid, 'Paid', 'Unpaid'),
            'Carry Fwd' => fn ($r) => $r->carry_forward ? 'Up to '.$r->max_carry_forward : 'No',
            'Half-day' => fn ($r) => $r->halfSessions() ? implode(' / ', array_map('ucfirst', $r->halfSessions())).' half' : 'Full day only',
            'Window' => fn ($r) => ($r->max_advance_days !== null ? "≤{$r->max_advance_days}d ahead" : 'any').' · '.($r->allow_backdated ? ($r->max_backdated_days !== null ? "≤{$r->max_backdated_days}d after" : 'backdated ok') : 'no backdate'),
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
