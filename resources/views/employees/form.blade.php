@extends('layouts.app')
@section('title', $employee->exists ? 'Edit '.$employee->full_name : 'Add Employee')

@section('content')
@php
    $e = $employee;
    $opt = fn ($c, $label = 'name') => $c->mapWithKeys(fn ($x) => [$x->id => is_callable($label) ? $label($x) : $x->{$label}])->all();
@endphp
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="page-title">{{ $e->exists ? 'Edit Employee · '.$e->employee_code : 'Add Employee' }}</h1>
    <a href="{{ $e->exists ? route('employees.show', $e) : route('employees.index') }}" class="btn btn-light btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
</div>

<form method="POST" action="{{ $e->exists ? route('employees.update', $e) : route('employees.store') }}" enctype="multipart/form-data">
    @csrf
    @if ($e->exists) @method('PUT') @endif

    <div class="card">
        <div class="card-header p-0">
            <ul class="nav nav-tabs card-header-tabs m-0 px-3 pt-2" role="tablist">
                @foreach (['personal' => 'Personal', 'employment' => 'Employment', 'statutory' => 'Statutory & Bank', 'attendance' => 'Attendance Rules'] + ($e->exists ? [] : ['salary' => 'Salary & Login']) as $k => $l)
                    <li class="nav-item"><button type="button" class="nav-link {{ $loop->first ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-{{ $k }}">{{ $l }}</button></li>
                @endforeach
            </ul>
        </div>
        <div class="card-body tab-content">
            {{-- PERSONAL --}}
            <div class="tab-pane fade show active" id="tab-personal"><div class="row g-3">
                <div class="col-md-2 text-center">
                    @if ($e->photo_url)<img src="{{ $e->photo_url }}" class="rounded-circle mb-2" style="width:90px;height:90px;object-fit:cover">
                    @else<div class="avatar mx-auto mb-2" style="width:90px;height:90px;font-size:1.6rem"><i class="bi bi-person"></i></div>@endif
                    <input type="file" name="photo" accept="image/*" class="form-control form-control-sm">
                </div>
                <div class="col-md-10"><div class="row g-3">
                    <x-field name="employee_code" label="Employee ID" :value="$e->employee_code" required col="3"/>
                    <x-field name="first_name" label="First Name" :value="$e->first_name" required col="3"/>
                    <x-field name="middle_name" label="Middle Name" :value="$e->middle_name" col="3"/>
                    <x-field name="last_name" label="Last Name" :value="$e->last_name" col="3"/>
                    <x-field name="date_of_birth" label="Date of Birth" type="date" :value="$e->date_of_birth" col="3"/>
                    <x-field name="gender" label="Gender" :value="$e->gender" :options="['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other']" col="3"/>
                    <x-field name="marital_status" label="Marital Status" :value="$e->marital_status" :options="['Single' => 'Single', 'Married' => 'Married', 'Divorced' => 'Divorced', 'Widowed' => 'Widowed']" col="3"/>
                    <x-field name="blood_group" label="Blood Group" :value="$e->blood_group" :options="array_combine($bg = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], $bg)" col="3"/>
                </div></div>
                <x-field name="mobile" label="Mobile" :value="$e->mobile" col="3"/>
                <x-field name="alternate_mobile" label="Alternate Mobile" :value="$e->alternate_mobile" col="3"/>
                <x-field name="official_email" label="Official Email" type="email" :value="$e->official_email" col="3"/>
                <x-field name="personal_email" label="Personal Email" type="email" :value="$e->personal_email" col="3"/>
                <x-field name="current_address" label="Current Address" type="textarea" :value="$e->current_address" col="6"/>
                <x-field name="permanent_address" label="Permanent Address" type="textarea" :value="$e->permanent_address" col="6"/>
                <x-field name="city" label="City" :value="$e->city" col="4"/>
                <x-field name="state" label="State" :value="$e->state" col="4"/>
                <x-field name="pincode" label="PIN Code" :value="$e->pincode" col="4"/>
                <x-field name="emergency_contact_name" label="Emergency Contact" :value="$e->emergency_contact_name" col="4"/>
                <x-field name="emergency_contact_relation" label="Relationship" :value="$e->emergency_contact_relation" col="4"/>
                <x-field name="emergency_contact_mobile" label="Emergency Mobile" :value="$e->emergency_contact_mobile" col="4"/>
            </div></div>

            {{-- EMPLOYMENT --}}
            <div class="tab-pane fade" id="tab-employment"><div class="row g-3">
                <x-field name="branch_id" label="Branch" :value="$e->branch_id" :options="$opt($branches)" required/>
                <x-field name="department_id" label="Department" :value="$e->department_id" :options="$opt($departments)" required/>
                <x-field name="designation_id" label="Designation" :value="$e->designation_id" :options="$opt($designations)" required id="designationSelect"/>
                <x-field name="grade_id" label="Grade" :value="$e->grade_id" :options="$opt($grades, fn ($g) => $g->code.' - '.$g->name)" required/>
                <x-field name="reporting_manager_id" label="Reporting Manager" :value="$e->reporting_manager_id" :options="$opt($managers, fn ($m) => $m->full_name.' ('.$m->employee_code.')')"/>
                <x-field name="shift_id" label="Shift" :value="$e->shift_id" :options="$opt($shifts, fn ($s) => $s->label())"/>
                <x-field name="employee_category" label="Employee Category" :value="$e->employee_category" :options="config('hrms.employee_categories')" required/>
                <x-field name="status" label="Employment Status" :value="$e->status" :options="['probation' => 'Probation', 'active' => 'Active (Confirmed)', 'notice' => 'Notice Period', 'inactive' => 'Inactive', 'exited' => 'Exited']" required/>
                <x-field name="date_of_joining" label="Date of Joining" type="date" :value="$e->date_of_joining" required/>
                <x-field name="probation_end_date" label="Probation End" type="date" :value="$e->probation_end_date"/>
                <x-field name="confirmation_date" label="Confirmation Date" type="date" :value="$e->confirmation_date"/>
                <x-field name="contract_end_date" label="Contract End" type="date" :value="$e->contract_end_date"/>
                <x-field name="notice_period_days" label="Notice Period (days)" type="number" :value="$e->notice_period_days" help="Blank = grade default"/>
                <x-field name="exit_date" label="Exit Date" type="date" :value="$e->exit_date"/>
                @if ($e->exists)
                    <div class="col-12"><div class="alert alert-info small mb-0">
                        Changing grade, designation, department or branch records a promotion / transfer in the employee's history.
                        Salary is not changed automatically - add a salary revision from the profile.
                    </div></div>
                    <x-field name="movement_effective_date" label="Movement Effective Date" type="date" :value="today()"/>
                    <x-field name="movement_remarks" label="Movement Remarks" col="8"/>
                @endif
            </div></div>

            {{-- STATUTORY --}}
            <div class="tab-pane fade" id="tab-statutory"><div class="row g-3">
                <x-field name="pan" label="PAN" :placeholder="$e->exists && $e->pan ? $e->maskedPan().' (leave blank to keep)' : 'ABCDE1234F'" style="text-transform:uppercase"/>
                <x-field name="aadhaar" label="Aadhaar" :placeholder="$e->exists && $e->aadhaar ? 'XXXX XXXX '.substr($e->aadhaar, -4).' (leave blank to keep)' : '12 digits'" help="Stored encrypted"/>
                <x-field name="uan" label="UAN" :value="$e->uan"/>
                <x-field name="pf_number" label="PF Member ID" :value="$e->pf_number"/>
                <x-field name="esic_number" label="ESIC IP Number" :value="$e->esic_number"/>
                <div class="col-md-4"></div>
                <x-field name="pf_applicable" label="PF applicable" type="checkbox" :value="$e->exists ? $e->pf_applicable : true" col="4"/>
                <x-field name="esi_applicable" label="ESI applicable" type="checkbox" :value="$e->exists ? $e->esi_applicable : true" col="4"/>
                <x-field name="pt_applicable" label="Professional Tax applicable" type="checkbox" :value="$e->exists ? $e->pt_applicable : true" col="4"/>
                <div class="col-12"><hr class="my-1"><h6 class="mb-0">Bank details</h6></div>
                <x-field name="bank_name" label="Bank Name" :value="$e->bank_name"/>
                <x-field name="bank_account_holder" label="Account Holder" :value="$e->bank_account_holder"/>
                <x-field name="bank_account_number" label="Account Number" :placeholder="$e->exists && $e->bank_account_number ? $e->maskedAccount().' (leave blank to keep)' : ''"/>
                <x-field name="bank_ifsc" label="IFSC" :value="$e->bank_ifsc" style="text-transform:uppercase"/>
                <x-field name="bank_branch" label="Bank Branch" :value="$e->bank_branch"/>
            </div></div>

            {{-- ATTENDANCE --}}
            <div class="tab-pane fade" id="tab-attendance"><div class="row g-3">
                <x-field name="mobile_attendance" label="Allow mobile check-in" type="checkbox" :value="$e->mobile_attendance" col="6"/>
                <x-field name="selfie_required" label="Selfie required for check-in" type="checkbox" :value="$e->selfie_required" col="6"/>
                <x-field name="allow_any_branch" label="Can check in at any branch" type="checkbox" :value="$e->allow_any_branch" col="6"/>
                <x-field name="is_field_employee" label="Field employee (no geofence restriction, flagged only)" type="checkbox" :value="$e->is_field_employee" col="6"/>
            </div></div>

            {{-- SALARY + LOGIN (create only) --}}
            @unless ($e->exists)
            <div class="tab-pane fade" id="tab-salary"><div class="row g-3">
                <x-field name="salary_structure_id" label="Salary Structure" :options="$opt($structures)" help="Blank = grade's default structure" id="structureSelect"/>
                <x-field name="monthly_gross" label="Monthly Gross (₹)" type="number" step="0.01" id="grossInput"/>
                <x-field name="annual_ctc" label="Annual CTC (₹)" type="number" step="0.01" help="Validated against the grade salary band"/>
                <div class="col-12"><div id="salaryPreview" class="small"></div></div>
                <div class="col-12"><hr class="my-1"><h6 class="mb-0">Mobile app / web login</h6></div>
                <x-field name="create_login" label="Create login for this employee" type="checkbox" :value="true" col="12"/>
                <x-field name="login_email" label="Login Email" type="email"/>
                <x-field name="login_password" label="Initial Password" type="password"/>
                <x-field name="login_role" label="Role" :value="'employee'" :options="config('hrms.roles')"/>
            </div></div>
            @endunless
        </div>
        <div class="card-footer bg-white text-end">
            <a href="{{ route('employees.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary"><i class="bi bi-check2"></i> Save Employee</button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
// Live salary breakdown from the structure (create screen).
const s = document.getElementById('structureSelect'), g = document.getElementById('grossInput'), out = document.getElementById('salaryPreview');
async function preview() {
    if (!s || !g || !s.value || !g.value) { if (out) out.innerHTML = ''; return; }
    const r = await fetch(`{{ url('salary-structures') }}/${s.value}/preview?gross=${g.value}`, { headers: { Accept: 'application/json' } });
    const d = await r.json();
    const ctc = document.querySelector('[name=annual_ctc]');
    if (ctc && !ctc.value) ctc.value = (g.value * 12).toFixed(2);
    out.innerHTML = '<table class="table table-sm w-auto"><thead><tr><th>Component</th><th class="text-end">Monthly</th><th class="text-end">Annual</th></tr></thead><tbody>' +
        d.rows.map(r => `<tr><td>${r.name}</td><td class="text-end">₹${r.monthly.toLocaleString('en-IN')}</td><td class="text-end">₹${r.annual.toLocaleString('en-IN')}</td></tr>`).join('') +
        `<tr class="fw-bold"><td>Total</td><td class="text-end">₹${d.total.toLocaleString('en-IN')}</td><td class="text-end">₹${(d.total * 12).toLocaleString('en-IN')}</td></tr></tbody></table>`;
}
s?.addEventListener('change', preview); g?.addEventListener('input', preview);
// Show the first tab that has a validation error.
document.querySelector('.is-invalid')?.closest('.tab-pane') && bootstrap.Tab.getOrCreateInstance(
    document.querySelector(`[data-bs-target="#${document.querySelector('.is-invalid').closest('.tab-pane').id}"]`)).show();
</script>
@endpush
