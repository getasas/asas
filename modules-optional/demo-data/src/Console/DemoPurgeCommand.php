<?php

declare(strict_types=1);

namespace Modules\DemoData\Console;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Modules\DemoData\Demo;
use Modules\DemoData\Exceptions\DemoDataRefused;

/** Removes every demo row (newest first, one transaction). Allowed everywhere: it is the fix the production check asks for. */
class DemoPurgeCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'demo:purge {--force : Run in production without asking}';

    protected $description = 'Delete the demo data (every row marked by the demo-data module) and the demo logins file';

    public function handle(Demo $demo): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        try {
            $deleted = $demo->purge();
        } catch (DemoDataRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Demo data removed: {$deleted} marked rows deleted.");

        $left = $demo->accounts();

        if ($left > 0) {
            $this->warn("{$left} account(s) with a demo email are still there (made by hand, not marked): delete them yourself.");
        }

        return self::SUCCESS;
    }
}
