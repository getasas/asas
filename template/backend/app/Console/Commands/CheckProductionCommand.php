<?php

namespace App\Console\Commands;

use App\Support\ProductionChecks;
use Illuminate\Console\Command;

class CheckProductionCommand extends Command
{
    protected $signature = 'check:production';

    protected $description = 'Fail on settings a production server must not run with';

    public function handle(): int
    {
        foreach (ProductionChecks::warnings() as $warning) {
            $this->warn('warning: '.$warning);
        }

        $problems = ProductionChecks::problems();

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $this->info('Production settings OK.');

        return self::SUCCESS;
    }
}
