<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v2 – Detailed leave policy, customisable salary structures and the
 * pending Phase 2 payroll items (TDS, LWF, bonus, OT, arrears, revisions,
 * payroll approval / reopen / payment, statutory returns and challans).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------- leave policy
        Schema::table('leave_types', function (Blueprint $t) {
            $t->unsignedSmallInteger('max_advance_days')->nullable()->after('advance_notice_days'); // how far ahead
            $t->unsignedSmallInteger('max_backdated_days')->nullable()->after('allow_backdated');  // days after leave date
            $t->decimal('min_days', 4, 1)->default(0.5)->after('max_consecutive_days');
            $t->boolean('allow_first_half')->default(true)->after('allow_half_day');
            $t->boolean('allow_second_half')->default(true)->after('allow_first_half');
            $t->unsignedTinyInteger('max_applications_per_month')->nullable();
            $t->unsignedSmallInteger('min_service_months')->default(0);
            $t->json('department_ids')->nullable();
            $t->json('designation_ids')->nullable();
            $t->json('employee_categories')->nullable();
            $t->boolean('count_holidays_in_leave')->default(false); // sandwich_rule kept for back-compat
        });

        // Leave-type specific approval levels (null = all leave types)
        Schema::table('approval_workflows', function (Blueprint $t) {
            // add the replacement index first: MySQL keeps one for the company_id foreign key
            $t->foreignId('leave_type_id')->nullable()->after('module');
            $t->index(['company_id', 'module', 'leave_type_id', 'level']);
            $t->dropUnique('approval_workflows_company_id_module_level_unique');
        });

        // ---------------- salary components & structures
        Schema::table('salary_components', function (Blueprint $t) {
            $t->string('statutory_type', 10)->nullable()->after('is_statutory'); // EPF, ESIC, PT, LWF, TDS, BONUS
            $t->string('default_calc_type', 20)->default('fixed');
            $t->decimal('default_value', 12, 2)->default(0);
            $t->string('default_formula')->nullable();
            $t->string('condition')->nullable();          // applicability, e.g. GROSS <= 21000
            $t->string('rounding', 10)->default('round'); // none, round, ceil, floor, round10
            $t->json('payable_months')->nullable();       // null = every month, [3] = March only
            $t->boolean('gratuity_applicable')->default(false);
            $t->boolean('bonus_applicable')->default(false);
            $t->boolean('is_variable')->default(false);   // variable CTC
            $t->date('effective_from')->nullable();
        });

        Schema::table('salary_structure_items', function (Blueprint $t) {
            $t->string('condition')->nullable()->after('formula');
            $t->string('rounding', 10)->nullable()->after('condition'); // null = component default
        });

        // Which structure applies to whom (most specific, highest priority wins)
        Schema::create('salary_structure_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('salary_structure_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable();
            $t->foreignId('designation_id')->nullable();
            $t->foreignId('department_id')->nullable();
            $t->foreignId('branch_id')->nullable();
            $t->string('employee_category', 20)->nullable();
            $t->unsignedSmallInteger('priority')->default(10);
            $t->timestamps();
        });

        // Per-employee customisation of a salary assignment
        Schema::create('employee_salary_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_salary_id')->constrained()->cascadeOnDelete();
            $t->foreignId('salary_component_id')->constrained()->cascadeOnDelete();
            $t->string('calc_type', 255);
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('formula')->nullable();
            $t->string('condition')->nullable();
            $t->decimal('min_amount', 12, 2)->nullable();
            $t->decimal('max_amount', 12, 2)->nullable();
            $t->boolean('is_excluded')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(100);
        });

        Schema::table('employee_salaries', function (Blueprint $t) {
            $t->boolean('pf_on_actual_wages')->default(false)->after('monthly_gross'); // ignore PF ceiling
            $t->boolean('is_customised')->default(false)->after('pf_on_actual_wages');
        });

        // ---------------- payroll runs (types, approval, payment)
        Schema::table('payroll_runs', function (Blueprint $t) {
            $t->string('run_type', 15)->default('regular')->after('month'); // regular, bonus, off_cycle
            $t->index(['company_id', 'year', 'month', 'run_type']);
            $t->dropUnique('payroll_runs_company_id_year_month_branch_id_unique');
            $t->date('payment_date')->nullable();
            $t->string('payment_ref')->nullable();
            $t->foreignId('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->text('reopen_reason')->nullable();
            $t->unsignedSmallInteger('reopen_count')->default(0);
        });

        Schema::table('payslips', function (Blueprint $t) {
            $t->decimal('taxable_earnings', 12, 2)->default(0)->after('gross_earnings');
            $t->decimal('tds', 12, 2)->default(0)->after('taxable_earnings');
            $t->decimal('ot_hours', 6, 2)->default(0)->after('lop_days');
            $t->unsignedSmallInteger('late_marks')->default(0)->after('ot_hours');
            $t->date('paid_on')->nullable();
            $t->string('payment_ref')->nullable();
        });

        // Variable inputs for a month: arrears, incentives, reimbursements, bonus, manual
        Schema::create('payroll_inputs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->index();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->string('code', 20);      // ARREARS, INCENTIVE, REIMB, BONUS, ADV_RECOVERY ...
            $t->string('name');
            $t->string('type', 10);      // earning, deduction
            $t->decimal('amount', 12, 2);
            $t->boolean('is_taxable')->default(true);
            $t->string('source', 20)->default('manual'); // manual, arrear, bonus_run, import
            $t->string('remarks')->nullable();
            $t->foreignId('payroll_run_id')->nullable(); // set once consumed by a locked run
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'year', 'month']);
        });

        // Salary revisions with approval + arrears
        Schema::create('salary_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->index();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('from_salary_id')->nullable();
            $t->foreignId('salary_structure_id')->constrained();
            $t->decimal('old_monthly_gross', 12, 2)->default(0);
            $t->decimal('new_monthly_gross', 12, 2);
            $t->decimal('new_annual_ctc', 12, 2);
            $t->date('effective_from');
            $t->string('revision_type', 20)->default('increment'); // increment, promotion, correction, bulk
            $t->string('batch', 20)->nullable();                   // bulk revision batch code
            $t->text('reason')->nullable();
            $t->string('status', 15)->default('pending');
            $t->decimal('arrears_amount', 12, 2)->default(0);
            $t->foreignId('employee_salary_id')->nullable();       // created on approval
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        // Income-tax declarations (TDS projection)
        Schema::create('tax_declarations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->index();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('financial_year', 9);  // 2026-27
            $t->string('regime', 5)->default('new'); // new, old
            $t->json('items')->nullable();    // sec_80c, sec_80d, sec_80ccd1b, sec_24b, rent_paid_monthly, metro, other_income ...
            $t->decimal('previous_employer_income', 12, 2)->default(0);
            $t->decimal('previous_employer_tds', 12, 2)->default(0);
            $t->string('status', 15)->default('submitted'); // draft, submitted, verified
            $t->foreignId('verified_by')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'financial_year']);
        });

        // Statutory challans / filing status
        Schema::create('statutory_challans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->index();
            $t->string('code', 10);            // PF, ESI, PT, LWF, TDS
            $t->string('state', 60)->nullable();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month')->nullable();
            $t->unsignedTinyInteger('quarter')->nullable();
            $t->decimal('amount', 12, 2);
            $t->date('due_date')->nullable();
            $t->string('challan_number')->nullable();
            $t->date('paid_on')->nullable();
            $t->string('payment_status', 15)->default('pending'); // pending, paid
            $t->string('filing_status', 15)->default('pending');  // pending, filed
            $t->string('acknowledgement')->nullable();
            $t->text('remarks')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['statutory_challans', 'tax_declarations', 'salary_revisions', 'payroll_inputs',
                  'employee_salary_components', 'salary_structure_rules'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
