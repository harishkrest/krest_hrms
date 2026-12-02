<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the request to the logged-in user's company. Everything after this
 * point is automatically limited to that company by BelongsToCompany.
 */
class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($user->isPlatformAdmin()) {
            Tenant::set(null);
            return $next($request);
        }

        $company = $user->company_id ? Company::find($user->company_id) : null;
        if (! $company || $company->isSuspended() || ! $user->is_active) {
            if ($request->is('api/*')) {
                $user->currentAccessToken()?->delete();
                return response()->json(['success' => false, 'message' => 'Your company account is not active. Contact your administrator.'], 403);
            }
            Auth::logout();
            return redirect()->route('login')->withErrors(['email' => 'Your company account is suspended or inactive.']);
        }

        Tenant::set($company);
        return $next($request);
    }
}
