<?php

declare(strict_types=1);

namespace Modules\Reviews\Console;

use Illuminate\Console\Command;
use Modules\Reviews\Services\Aggregator;

/** Rebuilds the stored averages from the published reviews (a repair after a manual edit of the tables; the normal paths never drift). */
class RebuildAggregatesCommand extends Command
{
    protected $signature = 'reviews:rebuild-aggregates {type? : a reviewed type (provider)} {id? : one reviewed id}';

    protected $description = 'Recompute the stored review averages';

    public function handle(Aggregator $aggregator): int
    {
        $count = $aggregator->rebuild($this->argument('type'), $this->argument('id') === null ? null : (int) $this->argument('id'));
        $this->info("Rebuilt the averages of {$count} reviewed item(s).");

        return self::SUCCESS;
    }
}
