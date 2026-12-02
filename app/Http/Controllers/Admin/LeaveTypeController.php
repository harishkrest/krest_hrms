<?php

namespace App\Http\Controllers\Admin;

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
            'max_consecutive_days' => ['label' => 'Max Consecutive Days', 'type' => 'number', 'rules' => 'nullable|integer|min:1', 'col' => 3],
            'advance_notice_days' => ['label' => 'Advance Notice (days)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3],
            'gender' => ['label' => 'Gender', 'type' => 'select', 'rules' => 'nullable', 'col' => 3, 'options' => ['Male' => 'Male only', 'Female' => 'Female only']],
            'grade_ids' => ['label' => 'Eligible Grades (blank = all)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 6,
                'options' => Grade::where('company_id', $this->companyId())->orderBy('level')->pluck('code', 'id')->all()],
            'is_paid' => ['label' => 'Paid leave', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'carry_forward' => ['label' => 'Carry forward', 'type' => 'checkbox', 'col' => 3],
            'encashable' => ['label' => 'Encashable', 'type' => 'checkbox', 'col' => 3],
            'allow_half_day' => ['label' => 'Half-day allowed', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_backdated' => ['label' => 'Backdated allowed', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'allow_negative' => ['label' => 'Negative balance', 'type' => 'checkbox', 'col' => 3],
            'sandwich_rule' => ['label' => 'Sandwich rule', 'type' => 'checkbox', 'col' => 3],
            'available_in_probation' => ['label' => 'Allowed in probation', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'requires_document' => ['label' => 'Document required', 'type' => 'checkbox', 'col' => 3],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function beforeSave(array $data, ?Model $model): array
    {
        $data['grade_ids'] = ! empty($data['grade_ids']) ? array_map('intval', $data['grade_ids']) : null;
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
            'Half-day' => fn ($r) => $r->allow_half_day ? 'Yes' : 'No',
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
