<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime',
        'outside_geofence' => 'boolean', 'poor_gps_accuracy' => 'boolean',
        'is_regularised' => 'boolean', 'auto_checked_out' => 'boolean',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function shift(): BelongsTo { return $this->belongsTo(Shift::class); }
    public function checkInBranch(): BelongsTo { return $this->belongsTo(Branch::class, 'check_in_branch_id'); }

    /** Recalculate worked / late / early / overtime minutes and day status from punches. */
    public function recalculate(): void
    {
        $shift = $this->shift ?? $this->employee?->shift;
        if (! $this->check_in_at) {
            return;
        }

        if ($shift) {
            $start = $this->date->copy()->setTimeFromTimeString($shift->start_time);
            $end   = $this->date->copy()->setTimeFromTimeString($shift->end_time);
            if ($shift->is_night_shift && $end->lte($start)) {
                $end->addDay();
            }
            $late = (int) $start->diffInMinutes($this->check_in_at, false);
            $this->late_minutes = $late > $shift->grace_minutes ? $late : 0;
        }

        if ($this->check_out_at) {
            $worked = (int) $this->check_in_at->diffInMinutes($this->check_out_at);
            $breakMin = $shift?->break_minutes ?? 0;
            $this->worked_minutes = max(0, $worked - ($worked > 300 ? $breakMin : 0));

            if ($shift) {
                $early = (int) $this->check_out_at->diffInMinutes($end, false);
                $this->early_minutes = $early > 0 ? $early : 0;
                $this->overtime_minutes = $shift->overtime_eligible
                    ? max(0, $this->worked_minutes - $shift->full_day_minutes) : 0;

                $this->status = match (true) {
                    $this->worked_minutes >= $shift->full_day_minutes - $shift->grace_minutes => 'present',
                    $this->worked_minutes >= $shift->half_day_minutes => 'half_day',
                    default => 'absent',
                };
            }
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
        ];
    }
}
