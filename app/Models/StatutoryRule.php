<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatutoryRule extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['config' => 'array', 'effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean'];

    /** Rule in force on a date for a company (and state, for PT/LWF). */
    public static function inForce(int $companyId, string $code, string $date, ?string $state = null): ?self
    {
        return static::where('company_id', $companyId)
            ->where('code', $code)
            ->where('is_active', true)
            ->when($state, fn ($q) => $q->where('state', $state))
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from')
            ->first();
    }
}
