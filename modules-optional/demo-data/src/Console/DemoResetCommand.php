<?php

declare(strict_types=1);

namespace Modules\DemoData\Console;

use Illuminate\Console\Command;
use Modules\DemoData\Database\Seeders\DemoDataSeeder;
use Modules\DemoData\Demo;
use Modules\DemoData\Exceptions\DemoDataRefused;

/** Removes the demo data and seeds it again (new password). Local and testing only; works whatever DEMO_DATA_SEED says. */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Delete the demo data and seed it again (local only)';

    public function handle(Demo $demo): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('demo:reset runs only when APP_ENV is local. To remove demo data from this server, run php artisan demo:purge.');

            return self::FAILURE;
        }

        try {
            $demo->purge();
            $made = $demo->seed();
        } catch (DemoDataRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($made !== null) {
            DemoDataSeeder::report($made, $this);
        }

        return self::SUCCESS;
    }
}
