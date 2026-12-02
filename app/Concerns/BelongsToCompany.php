<?php

namespace App\Concerns;

use App\Models\Company;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hard tenant isolation: every query on the model is limited to the
 * current company, and new rows are stamped with it. Route-model binding
 * therefore 404s on another company's IDs.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $q) {
            if (Tenant::check()) {
                $q->where($q->getModel()->qualifyColumn('company_id'), Tenant::id());
            }
        });

        static::creating(function ($model) {
            if (empty($model->company_id) && Tenant::check()) {
                $model->company_id = Tenant::id();
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
