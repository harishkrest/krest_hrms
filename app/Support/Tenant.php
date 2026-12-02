<?php

namespace App\Support;

use App\Models\Company;

/**
 * Current company for this request / job. Set by the SetTenant middleware
 * (web + API), by ADMS device endpoints (from the device serial) and by
 * console commands that loop over companies.
 *
 * When no tenant is set (platform admin, migrations) the company scope is
 * not applied - so platform code must always be explicit.
 */
final class Tenant
{
    private static ?int $id = null;
    private static ?Company $company = null;

    public static function set(?Company $company): void
    {
        self::$company = $company;
        self::$id = $company?->id;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function company(): ?Company
    {
        return self::$company;
    }

    public static function check(): bool
    {
        return self::$id !== null;
    }

    /** Run a callback as another company (scheduler, devices). */
    public static function run(Company $company, callable $fn): mixed
    {
        $prev = self::$company;
        self::set($company);
        try {
            return $fn();
        } finally {
            self::set($prev);
        }
    }
}
