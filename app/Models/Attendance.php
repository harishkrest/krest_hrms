<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = [
        'date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime',
        'outside_geofence' => 'boolean', 'poor_gps_accuracy' => 'boolean',
        'is_regularised' => 'boolean', 'auto_checked_out' => 'boolean',
        'late_after_close' => 'boolean', 'overtime_approved' => 'boolean',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function shift(): BelongsTo { return $this->belongsTo(Shift::class); }
    public function checkInBranch(): BelongsTo { return $this->belongsTo(Branch::class, 'check_in_branch_id'); }

    public function point(): BelongsTo { return $this->belongsTo(AttendancePoint::class, 'attendance_point_id'); }
    public function device(): BelongsTo { return $this->belongsTo(AttendanceDevice::class, 'device_id'); }

    /**
     * Shift start/end for this date, narrowed to the working half when a
     * first-half or second-half leave applies.
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}|null
     */
    public function shiftWindow(): ?array
    {
        $shift = $this->shift ?? $this->employee?->shift;
        if (! $shift) return null;
        $start = $this->date->copy()->setTimeFromTimeString($shift->start_time);
        $end = $this->date->copy()->setTimeFromTimeString($shift->end_time);
        if ($shift->is_night_shift && $end->lte($start)) $end->addDay();

        $mid = $start->copy()->addMinutes(intdiv((int) $start->diffInMinutes($end), 2));
        return match ($this->half_day_leave) {
            'first' => [$mid, $end],      // leave in the morning: expected from mid-shift
            'second' => [$start, $mid],   // leave in the afternoon: can leave at mid-shift
            default => [$start, $end],
        };
    }

    /** Recalculate worked / late / early / overtime minutes and day status from punches. */
    public function recalculate(): void
    {
        $shift = $this->shift ?? $this->employee?->shift;
        if (! $this->check_in_at) {
            return;
        }
        $policy = AttendancePolicy::where('company_id', $this->company_id ?? $this->employee?->company_id)->first();
        $window = $this->shiftWindow();
        $offDay = $shift && ($shift->isWeeklyOff($this->date) || Holiday::whereDate('date', $this->date)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $this->employee?->branch_id))->where('is_optional', false)->exists());

        if ($window && ! $offDay) {
            [$start] = $window;
            $late = (int) $start->diffInMinutes($this->check_in_at, false);
            $this->late_minutes = $late > $shift->grace_minutes ? $late : 0;
        } else {
            $this->late_minutes = 0;
        }

        if (! $this->check_out_at) {
            return;
        }

        $worked = (int) $this->check_in_at->diffInMinutes($this->check_out_at);
        $breakMin = $shift?->break_minutes ?? 0;
        $this->worked_minutes = max(0, $worked - ($worked > 300 && ! $this->half_day_leave ? $breakMin : 0));

        if (! $shift || ! $window) {
            return;
        }
        [, $end] = $window;
        $early = (int) $this->check_out_at->diffInMinutes($end, false);
        $grace = $policy?->early_going_grace_min ?? 0;
        $this->early_minutes = $early > $grace ? $early : 0;

        $required = $this->half_day_leave ? $shift->half_day_minutes : $shift->full_day_minutes;
        $otMin = $policy?->overtime_min_minutes ?? 0;
        $ot = $offDay ? $this->worked_minutes : max(0, $this->worked_minutes - $required);
        $eligible = $shift->overtime_eligible || $this->employee?->grade?->overtime_eligible;
        $this->overtime_minutes = $eligible && $ot >= $otMin ? $ot : 0;

        if ($offDay) {
            $this->status = 'present'; // worked on a weekly off / holiday -> counted as overtime
            return;
        }
        if ($this->half_day_leave) {
            $this->status = $this->worked_minutes >= $shift->half_day_minutes - $shift->grace_minutes ? 'half_day' : 'absent';
            return;
        }
        $this->status = match (true) {
            $this->worked_minutes >= $shift->full_day_minutes - $shift->grace_minutes => 'present',
            $this->worked_minutes >= $shift->half_day_minutes => 'half_day',
            default => 'absent',
        };
        if ($this->late_after_close && $this->status === 'present') {
            $this->status = 'half_day'; // policy: check-in after the window closes = half day
        }
    }

    public function workedHoursLabel(): string
    {
        return sprintf('%dh %02dm', intdiv($this->worked_minutes, 60), $this->worked_minutes % 60);
    }

    public function toApiArray(): array
    {
        return [
            'id'               => $this->id,
            'date'             => $this->date->toDateString(),
            'check_in_at'      => $this->check_in_at?->toIso8601String(),
            'check_out_at'     => $this->check_out_at?->toIso8601String(),
            'check_in_time'    => $this->check_in_at?->format('h:i A'),
            'check_out_time'   => $this->check_out_at?->format('h:i A'),
            'worked'           => $this->workedHoursLabel(),
            'status'           => $this->status,
            'late_minutes'     => $this->late_minutes,
            'outside_geofence' => $this->outside_geofence,
            'branch'           => $this->checkInBranch?->name,
            'source'           => $this->source,
            'point'            => $this->point?->name,
            'half_day_leave'   => $this->half_day_leave,
        ];
    }
}
