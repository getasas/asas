<?php

declare(strict_types=1);

namespace Modules\DemoData\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\DemoData\Demo;
use Modules\DemoData\DemoContext;

/**
 * Runs last in db:seed (order 90). Seeds the demo data only when APP_ENV is local and DEMO_DATA_SEED is on, and only
 * once: while demo rows exist it does nothing (php artisan demo:reset rebuilds them). Never in testing: a test that
 * needs demo data calls Demo::seed() itself.
 */
class DemoDataSeeder extends Seeder
{
    public function run(Demo $demo): void
    {
        if (! app()->environment('local')) {
            return;
        }

        if (! Demo::seedOn()) {
            $this->command?->line('  Demo data: off (DEMO_DATA_SEED). Run php artisan demo:reset to add it by hand.');

            return;
        }

        $made = $demo->seed();

        if ($made === null) {
            $this->command?->line('  Demo data: already there, nothing added (php artisan demo:reset rebuilds it).');

            return;
        }

        self::report($made, $this->command);
    }

    /** Prints the logins and where they were written. */
    public static function report(DemoContext $made, $command): void
    {
        if ($command === null) {
            return;
        }

        $command->info('  Demo data added. Every demo account has the password: '.$made->password);

        foreach ($made->logins as $l) {
            $command->line("    {$l['role']}: {$l['email']} / {$l['phone']} ({$l['name']})");
        }

        foreach ($made->notes as $note) {
            $command->line('    - '.$note);
        }

        $command->line('  Written to '.Demo::loginsFile().' (local only). Remove it all with php artisan demo:purge.');
    }
}
