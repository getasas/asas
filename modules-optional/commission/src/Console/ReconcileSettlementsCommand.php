<?php

declare(strict_types=1);

namespace Modules\Commission\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Commission\Services\SettlementReconciler;

/** Compares yesterday's (or the given window's) gateway payout report with the ledger. A driver that cannot report is skipped, said plainly. */
class ReconcileSettlementsCommand extends Command
{
    protected $signature = 'commission:reconcile {--from= : start date (default: yesterday)} {--to= : end date, exclusive (default: today)}';

    protected $description = 'Compare what the gateway paid to each provider with what the ledger says';

    public function handle(SettlementReconciler $reconciler): int
    {
        $from = $this->option('from') ? Carbon::parse((string) $this->option('from')) : now()->subDay()->startOfDay();
        $to   = $this->option('to') ? Carbon::parse((string) $this->option('to')) : now()->startOfDay();

        $run = $reconciler->run($from, $to);

        if ($run === null) {
            $this->warn('The payment driver cannot report its settlements: nothing was compared.');

            return self::SUCCESS;
        }

        $this->info("Reconciliation {$run->id}: ".$run->items->count().' destination(s), '.$run->mismatches.' mismatch(es).');

        return self::SUCCESS;
    }
}
