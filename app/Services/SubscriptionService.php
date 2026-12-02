<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employee-count based subscriptions. A plan defines the employee limit and
 * the modules a company may use (config/hrms.php plan_modules maps every
 * permission module to a plan module).
 */
class SubscriptionService
{
    private static array $cache = [];

    public static function current(?Company $company = null): ?Subscription
    {
        $company ??= Tenant::company();
        if (! $company) return null;
        return self::$cache[$company->id] ??= $company->subscription();
    }

    public static function forget(): void { self::$cache = []; }

    public static function isUsable(?Company $company = null): bool
    {
        return (bool) self::current($company)?->isUsable();
    }

    public static function hasModule(string $planModule): bool
    {
        $sub = self::current();
        return $sub && $sub->plan && $sub->plan->hasModule($planModule);
    }

    /** Permission module (e.g. "payroll.view") -> plan module (e.g. "payroll"). */
    public static function moduleAllowed(string $permissionModule): bool
    {
        if (! Tenant::check()) return true;
        $key = strtok($permissionModule, '.');
        $planModule = config("hrms.plan_modules.{$key}", 'core');
        return self::hasModule($planModule);
    }

    public static function employeeLimit(): int
    {
        return (int) (self::current()?->employee_limit ?? 0);
    }

    /** Employees that count against the limit (active, probation, notice). */
    public static function usedSeats(): int
    {
        return Employee::active()->count();
    }

    public static function seatsLeft(): int
    {
        return max(0, self::employeeLimit() - self::usedSeats());
    }

    public static function assertCanAddEmployee(int $adding = 1): void
    {
        if (! self::isUsable()) {
            throw ValidationException::withMessages(['subscription' => 'Your subscription has expired. Renew it to add employees.']);
        }
        if (self::usedSeats() + $adding > self::employeeLimit()) {
            throw ValidationException::withMessages([
                'subscription' => sprintf('Employee limit reached: your %s plan allows %d active employees (%d used). Upgrade your plan to add more.',
                    self::current()->plan->name, self::employeeLimit(), self::usedSeats()),
            ]);
        }
    }

    public function startTrial(Company $company, Plan $plan): Subscription
    {
        return Subscription::create([
            'company_id' => $company->id, 'plan_id' => $plan->id, 'status' => 'trial', 'billing_cycle' => 'monthly',
            'starts_on' => today(), 'ends_on' => today()->addDays($plan->trial_days ?: 14),
            'employee_limit' => $plan->max_employees, 'amount' => 0,
        ]);
    }

    /** Company requests a plan / renewal -> pending invoice (pay via gateway or offline). */
    public function createInvoice(Company $company, Plan $plan, string $cycle): SubscriptionInvoice
    {
        $current = self::current($company);
        $from = ($current && $current->isUsable() && $current->plan_id === $plan->id) ? $current->ends_on->copy()->addDay() : today();
        $to = $cycle === 'yearly' ? $from->copy()->addYear()->subDay() : $from->copy()->addMonth()->subDay();
        $amount = $plan->price($cycle);
        $tax = round($amount * (float) config('hrms.subscription_gst_percent', 18) / 100, 2);

        return SubscriptionInvoice::create([
            'company_id' => $company->id, 'subscription_id' => $current?->id, 'plan_id' => $plan->id,
            'number' => 'INV-'.now()->format('ymd').'-'.str_pad((string) (SubscriptionInvoice::count() + 1), 5, '0', STR_PAD_LEFT),
            'billing_cycle' => $cycle, 'period_from' => $from, 'period_to' => $to,
            'amount' => $amount, 'tax' => $tax, 'total' => $amount + $tax, 'status' => 'pending',
        ]);
    }

    /** Called when an invoice is paid (payment-gateway webhook or platform admin). */
    public function markPaid(SubscriptionInvoice $invoice, ?string $ref = null): Subscription
    {
        return DB::transaction(function () use ($invoice, $ref) {
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_ref' => $ref]);
            $company = $invoice->company;
            $company->subscriptions()->whereIn('status', ['trial', 'active', 'past_due', 'expired'])->update(['status' => 'cancelled']);
            $sub = Subscription::create([
                'company_id' => $company->id, 'plan_id' => $invoice->plan_id, 'status' => 'active',
                'billing_cycle' => $invoice->billing_cycle, 'starts_on' => $invoice->period_from, 'ends_on' => $invoice->period_to,
                'employee_limit' => $invoice->plan->max_employees, 'amount' => $invoice->total,
            ]);
            $invoice->update(['subscription_id' => $sub->id]);
            self::forget();
            return $sub;
        });
    }

    /** Daily job: expire ended subscriptions. */
    public function expireEnded(): int
    {
        return Subscription::whereIn('status', ['trial', 'active', 'past_due'])->whereDate('ends_on', '<', today())->update(['status' => 'expired']);
    }
}
