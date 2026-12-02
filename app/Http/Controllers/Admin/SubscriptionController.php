<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;

/** Company-side subscription page: current plan, seat usage, upgrade / renew, invoices. */
class SubscriptionController extends Controller
{
    public function show()
    {
        $company = Company::current();
        return view('settings.subscription', [
            'company' => $company,
            'subscription' => SubscriptionService::current(),
            'used' => SubscriptionService::usedSeats(),
            'plans' => Plan::where('is_active', true)->where('is_public', true)->orderBy('sort_order')->get(),
            'invoices' => SubscriptionInvoice::where('company_id', $company->id)->with('plan')->latest()->limit(20)->get(),
        ]);
    }

    public function request(Request $request, SubscriptionService $service)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only the company admin can change the subscription.');
        $data = $request->validate(['plan_id' => 'required|exists:plans,id', 'billing_cycle' => 'required|in:monthly,yearly']);
        $plan = Plan::where('is_active', true)->findOrFail($data['plan_id']);

        if ($plan->max_employees < SubscriptionService::usedSeats()) {
            return back()->with('error', "The {$plan->name} plan allows {$plan->max_employees} employees but you have ".SubscriptionService::usedSeats().' active. Choose a larger plan.');
        }

        $invoice = $service->createInvoice(Company::current(), $plan, $data['billing_cycle']);

        // Payment gateway hook: redirect to Razorpay / Stripe checkout here and call
        // SubscriptionService::markPaid() from the verified webhook. Until a gateway is
        // configured the platform owner marks the invoice paid in the Platform panel.
        return back()->with('success', "Invoice {$invoice->number} for ₹".number_format($invoice->total, 2).' created. Your plan is activated as soon as payment is confirmed.');
    }
}
