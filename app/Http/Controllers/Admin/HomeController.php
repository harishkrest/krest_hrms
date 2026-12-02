<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

/** Sends each role to the first screen it can open. */
class HomeController extends Controller
{
    public function __invoke()
    {
        $u = auth()->user();
        foreach (['dashboard' => 'dashboard', 'gate' => 'visits.index', 'payroll' => 'payroll.index', 'attendance' => 'attendance.index'] as $m => $route) {
            if ($u->canAccess($m)) return redirect()->route($route);
        }
        return redirect()->route('subscription.show');
    }
}
