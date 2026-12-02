<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'mobile', 'password', 'role', 'is_active', 'last_login_at', 'last_login_ip'];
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

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function canAccess(string $module): bool
    {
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
        return config("hrms.roles.{$this->role}", ucfirst($this->role));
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
