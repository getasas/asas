<?php

declare(strict_types=1);

namespace Modules\Exports\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\Exports\Services\ExportService;

/** Deletes export files past their last day and closes exports that never finished. Scheduled hourly. */
class PruneExportsCommand extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Delete old export files and mark exports that never finished as failed';

    public function handle(ExportService $exports): int
    {
        $stuck   = $exports->failStuck();
        $expired = $exports->expire();

        // Half-written files of a killed job.
        foreach (File::glob(storage_path('app/private/exports-tmp/*')) as $leftover) {
            if (File::isFile($leftover) && File::lastModified($leftover) < now()->subDay()->getTimestamp()) {
                File::delete($leftover);
            }
        }

        $this->info("Exports pruned: {$expired} expired, {$stuck} never finished.");

        return self::SUCCESS;
    }
}
