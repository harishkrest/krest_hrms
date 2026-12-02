<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Company ID + email + password (like Zoho People's organisation login).
 * Leave Company ID empty to sign in as the platform owner.
 */
class LoginController extends Controller
{
    public function show(Request $request)
    {
        return view('auth.login', ['companyId' => $request->cookie('hrms_company') ?? session('registered_company_id')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'company_id' => 'nullable|string|max:12',
            'email' => 'required|email',
            'password' => 'required|string',
        ]);
        $companyUid = strtoupper(trim((string) ($data['company_id'] ?? '')));
        $key = 'login:'.$companyUid.'|'.strtolower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $company = $companyUid !== '' ? Company::where('company_uid', $companyUid)->first() : null;
        if ($companyUid !== '' && ! $company) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['company_id' => 'Company ID not found.']);
        }

        $user = User::withoutGlobalScopes()
            ->where('email', $data['email'])
            ->when($company, fn ($q) => $q->where('company_id', $company->id), fn ($q) => $q->whereNull('company_id')->where('role', 'platform_admin'))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => 'Invalid email or password.']);
        }
        if ($company && $company->isSuspended()) {
            throw ValidationException::withMessages(['company_id' => 'This company account is suspended. Contact support.']);
        }
        if (! $user->isPlatformAdmin() && ! $user->isSuperAdmin() && ! config("hrms.permissions.{$user->role}")) {
            throw ValidationException::withMessages(['email' => 'Your role uses the mobile app. Please sign in there.']);
        }

        RateLimiter::clear($key);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        $target = $user->isPlatformAdmin() ? route('platform.dashboard') : route('home');
        return redirect()->intended($target)->withCookie(cookie()->forever('hrms_company', $companyUid));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
