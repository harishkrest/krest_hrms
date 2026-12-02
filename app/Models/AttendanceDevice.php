<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceDevice extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $hidden = ['password'];
    protected $casts = [
        'password' => 'encrypted', 'settings' => 'array', 'is_active' => 'boolean',
        'last_sync_at' => 'datetime', 'last_punch_at' => 'datetime', 'last_seen_at' => 'datetime',
    ];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function punches(): HasMany { return $this->hasMany(DevicePunch::class, 'device_id'); }

    public function brandLabel(): string { return config("devices.brands.{$this->brand}.label", $this->brand); }
    public function connectionLabel(): string { return config("devices.connections.{$this->connection_type}.label", $this->connection_type); }
    public function isPush(): bool { return $this->connection_type === 'adms_push'; }

    public function isOnline(): bool
    {
        $seen = $this->last_seen_at ?? $this->last_sync_at;
        return $seen && $seen->gt(now()->subMinutes(max(10, $this->sync_interval_min * 3)));
    }
}
