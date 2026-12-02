<?php

namespace App\Console\Commands;

use App\Models\AttendanceDevice;
use App\Services\Devices\DeviceSyncService;
use App\Services\Devices\PunchProcessor;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Pulls punches from every due LAN / API machine of every company (runs every minute). */
class SyncDevices extends Command
{
    protected $signature = 'hrms:sync-devices {--force : Ignore each machine\'s sync interval}';
    protected $description = 'Synchronise attendance machines with HRMS';

    public function handle(DeviceSyncService $sync, PunchProcessor $processor): int
    {
        $devices = AttendanceDevice::withoutGlobalScopes()->with('company')->where('is_active', true)
            ->whereIn('connection_type', ['zk_tcp', 'hik_isapi', 'http_json'])->get();

        foreach ($devices as $d) {
            if (! $d->company || $d->company->isSuspended()) continue;
            $due = $this->option('force') || ! $d->last_sync_at || $d->last_sync_at->lte(now()->subMinutes($d->sync_interval_min));
            if (! $due) continue;
            Tenant::run($d->company, function () use ($d, $sync) {
                try {
                    $n = $sync->sync($d);
                    $this->line("[{$d->company->company_uid}] {$d->name}: {$n} new punch(es)");
                } catch (\Throwable $e) {
                    $this->error("[{$d->company->company_uid}] {$d->name}: {$e->getMessage()}");
                }
            });
        }

        // ADMS punches are processed as they arrive; this catches anything left over.
        AttendanceDevice::withoutGlobalScopes()->distinct()->pluck('company_id')
            ->each(fn ($cid) => $processor->process((int) $cid));
        return self::SUCCESS;
    }
}
