<?php

namespace App\Http\Controllers\Admin;

use App\Models\Grade;
use App\Models\SalaryStructure;

/**
 * Central Grade Management Engine (PRD §3.1). Salary band, default salary
 * structure and grade-driven policies live here - never on designations.
 */
class GradeController extends MasterController
{
    protected string $icon = 'bar-chart-steps';
    protected ?string $description = 'Grades drive salary band, default salary structure, overtime/loan eligibility, expense limit, notice and probation.';

    protected function model(): string { return Grade::class; }
    protected function title(): string { return 'Grade'; }
    protected function routeBase(): string { return 'grades'; }

    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query()->reorder()->orderBy('level');
    }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Grade Code', 'rules' => 'required|string|max:10|unique:grades,code', 'col' => 3],
            'name' => ['label' => 'Grade Name', 'rules' => 'required|string|max:80', 'col' => 6],
            'level' => ['label' => 'Level', 'type' => 'number', 'rules' => 'required|integer|min:1|max:99', 'col' => 3],
            'min_salary' => ['label' => 'Min Annual CTC (₹)', 'type' => 'number', 'rules' => 'required|numeric|min:0', 'col' => 4],
            'max_salary' => ['label' => 'Max Annual CTC (₹)', 'type' => 'number', 'rules' => 'required|numeric|gte:min_salary', 'col' => 4],
            'salary_structure_id' => ['label' => 'Default Salary Structure', 'type' => 'select', 'col' => 4, 'rules' => 'nullable|tenant_exists:salary_structures',
                'options' => SalaryStructure::where('company_id', $this->companyId())->pluck('name', 'id')->all()],
            'expense_approval_limit' => ['label' => 'Expense Approval Limit (₹)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0', 'col' => 4],
            'travel_class' => ['label' => 'Travel Class', 'type' => 'select', 'col' => 4, 'rules' => 'nullable',
                'options' => ['Sleeper' => 'Sleeper', '3A' => 'AC 3-tier', '2A' => 'AC 2-tier', 'Economy' => 'Air Economy', 'Business' => 'Air Business']],
            'notice_period_days' => ['label' => 'Notice Period (days)', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 4],
            'probation_months' => ['label' => 'Probation (months)', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 4],
            'retirement_age' => ['label' => 'Retirement Age', 'type' => 'number', 'rules' => 'required|integer|min:40|max:80', 'col' => 4],
            'effective_from' => ['label' => 'Effective From', 'type' => 'date', 'rules' => 'nullable|date', 'col' => 4],
            'description' => ['label' => 'Description', 'type' => 'textarea', 'rules' => 'nullable|string|max:500', 'col' => 12],
            'overtime_eligible' => ['label' => 'Overtime eligible', 'type' => 'checkbox', 'col' => 3],
            'bonus_eligible' => ['label' => 'Bonus eligible', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'incentive_eligible' => ['label' => 'Incentive eligible', 'type' => 'checkbox', 'col' => 3],
            'loan_eligible' => ['label' => 'Loan eligible', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Grade' => fn ($r) => $r->code,
            'Name' => fn ($r) => $r->name,
            'Level' => fn ($r) => (string) $r->level,
            'Min Salary' => fn ($r) => self::money($r->min_salary),
            'Max Salary' => fn ($r) => self::money($r->max_salary),
            'Structure' => fn ($r) => $r->salaryStructure?->name ?? '-',
            'Designations' => fn ($r) => $r->designations()->pluck('name')->implode(', ') ?: '-',
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
