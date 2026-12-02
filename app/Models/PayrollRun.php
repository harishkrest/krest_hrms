<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PayrollRun extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'total_gross' => 'float', 'total_deductions' => 'float', 'total_net' => 'float',
        'total_employer_cost' => 'float', 'processed_at' => 'datetime', 'locked_at' => 'datetime',
    ];

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function payslips(): HasMany { return $this->hasMany(Payslip::class); }

    public function periodStart(): Carbon { return Carbon::create($this->year, $this->month, 1)->startOfDay(); }
    public function periodEnd(): Carbon { return $this->periodStart()->endOfMonth(); }
    public function periodLabel(): string { return $this->periodStart()->format('M Y'); }
    public function isEditable(): bool { return in_array($this->status, ['draft', 'reviewed'], true); }

    public function statusBadge(): string
    {
        return ['draft' => 'secondary', 'reviewed' => 'info', 'processed' => 'primary', 'locked' => 'success'][$this->status] ?? 'secondary';
    }
}
