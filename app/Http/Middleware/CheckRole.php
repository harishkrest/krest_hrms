<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('role:security,super_admin') */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! in_array($user->role, $roles, true))) {
            return response()->json(['success' => false, 'message' => 'This action is not allowed for your role.'], 403);
        }
        return $next($request);
    }
}
