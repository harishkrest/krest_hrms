<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Services\FormulaEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reusable salary templates (PRD §10.2) with formula-based components (§10.4). */
class SalaryStructureController extends Controller
{
    public function index()
    {
        $cid = $this->companyId();
        return view('payroll.structures.index', [
            'structures' => SalaryStructure::where('company_id', $cid)->withCount('items')->with('grades')->get(),
            'grades' => Grade::where('company_id', $cid)->with('salaryStructure')->orderBy('level')->get(),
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
            $s = SalaryStructure::create($data['header'] + ['company_id' => $this->companyId()]);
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
        return back()->with('success', 'Salary structure updated. Already-locked payroll is not affected.');
    }

    /** AJAX: breakdown of a monthly gross against the structure (used on structure and employee pages). */
    public function preview(Request $request, SalaryStructure $salaryStructure, FormulaEvaluator $f)
    {
        $gross = (float) $request->input('gross', 0);
        $vars = ['GROSS' => $gross, 'CTC' => $gross * 12, 'MONTH_DAYS' => 30, 'PAID_DAYS' => 30];
        $rows = [];
        $sum = 0;
        $items = $salaryStructure->items()->with('component')->get()->filter(fn ($i) => $i->component?->type === 'earning');
        $ordered = $items->reject(fn ($i) => $i->calc_type === 'balance')->concat($items->filter(fn ($i) => $i->calc_type === 'balance'));

        foreach ($ordered as $it) {
            $v = match ($it->calc_type) {
                'fixed' => $it->amount,
                'percent_of_gross' => $gross * $it->amount / 100,
                'formula' => $f->evaluate((string) $it->formula, $vars, false),
                'balance' => max(0, $gross - $sum),
                default => 0,
            };
            if ($it->min_amount !== null && $v < $it->min_amount) $v = $it->min_amount;
            if ($it->max_amount && $v > $it->max_amount) $v = $it->max_amount;
            $v = round($v, 2);
            $vars[strtoupper($it->component->code)] = $v;
            $sum += $v;
            $rows[] = ['code' => $it->component->code, 'name' => $it->component->name, 'monthly' => $v, 'annual' => $v * 12];
        }

        return response()->json(['rows' => $rows, 'total' => round($sum, 2), 'difference' => round($gross - $sum, 2)]);
    }

    private function formData(SalaryStructure $s): array
    {
        return [
            'structure' => $s,
            'components' => SalaryComponent::where('company_id', $this->companyId())->where('is_active', true)
                ->where('is_statutory', false)->orderBy('type')->orderBy('sort_order')->get(),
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
            'items.*.salary_component_id' => 'required|exists:salary_components,id',
            'items.*.calc_type' => 'required|in:fixed,percent_of_gross,formula,balance',
            'items.*.amount' => 'nullable|numeric|min:0',
            'items.*.formula' => 'nullable|string|max:255',
            'items.*.min_amount' => 'nullable|numeric|min:0',
            'items.*.max_amount' => 'nullable|numeric|min:0',
        ]);

        $codes = SalaryComponent::where('company_id', $this->companyId())->pluck('code', 'id');
        $known = ['GROSS', 'CTC', 'MONTH_DAYS', 'PAID_DAYS', 'EARNED_GROSS'];
        $items = [];
        $balanceCount = 0;
        $seen = [];

        foreach (array_values($request->input('items')) as $i => $row) {
            $code = $codes[$row['salary_component_id']] ?? null;
            if (in_array($row['salary_component_id'], $seen)) {
                throw ValidationException::withMessages(["items.$i.salary_component_id" => "{$code} is added twice."]);
            }
            $seen[] = $row['salary_component_id'];

            if ($row['calc_type'] === 'formula') {
                if ($err = $f->validate((string) ($row['formula'] ?? ''), $known)) {
                    throw ValidationException::withMessages(["items.$i.formula" => "{$code}: {$err} Only components listed above it can be referenced."]);
                }
            }
            if ($row['calc_type'] === 'balance') $balanceCount++;

            $known[] = strtoupper((string) $code);
            $items[] = [
                'salary_component_id' => $row['salary_component_id'],
                'calc_type' => $row['calc_type'],
                'amount' => $row['amount'] ?? 0,
                'formula' => $row['calc_type'] === 'formula' ? $row['formula'] : null,
                'min_amount' => $row['min_amount'] ?? null,
                'max_amount' => $row['max_amount'] ?? null,
                'sort_order' => ($i + 1) * 10,
            ];
        }
        if ($balanceCount > 1) {
            throw ValidationException::withMessages(['items' => 'Only one component can be the balancing figure.']);
        }

        return ['header' => $header, 'items' => $items];
    }
}
