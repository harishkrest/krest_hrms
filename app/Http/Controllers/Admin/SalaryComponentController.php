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
            'statutory_type' => ['label' => 'Statutory Type', 'type' => 'select', 'rules' => 'nullable|in:EPF,ESIC,PT,LWF,TDS,BONUS', 'col' => 4,
                'options' => SalaryComponent::STATUTORY_TYPES, 'help' => 'Calculated by the statutory engine'],
            'default_calc_type' => ['label' => 'Default Calculation', 'type' => 'select', 'rules' => 'required', 'col' => 4, 'options' => \App\Models\SalaryStructureItem::CALC_TYPES],
            'default_value' => ['label' => 'Default Amount / %', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0', 'col' => 4],
            'default_formula' => ['label' => 'Default Formula', 'rules' => 'nullable|string|max:255', 'col' => 4, 'help' => 'e.g. BASIC * 40 / 100'],
            'condition' => ['label' => 'Applicability Condition', 'rules' => 'nullable|string|max:255', 'col' => 6, 'help' => 'e.g. GROSS <= 21000 AND SERVICE_YEARS >= 1 (blank = always)'],
            'rounding' => ['label' => 'Rounding', 'type' => 'select', 'rules' => 'required', 'col' => 3, 'options' => SalaryComponent::ROUNDING],
            'payable_months' => ['label' => 'Payable Months (blank = monthly)', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 3,
                'options' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all()],
            'is_taxable' => ['label' => 'Taxable', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'pf_applicable' => ['label' => 'Part of PF wages', 'type' => 'checkbox', 'col' => 3],
            'esi_applicable' => ['label' => 'Part of ESI wages', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'is_prorata' => ['label' => 'Pro-rata on paid days', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'show_on_payslip' => ['label' => 'Show on payslip', 'type' => 'checkbox', 'col' => 3, 'default' => true],
            'gratuity_applicable' => ['label' => 'Part of gratuity wages', 'type' => 'checkbox', 'col' => 3],
            'bonus_applicable' => ['label' => 'Part of bonus wages', 'type' => 'checkbox', 'col' => 3],
            'is_variable' => ['label' => 'Variable pay (not part of fixed gross)', 'type' => 'checkbox', 'col' => 3],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function beforeSave(array $data, ?\Illuminate\Database\Eloquent\Model $model): array
    {
        $data['code'] = Str::upper($data['code']);
        $data['is_statutory'] = ! empty($data['statutory_type']);
        $data['payable_months'] = ! empty($data['payable_months']) ? array_map('intval', $data['payable_months']) : null;
        $data['default_value'] ??= 0;
        if ($data['is_statutory']) $data['default_calc_type'] = 'statutory';
        foreach (['default_formula', 'condition'] as $k) {
            if (! empty($data[$k]) && ($err = app(\App\Services\FormulaEvaluator::class)->validate($data[$k], array_merge(SalaryStructureController::VARS,
                SalaryComponent::pluck('code')->map(fn ($c) => strtoupper($c))->all(), SalaryComponent::pluck('code')->map(fn ($c) => strtoupper($c).'_EARNED')->all())))) {
                throw \Illuminate\Validation\ValidationException::withMessages([$k => $err]);
            }
        }
        return $data;
    }

    protected function columns(): array
    {
        return [
            'Code' => fn ($r) => $r->code,
            'Component' => fn ($r) => $r->name,
            'Type' => fn ($r) => (SalaryComponent::TYPES[$r->type] ?? $r->type).($r->statutory_type ? ' · '.$r->statutory_type : ''),
            'Default Rule' => fn ($r) => match ($r->default_calc_type) { 'fixed' => '₹'.number_format($r->default_value), 'percent_of_gross' => $r->default_value.'% of gross',
                'formula' => $r->default_formula, 'balance' => 'Balance', 'statutory' => 'Statutory', default => '-' },
            'Condition' => fn ($r) => $r->condition ?: '-',
            'PF' => fn ($r) => $r->pf_applicable ? 'Yes' : '-',
            'ESI' => fn ($r) => $r->esi_applicable ? 'Yes' : '-',
            'Taxable' => fn ($r) => $r->is_taxable ? 'Yes' : 'No',
            'Pro-rata' => fn ($r) => $r->is_prorata ? 'Yes' : 'No',
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
