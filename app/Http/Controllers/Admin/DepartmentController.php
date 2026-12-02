<?php

namespace App\Http\Controllers\Admin;

use App\Models\Department;

class DepartmentController extends MasterController
{
    protected string $icon = 'diagram-3';

    protected function model(): string { return Department::class; }
    protected function title(): string { return 'Department'; }
    protected function routeBase(): string { return 'departments'; }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Code', 'rules' => 'required|string|max:20|unique:departments,code', 'col' => 4],
            'name' => ['label' => 'Department Name', 'rules' => 'required|string|max:120', 'col' => 8],
            'parent_id' => ['label' => 'Parent Department', 'type' => 'select', 'col' => 6, 'rules' => 'nullable|tenant_exists:departments',
                'options' => Department::where('company_id', $this->companyId())->pluck('name', 'id')->all()],
            'cost_centre' => ['label' => 'Cost Centre', 'rules' => 'nullable|string|max:30', 'col' => 6],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 4, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Code' => fn ($r) => $r->code,
            'Department' => fn ($r) => $r->name,
            'Parent' => fn ($r) => $r->parent?->name ?? '-',
            'Cost Centre' => fn ($r) => $r->cost_centre ?? '-',
            'Employees' => fn ($r) => (string) $r->employees()->count(),
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
