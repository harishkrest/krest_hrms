<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\TaxDeclaration;
use App\Services\SalaryCalculator;
use App\Services\TdsService;
use Illuminate\Http\Request;

/** Income-tax regime & investment declarations used for monthly TDS projection. */
class TaxDeclarationController extends Controller
{
    public function index(Request $request)
    {
        $fy = $request->input('fy', TdsService::financialYear(now()->year, now()->month));
        $decls = TaxDeclaration::where('financial_year', $fy)->get()->keyBy('employee_id');
        return view('payroll.tax-declarations', [
            'fy' => $fy, 'decls' => $decls,
            'employees' => Employee::active()->with('department')->search($request->q)->orderBy('employee_code')->paginate(30)->withQueryString(),
        ]);
    }

    public function edit(Employee $employee, Request $request, SalaryCalculator $calc)
    {
        $fy = $request->input('fy', TdsService::financialYear(now()->year, now()->month));
        $decl = TaxDeclaration::firstOrNew(['employee_id' => $employee->id, 'financial_year' => $fy], ['regime' => 'new', 'items' => []]);

        // live projection for the current month
        $projection = null;
        if ($decl->exists && ($sal = $employee->salaryOn(today())) && $sal->structure) {
            $r = $calc->compute($employee, $sal->monthly_gross, $sal->annual_ctc, $calc->effectiveItems($sal->structure, $sal),
                ['month_days' => today()->daysInMonth, 'paid_days' => today()->daysInMonth, 'year' => now()->year, 'month' => now()->month], $sal->pf_on_actual_wages);
            $projection = $r['tds'];
        }
        return view('payroll.tax-declaration-form', ['employee' => $employee, 'decl' => $decl, 'fy' => $fy, 'projection' => $projection]);
    }

    public function update(Employee $employee, Request $request)
    {
        $rules = ['financial_year' => 'required|regex:/^\d{4}-\d{2}$/', 'regime' => 'required|in:new,old',
            'previous_employer_income' => 'nullable|numeric|min:0', 'previous_employer_tds' => 'nullable|numeric|min:0',
            'status' => 'required|in:draft,submitted,verified'];
        foreach (array_keys(TaxDeclaration::ITEMS) as $k) $rules["items.$k"] = 'nullable|numeric|min:0';
        $data = $request->validate($rules);
        $items = array_map(fn ($v) => (float) $v, array_filter($data['items'] ?? [], fn ($v) => $v !== null));
        $items['metro'] = $request->boolean('metro');

        TaxDeclaration::updateOrCreate(['employee_id' => $employee->id, 'financial_year' => $data['financial_year']], [
            'regime' => $data['regime'], 'items' => $items, 'status' => $data['status'],
            'previous_employer_income' => $data['previous_employer_income'] ?? 0, 'previous_employer_tds' => $data['previous_employer_tds'] ?? 0,
            'verified_by' => $data['status'] === 'verified' ? $request->user()->id : null,
        ]);
        return back()->with('success', 'Tax declaration saved. TDS is recalculated in the next payroll run.');
    }
}
