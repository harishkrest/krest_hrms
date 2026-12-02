<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PayrollRun extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany, HasApprovals;
    protected $guarded = ['id'];
    protected $casts = [
        'total_gross' => 'float', 'total_deductions' => 'float', 'total_net' => 'float',
        'total_employer_cost' => 'float', 'processed_at' => 'datetime', 'locked_at' => 'datetime',
        'approved_at' => 'datetime', 'payment_date' => 'date',
    ];

    public const TYPES = ['regular' => 'Regular', 'bonus' => 'Statutory Bonus', 'off_cycle' => 'Off-cycle'];

    // ---- approval engine (module "payroll")
    public function approvalModule(): string { return 'payroll'; }
    public function approvalValue(): float { return (float) $this->total_net; }
    public function approvalRequester(): ?Employee { return null; }
    public function approvalTitle(): string { return 'Payroll '.$this->periodLabel().($this->run_type !== 'regular' ? ' ('.self::TYPES[$this->run_type].')' : ''); }
    public function approvalSubtitle(): string { return $this->employee_count.' employees · Net ₹'.number_format($this->total_net); }

    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $status === 'approved'
            ? $this->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => auth()->id()])
            : $this->update(['status' => 'draft', 'reopen_reason' => 'Rejected: '.$remarks]);
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function payslips(): HasMany { return $this->hasMany(Payslip::class); }

    public function periodStart(): Carbon { return Carbon::create($this->year, $this->month, 1)->startOfDay(); }
    public function periodEnd(): Carbon { return $this->periodStart()->endOfMonth(); }
    public function periodLabel(): string { return $this->periodStart()->format('M Y'); }
    public function isEditable(): bool { return in_array($this->status, ['draft', 'reviewed'], true); }

    public function statusBadge(): string
    {
        if ($this->payment_date) return 'success';
        return ['draft' => 'secondary', 'reviewed' => 'info', 'submitted' => 'warning', 'approved' => 'primary', 'locked' => 'dark'][$this->status] ?? 'secondary';
    }

    public function statusLabel(): string
    {
        return $this->payment_date ? 'Paid' : ucfirst($this->status);
    }
}
