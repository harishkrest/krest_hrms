<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SaaS owner panel: companies, plans, subscriptions and invoices across all tenants. */
class PlatformController extends Controller
{
    public function dashboard()
    {
        return view('platform.dashboard', [
            'stats' => [
                'companies' => Company::count(),
                'active' => Subscription::where('status', 'active')->whereDate('ends_on', '>=', today())->distinct('company_id')->count('company_id'),
                'trials' => Subscription::where('status', 'trial')->whereDate('ends_on', '>=', today())->count(),
                'expired' => Subscription::where('status', 'expired')->count(),
                'employees' => Employee::withoutGlobalScopes()->whereIn('status', ['active', 'probation', 'notice'])->count(),
                'mrr' => Subscription::where('status', 'active')->get()->sum(fn ($s) => $s->billing_cycle === 'yearly' ? $s->amount / 12 : $s->amount),
                'pending_invoices' => SubscriptionInvoice::where('status', 'pending')->count(),
            ],
            'recent' => Company::latest()->limit(8)->get(),
        ]);
    }

    public function companies(Request $request)
    {
        $companies = Company::query()
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('company_uid', 'like', "%$t%")->orWhere('email', 'like', "%$t%")))
            ->latest()->paginate(25)->withQueryString();

        $seats = Employee::withoutGlobalScopes()->whereIn('status', ['active', 'probation', 'notice'])
            ->whereIn('company_id', $companies->pluck('id'))->selectRaw('company_id, count(*) c')->groupBy('company_id')->pluck('c', 'company_id');

        return view('platform.companies', ['companies' => $companies, 'seats' => $seats, 'plans' => Plan::orderBy('sort_order')->get()]);
    }

    public function updateCompany(Request $request, Company $company)
    {
        $data = $request->validate([
            'status' => 'required|in:active,suspended,closed',
            'plan_id' => 'nullable|exists:plans,id',
            'ends_on' => 'nullable|date',
            'employee_limit' => 'nullable|integer|min:1',
        ]);
        $company->update(['status' => $data['status']]);
        if ($data['status'] !== 'active') {
            User::withoutGlobalScopes()->where('company_id', $company->id)->each(fn ($u) => $u->tokens()->delete());
        }

        $sub = $company->subscription();
        if ($sub && (! empty($data['plan_id']) || ! empty($data['ends_on']) || ! empty($data['employee_limit']))) {
            $plan = ! empty($data['plan_id']) ? Plan::find($data['plan_id']) : $sub->plan;
            $sub->update([
                'plan_id' => $plan->id,
                'ends_on' => $data['ends_on'] ?? $sub->ends_on,
                'employee_limit' => $data['employee_limit'] ?? $plan->max_employees,
                'status' => ($data['ends_on'] ?? null) && now()->lte($data['ends_on']) && $sub->status === 'expired' ? 'active' : $sub->status,
            ]);
        }
        return back()->with('success', "{$company->name} updated.");
    }

    public function plans()
    {
        return view('platform.plans', ['plans' => Plan::orderBy('sort_order')->get()]);
    }

    public function savePlan(Request $request, ?Plan $plan = null)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('plans')->ignore($plan?->id)],
            'name' => 'required|string|max:60',
            'description' => 'nullable|string|max:500',
            'max_employees' => 'required|integer|min:1',
            'max_branches' => 'nullable|integer|min:1',
            'price_monthly' => 'required|numeric|min:0',
            'price_yearly' => 'required|numeric|min:0',
            'trial_days' => 'required|integer|min:0|max:90',
            'sort_order' => 'nullable|integer',
            'modules' => 'required|array|min:1',
            'modules.*' => Rule::in(array_keys(config('hrms.plan_module_labels'))),
        ]);
        $data['is_public'] = $request->boolean('is_public');
        $data['is_active'] = $request->boolean('is_active');
        $data['modules'] = array_values(array_unique(array_merge(['core'], $data['modules'])));
        $plan ? $plan->update($data) : Plan::create($data);
        return back()->with('success', 'Plan saved.');
    }

    public function invoices(Request $request)
    {
        return view('platform.invoices', [
            'invoices' => SubscriptionInvoice::with(['company', 'plan'])->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function markPaid(Request $request, SubscriptionInvoice $invoice, SubscriptionService $service)
    {
        abort_unless($invoice->status === 'pending', 422);
        $service->markPaid($invoice, $request->input('payment_ref'));
        return back()->with('success', "Invoice {$invoice->number} marked paid; subscription activated.");
    }
}
