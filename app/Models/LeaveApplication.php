<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use App\Services\LeaveService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveApplication extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany;
    use HasApprovals;

    protected $guarded = ['id'];
    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'is_half_day' => 'boolean', 'days' => 'float'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function leaveType(): BelongsTo { return $this->belongsTo(LeaveType::class); }

    public function approvalModule(): string { return 'leave'; }
    public function approvalValue(): float { return (float) $this->days; }
    public function approvalRequester(): ?Employee { return $this->employee; }
    public function approvalTitle(): string { return ($this->leaveType?->name ?? 'Leave').' Request'; }

    public function approvalSubtitle(): string
    {
        $range = $this->from_date->equalTo($this->to_date)
            ? $this->from_date->format('d M')
            : $this->from_date->format('d M').' - '.$this->to_date->format('d M');
        return $range.' ('.rtrim(rtrim(number_format($this->days, 1), '0'), '.').' day'.($this->days == 1 ? '' : 's').')';
    }

    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $this->update(['status' => $status]);
        if ($status === 'approved') {
            app(LeaveService::class)->consume($this);
        }
    }

    public function statusBadge(): string
    {
        return ['approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'secondary'][$this->status] ?? 'warning';
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'leave_type' => $this->leaveType?->name,
            'leave_type_code' => $this->leaveType?->code,
            'from_date' => $this->from_date->toDateString(),
            'to_date' => $this->to_date->toDateString(),
            'days' => $this->days,
            'is_half_day' => $this->is_half_day,
            'reason' => $this->reason,
            'status' => $this->status,
            'applied_on' => $this->created_at?->toDateString(),
        ];
    }
}
