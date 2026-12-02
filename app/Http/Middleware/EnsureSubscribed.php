<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Expired / missing subscription: web goes to the subscription page, API answers 402. */
class EnsureSubscribed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! \App\Support\Tenant::check() || SubscriptionService::isUsable()) {
            return $next($request);
        }
        if ($request->is('api/*')) {
            return response()->json(['success' => false, 'message' => 'Your company subscription has expired. Please contact your HR administrator.'], 402);
        }
        return redirect()->route('subscription.show')->with('error', 'Your subscription has expired. Renew or upgrade to continue.');
    }
}
