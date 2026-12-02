<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Subscription plan – platform-level, not tenant scoped. */
class Plan extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'modules' => 'array', 'price_monthly' => 'float', 'price_yearly' => 'float',
        'price_per_extra_employee' => 'float', 'is_public' => 'boolean', 'is_active' => 'boolean',
    ];

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->modules ?? [], true);
    }

    public function price(string $cycle): float
    {
        return $cycle === 'yearly' ? $this->price_yearly : $this->price_monthly;
    }
}
