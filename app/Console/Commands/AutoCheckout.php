<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\AttendancePolicy;
use App\Models\Company;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Closes punches left open at shift end (per company, when its policy enables auto check-out). */
class AutoCheckout extends Command
{
    protected $signature = 'hrms:auto-checkout {--date= : Date to close (default today)}';
    protected $description = 'Auto check-out employees who forgot to check out';

    public function handle(): int
    {
        $date = $this->option('date') ?: today()->toDateString();
        $total = 0;
        foreach (Company::where('status', 'active')->get() as $company) {
            $total += Tenant::run($company, function () use ($date) {
                if (! AttendancePolicy::current()->auto_checkout) return 0;
                $open = Attendance::with('employee.shift', 'shift')->whereDate('date', $date)
                    ->whereNotNull('check_in_at')->whereNull('check_out_at')->get();
                foreach ($open as $a) {
                    $shift = $a->shift ?? $a->employee?->shift;
                    if ($shift?->is_night_shift) continue;
                    $end = $a->date->copy()->setTimeFromTimeString($shift?->end_time ?? '18:00:00');
                    $a->check_out_at = $end->gt($a->check_in_at) ? $end : $a->check_in_at;
                    $a->auto_checked_out = true;
                    $a->remarks = trim(($a->remarks ? $a->remarks.' ' : '').'Auto check-out.');
                    $a->recalculate();
                    $a->save();
                }
                return $open->count();
            });
        }
        $this->info("Auto checked-out {$total} record(s) for {$date}.");
        return self::SUCCESS;
    }
}
