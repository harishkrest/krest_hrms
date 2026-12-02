<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(private ApprovalService $approvals) {}

    /**
     * Balance row for the year. Credits accrue lazily: yearly = full quota,
     * monthly/quarterly/half-yearly = quota earned up to today, prorated
     * from the joining date in the joining year.
     */
    public function balance(Employee $e, LeaveType $type, ?int $year = null): LeaveBalance
    {
        $year ??= (int) now()->year;
        $bal = LeaveBalance::firstOrCreate(
            ['employee_id' => $e->id, 'leave_type_id' => $type->id, 'year' => $year],
            ['opening' => $this->carryForward($e, $type, $year), 'credited' => 0]
        );

        $earned = $this->entitlement($e, $type, $year);
        if ($earned > $bal->credited) {
            $bal->update(['credited' => $earned]);
        }
        return $bal;
    }

    /** @return array<int, array{id:int, code:string, name:string, balance:float, ...}> */
    public function summary(Employee $e): array
    {
        return LeaveType::where('company_id', $e->company_id)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn ($t) => $t->appliesTo($e))
            ->map(function (LeaveType $t) use ($e) {
                $b = $this->balance($e, $t);
                return [
                    'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'color' => $t->color,
                    'is_paid' => $t->is_paid, 'allow_half_day' => (bool) $t->halfSessions(),
                    'half_sessions' => $t->halfSessions(),
                    'max_advance_days' => $t->max_advance_days, 'max_backdated_days' => $t->allow_backdated ? $t->max_backdated_days : 0,
                    'min_days' => $t->min_days, 'max_days' => $t->max_consecutive_days,
                    'total' => round($b->opening + $b->credited + $b->adjusted, 1),
                    'used' => $b->used, 'pending' => $this->pendingDays($e, $t),
                    'balance' => $b->available,
                ];
            })->values()->all();
    }

    public function entitlement(Employee $e, LeaveType $type, int $year): float
    {
        $quota = (float) $type->annual_quota;
        if ($quota <= 0) return 0;

        $yearStart = Carbon::create($year, 1, 1);
        $from = $e->date_of_joining && $e->date_of_joining->year === $year ? $e->date_of_joining : $yearStart;
        if ($e->date_of_joining && $e->date_of_joining->year > $year) return 0;

        $upto = $year < now()->year ? Carbon::create($year, 12, 31) : now();
        $periodMonths = ['monthly' => 1, 'quarterly' => 3, 'half_yearly' => 6, 'yearly' => 12][$type->accrual] ?? 12;

        if ($periodMonths === 12) {
            // Prorate yearly quota for mid-year joiners.
            $months = 12 - $from->month + 1;
            return round($quota * $months / 12 * 2) / 2; // nearest 0.5
        }

        $elapsedPeriods = intdiv($upto->month - 1, $periodMonths) + 1;
        $joinPeriod = intdiv($from->month - 1, $periodMonths);
        $periods = max(0, $elapsedPeriods - $joinPeriod);
        return round($quota / (12 / $periodMonths) * $periods, 1);
    }

    private function carryForward(Employee $e, LeaveType $type, int $year): float
    {
        if (! $type->carry_forward) return 0;
        $prev = LeaveBalance::where(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'year' => $year - 1])->first();
        if (! $prev) return 0;
        return min(max(0, $prev->available), (float) $type->max_carry_forward ?: PHP_FLOAT_MAX);
    }

    public function pendingDays(Employee $e, LeaveType $t): float
    {
        return (float) LeaveApplication::where('employee_id', $e->id)->where('leave_type_id', $t->id)
            ->where('status', 'pending')->sum('days');
    }

    /** Working days in the range (weekly offs/holidays excluded unless sandwich rule applies). */
    public function countDays(Employee $e, LeaveType $type, Carbon $from, Carbon $to, bool $halfDay): float
    {
        if ($halfDay) return 0.5;

        $holidays = Holiday::where('company_id', $e->company_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $e->branch_id))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->pluck('date')->map(fn ($d) => $d->toDateString())->all();

        $days = 0;
        foreach (CarbonPeriod::create($from, $to) as $d) {
            $off = ($e->shift && $e->shift->isWeeklyOff($d)) || in_array($d->toDateString(), $holidays, true);
            if (! $off || $type->sandwich_rule || $type->count_holidays_in_leave) {
                $days++;
            }
        }
        return (float) $days;
    }

    public function apply(Employee $e, array $data): LeaveApplication
    {
        $type = LeaveType::where('company_id', $e->company_id)->findOrFail($data['leave_type_id']);
        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'] ?? $data['from_date'])->startOfDay();
        $half = (bool) ($data['is_half_day'] ?? false);
        $session = $half ? ($data['half_day_session'] ?? 'first') : null;

        $errors = [];
        $today = today();
        if ($to->lt($from)) $errors['to_date'] = 'To date cannot be before from date.';
        if ($reason = $type->ineligibleReason($e)) $errors['leave_type_id'] = $reason;
        if ($half) {
            if (! $type->halfSessions()) $errors['is_half_day'] = 'Half-day is not allowed for this leave type (full day only).';
            elseif (! in_array($session, $type->halfSessions(), true)) $errors['half_day_session'] = ucfirst($session).'-half leave is not allowed for this leave type.';
            if (! $from->equalTo($to)) $errors['is_half_day'] = 'Half-day leave must be a single date.';
        }
        // How many days after the leave date an application may still be submitted
        if ($from->lt($today)) {
            $back = (int) $from->diffInDays($today);
            if (! $type->allow_backdated) $errors['from_date'] = 'Backdated leave is not allowed for this leave type.';
            elseif ($type->max_backdated_days !== null && $back > $type->max_backdated_days) {
                $errors['from_date'] = "Leave can be applied at most {$type->max_backdated_days} day(s) after the leave date.";
            }
        }
        // How many days in advance (minimum notice / maximum ahead)
        if ($type->advance_notice_days && $from->lt($today->copy()->addDays($type->advance_notice_days))) {
            $errors['from_date'] = "Apply at least {$type->advance_notice_days} day(s) in advance.";
        }
        if ($type->max_advance_days !== null && $from->gt($today->copy()->addDays($type->max_advance_days))) {
            $errors['from_date'] = "This leave can be applied at most {$type->max_advance_days} day(s) in advance.";
        }
        if ($type->max_applications_per_month) {
            $n = LeaveApplication::where('employee_id', $e->id)->where('leave_type_id', $type->id)->whereIn('status', ['pending', 'approved'])
                ->whereYear('from_date', $from->year)->whereMonth('from_date', $from->month)->count();
            if ($n >= $type->max_applications_per_month) $errors['leave_type_id'] = "Only {$type->max_applications_per_month} {$type->name} application(s) allowed per month.";
        }
        if ($type->requires_document && empty($data['document_path'])) {
            $errors['document'] = 'A supporting document is required.';
        }
        if ($errors) throw ValidationException::withMessages($errors);

        $days = $this->countDays($e, $type, $from, $to, $half);
        if ($days <= 0) {
            throw ValidationException::withMessages(['from_date' => 'Selected dates are all weekly offs / holidays.']);
        }
        if ($type->max_consecutive_days && $days > $type->max_consecutive_days) {
            throw ValidationException::withMessages(['to_date' => "Maximum {$type->max_consecutive_days} day(s) per application."]);
        }
        if ($type->min_days && $days < $type->min_days) {
            throw ValidationException::withMessages(['to_date' => "Minimum {$type->min_days} day(s) per application."]);
        }

        // A first-half and a second-half leave may share a date; anything else may not overlap.
        $overlap = LeaveApplication::where('employee_id', $e->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from)
            ->get()->contains(fn ($l) => ! ($half && $l->is_half_day && $l->half_day_session !== $session));
        if ($overlap) {
            throw ValidationException::withMessages(['from_date' => 'You already have leave applied for these dates.']);
        }

        if ($type->is_paid && ! $type->allow_negative) {
            $available = $this->balance($e, $type, $from->year)->available - $this->pendingDays($e, $type);
            if ($days > $available) {
                throw ValidationException::withMessages(['leave_type_id' => "Insufficient balance. Available: {$available} day(s)."]);
            }
        }

        return DB::transaction(function () use ($e, $type, $from, $to, $half, $days, $data) {
            $app = LeaveApplication::create([
                'employee_id' => $e->id, 'leave_type_id' => $type->id,
                'from_date' => $from, 'to_date' => $to, 'is_half_day' => $half,
                'half_day_session' => $session,
                'days' => $days, 'reason' => $data['reason'], 'document_path' => $data['document_path'] ?? null,
                'status' => 'pending',
            ]);
            $this->approvals->start($app, $e->company_id);
            return $app->fresh(['leaveType']);
        });
    }

    /** Deduct from balance once the final approval lands. */
    public function consume(LeaveApplication $app): void
    {
        if (! $app->leaveType->is_paid) return;
        $bal = $this->balance($app->employee, $app->leaveType, $app->from_date->year);
        $bal->increment('used', $app->days);
    }

    public function cancel(LeaveApplication $app): void
    {
        if (! in_array($app->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['status' => 'Only pending or approved leave can be cancelled.']);
        }
        if ($app->status === 'approved' && $app->from_date->lt(today())) {
            throw ValidationException::withMessages(['status' => 'Leave that has started can only be cancelled by HR.']);
        }

        DB::transaction(function () use ($app) {
            if ($app->status === 'approved' && $app->leaveType->is_paid) {
                $this->balance($app->employee, $app->leaveType, $app->from_date->year)->decrement('used', $app->days);
            }
            $this->approvals->cancel($app);
            $app->update(['status' => 'cancelled']);
        });
    }
}
