<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use \App\Concerns\BelongsToCompany;
    use HasApiTokens, Notifiable;

    protected $fillable = ['company_id', 'name', 'email', 'mobile', 'password', 'role', 'is_active', 'last_login_at', 'last_login_ip'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** Company administrator (full access inside their own company). */
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /** SaaS owner - manages companies and plans, never sees tenant HR data screens. */
    public function isPlatformAdmin(): bool
    {
        return $this->role === 'platform_admin' && $this->company_id === null;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Role permission AND subscription plan module must both allow it.
     * e.g. HR Manager may open payroll, but only if the company's plan includes payroll.
     */
    public function canAccess(string $module): bool
    {
        if ($this->isPlatformAdmin()) {
            return false;
        }
        if (! \App\Services\SubscriptionService::moduleAllowed($module)) {
            return false;
        }
        if ($this->isSuperAdmin()) {
            return true;
        }
        $allowed = config("hrms.permissions.{$this->role}", []);
        // "payroll" implies "payroll.view"
        return in_array($module, $allowed, true)
            || (str_contains($module, '.') && in_array(strtok($module, '.'), $allowed, true));
    }

    public function roleLabel(): string
    {
        return $this->role === 'platform_admin' ? 'Platform Admin' : config("hrms.roles.{$this->role}", ucfirst($this->role));
    }

    /** Is this user a reporting manager of at least one employee? */
    public function isPeopleManager(): bool
    {
        return $this->employee && Employee::where('reporting_manager_id', $this->employee->id)->exists();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));
        return strtoupper(substr($parts[0] ?? '', 0, 1).substr($parts[1] ?? '', 0, 1));
    }
}
