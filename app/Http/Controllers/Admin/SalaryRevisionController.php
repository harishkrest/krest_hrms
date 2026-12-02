<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\SalaryRevision;
use App\Models\SalaryStructure;
use App\Services\SalaryRevisionService;
use Illuminate\Http\Request;

/** Individual and bulk (grade / department wise) salary revisions with approval, arrears and letters. */
class SalaryRevisionController extends Controller
{
    public function index(Request $request)
    {
        return view('payroll.revisions', [
            'revisions' => SalaryRevision::with(['employee.grade', 'structure'])
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->batch, fn ($q, $b) => $q->where('batch', $b))
                ->latest()->paginate(30)->withQueryString(),
            'employees' => Employee::active()->orderBy('first_name')->get(),
            'structures' => SalaryStructure::where('is_active', true)->get(),
            'grades' => Grade::orderBy('level')->get(), 'departments' => Department::orderBy('name')->get(),
            'designations' => Designation::orderBy('name')->get(), 'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SalaryRevisionService $service)
    {
        $data = $request->validate([
            'employee_id' => 'required|tenant_exists:employees',
            'salary_structure_id' => 'nullable|tenant_exists:salary_structures',
            'monthly_gross' => 'required|numeric|min:1',
            'annual_ctc' => 'nullable|numeric|min:1',
            'effective_from' => 'required|date',
            'revision_type' => 'required|in:increment,promotion,correction',
            'reason' => 'nullable|string|max:500',
        ]);
        $rev = $service->propose(Employee::findOrFail($data['employee_id']), $data);
        return back()->with('success', $rev->status === 'approved'
            ? 'Revision approved and applied'.($rev->arrears_amount > 0 ? '; arrears ₹'.number_format($rev->arrears_amount).' added to the next payroll.' : '.')
            : 'Revision sent for approval.');
    }

    public function bulk(Request $request, SalaryRevisionService $service)
    {
        $data = $request->validate([
            'grade_id' => 'nullable|tenant_exists:grades', 'department_id' => 'nullable|tenant_exists:departments',
            'designation_id' => 'nullable|tenant_exists:designations', 'branch_id' => 'nullable|tenant_exists:branches',
            'mode' => 'required|in:percent,amount', 'value' => 'required|numeric|min:0.01|max:1000000',
            'effective_from' => 'required|date', 'revision_type' => 'required|in:increment,promotion,correction', 'reason' => 'nullable|string|max:500',
        ]);
        $r = $service->bulk($data, $data['mode'], (float) $data['value'], $data['effective_from'], $data['revision_type'], $data['reason'] ?? null);
        return redirect()->route('salary-revisions.index', ['batch' => $r['batch']])->with('success', "{$r['count']} revision(s) created in batch {$r['batch']}.");
    }

    public function letter(SalaryRevision $revision)
    {
        abort_unless($revision->status === 'approved', 403, 'Letter is available after approval.');
        return view('payroll.revision-letter', ['rev' => $revision->load(['employee.designation', 'employee.department', 'structure']), 'company' => Company::current()]);
    }
}
