<?php

use Illuminate\Support\Facades\Schedule;

// Close punches left open at shift end (per company policy).
Schedule::command('hrms:auto-checkout')->dailyAt('23:55');
// Pull punches from LAN / API attendance machines (each machine has its own interval).
Schedule::command('hrms:sync-devices')->everyMinute()->withoutOverlapping();
// Subscriptions past their end date become read-only.
Schedule::command('hrms:expire-subscriptions')->dailyAt('00:10');
