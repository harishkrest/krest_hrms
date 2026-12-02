<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §6 + §8: attendance (web/mobile/GPS/selfie/biometric), regularisation,
 * leave types/policies, balances and applications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('shift_id')->nullable();
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->string('source', 20)->default('mobile'); // web, mobile, biometric, manual, api, kiosk
            $table->decimal('check_in_lat', 10, 7)->nullable();
            $table->decimal('check_in_lng', 10, 7)->nullable();
            $table->decimal('check_in_accuracy', 8, 2)->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->decimal('check_out_accuracy', 8, 2)->nullable();
            $table->foreignId('check_in_branch_id')->nullable();
            $table->unsignedInteger('check_in_distance_m')->nullable();
            $table->boolean('outside_geofence')->default(false);
            $table->boolean('poor_gps_accuracy')->default(false);
            $table->string('check_in_selfie')->nullable();
            $table->string('check_out_selfie')->nullable();
            $table->string('device_info')->nullable();
            $table->unsignedInteger('worked_minutes')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('early_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->string('status', 15)->default('present'); // present, half_day, absent, on_duty, wfh
            $table->boolean('is_regularised')->default(false);
            $table->boolean('auto_checked_out')->default(false);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index('date');
        });

        Schema::create('attendance_regularizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 20); // missing_in, missing_out, both
            $table->dateTime('requested_check_in')->nullable();
            $table->dateTime('requested_check_out')->nullable();
            $table->string('reason');
            $table->text('remarks')->nullable();
            $table->string('proof_path')->nullable();
            $table->json('original_values')->nullable(); // preserved before applying
            $table->string('status', 15)->default('pending');
            $table->timestamps();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name');
            $table->boolean('is_paid')->default(true);
            $table->decimal('annual_quota', 5, 1)->default(0);
            $table->string('accrual', 15)->default('yearly'); // monthly, quarterly, half_yearly, yearly
            $table->boolean('carry_forward')->default(false);
            $table->decimal('max_carry_forward', 5, 1)->default(0);
            $table->boolean('encashable')->default(false);
            $table->unsignedSmallInteger('max_consecutive_days')->nullable();
            $table->unsignedSmallInteger('advance_notice_days')->default(0);
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('allow_backdated')->default(true);
            $table->boolean('allow_negative')->default(false);
            $table->boolean('sandwich_rule')->default(false);
            $table->boolean('available_in_probation')->default(true);
            $table->boolean('requires_document')->default(false);
            $table->string('gender', 10)->nullable(); // null = all
            $table->json('grade_ids')->nullable();    // null = all grades
            $table->string('color', 9)->default('#0d6efd');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('opening', 6, 1)->default(0);
            $table->decimal('credited', 6, 1)->default(0);
            $table->decimal('used', 6, 1)->default(0);
            $table->decimal('adjusted', 6, 1)->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('is_half_day')->default(false);
            $table->string('half_day_session', 10)->nullable(); // first, second
            $table->decimal('days', 5, 1);
            $table->text('reason');
            $table->string('document_path')->nullable();
            $table->string('status', 15)->default('pending'); // pending, approved, rejected, cancelled
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['leave_applications', 'leave_balances', 'leave_types',
                  'attendance_regularizations', 'attendances'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
