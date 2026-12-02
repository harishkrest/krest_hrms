<?php

namespace App\Providers;

use App\Models\Approval;
use App\Models\Company;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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

        // tenant_exists:table  -> the id must exist AND belong to the current company.
        Validator::extend('tenant_exists', function ($attribute, $value, $params) {
            $q = DB::table($params[0])->where($params[1] ?? 'id', $value);
            if (\App\Support\Tenant::check()) {
                $q->where('company_id', \App\Support\Tenant::id());
            }
            return $q->exists();
        }, 'The selected :attribute is invalid.');

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $tenant = \App\Support\Tenant::company();
            $view->with('pendingApprovalCount', $user && $tenant ? Approval::pendingFor($user)->count() : 0);
            $view->with('currentCompany', $tenant);
            $view->with('currentSubscription', $tenant ? \App\Services\SubscriptionService::current() : null);
        });
    }
}
