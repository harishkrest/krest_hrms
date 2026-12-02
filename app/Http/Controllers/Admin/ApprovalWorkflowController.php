<?php

namespace App\Http\Controllers\Admin;

use App\Models\ApprovalWorkflow;

class ApprovalWorkflowController extends MasterController
{
    protected string $icon = 'diagram-2';
    protected ?string $description = 'Levels run in order. "Min value" skips a level unless the request is at least that value (leave days / ₹). A leave type with its own levels uses only those. No levels = auto-approved.';

    protected function model(): string { return ApprovalWorkflow::class; }
    protected function title(): string { return 'Approval Workflow Level'; }
    protected function routeBase(): string { return 'approval-workflows'; }
    protected function searchColumns(): array { return ['module']; }

    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query()->with('leaveType')->reorder()->orderBy('module')->orderBy('leave_type_id')->orderBy('level');
    }

    protected function fields(): array
    {
        return [
            'module' => ['label' => 'Module', 'type' => 'select', 'rules' => 'required', 'col' => 6, 'options' => ApprovalWorkflow::MODULES],
            'leave_type_id' => ['label' => 'Leave Type (leave only, blank = all types)', 'type' => 'select', 'rules' => 'nullable|tenant_exists:leave_types', 'col' => 6,
                'options' => \App\Models\LeaveType::orderBy('name')->pluck('name', 'id')->all()],
            'level' => ['label' => 'Level', 'type' => 'number', 'rules' => 'required|integer|min:1|max:9', 'col' => 3],
            'min_value' => ['label' => 'Min Value', 'type' => 'number', 'step' => '0.5', 'rules' => 'nullable|numeric|min:0', 'col' => 3],
            'approver_type' => ['label' => 'Approver', 'type' => 'select', 'rules' => 'required', 'col' => 6, 'options' => ApprovalWorkflow::APPROVER_TYPES],
            'approver_role' => ['label' => 'Role (when Approver = Role)', 'type' => 'select', 'rules' => 'nullable', 'col' => 6, 'options' => config('hrms.roles')],
            'escalate_after_hours' => ['label' => 'Escalate After (hrs)', 'type' => 'number', 'rules' => 'nullable|integer|min:1', 'col' => 6],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 6, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Module' => fn ($r) => (ApprovalWorkflow::MODULES[$r->module] ?? $r->module).($r->leaveType ? ' · '.$r->leaveType->name : ''),
            'Level' => fn ($r) => (string) $r->level,
            'Approver' => fn ($r) => $r->approver_type === 'role'
                ? 'Role: '.config("hrms.roles.{$r->approver_role}", $r->approver_role)
                : ApprovalWorkflow::APPROVER_TYPES[$r->approver_type],
            'Applies When' => fn ($r) => $r->min_value ? ">= {$r->min_value}" : 'Always',
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
