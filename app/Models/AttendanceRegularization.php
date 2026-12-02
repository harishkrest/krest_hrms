<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRegularization extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany;
    use HasApprovals;

    protected $guarded = ['id'];
    protected $casts = [
        'date' => 'date', 'requested_check_in' => 'datetime', 'requested_check_out' => 'datetime',
        'original_values' => 'array',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function approvalModule(): string { return 'regularization'; }
    public function approvalValue(): float { return 1; }
    public function approvalRequester(): ?Employee { return $this->employee; }
    public function approvalTitle(): string { return 'Attendance Regularisation'; }
    public function approvalSubtitle(): string
    {
        return $this->date->format('d M').' - '.str_replace('_', ' ', $this->type);
    }

    /** Applies the correction, keeping the original punch values (PRD §6.4). */
    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        if ($status === 'approved') {
            $att = Attendance::firstOrNew(['employee_id' => $this->employee_id, 'date' => $this->date->toDateString()]);
            $this->original_values = $att->exists ? $att->only(['check_in_at', 'check_out_at', 'status']) : null;
            $att->shift_id ??= $this->employee->shift_id;
            if ($this->requested_check_in)  $att->check_in_at  = $this->requested_check_in;
            if ($this->requested_check_out) $att->check_out_at = $this->requested_check_out;
            $att->source = $att->exists ? $att->source : 'manual';
            $att->is_regularised = true;
            $att->recalculate();
            $att->save();
        }
        $this->status = $status;
        $this->save();
    }
}
