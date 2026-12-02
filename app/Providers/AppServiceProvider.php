<?php

namespace App\Providers;

use App\Models\Approval;
use App\Models\Company;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\FormulaEvaluator::class);
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $view->with('pendingApprovalCount', $user ? Approval::pendingFor($user)->count() : 0);
            $view->with('currentCompany', rescue(fn () => Company::current(), null, false));
        });
    }
}
