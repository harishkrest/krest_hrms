<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\CompanyProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Public company sign-up: creates the company, its unique Company ID, admin and trial. */
class RegisterController extends Controller
{
    public function show(Request $request)
    {
        return view('auth.register', [
            'plans' => Plan::where('is_public', true)->where('is_active', true)->orderBy('sort_order')->get(),
            'selected' => $request->query('plan'),
        ]);
    }

    public function store(Request $request, CompanyProvisioner $provisioner)
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:150',
            'industry' => 'nullable|string|max:60',
            'state' => 'required|string|max:60',
            'city' => 'nullable|string|max:60',
            'admin_name' => 'required|string|max:120',
            'email' => 'required|email|max:150',
            'mobile' => 'required|string|min:10|max:15',
            'password' => 'required|string|min:8|confirmed',
            'plan_id' => 'required|exists:plans,id',
            'terms' => 'accepted',
        ]);
        $plan = Plan::where('is_active', true)->findOrFail($data['plan_id']);
        ['company' => $company] = $provisioner->create($data, $plan);

        // TODO: send welcome e-mail / SMS with the Company ID through your mail provider.
        Log::info("New company registered {$company->company_uid} {$company->name}");

        return redirect()->route('login')
            ->with('success', "Welcome aboard! Your Company ID is {$company->company_uid}. Keep it safe - every user signs in with it.")
            ->with('registered_company_id', $company->company_uid);
    }
}
