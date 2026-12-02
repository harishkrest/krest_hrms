<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §7 + §20 + §21: visitors, visits (QR), employee gate passes,
 * material passes, vehicle entries, the central approval engine,
 * notifications and announcements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mobile', 20)->index();
            $table->string('email')->nullable();
            $table->string('company_name')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('id_proof_type', 30)->nullable();
            $table->string('id_proof_last4', 4)->nullable(); // only last 4 stored
            $table->boolean('is_blacklisted')->default(false);
            $table->string('blacklist_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('host_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('visitor_type', 20)->default('guest');
            $table->string('purpose');
            $table->unsignedSmallInteger('visitor_count')->default(1);
            $table->string('vehicle_number', 20)->nullable();
            $table->string('material_carried')->nullable();
            $table->dateTime('expected_at')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->string('gate', 30)->nullable();
            $table->string('qr_token', 40)->unique();
            $table->boolean('is_pre_registered')->default(false);
            $table->string('status', 20)->default('pending');
            // pending (awaiting host), approved, rejected, inside, completed, expired
            $table->foreignId('created_by')->nullable(); // users.id (security or host)
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['status', 'checked_in_at']);
        });

        Schema::create('gate_passes', function (Blueprint $table) {
            $table->id();
            $table->string('pass_number', 20)->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('pass_type', 20);
            $table->date('date');
            $table->dateTime('out_time');
            $table->dateTime('expected_return_at')->nullable();
            $table->string('reason');
            $table->string('destination')->nullable();
            $table->string('contact_number', 20)->nullable();
            $table->string('gate', 30)->nullable();
            $table->string('qr_token', 40)->unique();
            $table->string('status', 15)->default('pending'); // pending, approved, rejected, out, returned, cancelled
            $table->dateTime('actual_out_at')->nullable();
            $table->dateTime('actual_return_at')->nullable();
            $table->foreignId('verified_out_by')->nullable();
            $table->foreignId('verified_in_by')->nullable();
            $table->timestamps();
        });

        Schema::create('material_passes', function (Blueprint $table) {
            $table->id();
            $table->string('pass_number', 20)->unique();
            $table->foreignId('branch_id')->nullable();
            $table->string('pass_type', 20);
            $table->boolean('is_returnable')->default(false);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // responsible
            $table->string('vendor_name')->nullable();
            $table->string('vehicle_number', 20)->nullable();
            $table->string('destination')->nullable();
            $table->date('expected_return_date')->nullable();
            $table->date('actual_return_date')->nullable();
            $table->string('status', 15)->default('pending'); // pending, approved, rejected, dispatched, returned
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('material_pass_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_pass_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 15)->default('Nos');
            $table->string('serial_number')->nullable();
            $table->string('asset_tag')->nullable();
            $table->string('condition_out', 30)->nullable();
            $table->string('condition_in', 30)->nullable();
        });

        Schema::create('vehicle_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable();
            $table->string('vehicle_number', 20);
            $table->string('vehicle_type', 20)->nullable();
            $table->string('driver_name')->nullable();
            $table->string('driver_mobile', 20)->nullable();
            $table->string('company_name')->nullable();
            $table->string('purpose')->nullable();
            $table->string('gate', 30)->nullable();
            $table->dateTime('entry_at');
            $table->dateTime('exit_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        // Central workflow definition (PRD §20). One row per level per module.
        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30); // leave, regularization, gate_pass, material_pass, visit, salary_revision
            $table->unsignedTinyInteger('level');
            $table->string('approver_type', 30); // reporting_manager, host_employee, role
            $table->string('approver_role', 30)->nullable();
            $table->decimal('min_value', 12, 2)->nullable(); // apply level only when value (days / amount) >= this
            $table->unsignedSmallInteger('escalate_after_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'module', 'level']);
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->string('module', 30);
            $table->unsignedTinyInteger('level');
            $table->foreignId('approver_user_id')->nullable()->index();
            $table->string('approver_role', 30)->nullable()->index();
            $table->string('status', 15)->default('pending'); // pending, approved, rejected, skipped
            $table->text('remarks')->nullable();
            $table->foreignId('acted_by')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'module']);
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('type', 30)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->date('publish_on');
            $table->date('expire_on')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id');
            $table->string('platform', 10); // android, ios
            $table->string('model')->nullable();
            $table->string('app_version', 20)->nullable();
            $table->string('push_token')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        foreach (['user_devices', 'announcements', 'app_notifications', 'approvals', 'approval_workflows',
                  'vehicle_entries', 'material_pass_items', 'material_passes', 'gate_passes',
                  'visits', 'visitors'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
