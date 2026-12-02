<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeMovement;
use App\Models\EmployeeSalary;
use App\Models\Grade;
use App\Models\SalaryStructure;
use App\Models\Shift;
use App\Models\User;
use App\Services\LeaveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $cid = $this->companyId();
        $employees = Employee::with(['department', 'designation', 'grade', 'branch'])
            ->where('company_id', $cid)
            ->search($request->q)
            ->when($request->department_id, fn ($q, $v) => $q->where('department_id', $v))
            ->when($request->branch_id, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($request->grade_id, fn ($q, $v) => $q->where('grade_id', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->orderBy('employee_code')
            ->paginate(20)->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'departments' => Department::where('company_id', $cid)->orderBy('name')->get(),
            'branches' => Branch::where('company_id', $cid)->orderBy('name')->get(),
            'grades' => Grade::where('company_id', $cid)->orderBy('level')->get(),
        ]);
    }

    public function create()
    {
        return view('employees.form', $this->formData(new Employee([
            'employee_code' => Employee::nextCode(),
            'date_of_joining' => today(),
            'status' => 'probation',
            'employee_category' => 'permanent',
            'mobile_attendance' => true,
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $salary = $request->validate([
            'salary_structure_id' => 'nullable|exists:salary_structures,id',
            'annual_ctc' => 'nullable|numeric|min:0',
            'monthly_gross' => 'nullable|numeric|min:0',
        ]);
        $login = $request->validate([
            'create_login' => 'nullable|boolean',
            'login_email' => 'nullable|required_if:create_login,1|email|unique:users,email',
            'login_password' => 'nullable|required_if:create_login,1|string|min:8',
            'login_role' => ['nullable', Rule::in(array_keys(config('hrms.roles')))],
        ]);

        $this->guardGradeBand($data['grade_id'] ?? null, $salary['annual_ctc'] ?? null);

        $employee = DB::transaction(function () use ($request, $data, $salary, $login) {
            $data['company_id'] = $this->companyId();
            if ($request->hasFile('photo')) {
                $data['photo_path'] = $request->file('photo')->store('employees/photos', 'public');
            }
            if (! empty($data['grade_id']) && empty($data['notice_period_days'])) {
                $data['notice_period_days'] = Grade::find($data['grade_id'])?->notice_period_days;
            }
            if (! empty($login['create_login'])) {
                $user = User::create([
                    'name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
                    'email' => $login['login_email'],
                    'mobile' => $data['mobile'] ?? null,
                    'password' => $login['login_password'],
                    'role' => $login['login_role'] ?? 'employee',
                ]);
                $data['user_id'] = $user->id;
            }

            $employee = Employee::create($data);

            EmployeeMovement::create([
                'employee_id' => $employee->id, 'type' => 'joining', 'effective_date' => $employee->date_of_joining,
                'to_grade_id' => $employee->grade_id, 'to_designation_id' => $employee->designation_id,
                'to_department_id' => $employee->department_id, 'to_branch_id' => $employee->branch_id,
                'created_by' => auth()->id(),
            ]);

            $structureId = $salary['salary_structure_id'] ?? $employee->grade?->salary_structure_id;
            if ($structureId && ! empty($salary['monthly_gross'])) {
                EmployeeSalary::create([
                    'employee_id' => $employee->id, 'salary_structure_id' => $structureId,
                    'annual_ctc' => $salary['annual_ctc'] ?: $salary['monthly_gross'] * 12,
                    'monthly_gross' => $salary['monthly_gross'],
                    'effective_from' => $employee->date_of_joining, 'revision_type' => 'joining',
                    'created_by' => auth()->id(),
                ]);
            }
            return $employee;
        });

        return redirect()->route('employees.show', $employee)->with('success', "Employee {$employee->employee_code} created.");
    }

    public function show(Employee $employee, LeaveService $leave)
    {
        $employee->load(['department', 'designation', 'grade', 'branch', 'shift', 'manager', 'user',
            'salaries.structure', 'documents', 'movements.toGrade', 'movements.toDesignation', 'movements.fromGrade']);

        $month = today()->startOfMonth();
        return view('employees.show', [
            'employee' => $employee,
            'attendance' => Attendance::where('employee_id', $employee->id)
                ->whereBetween('date', [$month->toDateString(), today()->toDateString()])
                ->orderByDesc('date')->get(),
            'leaveSummary' => $leave->summary($employee),
            'leaveHistory' => $employee->leaveApplications()->with('leaveType')->latest()->limit(10)->get(),
            'structures' => SalaryStructure::where('company_id', $this->companyId())->where('is_active', true)->get(),
            'payslips' => $employee->payslips()->with('run')->latest()->limit(12)->get(),
        ]);
    }

    public function edit(Employee $employee)
    {
        return view('employees.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $this->validated($request, $employee);
        $effective = $request->validate(['movement_effective_date' => 'nullable|date'])['movement_effective_date'] ?? today();

        DB::transaction(function () use ($request, $data, $employee, $effective) {
            if ($request->hasFile('photo')) {
                if ($employee->photo_path) Storage::disk('public')->delete($employee->photo_path);
                $data['photo_path'] = $request->file('photo')->store('employees/photos', 'public');
            }
            // Sensitive fields left blank on edit keep their stored value.
            foreach (['pan', 'aadhaar', 'bank_account_number'] as $f) {
                if (blank($data[$f] ?? null)) unset($data[$f]);
            }

            $tracked = ['grade_id', 'designation_id', 'department_id', 'branch_id'];
            $before = $employee->only($tracked);
            $employee->update($data);
            $after = $employee->only($tracked);

            if ($before != $after) {
                $type = match (true) {
                    $before['grade_id'] != $after['grade_id'] => $this->gradeDirection($before['grade_id'], $after['grade_id']),
                    $before['branch_id'] != $after['branch_id'] || $before['department_id'] != $after['department_id'] => 'transfer',
                    default => 'redesignation',
                };
                EmployeeMovement::create([
                    'employee_id' => $employee->id, 'type' => $type, 'effective_date' => $effective,
                    'from_grade_id' => $before['grade_id'], 'to_grade_id' => $after['grade_id'],
                    'from_designation_id' => $before['designation_id'], 'to_designation_id' => $after['designation_id'],
                    'from_department_id' => $before['department_id'], 'to_department_id' => $after['department_id'],
                    'from_branch_id' => $before['branch_id'], 'to_branch_id' => $after['branch_id'],
                    'remarks' => $request->input('movement_remarks'), 'created_by' => auth()->id(),
                ]);
            }

            if ($employee->user) {
                $employee->user->update(['name' => $employee->full_name, 'mobile' => $employee->mobile]);
            }
        });

        return redirect()->route('employees.show', $employee)->with('success', 'Employee updated.');
    }

    public function destroy(Employee $employee)
    {
        $employee->update(['status' => 'inactive']);
        $employee->user?->update(['is_active' => false]);
        $employee->user?->tokens()->delete();
        $employee->delete();
        return redirect()->route('employees.index')->with('success', 'Employee deactivated.');
    }

    /** New effective-dated salary row (revision / increment / promotion). History is kept. */
    public function storeSalary(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'salary_structure_id' => 'required|exists:salary_structures,id',
            'annual_ctc' => 'required|numeric|min:0',
            'monthly_gross' => 'required|numeric|min:0',
            'effective_from' => 'required|date',
            'revision_type' => 'required|in:joining,increment,promotion,correction',
            'remarks' => 'nullable|string|max:500',
        ]);
        $this->guardGradeBand($employee->grade_id, $data['annual_ctc']);

        EmployeeSalary::create($data + ['employee_id' => $employee->id, 'created_by' => auth()->id(), 'status' => 'approved']);
        return back()->with('success', 'Salary revision saved effective '.$data['effective_from'].'.');
    }

    public function storeDocument(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'category' => 'required|string|max:40',
            'title' => 'required|string|max:120',
            'file' => 'required|file|max:5120|mimes:pdf,jpg,jpeg,png,doc,docx',
            'expiry_date' => 'nullable|date',
        ]);
        $latest = $employee->documents()->where('category', $data['category'])->max('version') ?? 0;
        $employee->documents()->create([
            'category' => $data['category'], 'title' => $data['title'], 'expiry_date' => $data['expiry_date'] ?? null,
            'file_path' => $request->file('file')->store("employees/{$employee->id}/docs", 'local'),
            'version' => $latest + 1,
        ]);
        return back()->with('success', 'Document uploaded.');
    }

    public function downloadDocument(Employee $employee, EmployeeDocument $document)
    {
        abort_unless($document->employee_id == $employee->id, 404);
        return Storage::disk('local')->download($document->file_path, $document->title.'.'.pathinfo($document->file_path, PATHINFO_EXTENSION));
    }

    public function verifyDocument(Employee $employee, EmployeeDocument $document, Request $request)
    {
        abort_unless($document->employee_id == $employee->id, 404);
        $document->update(['status' => $request->input('status') === 'rejected' ? 'rejected' : 'verified',
            'verified_by' => auth()->id(), 'verified_at' => now()]);
        return back()->with('success', 'Document '.$document->status.'.');
    }

    // ------------------------------------------------------------------
    private function formData(Employee $employee): array
    {
        $cid = $this->companyId();
        return [
            'employee' => $employee,
            'branches' => Branch::where('company_id', $cid)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::where('company_id', $cid)->where('is_active', true)->orderBy('name')->get(),
            'designations' => Designation::where('company_id', $cid)->where('is_active', true)->orderBy('name')->get(),
            'grades' => Grade::where('company_id', $cid)->where('is_active', true)->orderBy('level')->get(),
            'shifts' => Shift::where('company_id', $cid)->where('is_active', true)->get(),
            'managers' => Employee::where('company_id', $cid)->active()->where('id', '!=', $employee->id ?? 0)->orderBy('first_name')->get(),
            'structures' => SalaryStructure::where('company_id', $cid)->where('is_active', true)->get(),
        ];
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:20', Rule::unique('employees')->ignore($employee?->id)],
            'first_name' => 'required|string|max:60',
            'middle_name' => 'nullable|string|max:60',
            'last_name' => 'nullable|string|max:60',
            'photo' => 'nullable|image|max:2048',
            'date_of_birth' => 'nullable|date|before:today',
            'gender' => 'nullable|in:Male,Female,Other',
            'marital_status' => 'nullable|string|max:15',
            'blood_group' => 'nullable|string|max:5',
            'personal_email' => 'nullable|email',
            'official_email' => 'nullable|email',
            'mobile' => 'nullable|string|max:20',
            'alternate_mobile' => 'nullable|string|max:20',
            'current_address' => 'nullable|string|max:500',
            'permanent_address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:60',
            'state' => 'nullable|string|max:60',
            'pincode' => 'nullable|string|max:10',
            'emergency_contact_name' => 'nullable|string|max:100',
            'emergency_contact_relation' => 'nullable|string|max:30',
            'emergency_contact_mobile' => 'nullable|string|max:20',
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'aadhaar' => ['nullable', 'digits:12'],
            'uan' => 'nullable|string|max:20',
            'pf_number' => 'nullable|string|max:30',
            'esic_number' => 'nullable|string|max:20',
            'branch_id' => 'required|exists:branches,id',
            'department_id' => 'required|exists:departments,id',
            'designation_id' => 'required|exists:designations,id',
            'grade_id' => 'required|exists:grades,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'reporting_manager_id' => 'nullable|exists:employees,id',
            'employee_category' => ['required', Rule::in(array_keys(config('hrms.employee_categories')))],
            'date_of_joining' => 'required|date',
            'probation_end_date' => 'nullable|date|after_or_equal:date_of_joining',
            'confirmation_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date',
            'notice_period_days' => 'nullable|integer|min:0|max:365',
            'status' => 'required|in:active,probation,notice,inactive,exited',
            'exit_date' => 'nullable|date',
            'bank_name' => 'nullable|string|max:80',
            'bank_account_holder' => 'nullable|string|max:120',
            'bank_account_number' => 'nullable|string|max:30',
            'bank_ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_branch' => 'nullable|string|max:80',
        ], [
            'pan.regex' => 'PAN must look like ABCDE1234F.',
            'bank_ifsc.regex' => 'IFSC must look like HDFC0001234.',
        ]);

        foreach (['pf_applicable', 'esi_applicable', 'pt_applicable', 'mobile_attendance', 'selfie_required', 'allow_any_branch', 'is_field_employee'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        unset($data['photo']);

        if (! empty($data['reporting_manager_id']) && $employee && (int) $data['reporting_manager_id'] === $employee->id) {
            throw ValidationException::withMessages(['reporting_manager_id' => 'An employee cannot report to themselves.']);
        }
        return $data;
    }

    private function guardGradeBand(?int $gradeId, ?float $annualCtc): void
    {
        if (! $gradeId || ! $annualCtc) return;
        $grade = Grade::find($gradeId);
        if ($grade && ! $grade->allowsCtc($annualCtc)) {
            throw ValidationException::withMessages([
                'annual_ctc' => sprintf('CTC ₹%s is outside grade %s band (₹%s - ₹%s).', number_format($annualCtc),
                    $grade->code, number_format($grade->min_salary), number_format($grade->max_salary)),
            ]);
        }
    }

    private function gradeDirection(?int $from, ?int $to): string
    {
        $f = Grade::find($from)?->level ?? 0;
        $t = Grade::find($to)?->level ?? 0;
        return $t >= $f ? 'promotion' : 'demotion';
    }
}
