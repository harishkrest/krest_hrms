<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendancePoint;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use App\Models\EmployeeSalary;
use App\Models\Grade;
use App\Models\Holiday;
use App\Models\Plan;
use App\Models\Shift;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CompanyProvisioner;
use App\Services\SalaryStructureResolver;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/**
 * v2 demo data (password for every login: password)
 *
 *   Platform owner :  Company ID blank  / owner@krest.cloud
 *   Company KR100001 "Krest Technologies" (Business plan, active)
 *       admin@krest.local (Company Admin), hr@krest.local (HR), manager@krest.local,
 *       rahul@krest.local (employee, EMP001), security@krest.local
 *   Company KR100002 "Sunrise Retail" (Starter plan, trial) – proves isolation
 *       admin@sunrise.local
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ---------------- plans (employee-count based)
        $all = array_keys(config('hrms.plan_module_labels'));
        $plans = [];
        foreach ([
            ['STARTER', 'Starter', 25, 1499, 14990, ['core', 'attendance', 'leave', 'mobile_app'], 'Up to 25 employees · attendance, leave, mobile app'],
            ['GROWTH', 'Growth', 100, 4999, 49990, ['core', 'attendance', 'qr_attendance', 'leave', 'payroll', 'mobile_app'], 'Up to 100 employees · + payroll & QR gate attendance'],
            ['BUSINESS', 'Business', 500, 14999, 149990, ['core', 'attendance', 'qr_attendance', 'devices', 'leave', 'payroll', 'gate', 'mobile_app'], 'Up to 500 employees · + attendance machines & gate'],
            ['ENTERPRISE', 'Enterprise', 5000, 39999, 399990, $all, 'Up to 5,000 employees · every module'],
        ] as $i => [$code, $name, $max, $pm, $py, $mods, $desc]) {
            $plans[$code] = Plan::create(['code' => $code, 'name' => $name, 'max_employees' => $max, 'price_monthly' => $pm, 'price_yearly' => $py,
                'modules' => $mods, 'description' => $desc, 'sort_order' => $i + 1, 'trial_days' => 14]);
        }

        User::create(['company_id' => null, 'name' => 'Platform Owner', 'email' => 'owner@krest.cloud', 'password' => 'password', 'role' => 'platform_admin']);

        $provisioner = app(CompanyProvisioner::class);

        // ---------------- company 1
        ['company' => $krest] = $provisioner->create([
            'company_name' => 'Krest Technologies Pvt Ltd', 'industry' => 'IT Services', 'state' => 'Karnataka', 'city' => 'Bengaluru',
            'admin_name' => 'Company Admin', 'email' => 'admin@krest.local', 'mobile' => '9876500000', 'password' => 'password',
        ], $plans['BUSINESS']);
        $krest->update(['company_uid' => 'KR100001', 'pan' => 'AAACK1234K', 'tan' => 'BLRK12345A', 'registered_address' => 'MG Road, Bengaluru 560001']);
        Subscription::where('company_id', $krest->id)->update(['status' => 'active', 'ends_on' => today()->addYear(), 'billing_cycle' => 'yearly', 'amount' => 149990]);

        Tenant::run($krest, fn () => $this->demoPeople($krest));

        // ---------------- company 2 (isolation demo)
        ['company' => $sunrise] = $provisioner->create([
            'company_name' => 'Sunrise Retail LLP', 'industry' => 'Retail', 'state' => 'Maharashtra', 'city' => 'Pune',
            'admin_name' => 'Sunrise Admin', 'email' => 'admin@sunrise.local', 'mobile' => '9822000000', 'password' => 'password',
        ], $plans['STARTER']);
        $sunrise->update(['company_uid' => 'KR100002']);
        Tenant::run($sunrise, function () use ($sunrise) {
            $b = Branch::first();
            $b->update(['name' => 'FC Road Store', 'latitude' => 18.5236, 'longitude' => 73.8478, 'geofence_radius_m' => 80]);
            $e = Employee::create(['company_id' => $sunrise->id, 'employee_code' => 'EMP001', 'first_name' => 'Sneha', 'last_name' => 'Patil', // same code as Krest: allowed
                'branch_id' => $b->id, 'department_id' => Department::first()->id, 'designation_id' => Designation::first()->id,
                'grade_id' => Grade::first()->id, 'shift_id' => Shift::first()->id, 'date_of_joining' => '2025-06-01', 'status' => 'active']);
            EmployeeSalary::create(['employee_id' => $e->id, 'salary_structure_id' => app(SalaryStructureResolver::class)->resolve($e)->id,
                'annual_ctc' => 216000, 'monthly_gross' => 18000, 'effective_from' => '2025-06-01']);
        });
        Tenant::set(null);
    }

    private function demoPeople(Company $c): void
    {
        $hq = Branch::first();
        $hq->update(['name' => 'Bengaluru HQ', 'code' => 'BLR', 'latitude' => 12.9756, 'longitude' => 77.6050, 'geofence_radius_m' => 150, 'state' => 'Karnataka']);
        AttendancePoint::first()->update(['name' => 'Main Gate']);
        $pune = Branch::create(['company_id' => $c->id, 'code' => 'PNQ', 'name' => 'Pune Store', 'type' => 'site', 'state' => 'Maharashtra', 'city' => 'Pune',
            'latitude' => 18.5204, 'longitude' => 73.8567, 'geofence_radius_m' => 100, 'lwf_applicable' => true]);
        AttendancePoint::create(['company_id' => $c->id, 'branch_id' => $pune->id, 'name' => 'Store Entrance']);

        $dept = fn ($code) => Department::where('code', $code)->first();
        $desig = fn ($code) => Designation::where('code', $code)->first();
        $grade = fn ($code) => Grade::where('code', $code)->first();
        $shift = Shift::first();
        $resolver = app(SalaryStructureResolver::class);

        $mk = function (?array $u, array $e, float $gross) use ($c, $hq, $shift, $resolver) {
            $user = $u ? User::create($u + ['company_id' => $c->id, 'password' => 'password']) : null;
            $emp = Employee::create($e + [
                'company_id' => $c->id, 'branch_id' => $e['branch_id'] ?? $hq->id, 'shift_id' => $shift->id, 'user_id' => $user?->id,
                'status' => 'active', 'employee_category' => 'permanent', 'bank_name' => 'HDFC Bank', 'bank_ifsc' => 'HDFC0000123',
                'bank_account_number' => (string) random_int(10000000000, 99999999999),
            ]);
            EmployeeMovement::create(['employee_id' => $emp->id, 'type' => 'joining', 'effective_date' => $emp->date_of_joining,
                'to_grade_id' => $emp->grade_id, 'to_designation_id' => $emp->designation_id, 'to_department_id' => $emp->department_id, 'to_branch_id' => $emp->branch_id]);
            EmployeeSalary::create(['employee_id' => $emp->id, 'salary_structure_id' => $resolver->resolve($emp->load('grade'))->id,
                'annual_ctc' => $gross * 12, 'monthly_gross' => $gross, 'effective_from' => $emp->date_of_joining]);
            return $emp;
        };

        $neha = $mk(['name' => 'Neha Kapoor', 'email' => 'manager@krest.local', 'mobile' => '9876500001', 'role' => 'manager'],
            ['employee_code' => 'EMP000', 'biometric_code' => '1000', 'first_name' => 'Neha', 'last_name' => 'Kapoor', 'gender' => 'Female', 'mobile' => '9876500001',
             'department_id' => $dept('OPS')->id, 'designation_id' => $desig('MGR')->id, 'grade_id' => $grade('G4')->id, 'date_of_joining' => '2021-06-01', 'uan' => '100200300399'], 150000);
        $mk(['name' => 'Rahul Sharma', 'email' => 'rahul@krest.local', 'mobile' => '9876500002', 'role' => 'employee'],
            ['employee_code' => 'EMP001', 'biometric_code' => '1001', 'first_name' => 'Rahul', 'last_name' => 'Sharma', 'gender' => 'Male', 'mobile' => '9876500002',
             'department_id' => $dept('SAL')->id, 'designation_id' => $desig('EXE')->id, 'grade_id' => $grade('G2')->id, 'reporting_manager_id' => $neha->id,
             'date_of_joining' => '2024-01-15', 'uan' => '100200300400', 'pan' => 'ABCPS1234D'], 33000);
        $mk(['name' => 'Priya Mehta', 'email' => 'hr@krest.local', 'mobile' => '9876500003', 'role' => 'hr_manager'],
            ['employee_code' => 'EMP002', 'biometric_code' => '1002', 'first_name' => 'Priya', 'last_name' => 'Mehta', 'gender' => 'Female', 'mobile' => '9876500003',
             'department_id' => $dept('HR')->id, 'designation_id' => $desig('HRE')->id, 'grade_id' => $grade('G3')->id, 'reporting_manager_id' => $neha->id,
             'date_of_joining' => '2023-03-01', 'uan' => '100200300401'], 52000);
        $mk(['name' => 'Amit Kumar', 'email' => 'amit@krest.local', 'mobile' => '9876500004', 'role' => 'employee'],
            ['employee_code' => 'EMP003', 'biometric_code' => '1003', 'first_name' => 'Amit', 'last_name' => 'Kumar', 'gender' => 'Male', 'mobile' => '9876500004',
             'department_id' => $dept('SAL')->id, 'designation_id' => $desig('SEX')->id, 'grade_id' => $grade('G1')->id, 'reporting_manager_id' => $neha->id,
             'branch_id' => $pune->id, 'date_of_joining' => '2025-02-10', 'uan' => '100200300402', 'esic_number' => '3100123456'], 18500);
        $mk(['name' => 'Ramesh Gowda', 'email' => 'security@krest.local', 'mobile' => '9876500006', 'role' => 'security'],
            ['employee_code' => 'EMP005', 'biometric_code' => '1005', 'first_name' => 'Ramesh', 'last_name' => 'Gowda', 'gender' => 'Male', 'mobile' => '9876500006',
             'department_id' => $dept('ADM')->id, 'designation_id' => $desig('SEX')->id, 'grade_id' => $grade('G1')->id, 'date_of_joining' => '2024-05-01',
             'esic_number' => '3100123457'], 17000);

        foreach ([['01-26', 'Republic Day'], ['08-15', 'Independence Day'], ['10-02', 'Gandhi Jayanti'], ['12-25', 'Christmas']] as [$md, $name]) {
            Holiday::create(['company_id' => $c->id, 'date' => now()->year.'-'.$md, 'name' => $name]);
        }

        // some biometric-style attendance for the dashboard
        foreach (Employee::whereIn('employee_code', ['EMP001', 'EMP002', 'EMP003'])->with('shift')->get() as $i => $emp) {
            for ($back = 1; $back <= 5; $back++) {
                $day = today()->subDays($back);
                if ($shift->isWeeklyOff($day)) continue;
                $a = new Attendance(['company_id' => $c->id, 'employee_id' => $emp->id, 'date' => $day->toDateString(), 'shift_id' => $shift->id, 'source' => 'biometric',
                    'check_in_at' => $day->copy()->setTime(9, 20 + $i * 10), 'check_out_at' => $day->copy()->setTime(18, 40), 'check_in_branch_id' => $emp->branch_id]);
                $a->setRelation('employee', $emp);
                $a->recalculate();
                $a->save();
            }
        }
    }
}
