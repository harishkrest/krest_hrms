<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v2 – Dynamic QR + geofence attendance, detailed attendance policy and
 * attendance machine (biometric) integration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Company-wide attendance rules (one row per company).
        Schema::create('attendance_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            // How mobile attendance is verified
            $t->string('mobile_mode', 20)->default('qr_geofence'); // qr_geofence, geofence, disabled
            $t->boolean('geofence_on_checkout')->default(true);
            $t->boolean('field_staff_bypass_geofence')->default(false);
            $t->unsignedSmallInteger('gps_max_accuracy_m')->default(100);
            $t->boolean('block_poor_accuracy')->default(true);
            $t->boolean('block_mock_location')->default(true);
            $t->string('selfie_mode', 15)->default('none');   // none, check_in, both
            $t->unsignedSmallInteger('qr_rotate_seconds')->default(30);
            // Time-based validations
            $t->unsignedSmallInteger('check_in_opens_before_min')->default(120);  // earliest = shift start - X
            $t->unsignedSmallInteger('check_in_closes_after_min')->default(240);  // latest  = shift start + X
            $t->string('after_close_action', 15)->default('half_day');           // allow, half_day, block
            $t->unsignedSmallInteger('min_work_before_checkout_min')->default(30);
            $t->unsignedSmallInteger('check_out_closes_after_min')->default(360); // latest checkout = shift end + X
            $t->unsignedSmallInteger('early_going_grace_min')->default(10);
            $t->unsignedTinyInteger('late_marks_per_half_day')->default(3);       // every N lates in a month = 0.5 day LOP (0 = off)
            $t->unsignedTinyInteger('early_marks_per_half_day')->default(0);
            $t->boolean('allow_weekly_off_punch')->default(true);                  // punches on off days count as OT
            $t->boolean('allow_holiday_punch')->default(true);
            $t->unsignedSmallInteger('overtime_min_minutes')->default(30);
            $t->boolean('overtime_requires_approval')->default(true);
            $t->boolean('auto_checkout')->default(true);
            // Regularisation
            $t->unsignedSmallInteger('regularization_days_back')->default(7);
            $t->unsignedTinyInteger('regularization_monthly_limit')->default(3);
            // Machines
            $t->string('device_punch_mode', 15)->default('first_last'); // first_last, in_out_status
            $t->unsignedSmallInteger('duplicate_punch_minutes')->default(2);
            $t->timestamps();
        });

        // Gates / store entrances that show the rotating QR on a kiosk screen.
        Schema::create('attendance_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('name');                         // "Main Gate", "Store Entrance"
            $t->decimal('latitude', 10, 7)->nullable(); // null = branch location
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('radius_m')->nullable(); // null = branch radius
            $t->string('kiosk_token', 64)->unique();     // secret URL for the display screen
            $t->string('qr_secret', 64);                 // HMAC key for the rotating code
            $t->timestamp('last_seen_at')->nullable();   // kiosk heartbeat
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::table('attendances', function (Blueprint $t) {
            $t->foreignId('attendance_point_id')->nullable()->after('check_in_branch_id');
            $t->foreignId('check_out_point_id')->nullable()->after('attendance_point_id');
            $t->foreignId('device_id')->nullable()->after('check_out_point_id');
            $t->string('half_day_leave', 10)->nullable()->after('status'); // first / second when half-day leave applies
            $t->boolean('late_after_close')->default(false);
            $t->boolean('overtime_approved')->default(false);
        });

        // Attendance machines
        Schema::create('attendance_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('brand', 30);            // see config/devices.php
            $t->string('connection_type', 20);  // adms_push, zk_tcp, hik_isapi, http_json, csv_import
            $t->string('serial_number', 60)->nullable()->unique(); // required for ADMS push
            $t->string('ip_address', 100)->nullable();
            $t->unsignedInteger('port')->nullable();
            $t->string('username', 60)->nullable();
            $t->text('password')->nullable();   // encrypted cast
            $t->string('comm_key', 20)->nullable();
            $t->string('timezone', 40)->default('Asia/Kolkata');
            $t->json('settings')->nullable();   // HTTP url/field mapping, CSV column mapping ...
            $t->unsignedSmallInteger('sync_interval_min')->default(5);
            $t->timestamp('last_sync_at')->nullable();
            $t->timestamp('last_punch_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('last_status', 20)->nullable(); // ok, error
            $t->text('last_error')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('device_punches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->index();
            $t->foreignId('device_id')->constrained('attendance_devices')->cascadeOnDelete();
            $t->string('user_code', 30);          // enrolment / PIN on the machine
            $t->dateTime('punched_at');
            $t->string('direction', 5)->nullable(); // in, out, null = auto
            $t->string('verify_type', 15)->nullable(); // finger, face, card, pin
            $t->foreignId('employee_id')->nullable()->index();
            $t->boolean('processed')->default(false);
            $t->string('note')->nullable();       // e.g. "unknown user code"
            $t->timestamps();
            $t->unique(['device_id', 'user_code', 'punched_at']);
            $t->index(['company_id', 'processed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_punches');
        Schema::dropIfExists('attendance_devices');
        Schema::dropIfExists('attendance_points');
        Schema::dropIfExists('attendance_policies');
    }
};
