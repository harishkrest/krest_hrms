<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A gate / store entrance that shows the rotating attendance QR on a kiosk screen. */
class AttendancePoint extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $hidden = ['qr_secret', 'kiosk_token'];
    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean', 'last_seen_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (AttendancePoint $p) {
            $p->kiosk_token ??= Str::random(48);
            $p->qr_secret ??= Str::random(48);
        });
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    public function lat(): ?float { return $this->latitude ?? $this->branch?->latitude; }
    public function lng(): ?float { return $this->longitude ?? $this->branch?->longitude; }
    public function radius(): int { return (int) ($this->radius_m ?? $this->branch?->geofence_radius_m ?? 150); }

    public function kioskUrl(): string
    {
        return url('/kiosk/'.$this->kiosk_token);
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->gt(now()->subMinutes(2));
    }
}
