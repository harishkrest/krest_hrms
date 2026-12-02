<?php

namespace App\Http\Controllers\Admin;

use App\Models\SalaryComponent;
use Illuminate\Support\Str;

class SalaryComponentController extends MasterController
{
    protected string $icon = 'list-columns';
    protected ?string $description = 'The component code is the variable name used in structure formulas (e.g. BASIC * 40 / 100).';

    protected function model(): string { return SalaryComponent::class; }
    protected function title(): string { return 'Salary Component'; }
    protected function routeBase(): string { return 'salary-components'; }

    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query()->reorder()->orderBy('type')->orderBy('sort_order');
    }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Code', 'rules' => 'required|alpha_dash|max:20|unique:salary_components,code', 'col' => 4, 'help' => 'Upper-case, no spaces'],
            'name' => ['label' => 'Component Name', 'rules' => 'required|string|max:80', 'col' => 8],
            'type' => ['label' => 'Type', 'type' => 'select', 'rules' => 'required|in:earning,deduction,reimbursement,employer', 'col' => 4, 'options' => SalaryComponent::TYPES],
            'sort_order' => ['label' => 'Sort Order', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 4],
            'is_taxable' => ['label' => 'Taxable', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'pf_applicable' => ['label' => 'Part of PF wages', 'type' => 'checkbox', 'col' => 3],
            'esi_applicable' => ['label' => 'Part of ESI wages', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'is_prorata' => ['label' => 'Pro-rata on paid days', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'show_on_payslip' => ['label' => 'Show on payslip', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'is_statutory' => ['label' => 'Statutory (engine-calculated)', 'type' => 'checkbox', 'col' => 4],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function beforeSave(array $data, ?\Illuminate\Database\Eloquent\Model $model): array
    {
        $data['code'] = Str::upper($data['code']);
        return $data;
    }

    protected function columns(): array
    {
        return [
            'Code' => fn ($r) => $r->code,
            'Component' => fn ($r) => $r->name,
            'Type' => fn ($r) => SalaryComponent::TYPES[$r->type] ?? $r->type,
            'PF' => fn ($r) => $r->pf_applicable ? 'Yes' : '-',
            'ESI' => fn ($r) => $r->esi_applicable ? 'Yes' : '-',
            'Taxable' => fn ($r) => $r->is_taxable ? 'Yes' : 'No',
            'Pro-rata' => fn ($r) => $r->is_prorata ? 'Yes' : 'No',
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
