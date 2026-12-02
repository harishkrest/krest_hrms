<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Attendance machines (ADMS / iClock push) and gate kiosks: no session, no CSRF.
            \Illuminate\Support\Facades\Route::middleware('throttle:600,1')->group(base_path('routes/devices.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'role'       => \App\Http\Middleware\CheckRole::class,
            'tenant'     => \App\Http\Middleware\SetTenant::class,
            'subscribed' => \App\Http\Middleware\EnsureSubscribed::class,
            'platform'   => \App\Http\Middleware\PlatformAdmin::class,
            'module'     => \App\Http\Middleware\RequireModule::class,
        ]);
        // Tenant must be set right after authentication and BEFORE route-model binding,
        // so {employee}/{payslip}/... can only resolve rows of the user's own company.
        $middleware->appendToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\SetTenant::class
        );
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Always answer the mobile API with JSON, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
