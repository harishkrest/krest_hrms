<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Approval extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['acted_at' => 'datetime'];

    public function approvable(): MorphTo { return $this->morphTo(); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'acted_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approver_user_id'); }

    /** Pending items the given user may act on. */
    public function scopePendingFor(Builder $q, User $user): Builder
    {
        return $q->where('status', 'pending')->where(function ($w) use ($user) {
            $w->where('approver_user_id', $user->id);
            if ($user->isSuperAdmin()) {
                $w->orWhereNotNull('approver_role');
            } else {
                $w->orWhere('approver_role', $user->role);
            }
        });
    }

    public function toApiArray(): array
    {
        $item = $this->approvable;
        $emp = $item?->approvalRequester();
        if ($item instanceof Visit) {
            $emp = null;
        }
        return [
            'id' => $this->id,
            'module' => $this->module,
            'level' => $this->level,
            'title' => $item?->approvalTitle(),
            'subtitle' => $item?->approvalSubtitle(),
            'employee_name' => $item instanceof Visit ? $item->visitor?->name : $emp?->full_name,
            'employee_code' => $emp?->employee_code,
            'photo_url' => $item instanceof Visit ? $item->visitor?->photo_url : $emp?->photo_url,
            'reason' => $item->reason ?? $item->purpose ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
