<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\SalaryStructureRule;
use App\Services\FormulaEvaluator;
use App\Services\SalaryCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Salary structures (PRD §10.2) with per-component fixed / % / formula /
 * balance / statutory rules, applicability conditions and rounding, plus the
 * mapping of structures to grade / designation / department / branch.
 */
class SalaryStructureController extends Controller
{
    public const VARS = ['GROSS', 'CTC', 'MONTH_DAYS', 'PAID_DAYS', 'LOP_DAYS', 'OT_HOURS', 'LATE_MARKS', 'SERVICE_YEARS', 'AGE', 'IS_FEMALE', 'MONTH', 'EARNED_GROSS'];

    public function index()
    {
        return view('payroll.structures.index', [
            'structures' => SalaryStructure::withCount('items')->with('grades')->get(),
            'rules' => SalaryStructureRule::with(['structure', 'grade', 'designation', 'department', 'branch'])->orderByDesc('priority')->get(),
            'grades' => Grade::orderBy('level')->get(),
            'designations' => Designation::orderBy('name')->get(),
            'departments' => Department::orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('payroll.structures.form', $this->formData(new SalaryStructure(['is_active' => true])));
    }

    public function store(Request $request, FormulaEvaluator $f)
    {
        $data = $this->validated($request, $f);
        $s = DB::transaction(function () use ($data) {
            $s = SalaryStructure::create($data['header']);
            $s->items()->createMany($data['items']);
            return $s;
        });
        return redirect()->route('salary-structures.edit', $s)->with('success', 'Salary structure created.');
    }

    public function edit(SalaryStructure $salaryStructure)
    {
        return view('payroll.structures.form', $this->formData($salaryStructure->load('items.component')));
    }

    public function update(Request $request, SalaryStructure $salaryStructure, FormulaEvaluator $f)
    {
        $data = $this->validated($request, $f, $salaryStructure);
        DB::transaction(function () use ($salaryStructure, $data) {
            $salaryStructure->update($data['header']);
            $salaryStructure->items()->delete();
            $salaryStructure->items()->createMany($data['items']);
        });
        return back()->with('success', 'Salary structure updated. Locked payroll keeps the values it was calculated with.');
    }

    /** AJAX: full-month breakup incl. statutory for a gross (optionally for a specific employee). */
    public function preview(Request $request, SalaryStructure $salaryStructure, SalaryCalculator $calc)
    {
        $gross = (float) $request->input('gross', 0);
        $e = $request->filled('employee_id') ? Employee::find($request->employee_id) : null;
        $e ??= new Employee(['company_id' => $salaryStructure->company_id, 'pf_applicable' => true, 'esi_applicable' => true, 'pt_applicable' => true]);
        if ($request->filled('branch_id')) $e->setRelation('branch', Branch::find($request->branch_id));

        $items = $calc->effectiveItems($salaryStructure, null, $request->input('overrides'));
        $r = $calc->compute($e, $gross, $gross * 12, $items, ['month_days' => 30, 'paid_days' => 30, 'with_tds' => false]);
        return response()->json([
            'rows' => collect($r['lines'])->map(fn ($l) => ['code' => $l['code'], 'name' => $l['name'], 'type' => $l['type'], 'monthly' => $l['amount'], 'annual' => $l['amount'] * 12])->values(),
            'gross' => $r['gross'], 'deductions' => $r['deductions'], 'net' => $r['net'], 'employer' => $r['employer'],
            'ctc_monthly' => round($r['gross'] + $r['employer'], 2), 'difference' => round($gross - collect($r['lines'])->where('type', 'earning')->sum('full_amount'), 2),
        ]);
    }

    // ---- structure assignment rules
    public function storeRule(Request $request)
    {
        $data = $request->validate([
            'salary_structure_id' => 'required|tenant_exists:salary_structures',
            'grade_id' => 'nullable|tenant_exists:grades', 'designation_id' => 'nullable|tenant_exists:designations',
            'department_id' => 'nullable|tenant_exists:departments', 'branch_id' => 'nullable|tenant_exists:branches',
            'employee_category' => ['nullable', Rule::in(array_keys(config('hrms.employee_categories')))],
            'priority' => 'required|integer|min:0|max:999',
        ]);
        SalaryStructureRule::create($data);
        return back()->with('success', 'Structure mapping added.');
    }

    public function destroyRule(SalaryStructureRule $rule)
    {
        $rule->delete();
        return back()->with('success', 'Mapping removed.');
    }

    private function formData(SalaryStructure $s): array
    {
        return [
            'structure' => $s,
            'components' => SalaryComponent::where('is_active', true)->orderBy('type')->orderBy('sort_order')->get(),
            'vars' => self::VARS,
        ];
    }

    private function validated(Request $request, FormulaEvaluator $f, ?SalaryStructure $s = null): array
    {
        $header = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('salary_structures')->where('company_id', $this->companyId())->ignore($s?->id)],
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);
        $header['is_active'] = $request->boolean('is_active');

        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.salary_component_id' => 'required|tenant_exists:salary_components',
            'items.*.calc_type' => 'required|in:'.implode(',', array_keys(\App\Models\SalaryStructureItem::CALC_TYPES)),
            'items.*.amount' => 'nullable|numeric|min:0',
            'items.*.formula' => 'nullable|string|max:255',
            'items.*.condition' => 'nullable|string|max:255',
            'items.*.rounding' => 'nullable|in:'.implode(',', array_keys(SalaryComponent::ROUNDING)),
            'items.*.min_amount' => 'nullable|numeric|min:0',
            'items.*.max_amount' => 'nullable|numeric|min:0',
        ]);

        return ['header' => $header, 'items' => self::validateItems($request->input('items'), $f)];
    }

    /** Shared with the employee salary screen. */
    public static function validateItems(array $rows, FormulaEvaluator $f, string $prefix = 'items'): array
    {
        $components = SalaryComponent::pluck('code', 'id');
        $statutoryTypes = SalaryComponent::pluck('statutory_type', 'id');
        $known = self::VARS;
        foreach ($components as $code) { $known[] = strtoupper($code); $known[] = strtoupper($code).'_EARNED'; }

        $items = [];
        $balance = 0;
        $seen = [];
        foreach (array_values($rows) as $i => $row) {
            $cid = $row['salary_component_id'];
            $code = $components[$cid] ?? '?';
            if (in_array($cid, $seen)) throw ValidationException::withMessages(["$prefix.$i.salary_component_id" => "{$code} is added twice."]);
            $seen[] = $cid;

            if ($row['calc_type'] === 'formula' || ($row['calc_type'] === 'statutory' && ! empty($row['formula']))) {
                if ($err = $f->validate((string) ($row['formula'] ?? ''), $known)) {
                    throw ValidationException::withMessages(["$prefix.$i.formula" => "{$code}: {$err}"]);
                }
            }
            if (! empty($row['condition']) && ($err = $f->validate($row['condition'], $known))) {
                throw ValidationException::withMessages(["$prefix.$i.condition" => "{$code} condition: {$err}"]);
            }
            if ($row['calc_type'] === 'statutory' && empty($statutoryTypes[$cid])) {
                throw ValidationException::withMessages(["$prefix.$i.calc_type" => "{$code} is not a statutory component (set its Statutory type in Salary Components)."]);
            }
            if ($row['calc_type'] === 'balance') $balance++;

            $items[] = [
                'salary_component_id' => $cid, 'calc_type' => $row['calc_type'], 'amount' => $row['amount'] ?? 0,
                'formula' => in_array($row['calc_type'], ['formula', 'statutory'], true) ? ($row['formula'] ?? null) : null,
                'condition' => $row['condition'] ?? null, 'rounding' => $row['rounding'] ?? null,
                'min_amount' => $row['min_amount'] ?? null, 'max_amount' => $row['max_amount'] ?? null, 'sort_order' => ($i + 1) * 10,
            ];
        }
        if ($balance > 1) throw ValidationException::withMessages([$prefix => 'Only one component can be the balancing figure.']);
        return $items;
    }
}
