<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Visit extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany;
    use HasApprovals;

    protected $guarded = ['id'];
    protected $casts = [
        'expected_at' => 'datetime', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime',
        'is_pre_registered' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(fn (Visit $v) => $v->qr_token ??= 'VS-'.Str::upper(Str::random(20)));
    }

    public function visitor(): BelongsTo { return $this->belongsTo(Visitor::class); }
    public function host(): BelongsTo { return $this->belongsTo(Employee::class, 'host_employee_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    public function approvalModule(): string { return 'visit'; }
    public function approvalValue(): float { return 1; }
    public function approvalRequester(): ?Employee { return $this->host; }
    public function approvalTitle(): string { return 'Visitor: '.$this->visitor?->name; }
    public function approvalSubtitle(): string
    {
        return $this->purpose.($this->visitor?->company_name ? ' - '.$this->visitor->company_name : '');
    }

    /** Host accepted/rejected the walk-in visitor. Security sees the result in the app. */
    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $this->update(['status' => $status]);
    }

    public function durationLabel(): string
    {
        if (! $this->checked_in_at) return '-';
        $mins = (int) $this->checked_in_at->diffInMinutes($this->checked_out_at ?? now());
        return sprintf('%dh %02dm', intdiv($mins, 60), $mins % 60);
    }

    public function statusBadge(): string
    {
        return ['inside' => 'success', 'approved' => 'primary', 'completed' => 'secondary', 'rejected' => 'danger'][$this->status] ?? 'warning';
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'visitor_name' => $this->visitor?->name,
            'mobile' => $this->visitor?->mobile,
            'company_name' => $this->visitor?->company_name,
            'photo_url' => $this->visitor?->photo_url,
            'visitor_type' => $this->visitor_type,
            'purpose' => $this->purpose,
            'host_name' => $this->host?->full_name,
            'host_department' => $this->host?->department?->name,
            'expected_at' => $this->expected_at?->toIso8601String(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'since' => $this->checked_in_at?->format('h:i A'),
            'duration' => $this->durationLabel(),
            'status' => $this->status,
            'qr_token' => $this->qr_token,
            'is_blacklisted' => (bool) $this->visitor?->is_blacklisted,
        ];
    }
}
