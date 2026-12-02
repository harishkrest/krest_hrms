<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\ApprovalWorkflow;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use App\Models\EmployeeSalary;
use App\Models\Grade;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\Shift;
use App\Models\StatutoryRule;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data matching the mock-up (Rahul Sharma, Priya Mehta, Amit Kumar,
 * grades G1-G4 from PRD §3.3). Statutory values are ILLUSTRATIVE - have them
 * verified by a payroll/compliance professional before production use.
 *
 * Logins (password: password)
 *   admin@krest.local     Super Admin (web + app)
 *   hr@krest.local        HR Manager (Priya Mehta)
 *   rahul@krest.local     Employee   (reports to Neha)
 *   manager@krest.local   Reporting Manager (Neha Kapoor)
 *   security@krest.local  Security Guard (app)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::create([
            'code' => 'KREST', 'name' => 'Krest Technologies Pvt Ltd', 'legal_name' => 'Krest Technologies Private Limited',
            'email' => 'hr@krest.local', 'phone' => '+91 80 4000 0000', 'registered_address' => 'MG Road, Bengaluru 560001',
            'pan' => 'AAACK1234K', 'tan' => 'BLRK12345A', 'gstin' => '29AAACK1234K1Z5',
        ]);
        $cid = $company->id;

        $hq = Branch::create(['company_id' => $cid, 'code' => 'BLR', 'name' => 'Bengaluru HQ', 'city' => 'Bengaluru', 'state' => 'Karnataka',
            'address' => 'MG Road, Bengaluru', 'latitude' => 12.9756, 'longitude' => 77.6050, 'geofence_radius_m' => 200]);
        $pune = Branch::create(['company_id' => $cid, 'code' => 'PNQ', 'name' => 'Pune Plant', 'type' => 'plant', 'city' => 'Pune', 'state' => 'Maharashtra',
            'latitude' => 18.5204, 'longitude' => 73.8567, 'geofence_radius_m' => 300]);

        $depts = [];
        foreach (['IT' => 'IT', 'SAL' => 'Sales', 'MKT' => 'Marketing', 'HR' => 'HR', 'FIN' => 'Finance', 'ADM' => 'Admin & Security'] as $code => $name) {
            $depts[$code] = Department::create(['company_id' => $cid, 'code' => $code, 'name' => $name, 'cost_centre' => 'CC-'.$code]);
        }

        $general = Shift::create(['company_id' => $cid, 'code' => 'GEN', 'name' => 'General Shift', 'start_time' => '09:30', 'end_time' => '18:30',
            'grace_minutes' => 10, 'break_minutes' => 60, 'half_day_minutes' => 240, 'full_day_minutes' => 480, 'weekly_offs' => '0,6']);
        Shift::create(['company_id' => $cid, 'code' => 'NGT', 'name' => 'Night Shift', 'start_time' => '22:00', 'end_time' => '06:00',
            'is_night_shift' => true, 'overtime_eligible' => true, 'weekly_offs' => '0']);

        // ---------- salary components
        $c = fn ($code, $name, $type, $sort, $extra = []) => SalaryComponent::create(array_merge(
            ['company_id' => $cid, 'code' => $code, 'name' => $name, 'type' => $type, 'sort_order' => $sort], $extra));
        $basic = $c('BASIC', 'Basic Salary', 'earning', 10, ['pf_applicable' => true]);
        $hra = $c('HRA', 'House Rent Allowance', 'earning', 20);
        $conv = $c('CONV', 'Conveyance Allowance', 'earning', 30);
        $special = $c('SPECIAL', 'Special Allowance', 'earning', 40);
        $c('PF', 'Provident Fund', 'deduction', 500, ['is_statutory' => true, 'is_taxable' => false]);
        $c('ESI', 'ESI', 'deduction', 510, ['is_statutory' => true, 'is_taxable' => false]);
        $c('PT', 'Professional Tax', 'deduction', 520, ['is_statutory' => true, 'is_taxable' => false]);
        $canteen = $c('CANTEEN', 'Canteen Deduction', 'deduction', 600, ['is_prorata' => false]);

        // ---------- salary structures (formula-based, PRD §10.4)
        $makeStructure = function (string $code, string $name, float $basicPct, float $convAmt, bool $canteenOn) use ($cid, $basic, $hra, $conv, $special, $canteen) {
            $s = SalaryStructure::create(['company_id' => $cid, 'code' => $code, 'name' => $name]);
            $s->items()->createMany(array_values(array_filter([
                ['salary_component_id' => $basic->id, 'calc_type' => 'percent_of_gross', 'amount' => $basicPct, 'sort_order' => 10],
                ['salary_component_id' => $hra->id, 'calc_type' => 'formula', 'formula' => 'BASIC * 50 / 100', 'sort_order' => 20],
                ['salary_component_id' => $conv->id, 'calc_type' => 'fixed', 'amount' => $convAmt, 'sort_order' => 30],
                ['salary_component_id' => $special->id, 'calc_type' => 'balance', 'sort_order' => 40],
                $canteenOn ? ['salary_component_id' => $canteen->id, 'calc_type' => 'fixed', 'amount' => 500, 'sort_order' => 50] : null,
            ])));
            return $s;
        };
        $sG1 = $makeStructure('G1-STD', 'G1 Salary Structure', 54.55, 1600, true);
        $sG2 = $makeStructure('G2-STD', 'G2 Salary Structure', 54.55, 2000, true);
        $sG3 = $makeStructure('G3-STD', 'G3 Salary Structure', 54.35, 2500, false);
        $sMgr = $makeStructure('MGR', 'Manager Salary Structure', 50, 3000, false);

        // ---------- grades (PRD §3.1 / §3.3)
        $g = [];
        foreach ([
            ['G1', 'Junior', 1, 200000, 450000, $sG1, 30, 6],
            ['G2', 'Executive', 2, 360000, 700000, $sG2, 30, 6],
            ['G3', 'Senior Executive', 3, 540000, 1000000, $sG3, 60, 6],
            ['G4', 'Supervisor', 4, 600000, 1200000, $sMgr, 60, 6],
            ['G5', 'Assistant Manager', 5, 900000, 1600000, $sMgr, 60, 3],
            ['G6', 'Manager', 6, 1200000, 2400000, $sMgr, 90, 3],
        ] as [$code, $name, $lvl, $min, $max, $struct, $notice, $prob]) {
            $g[$code] = Grade::create(['company_id' => $cid, 'code' => $code, 'name' => $name, 'level' => $lvl,
                'min_salary' => $min, 'max_salary' => $max, 'salary_structure_id' => $struct->id,
                'notice_period_days' => $notice, 'probation_months' => $prob, 'overtime_eligible' => $lvl <= 3,
                'expense_approval_limit' => $lvl * 5000, 'effective_from' => '2026-04-01']);
        }

        // ---------- designations
        $d = [];
        foreach ([
            ['JEX', 'Junior Executive', 'SAL', 'G1'], ['SWE', 'Software Engineer', 'IT', 'G1'],
            ['EXE', 'Executive', 'SAL', 'G2'], ['SEX', 'Sales Executive', 'SAL', 'G1'],
            ['SNE', 'Senior Executive', 'MKT', 'G3'], ['HRM', 'HR Manager', 'HR', 'G2'],
            ['ENM', 'Engineering Manager', 'IT', 'G6'], ['SEC', 'Security Guard', 'ADM', 'G1'],
            ['ACC', 'Accountant', 'FIN', 'G2'],
        ] as [$code, $name, $dept, $grade]) {
            $d[$code] = Designation::create(['company_id' => $cid, 'code' => $code, 'name' => $name,
                'department_id' => $depts[$dept]->id, 'grade_id' => $g[$grade]->id]);
        }

        // ---------- users + employees
        User::create(['name' => 'Admin', 'email' => 'admin@krest.local', 'password' => 'password', 'role' => 'super_admin']);

        $mk = function (array $u, array $e, float $gross) use ($cid, $hq, $general) {
            $user = $u ? User::create($u + ['password' => 'password']) : null;
            $emp = Employee::create($e + [
                'company_id' => $cid, 'branch_id' => $hq->id, 'shift_id' => $general->id, 'user_id' => $user?->id,
                'nationality' => 'Indian', 'status' => 'active', 'employee_category' => 'permanent',
                'bank_name' => 'HDFC Bank', 'bank_ifsc' => 'HDFC0000123', 'bank_account_number' => (string) random_int(10000000000, 99999999999),
            ]);
            EmployeeMovement::create(['employee_id' => $emp->id, 'type' => 'joining', 'effective_date' => $emp->date_of_joining,
                'to_grade_id' => $emp->grade_id, 'to_designation_id' => $emp->designation_id, 'to_department_id' => $emp->department_id, 'to_branch_id' => $emp->branch_id]);
            EmployeeSalary::create(['employee_id' => $emp->id, 'salary_structure_id' => $emp->grade->salary_structure_id,
                'annual_ctc' => $gross * 12, 'monthly_gross' => $gross, 'effective_from' => $emp->date_of_joining]);
            return $emp;
        };

        $neha = $mk(['name' => 'Neha Kapoor', 'email' => 'manager@krest.local', 'mobile' => '9876500001', 'role' => 'manager'],
            ['employee_code' => 'EMP000', 'first_name' => 'Neha', 'last_name' => 'Kapoor', 'gender' => 'Female', 'mobile' => '9876500001',
             'official_email' => 'manager@krest.local', 'department_id' => $depts['IT']->id, 'designation_id' => $d['ENM']->id,
             'grade_id' => $g['G6']->id, 'date_of_joining' => '2021-06-01'], 150000);

        $rahul = $mk(['name' => 'Rahul Sharma', 'email' => 'rahul@krest.local', 'mobile' => '9876500002', 'role' => 'employee'],
            ['employee_code' => 'EMP001', 'first_name' => 'Rahul', 'last_name' => 'Sharma', 'gender' => 'Male', 'mobile' => '9876500002',
             'official_email' => 'rahul@krest.local', 'department_id' => $depts['IT']->id, 'designation_id' => $d['SWE']->id,
             'grade_id' => $g['G1']->id, 'reporting_manager_id' => $neha->id, 'date_of_joining' => '2024-01-15',
             'uan' => '100200300400', 'pan' => 'ABCPS1234D', 'blood_group' => 'B+'], 22000);

        $priya = $mk(['name' => 'Priya Mehta', 'email' => 'hr@krest.local', 'mobile' => '9876500003', 'role' => 'hr_manager'],
            ['employee_code' => 'EMP002', 'first_name' => 'Priya', 'last_name' => 'Mehta', 'gender' => 'Female', 'mobile' => '9876500003',
             'official_email' => 'hr@krest.local', 'department_id' => $depts['HR']->id, 'designation_id' => $d['HRM']->id,
             'grade_id' => $g['G2']->id, 'reporting_manager_id' => $neha->id, 'date_of_joining' => '2023-03-01'], 33000);

        $amit = $mk(['name' => 'Amit Kumar', 'email' => 'amit@krest.local', 'mobile' => '9876500004', 'role' => 'employee'],
            ['employee_code' => 'EMP003', 'first_name' => 'Amit', 'last_name' => 'Kumar', 'gender' => 'Male', 'mobile' => '9876500004',
             'department_id' => $depts['SAL']->id, 'designation_id' => $d['SEX']->id, 'grade_id' => $g['G1']->id,
             'reporting_manager_id' => $neha->id, 'date_of_joining' => '2025-02-10', 'is_field_employee' => true], 22000);

        $sneha = $mk(['name' => 'Sneha Reddy', 'email' => 'sneha@krest.local', 'mobile' => '9876500005', 'role' => 'employee'],
            ['employee_code' => 'EMP004', 'first_name' => 'Sneha', 'last_name' => 'Reddy', 'gender' => 'Female', 'mobile' => '9876500005',
             'department_id' => $depts['MKT']->id, 'designation_id' => $d['SNE']->id, 'grade_id' => $g['G3']->id,
             'reporting_manager_id' => $neha->id, 'date_of_joining' => '2022-08-01'], 46000);

        $mk(['name' => 'Ramesh Gowda', 'email' => 'security@krest.local', 'mobile' => '9876500006', 'role' => 'security'],
            ['employee_code' => 'EMP005', 'first_name' => 'Ramesh', 'last_name' => 'Gowda', 'gender' => 'Male', 'mobile' => '9876500006',
             'department_id' => $depts['ADM']->id, 'designation_id' => $d['SEC']->id, 'grade_id' => $g['G1']->id,
             'date_of_joining' => '2024-05-01', 'esi_applicable' => true], 18000);

        // ---------- leave types (PRD §8)
        foreach ([
            ['CL', 'Casual Leave', 12, 'monthly', false, '#0d6efd', ['max_consecutive_days' => 3]],
            ['SL', 'Sick Leave', 12, 'yearly', false, '#dc3545', []],
            ['EL', 'Earned Leave', 15, 'monthly', true, '#198754', ['max_carry_forward' => 30, 'encashable' => true, 'advance_notice_days' => 7, 'available_in_probation' => false]],
            ['LWP', 'Leave Without Pay', 0, 'yearly', false, '#6c757d', ['is_paid' => false, 'allow_negative' => true]],
            ['WFH', 'Work From Home', 24, 'yearly', false, '#6610f2', []],
        ] as [$code, $name, $quota, $accrual, $cf, $color, $extra]) {
            LeaveType::create(array_merge(['company_id' => $cid, 'code' => $code, 'name' => $name, 'annual_quota' => $quota,
                'accrual' => $accrual, 'carry_forward' => $cf, 'color' => $color], $extra));
        }

        // ---------- approval workflows (PRD §20)
        foreach ([
            ['leave', 1, 'reporting_manager', null, null],
            ['leave', 2, 'role', 'hr_manager', 5],          // HR only for 5+ days
            ['regularization', 1, 'reporting_manager', null, null],
            ['gate_pass', 1, 'reporting_manager', null, null],
            ['material_pass', 1, 'role', 'hr_manager', null],
            ['visit', 1, 'host_employee', null, null],
        ] as [$module, $level, $type, $role, $min]) {
            ApprovalWorkflow::create(['company_id' => $cid, 'module' => $module, 'level' => $level,
                'approver_type' => $type, 'approver_role' => $role, 'min_value' => $min]);
        }

        // ---------- statutory rules (ILLUSTRATIVE - verify before go-live)
        StatutoryRule::create(['company_id' => $cid, 'code' => 'PF', 'effective_from' => '2026-04-01',
            'config' => ['employee_rate' => 12, 'employer_rate' => 12, 'wage_ceiling' => 15000, 'restrict_to_ceiling' => true]]);
        StatutoryRule::create(['company_id' => $cid, 'code' => 'ESI', 'effective_from' => '2026-04-01',
            'config' => ['employee_rate' => 0.75, 'employer_rate' => 3.25, 'gross_limit' => 21000]]);
        StatutoryRule::create(['company_id' => $cid, 'code' => 'PT', 'state' => 'Karnataka', 'effective_from' => '2026-04-01',
            'config' => ['slabs' => [['min' => 0, 'max' => 24999, 'amount' => 0], ['min' => 25000, 'max' => null, 'amount' => 200, 'month_amounts' => ['2' => 300]]]]]);
        StatutoryRule::create(['company_id' => $cid, 'code' => 'PT', 'state' => 'Maharashtra', 'effective_from' => '2026-04-01',
            'config' => ['slabs' => [['min' => 0, 'max' => 7500, 'amount' => 0], ['min' => 7501, 'max' => 10000, 'amount' => 175], ['min' => 10001, 'max' => null, 'amount' => 200, 'month_amounts' => ['2' => 300]]]]]);

        // ---------- holidays, announcements
        foreach ([['01-26', 'Republic Day'], ['05-01', 'Labour Day'], ['08-15', 'Independence Day'], ['10-02', 'Gandhi Jayanti'], ['12-25', 'Christmas']] as [$md, $name]) {
            Holiday::create(['company_id' => $cid, 'date' => now()->year.'-'.$md, 'name' => $name]);
        }
        Announcement::create(['company_id' => $cid, 'title' => 'Welcome to Krest HRMS', 'body' => 'Mark attendance, apply leave and download payslips from the app.', 'publish_on' => today()]);

        // ---------- some attendance for the dashboard
        foreach ([$rahul, $priya, $sneha] as $i => $emp) {
            for ($back = 1; $back <= 5; $back++) {
                $day = today()->subDays($back);
                if ($general->isWeeklyOff($day)) continue;
                $a = new Attendance(['employee_id' => $emp->id, 'date' => $day->toDateString(), 'shift_id' => $general->id, 'source' => 'mobile',
                    'check_in_at' => $day->copy()->setTime(9, 20 + $i * 10), 'check_out_at' => $day->copy()->setTime(18, 40),
                    'check_in_lat' => $hq->latitude, 'check_in_lng' => $hq->longitude, 'check_in_branch_id' => $hq->id, 'check_in_distance_m' => 15]);
                $a->setRelation('employee', $emp->load('shift'));
                $a->recalculate();
                $a->save();
            }
        }
    }
}
