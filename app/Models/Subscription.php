<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'amount' => 'float', 'auto_renew' => 'boolean'];

    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    public function isUsable(): bool
    {
        return in_array($this->status, ['trial', 'active', 'past_due'], true) && $this->ends_on->endOfDay()->isFuture();
    }

    public function daysLeft(): int
    {
        return max(0, (int) today()->diffInDays($this->ends_on, false));
    }

    public function statusBadge(): string
    {
        return ['active' => 'success', 'trial' => 'info', 'past_due' => 'warning'][$this->status] ?? 'danger';
    }
}
