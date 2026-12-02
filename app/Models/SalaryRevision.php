<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use App\Services\SalaryRevisionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryRevision extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany, HasApprovals;

    protected $guarded = ['id'];
    protected $casts = ['effective_from' => 'date', 'old_monthly_gross' => 'float', 'new_monthly_gross' => 'float',
        'new_annual_ctc' => 'float', 'arrears_amount' => 'float'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function structure(): BelongsTo { return $this->belongsTo(SalaryStructure::class, 'salary_structure_id'); }

    public function approvalModule(): string { return 'salary_revision'; }
    public function approvalValue(): float { return max(0, $this->new_monthly_gross - $this->old_monthly_gross); }
    public function approvalRequester(): ?Employee { return $this->employee; }
    public function approvalTitle(): string { return 'Salary Revision'; }

    public function approvalSubtitle(): string
    {
        return sprintf('₹%s → ₹%s /month from %s (%s%%)', number_format($this->old_monthly_gross), number_format($this->new_monthly_gross),
            $this->effective_from->format('d M Y'), $this->percent());
    }

    public function percent(): string
    {
        return $this->old_monthly_gross > 0 ? number_format(($this->new_monthly_gross - $this->old_monthly_gross) / $this->old_monthly_gross * 100, 1) : '-';
    }

    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $this->update(['status' => $status]);
        if ($status === 'approved') {
            app(SalaryRevisionService::class)->apply($this);
        }
    }
}
