<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class ExpireSubscriptions extends Command
{
    protected $signature = 'hrms:expire-subscriptions';
    protected $description = 'Mark subscriptions past their end date as expired';

    public function handle(SubscriptionService $service): int
    {
        $this->info($service->expireEnded().' subscription(s) expired.');
        return self::SUCCESS;
    }
}
