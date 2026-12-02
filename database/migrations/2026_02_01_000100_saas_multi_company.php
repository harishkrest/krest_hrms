<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v2 – Multi-company SaaS (Zoho People style) + subscription plans.
 *
 * Every tenant table carries company_id and is filtered by the
 * App\Concerns\BelongsToCompany global scope, so one company can never
 * read another company's rows. Unique keys become (company_id, key).
 */
return new class extends Migration
{
    /** Tables that did not have company_id in v1. */
    private array $tenantTables = [
        'users', 'employee_documents', 'employee_family', 'employee_movements', 'employee_salaries',
        'attendances', 'attendance_regularizations', 'leave_balances', 'leave_applications',
        'payslips', 'visitors', 'visits', 'gate_passes', 'material_passes', 'vehicle_entries',
        'approvals', 'app_notifications', 'user_devices', 'audit_logs',
    ];

    public function up(): void
    {
        // ---- unique Company ID + status on companies
        Schema::table('companies', function (Blueprint $t) {
            $t->string('company_uid', 12)->nullable()->unique()->after('id'); // e.g. KR482913 – shown to users as "Company ID"
            $t->string('industry', 60)->nullable()->after('legal_name');
            $t->string('status', 15)->default('active')->after('is_active'); // active, suspended, closed
            $t->json('settings')->nullable();
        });

        foreach ($this->tenantTables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('company_id')->nullable()->after('id')->index();
            });
        }

        // ---- per-company unique keys
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique('users_email_unique');
            $t->dropUnique('users_mobile_unique');
            $t->unique(['company_id', 'email']);
            $t->unique(['company_id', 'mobile']);
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->dropUnique('employees_employee_code_unique');
            $t->unique(['company_id', 'employee_code']);
            $t->string('biometric_code', 30)->nullable()->after('employee_code'); // enrolment ID on attendance machines
            $t->index(['company_id', 'biometric_code']);
        });
        Schema::table('gate_passes', function (Blueprint $t) {
            $t->dropUnique('gate_passes_pass_number_unique');
            $t->unique(['company_id', 'pass_number']);
        });
        Schema::table('material_passes', function (Blueprint $t) {
            $t->dropUnique('material_passes_pass_number_unique');
            $t->unique(['company_id', 'pass_number']);
        });

        // ---- subscription plans (managed by the platform owner)
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedInteger('max_employees');
            $t->unsignedInteger('max_branches')->nullable();      // null = unlimited
            $t->decimal('price_monthly', 10, 2)->default(0);       // per company per month
            $t->decimal('price_yearly', 10, 2)->default(0);
            $t->decimal('price_per_extra_employee', 10, 2)->nullable();
            $t->json('modules');                                   // e.g. ["core","attendance","leave","payroll"]
            $t->unsignedSmallInteger('trial_days')->default(14);
            $t->unsignedSmallInteger('sort_order')->default(10);
            $t->boolean('is_public')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plan_id')->constrained();
            $t->string('status', 15)->default('trial'); // trial, active, past_due, expired, cancelled
            $t->string('billing_cycle', 10)->default('monthly'); // monthly, yearly
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedInteger('employee_limit');       // snapshot of plan limit (+ add-ons)
            $t->decimal('amount', 10, 2)->default(0);
            $t->boolean('auto_renew')->default(true);
            $t->timestamps();
            $t->index(['company_id', 'status']);
        });

        Schema::create('subscription_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('plan_id')->constrained();
            $t->string('number', 30)->unique();
            $t->string('billing_cycle', 10);
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('amount', 10, 2);
            $t->decimal('tax', 10, 2)->default(0);
            $t->decimal('total', 10, 2);
            $t->string('status', 15)->default('pending'); // pending, paid, cancelled
            $t->string('payment_ref')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
