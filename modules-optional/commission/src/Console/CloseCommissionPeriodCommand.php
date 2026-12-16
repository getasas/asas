<?php

declare(strict_types=1);

namespace Modules\Commission\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Commission\Services\CommissionCloser;

/** Closes every completed period with commission waiting. Safe to run twice and from two servers (see CommissionCloser). */
class CloseCommissionPeriodCommand extends Command
{
    protected $signature = 'commission:close-period {--provider= : only this provider id} {--at= : act as of this date (a test or a catch-up run)}';

    protected $description = 'Close the completed commission periods: issue each provider its commission tax invoice and credit note';

    public function handle(CommissionCloser $closer): int
    {
        $result = $closer->closeDue($this->option('at') ? Carbon::parse((string) $this->option('at')) : null, $this->option('provider') ? (int) $this->option('provider') : null);

        foreach ($result['statements'] as $statement) {
            $this->line("Closed provider {$statement->provider_id}: {$statement->period_start->toDateString()} to {$statement->period_end->toDateString()} (".$statement->documents()->pluck('number')->implode(', ').')');
        }

        $this->info(count($result['statements']).' statement(s) closed.');

        if ($result['unattributed'] !== []) {
            $this->warn(array_sum($result['unattributed']).' commission posting(s) are NOT invoiced (no single provider could be named, or a refund whose payment is not invoiced): '
                .collect($result['unattributed'])->map(fn ($n, $reason) => "{$reason}: {$n}")->implode(', ').'. See GET /api/v1/admin/commission/unattributed.');
        }

        return self::SUCCESS;
    }
}
