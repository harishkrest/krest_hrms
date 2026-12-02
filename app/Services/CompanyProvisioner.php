<?php

namespace App\Services;

use App\Models\ApprovalWorkflow;
use App\Models\AttendancePoint;
use App\Models\AttendancePolicy;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Grade;
use App\Models\LeaveType;
use App\Models\Plan;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\SalaryStructureRule;
use App\Models\Shift;
use App\Models\StatutoryRule;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Creates a ready-to-use company (self-registration and seeding):
 * company + unique Company ID, admin user, trial subscription and default
 * masters (branch, departments, shift, grades, salary components &
 * structures, statutory rules, leave types, approval workflows, attendance
 * policy and a QR gate). Everything can be edited by the company admin.
 *
 * Statutory values are ILLUSTRATIVE - have them verified before go-live.
 */
class CompanyProvisioner
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /** @return array{company: Company, admin: User} */
    public function create(array $data, Plan $plan): array
    {
        return DB::transaction(function () use ($data, $plan) {
            $company = Company::create([
                'name' => $data['company_name'],
                'legal_name' => $data['legal_name'] ?? $data['company_name'],
                'industry' => $data['industry'] ?? null,
                'email' => $data['email'],
                'phone' => $data['mobile'] ?? null,
                'timezone' => $data['timezone'] ?? 'Asia/Kolkata',
            ]);

            return Tenant::run($company, function () use ($company, $data, $plan) {
                $admin = User::create([
                    'company_id' => $company->id, 'name' => $data['admin_name'], 'email' => $data['email'],
                    'mobile' => $data['mobile'] ?? null, 'password' => $data['password'], 'role' => 'super_admin',
                ]);
                $this->subscriptions->startTrial($company, $plan);
                $this->defaults($company, $data['state'] ?? 'Karnataka', $data['city'] ?? null);
                return ['company' => $company, 'admin' => $admin];
            });
        });
    }

    public function defaults(Company $company, string $state, ?string $city = null): void
    {
        $cid = $company->id;

        $hq = Branch::create(['company_id' => $cid, 'code' => 'HQ', 'name' => 'Head Office', 'state' => $state, 'city' => $city, 'geofence_radius_m' => 150]);
        AttendancePoint::create(['company_id' => $cid, 'branch_id' => $hq->id, 'name' => 'Main Gate']);
        AttendancePolicy::create(['company_id' => $cid]);

        foreach (['ADM' => 'Administration', 'HR' => 'Human Resources', 'FIN' => 'Finance', 'SAL' => 'Sales', 'OPS' => 'Operations'] as $code => $name) {
            Department::create(['company_id' => $cid, 'code' => $code, 'name' => $name]);
        }
        Shift::create(['company_id' => $cid, 'code' => 'GEN', 'name' => 'General Shift', 'start_time' => '09:30', 'end_time' => '18:30',
            'grace_minutes' => 10, 'break_minutes' => 60, 'half_day_minutes' => 240, 'full_day_minutes' => 480, 'weekly_offs' => '0']);

        // ---- salary components (every one individually configurable afterwards)
        $c = [];
        $mk = function (string $code, string $name, string $type, int $sort, array $x = []) use ($cid, &$c) {
            return $c[$code] = SalaryComponent::create(array_merge([
                'company_id' => $cid, 'code' => $code, 'name' => $name, 'type' => $type, 'sort_order' => $sort,
            ], $x));
        };
        $mk('BASIC', 'Basic Salary', 'earning', 10, ['pf_applicable' => true, 'gratuity_applicable' => true, 'bonus_applicable' => true,
            'default_calc_type' => 'percent_of_gross', 'default_value' => 50]);
        $mk('DA', 'Dearness Allowance', 'earning', 15, ['pf_applicable' => true, 'gratuity_applicable' => true, 'bonus_applicable' => true,
            'default_calc_type' => 'formula', 'default_formula' => 'BASIC * 10 / 100']);
        $mk('HRA', 'House Rent Allowance', 'earning', 20, ['default_calc_type' => 'formula', 'default_formula' => 'BASIC * 40 / 100']);
        $mk('CONV', 'Conveyance Allowance', 'earning', 30, ['default_calc_type' => 'fixed', 'default_value' => 1600]);
        $mk('MEDICAL', 'Medical Allowance', 'earning', 35, ['default_calc_type' => 'fixed', 'default_value' => 1250]);
        $mk('SPECIAL', 'Special Allowance', 'earning', 90, ['default_calc_type' => 'balance']);
        $mk('OT', 'Overtime', 'earning', 100, ['is_prorata' => false, 'is_variable' => true, 'default_calc_type' => 'formula',
            'default_formula' => 'OT_HOURS * ROUND((BASIC + DA) / MONTH_DAYS / 8, 2) * 2', 'condition' => 'OT_HOURS > 0']);
        $mk('BONUS', 'Statutory Bonus', 'earning', 110, ['is_prorata' => false, 'is_statutory' => true, 'statutory_type' => 'BONUS', 'default_calc_type' => 'statutory']);
        $mk('EPF', 'Employee PF', 'deduction', 500, ['is_statutory' => true, 'statutory_type' => 'EPF', 'is_taxable' => false, 'default_calc_type' => 'statutory']);
        $mk('ESIC', 'Employee ESIC', 'deduction', 510, ['is_statutory' => true, 'statutory_type' => 'ESIC', 'is_taxable' => false, 'default_calc_type' => 'statutory']);
        $mk('PT', 'Professional Tax', 'deduction', 520, ['is_statutory' => true, 'statutory_type' => 'PT', 'is_taxable' => false, 'default_calc_type' => 'statutory']);
        $mk('LWF', 'Labour Welfare Fund', 'deduction', 530, ['is_statutory' => true, 'statutory_type' => 'LWF', 'is_taxable' => false, 'default_calc_type' => 'statutory']);
        $mk('TDS', 'Income Tax (TDS)', 'deduction', 590, ['is_statutory' => true, 'statutory_type' => 'TDS', 'is_taxable' => false, 'default_calc_type' => 'statutory']);
        $mk('CANTEEN', 'Canteen Deduction', 'deduction', 600, ['is_prorata' => false, 'default_calc_type' => 'fixed', 'default_value' => 0]);

        // ---- structures
        $structure = function (string $code, string $name, array $codes, array $overrides = []) use ($cid, $c) {
            $s = SalaryStructure::create(['company_id' => $cid, 'code' => $code, 'name' => $name]);
            foreach ($codes as $i => $k) {
                $comp = $c[$k];
                $o = $overrides[$k] ?? [];
                $s->items()->create([
                    'salary_component_id' => $comp->id,
                    'calc_type' => $o['calc_type'] ?? $comp->default_calc_type,
                    //~ 'amount' => $o['amount'] ?? $comp->default_value,
                    'amount' => $o['amount'] ?? $comp->default_value ?? 0,
                    'formula' => $o['formula'] ?? $comp->default_formula,
                    'condition' => $o['condition'] ?? $comp->condition,
                    'sort_order' => ($i + 1) * 10,
                ]);
            }
            return $s;
        };
        $staff = $structure('STAFF', 'Staff Salary Structure', ['BASIC', 'DA', 'HRA', 'CONV', 'MEDICAL', 'SPECIAL', 'OT', 'EPF', 'ESIC', 'PT', 'LWF', 'TDS']);
        $worker = $structure('WORKER', 'Worker Structure (ESIC, bonus monthly)', ['BASIC', 'DA', 'HRA', 'SPECIAL', 'OT', 'BONUS', 'EPF', 'ESIC', 'PT', 'LWF', 'TDS'],
            ['BASIC' => ['amount' => 60], 'HRA' => ['formula' => 'BASIC * 20 / 100']]);
        $mgr = $structure('MGR', 'Manager Salary Structure', ['BASIC', 'HRA', 'CONV', 'MEDICAL', 'SPECIAL', 'EPF', 'PT', 'TDS'],
            ['BASIC' => ['amount' => 40], 'HRA' => ['formula' => 'BASIC * 50 / 100'], 'EPF' => ['formula' => 'MIN(BASIC, 15000)']]);

        // ---- grades + mapping rules
        $grades = [];
        foreach ([['G1', 'Junior', 1, 180000, 450000, $worker], ['G2', 'Executive', 2, 360000, 700000, $staff],
                  ['G3', 'Senior Executive', 3, 540000, 1000000, $staff], ['G4', 'Manager', 4, 900000, 2400000, $mgr]] as [$code, $name, $lvl, $min, $max, $st]) {
            $grades[$code] = Grade::create(['company_id' => $cid, 'code' => $code, 'name' => $name, 'level' => $lvl, 'min_salary' => $min,
                'max_salary' => $max, 'salary_structure_id' => $st->id, 'overtime_eligible' => $lvl <= 2, 'notice_period_days' => $lvl >= 4 ? 90 : 30]);
            SalaryStructureRule::create(['company_id' => $cid, 'salary_structure_id' => $st->id, 'grade_id' => $grades[$code]->id, 'priority' => 10]);
        }
        foreach ([['EXE', 'Executive', 'G2'], ['SEX', 'Sales Executive', 'G1'], ['MGR', 'Manager', 'G4'], ['HRE', 'HR Executive', 'G2']] as [$code, $name, $g]) {
            Designation::create(['company_id' => $cid, 'code' => $code, 'name' => $name, 'grade_id' => $grades[$g]->id]);
        }

        // ---- statutory rules (ILLUSTRATIVE – verify with a compliance professional)
        $from = today()->month >= 4 ? today()->year.'-04-01' : (today()->year - 1).'-04-01';
        $rule = fn ($code, $config, $state = null) => StatutoryRule::create(['company_id' => $cid, 'code' => $code, 'state' => $state, 'config' => $config, 'effective_from' => $from]);
        $rule('PF', ['employee_rate' => 12, 'employer_epf_rate' => 3.67, 'eps_rate' => 8.33, 'eps_ceiling' => 15000,
            'wage_ceiling' => 15000, 'restrict_to_ceiling' => true, 'edli_rate' => 0.5, 'admin_rate' => 0.5]);
        $rule('ESI', ['employee_rate' => 0.75, 'employer_rate' => 3.25, 'gross_limit' => 21000]);
        $rule('PT', ['slabs' => [['min' => 0, 'max' => 24999, 'amount' => 0], ['min' => 25000, 'max' => null, 'amount' => 200]]], 'Karnataka');
        $rule('PT', ['slabs' => [['min' => 0, 'max' => 7500, 'amount' => 0], ['min' => 7501, 'max' => 10000, 'amount' => 175],
            ['min' => 10001, 'max' => null, 'amount' => 200, 'month_amounts' => ['2' => 300]]]], 'Maharashtra');
        $rule('LWF', ['deduct_months' => [12], 'employee' => 20, 'employer' => 40, 'min_gross' => 0], 'Karnataka');
        $rule('LWF', ['deduct_months' => [6, 12], 'employee' => 25, 'employer' => 75, 'min_gross' => 3000], 'Maharashtra');
        $rule('BONUS', ['rate' => 8.33, 'wage_ceiling' => 7000, 'eligibility_limit' => 21000, 'base' => 'BASIC_EARNED + DA_EARNED']);
        $rule('TDS', [
            'cess_percent' => 4,
            'regimes' => [
                'new' => ['standard_deduction' => 75000, 'rebate_limit' => 1200000, 'rebate_max' => 60000,
                    'slabs' => [[0, 400000, 0], [400000, 800000, 5], [800000, 1200000, 10], [1200000, 1600000, 15],
                                [1600000, 2000000, 20], [2000000, 2400000, 25], [2400000, null, 30]]],
                'old' => ['standard_deduction' => 50000, 'rebate_limit' => 500000, 'rebate_max' => 12500,
                    'slabs' => [[0, 250000, 0], [250000, 500000, 5], [500000, 1000000, 20], [1000000, null, 30]],
                    'limits' => ['sec_80c' => 150000, 'sec_80d' => 25000, 'sec_80ccd1b' => 50000, 'sec_24b' => 200000]],
            ],
        ]);

        // ---- leave types
        foreach ([
            ['CL', 'Casual Leave', 12, 'monthly', ['max_consecutive_days' => 3, 'max_advance_days' => 30, 'max_backdated_days' => 3]],
            ['SL', 'Sick Leave', 12, 'yearly', ['max_backdated_days' => 7, 'max_advance_days' => 7]],
            ['EL', 'Earned Leave', 15, 'monthly', ['carry_forward' => true, 'max_carry_forward' => 30, 'encashable' => true, 'advance_notice_days' => 7,
                'max_advance_days' => 90, 'min_days' => 1, 'allow_half_day' => false, 'available_in_probation' => false, 'min_service_months' => 6]],
            ['LWP', 'Leave Without Pay', 0, 'yearly', ['is_paid' => false, 'allow_negative' => true]],
        ] as [$code, $name, $quota, $accrual, $extra]) {
            LeaveType::create(array_merge(['company_id' => $cid, 'code' => $code, 'name' => $name, 'annual_quota' => $quota, 'accrual' => $accrual], $extra));
        }

        // ---- approval workflows
        foreach ([['leave', 1, 'reporting_manager', null, null], ['leave', 2, 'role', 'hr_manager', 5], ['regularization', 1, 'reporting_manager', null, null],
                  ['gate_pass', 1, 'reporting_manager', null, null], ['material_pass', 1, 'role', 'hr_manager', null], ['visit', 1, 'host_employee', null, null],
                  ['salary_revision', 1, 'role', 'super_admin', null], ['payroll', 1, 'role', 'super_admin', null]] as [$m, $l, $type, $role, $min]) {
            ApprovalWorkflow::create(['company_id' => $cid, 'module' => $m, 'level' => $l, 'approver_type' => $type, 'approver_role' => $role, 'min_value' => $min]);
        }
    }
}
