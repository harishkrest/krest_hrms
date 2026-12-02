<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §4: employee master, bank, documents and grade/designation history.
 * History tables are append-only so promotions never overwrite the past.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporting_manager_id')->nullable()->constrained('employees')->nullOnDelete();

            $table->string('employee_code', 20)->unique();
            $table->string('first_name', 60);
            $table->string('middle_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();
            $table->string('photo_path')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('marital_status', 15)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('nationality', 40)->default('Indian');
            $table->string('personal_email')->nullable();
            $table->string('official_email')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('alternate_mobile', 20)->nullable();
            $table->text('current_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('city', 60)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_relation', 30)->nullable();
            $table->string('emergency_contact_mobile', 20)->nullable();

            // Statutory - sensitive values are encrypted via model casts.
            $table->text('pan')->nullable();
            $table->text('aadhaar')->nullable();
            $table->string('uan', 20)->nullable();
            $table->string('pf_number', 30)->nullable();
            $table->string('esic_number', 20)->nullable();
            $table->boolean('pf_applicable')->default(true);
            $table->boolean('esi_applicable')->default(true);
            $table->boolean('pt_applicable')->default(true);

            // Employment
            $table->string('employee_category', 20)->default('permanent');
            $table->date('date_of_joining');
            $table->date('probation_end_date')->nullable();
            $table->date('confirmation_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->date('exit_date')->nullable();
            $table->unsignedSmallInteger('notice_period_days')->nullable();
            $table->string('status', 20)->default('active'); // active, probation, notice, inactive, exited
            $table->boolean('mobile_attendance')->default(true);
            $table->boolean('selfie_required')->default(false);
            $table->boolean('allow_any_branch')->default(false); // check-in at any company branch
            $table->boolean('is_field_employee')->default(false); // no geofence restriction

            // Bank
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->text('bank_account_number')->nullable();
            $table->string('bank_ifsc', 11)->nullable();
            $table->string('bank_branch', 80)->nullable();
            $table->boolean('bank_verified')->default(false);

            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('category', 40); // pan, aadhaar, offer_letter, ...
            $table->string('title');
            $table->string('file_path');
            $table->date('expiry_date')->nullable();
            $table->string('status', 20)->default('pending'); // pending, verified, rejected
            $table->foreignId('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('employee_family', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relation', 30);
            $table->date('date_of_birth')->nullable();
            $table->boolean('is_nominee')->default(false);
            $table->decimal('nominee_share', 5, 2)->nullable();
            $table->timestamps();
        });

        // Every grade/designation/department/branch move with its effective date.
        Schema::create('employee_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // joining, promotion, demotion, transfer, redesignation
            $table->date('effective_date');
            $table->foreignId('from_grade_id')->nullable();
            $table->foreignId('to_grade_id')->nullable();
            $table->foreignId('from_designation_id')->nullable();
            $table->foreignId('to_designation_id')->nullable();
            $table->foreignId('from_department_id')->nullable();
            $table->foreignId('to_department_id')->nullable();
            $table->foreignId('from_branch_id')->nullable();
            $table->foreignId('to_branch_id')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['employee_movements', 'employee_family', 'employee_documents', 'employees'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
