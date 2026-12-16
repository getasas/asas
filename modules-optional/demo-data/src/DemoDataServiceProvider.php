<?php

declare(strict_types=1);

namespace Modules\DemoData;

use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\Seeders;
use App\Support\ProductionChecks;
use Modules\DemoData\Console\DemoPurgeCommand;
use Modules\DemoData\Console\DemoResetCommand;
use Modules\DemoData\Database\Seeders\DemoDataSeeder;

class DemoDataServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'demo-data';
    }

    protected function moduleCommands(): array
    {
        return [DemoPurgeCommand::class, DemoResetCommand::class];
    }

    public function boot(): void
    {
        parent::boot();

        // Last in db:seed: after permissions (10), roles (20), the sample accounts (30) and content (40).
        Seeders::add(DemoDataSeeder::class, 90);

        // A deploy stops while demo rows or demo accounts exist (a copied local database, a seed run with APP_ENV=local).
        ProductionChecks::add('demo-data', function (): array {
            $problems = [];

            try {
                $demo = app(Demo::class);

                if (($rows = $demo->count()) > 0) {
                    $problems[] = "Demo data is in the database ({$rows} rows marked by the demo-data module): run php artisan demo:purge, and set DEMO_DATA_SEED=off on this server.";
                }

                if (($accounts = $demo->accounts()) > 0) {
                    $problems[] = "{$accounts} account(s) with a @".config('demo-data.email_domain', 'demo.test').' email exist: they are demo accounts with a shared password; delete them before going live.';
                }
            } catch (\Throwable) {
                // The database cannot be reached from here: nothing to report.
            }

            return $problems;
        });
    }
}
