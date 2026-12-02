<?php

namespace App\Concerns;

use App\Models\Approval;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasApprovals
{
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable')->orderBy('level');
    }

    public function pendingApproval(): ?Approval
    {
        return $this->approvals()->where('status', 'pending')->first();
    }
}
