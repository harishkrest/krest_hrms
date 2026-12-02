<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §2 + §3: company, branches (with geofence), departments, grades,
 * designations and shifts. Every other module hangs off these masters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('logo_path')->nullable();
            $table->text('registered_address')->nullable();
            $table->text('corporate_address')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('cin', 30)->nullable();
            $table->string('pan', 10)->nullable();
            $table->string('tan', 10)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('pf_reg_no', 30)->nullable();
            $table->string('esic_reg_no', 30)->nullable();
            $table->string('pt_reg_no', 30)->nullable();
            $table->string('lwf_reg_no', 30)->nullable();
            $table->unsignedTinyInteger('fy_start_month')->default(4);
            $table->string('currency', 3)->default('INR');
            $table->string('timezone', 40)->default('Asia/Kolkata');
            $table->string('date_format', 20)->default('d M Y');
            $table->unsignedTinyInteger('week_start_day')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('type', 20)->default('office'); // office, factory, plant, site, client_site
            $table->text('address')->nullable();
            $table->string('city', 60)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_m')->default(150);
            $table->boolean('pt_applicable')->default(true);
            $table->boolean('lwf_applicable')->default(false);
            $table->foreignId('hr_manager_id')->nullable(); // users.id
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('cost_centre', 30)->nullable();
            $table->foreignId('head_employee_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name');
            $table->unsignedSmallInteger('level')->default(1);
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->decimal('min_salary', 12, 2)->default(0);   // annual
            $table->decimal('max_salary', 12, 2)->default(0);   // annual
            $table->foreignId('salary_structure_id')->nullable(); // default structure
            $table->boolean('overtime_eligible')->default(false);
            $table->boolean('bonus_eligible')->default(true);
            $table->boolean('incentive_eligible')->default(false);
            $table->boolean('loan_eligible')->default(true);
            $table->decimal('expense_approval_limit', 12, 2)->default(0);
            $table->string('travel_class', 30)->nullable();
            $table->unsignedSmallInteger('notice_period_days')->default(30);
            $table->unsignedSmallInteger('probation_months')->default(6);
            $table->unsignedTinyInteger('retirement_age')->default(58);
            $table->date('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('designations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reports_to_designation_id')->nullable()->constrained('designations')->nullOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('min_qualification')->nullable();
            $table->unsignedTinyInteger('min_experience_years')->default(0);
            $table->text('job_description')->nullable();
            $table->unsignedInteger('headcount_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('grace_minutes')->default(10);
            $table->unsignedSmallInteger('break_minutes')->default(30);
            $table->unsignedSmallInteger('half_day_minutes')->default(240);
            $table->unsignedSmallInteger('full_day_minutes')->default(480);
            $table->boolean('is_night_shift')->default(false); // crosses midnight
            $table->boolean('overtime_eligible')->default(false);
            $table->string('weekly_offs', 20)->default('0'); // CSV of ISO weekday 0=Sun..6=Sat
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = all branches
            $table->date('date');
            $table->string('name');
            $table->boolean('is_optional')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'shifts', 'designations', 'grades', 'departments', 'branches', 'companies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
