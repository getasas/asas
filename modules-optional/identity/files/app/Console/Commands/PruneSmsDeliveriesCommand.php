<?php

namespace App\Console\Commands;

use App\Models\SmsDelivery;
use Illuminate\Console\Command;

class PruneSmsDeliveriesCommand extends Command
{
    protected $signature = 'sms:prune {--days= : Override sms.prune_after_days}';

    protected $description = 'Delete SMS delivery log rows older than the configured number of days';

    public function handle(): int
    {
        $days    = max(1, (int) ($this->option('days') ?? config('sms.prune_after_days', 90)));
        $deleted = SmsDelivery::query()->where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Pruned {$deleted} SMS delivery rows older than {$days} days.");

        return self::SUCCESS;
    }
}
