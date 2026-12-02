<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('permission:payroll') - see config/hrms.php */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && $user->canAccess($module), 403, 'You do not have access to this module.');
        return $next($request);
    }
}
