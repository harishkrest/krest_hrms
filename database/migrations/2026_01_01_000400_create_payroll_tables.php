<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §3.3 + §10: salary components, formula-based structures, grade-wise
 * salary mapping, effective-dated employee salaries, statutory rules,
 * payroll runs and payslips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);             // used as a variable in formulas: BASIC, HRA ...
            $table->string('name');
            $table->string('type', 15);             // earning, deduction, reimbursement, employer
            $table->boolean('is_taxable')->default(true);
            $table->boolean('pf_applicable')->default(false);
            $table->boolean('esi_applicable')->default(true);
            $table->boolean('is_prorata')->default(true);
            $table->boolean('show_on_payslip')->default(true);
            $table->boolean('is_statutory')->default(false); // PF/ESI/PT/LWF/TDS calculated by StatutoryService
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('salary_structure_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->cascadeOnDelete();
            $table->string('calc_type', 255)->default('fixed'); // fixed, percent_of_gross, formula, balance
            $table->decimal('amount', 12, 2)->default(0);       // fixed amount or percentage
            $table->string('formula')->nullable();              // e.g. BASIC * 40 / 100
            $table->decimal('min_amount', 12, 2)->nullable();
            $table->decimal('max_amount', 12, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });

        // Effective-dated salary per employee. Never updated in place: a revision adds a row.
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_structure_id')->constrained();
            $table->decimal('annual_ctc', 12, 2);
            $table->decimal('monthly_gross', 12, 2);
            $table->date('effective_from');
            $table->string('revision_type', 20)->default('joining'); // joining, increment, promotion, correction
            $table->text('remarks')->nullable();
            $table->string('status', 15)->default('approved');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from']);
        });

        // Rates live in data, never in code (PRD §10.8). Reviewed by a compliance professional.
        Schema::create('statutory_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);     // PF, ESI, PT, LWF
            $table->string('state', 60)->nullable(); // for PT/LWF
            $table->json('config');         // rates, ceilings, slabs
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('branch_id')->nullable(); // null = all branches
            $table->string('payment_mode', 20)->default('bank_transfer');
            $table->string('status', 15)->default('draft'); // draft, reviewed, processed, locked
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->decimal('total_employer_cost', 14, 2)->default(0);
            $table->foreignId('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'year', 'month', 'branch_id']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained();
            $table->unsignedTinyInteger('month_days');
            $table->decimal('paid_days', 5, 1);
            $table->decimal('lop_days', 5, 1)->default(0);
            $table->decimal('monthly_gross', 12, 2); // as per structure (full month)
            $table->decimal('gross_earnings', 12, 2);
            $table->decimal('total_deductions', 12, 2);
            $table->decimal('net_pay', 12, 2);
            $table->decimal('employer_contribution', 12, 2)->default(0);
            $table->decimal('other_earnings', 12, 2)->default(0);   // entered at review step
            $table->decimal('other_deductions', 12, 2)->default(0); // entered at review step
            $table->boolean('is_on_hold')->default(false);
            $table->string('payment_status', 15)->default('pending');
            $table->json('snapshot')->nullable(); // employee/bank/grade at time of payroll
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::create('payslip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('type', 15); // earning, deduction, employer
            $table->decimal('full_amount', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('sort_order')->default(100);
        });
    }

    public function down(): void
    {
        foreach (['payslip_items', 'payslips', 'payroll_runs', 'statutory_rules', 'employee_salaries',
                  'salary_structure_items', 'salary_structures', 'salary_components'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
