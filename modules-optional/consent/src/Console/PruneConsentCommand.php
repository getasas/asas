<?php

declare(strict_types=1);

namespace Modules\Consent\Console;

use Illuminate\Console\Command;
use Modules\Consent\Services\ConsentService;

/** Removes the records of deleted accounts after retention-years. Scheduled daily by the module. */
class PruneConsentCommand extends Command
{
    protected $signature = 'consent:prune';

    protected $description = 'Remove the acceptance records of deleted accounts that are past retention-years';

    public function handle(ConsentService $consent): int
    {
        $counts = $consent->prune();

        if (array_sum($counts) > 0) {
            log_activity('consent:prune', $counts + ['retention_years' => (string) config('consent.retention_years')]);
        }

        $this->info("Consent records: {$counts['closed']} marked as of a deleted account, {$counts['reopened']} unmarked, {$counts['removed']} removed.");

        return self::SUCCESS;
    }
}
