<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('module:payroll') – the company's plan must include the module. */
class RequireModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (SubscriptionService::hasModule($module)) {
            return $next($request);
        }
        $msg = 'This feature is not included in your subscription plan.';
        return $request->is('api/*')
            ? response()->json(['success' => false, 'message' => $msg], 403)
            : redirect()->route('subscription.show')->with('error', $msg);
    }
}
