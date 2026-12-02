<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GatePass extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany;
    use HasApprovals;

    protected $guarded = ['id'];
    protected $casts = [
        'date' => 'date', 'out_time' => 'datetime', 'expected_return_at' => 'datetime',
        'actual_out_at' => 'datetime', 'actual_return_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (GatePass $p) {
            $p->qr_token ??= 'GP-'.Str::upper(Str::random(20));
            $p->pass_number ??= 'GP'.now()->format('ymd').str_pad((string) (static::whereDate('created_at', today())->count() + 1), 3, '0', STR_PAD_LEFT);
        });
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function approvalModule(): string { return 'gate_pass'; }
    public function approvalValue(): float { return 1; }
    public function approvalRequester(): ?Employee { return $this->employee; }
    public function approvalTitle(): string { return 'Gate Pass Request'; }
    public function approvalSubtitle(): string
    {
        return config("hrms.gate_pass_types.{$this->pass_type}", $this->pass_type).' - '.$this->out_time->format('d M, h:i A');
    }

    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $this->update(['status' => $status]);
    }

    public function typeLabel(): string
    {
        return config("hrms.gate_pass_types.{$this->pass_type}", ucfirst($this->pass_type));
    }

    public function statusBadge(): string
    {
        return ['approved' => 'primary', 'out' => 'warning', 'returned' => 'success', 'rejected' => 'danger', 'cancelled' => 'secondary'][$this->status] ?? 'secondary';
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'pass_number' => $this->pass_number,
            'employee_name' => $this->employee?->full_name,
            'employee_code' => $this->employee?->employee_code,
            'pass_type' => $this->pass_type,
            'pass_type_label' => $this->typeLabel(),
            'out_time' => $this->out_time?->toIso8601String(),
            'expected_return_at' => $this->expected_return_at?->toIso8601String(),
            'actual_out_at' => $this->actual_out_at?->toIso8601String(),
            'actual_return_at' => $this->actual_return_at?->toIso8601String(),
            'reason' => $this->reason,
            'destination' => $this->destination,
            'status' => $this->status,
            'qr_token' => in_array($this->status, ['approved', 'out']) ? $this->qr_token : null,
        ];
    }
}
