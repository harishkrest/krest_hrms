<?php

use Illuminate\Support\Facades\Schedule;

// Mark employees who checked in but never checked out (auto check-out at shift end).
Schedule::command('hrms:auto-checkout')->dailyAt('23:55');
