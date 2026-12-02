<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    use Auditable, SoftDeletes;

    protected $guarded = ['id'];
    protected $hidden = ['pan', 'aadhaar', 'bank_account_number'];

    protected $casts = [
        'date_of_birth' => 'date', 'date_of_joining' => 'date', 'probation_end_date' => 'date',
        'confirmation_date' => 'date', 'contract_end_date' => 'date', 'exit_date' => 'date',
        // PRD §4.2: sensitive identity / bank data encrypted at rest.
        'pan' => 'encrypted', 'aadhaar' => 'encrypted', 'bank_account_number' => 'encrypted',
        'pf_applicable' => 'boolean', 'esi_applicable' => 'boolean', 'pt_applicable' => 'boolean',
        'mobile_attendance' => 'boolean', 'selfie_required' => 'boolean',
        'allow_any_branch' => 'boolean', 'is_field_employee' => 'boolean', 'bank_verified' => 'boolean',
    ];

    // ---- relations -------------------------------------------------------
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function designation(): BelongsTo { return $this->belongsTo(Designation::class); }
    public function grade(): BelongsTo { return $this->belongsTo(Grade::class); }
    public function shift(): BelongsTo { return $this->belongsTo(Shift::class); }
    public function manager(): BelongsTo { return $this->belongsTo(Employee::class, 'reporting_manager_id'); }
    public function team(): HasMany { return $this->hasMany(Employee::class, 'reporting_manager_id'); }
    public function attendances(): HasMany { return $this->hasMany(Attendance::class); }
    public function leaveApplications(): HasMany { return $this->hasMany(LeaveApplication::class); }
    public function leaveBalances(): HasMany { return $this->hasMany(LeaveBalance::class); }
    public function salaries(): HasMany { return $this->hasMany(EmployeeSalary::class)->orderByDesc('effective_from'); }
    public function documents(): HasMany { return $this->hasMany(EmployeeDocument::class); }
    public function movements(): HasMany { return $this->hasMany(EmployeeMovement::class)->orderByDesc('effective_date'); }
    public function payslips(): HasMany { return $this->hasMany(Payslip::class); }

    public function todayAttendance(): HasOne
    {
        return $this->hasOne(Attendance::class)->whereDate('date', today());
    }

    // ---- scopes ----------------------------------------------------------
    public function scopeActive(Builder $q): Builder
    {
        return $q->whereIn('status', ['active', 'probation', 'notice']);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (! $term) {
            return $q;
        }
        return $q->where(function ($w) use ($term) {
            $w->where('employee_code', 'like', "%{$term}%")
              ->orWhere('first_name', 'like', "%{$term}%")
              ->orWhere('last_name', 'like', "%{$term}%")
              ->orWhere('mobile', 'like', "%{$term}%")
              ->orWhere('official_email', 'like', "%{$term}%");
        });
    }

    // ---- helpers ---------------------------------------------------------
    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    /** Salary row effective on the given date (history is never overwritten). */
    public function salaryOn(Carbon|string $date): ?EmployeeSalary
    {
        return $this->salaries()
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->first();
    }

    public function maskedPan(): ?string
    {
        return $this->pan ? str_repeat('X', 6).substr($this->pan, -4) : null;
    }

    public function maskedAccount(): ?string
    {
        return $this->bank_account_number ? str_repeat('X', max(0, strlen($this->bank_account_number) - 4)).substr($this->bank_account_number, -4) : null;
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'active' => 'success', 'probation' => 'info', 'notice' => 'warning', default => 'secondary',
        };
    }

    public function toApiArray(): array
    {
        return [
            'id'                => $this->id,
            'employee_code'     => $this->employee_code,
            'name'              => $this->full_name,
            'first_name'        => $this->first_name,
            'photo_url'         => $this->photo_url,
            'designation'       => $this->designation?->name,
            'department'        => $this->department?->name,
            'grade'             => $this->grade?->code,
            'branch'            => $this->branch?->name,
            'reporting_manager' => $this->manager?->full_name,
            'mobile'            => $this->mobile,
            'email'             => $this->official_email,
            'date_of_joining'   => $this->date_of_joining?->toDateString(),
            'shift'             => $this->shift?->label(),
            'selfie_required'   => $this->selfie_required,
        ];
    }

    public static function nextCode(): string
    {
        $last = static::withTrashed()->where('employee_code', 'like', 'EMP%')->orderByDesc('id')->value('employee_code');
        $n = $last ? ((int) preg_replace('/\D/', '', $last)) + 1 : 1;
        return 'EMP'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }
}
