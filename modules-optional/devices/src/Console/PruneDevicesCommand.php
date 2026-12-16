<?php

declare(strict_types=1);

namespace Modules\Devices\Console;

use Illuminate\Console\Command;
use Modules\Devices\Models\Device;

class PruneDevicesCommand extends Command
{
    protected $signature = 'devices:prune {--days= : Override devices.prune_after_days}';

    protected $description = 'Delete devices (push tokens) not seen for the configured number of days';

    public function handle(): int
    {
        $days    = max(1, (int) ($this->option('days') ?? config('devices.prune_after_days', 90)));
        $deleted = Device::query()->where('updated_at', '<', now()->subDays($days))->delete();

        $this->info("Pruned {$deleted} devices not seen for {$days} days.");

        return self::SUCCESS;
    }
}
