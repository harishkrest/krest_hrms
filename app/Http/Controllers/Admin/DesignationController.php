<?php

namespace App\Http\Controllers\Admin;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Grade;

class DesignationController extends MasterController
{
    protected string $icon = 'person-vcard';

    protected function model(): string { return Designation::class; }
    protected function title(): string { return 'Designation'; }
    protected function routeBase(): string { return 'designations'; }

    protected function fields(): array
    {
        $cid = $this->companyId();
        return [
            'code' => ['label' => 'Code', 'rules' => 'required|string|max:20|unique:designations,code', 'col' => 4],
            'name' => ['label' => 'Designation', 'rules' => 'required|string|max:120', 'col' => 8],
            'department_id' => ['label' => 'Department', 'type' => 'select', 'col' => 4, 'rules' => 'nullable|tenant_exists:departments',
                'options' => Department::where('company_id', $cid)->pluck('name', 'id')->all()],
            'grade_id' => ['label' => 'Grade', 'type' => 'select', 'col' => 4, 'rules' => 'nullable|tenant_exists:grades',
                'options' => Grade::where('company_id', $cid)->orderBy('level')->get()->mapWithKeys(fn ($g) => [$g->id => "{$g->code} - {$g->name}"])->all()],
            'reports_to_designation_id' => ['label' => 'Reports To', 'type' => 'select', 'col' => 4, 'rules' => 'nullable|tenant_exists:designations',
                'options' => Designation::where('company_id', $cid)->pluck('name', 'id')->all()],
            'min_qualification' => ['label' => 'Minimum Qualification', 'rules' => 'nullable|string|max:120', 'col' => 6],
            'min_experience_years' => ['label' => 'Min Experience (yrs)', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3],
            'headcount_limit' => ['label' => 'Headcount Limit', 'type' => 'number', 'rules' => 'nullable|integer|min:0', 'col' => 3],
            'job_description' => ['label' => 'Job Description', 'type' => 'textarea', 'rules' => 'nullable|string', 'col' => 12],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Grade' => fn ($r) => $r->grade?->code ?? '-',
            'Designation' => fn ($r) => $r->name,
            'Department' => fn ($r) => $r->department?->name ?? '-',
            'Min Salary' => fn ($r) => $r->grade ? self::money($r->grade->min_salary) : '-',
            'Max Salary' => fn ($r) => $r->grade ? self::money($r->grade->max_salary) : '-',
            'Headcount' => fn ($r) => $r->employees()->count().($r->headcount_limit ? ' / '.$r->headcount_limit : ''),
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
