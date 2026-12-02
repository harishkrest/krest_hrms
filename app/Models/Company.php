<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean', 'settings' => 'array'];

    protected static function booted(): void
    {
        // Unique public Company ID, e.g. KR482913 (used on the login screen and in the apps).
        static::creating(function (Company $c) {
            if (! $c->company_uid) {
                do {
                    $uid = 'KR'.random_int(100000, 999999);
                } while (static::where('company_uid', $uid)->exists());
                $c->company_uid = $uid;
            }
            $c->code ??= $c->company_uid;
        });
    }

    public function branches(): HasMany { return $this->hasMany(Branch::class); }
    public function departments(): HasMany { return $this->hasMany(Department::class); }
    public function grades(): HasMany { return $this->hasMany(Grade::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
    public function users(): HasMany { return $this->hasMany(User::class); }
    public function subscriptions(): HasMany { return $this->hasMany(Subscription::class)->latest('id'); }
    public function invoices(): HasMany { return $this->hasMany(SubscriptionInvoice::class)->latest('id'); }
    public function attendancePolicy(): HasOne { return $this->hasOne(AttendancePolicy::class); }

    /** The subscription that currently governs limits (latest non-cancelled). */
    public function subscription(): ?Subscription
    {
        return $this->subscriptions()->whereIn('status', ['trial', 'active', 'past_due', 'expired'])->with('plan')->first();
    }

    public function isSuspended(): bool
    {
        return $this->status !== 'active' || ! $this->is_active;
    }

    /** Company of the logged-in user (tenant context). */
    public static function current(): self
    {
        if (Tenant::company()) {
            return Tenant::company();
        }
        abort(403, 'No company context.');
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }
}
