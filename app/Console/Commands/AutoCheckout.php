<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;

/** PRD §6.3 auto check-out: closes punches left open at shift end and flags them. */
class AutoCheckout extends Command
{
    protected $signature = 'hrms:auto-checkout {--date= : Date to close (default today)}';
    protected $description = 'Auto check-out employees who forgot to check out';

    public function handle(): int
    {
        $date = $this->option('date') ?: today()->toDateString();
        $open = Attendance::with('employee.shift', 'shift')->whereDate('date', $date)
            ->whereNotNull('check_in_at')->whereNull('check_out_at')->get();

        foreach ($open as $a) {
            $shift = $a->shift ?? $a->employee?->shift;
            if ($shift?->is_night_shift) continue; // closed next morning by the next run
            $end = $a->date->copy()->setTimeFromTimeString($shift?->end_time ?? '18:00:00');
            $a->check_out_at = $end->gt($a->check_in_at) ? $end : $a->check_in_at;
            $a->auto_checked_out = true;
            $a->remarks = trim(($a->remarks ? $a->remarks.' ' : '').'Auto check-out.');
            $a->recalculate();
            $a->save();
        }

        $this->info("Auto checked-out {$open->count()} record(s) for {$date}.");
        return self::SUCCESS;
    }
}
