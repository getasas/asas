<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use App\Support\ProjectCurrency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The only place that reads money for the dashboards: sums of ledger lines in a period, read-only SQL over the
 * ledger's tables (no copy, no snapshot). A period holds the entries whose `created_at` falls in it, so a refund
 * counts in the period it was posted, not in the period of the sale; reversals carry opposite lines, so they net.
 *
 * Sign: a line is debit positive, credit negative. `credit` = true reads an account on its credit side (earnings,
 * commission, VAT payable: the sum is negated so earnings read positive); `credit` = false reads a debit-normal
 * account. If a snapshot table is ever needed, replace this class; callers do not change.
 */
final class LedgerStats
{
    /**
     * @param  list<array{0: string, 1: int}>  $owners  [owner_type, owner_id] pairs; the platform is ['platform', 0]
     * @param  list<string>|null  $kinds  entry kinds to include (null = all)
     */
    public function net(string $type, array $owners, bool $credit, Period $period, ?array $kinds = null): int
    {
        $sum = (int) $this->lines($type, $owners, $period, $kinds)->sum('ledger_lines.amount');

        return $credit ? -$sum : $sum;
    }

    /**
     * One row per line: [UTC time, signed amount on the account's normal side], for a series.
     *
     * @param  list<array{0: string, 1: int}>  $owners
     * @param  list<string>|null  $kinds
     * @return list<array{0: string, 1: int}>
     */
    public function rows(string $type, array $owners, bool $credit, Period $period, ?array $kinds = null, ?string $side = null): array
    {
        $rows  = [];
        $query = $this->lines($type, $owners, $period, $kinds);

        if ($side !== null) {
            $query->where('ledger_lines.amount', $side === 'debit' ? '>' : '<', 0);
        }

        foreach ($query->get(['ledger_entries.created_at', 'ledger_lines.amount']) as $row) {
            $amount = $side === null ? (int) $row->amount : abs((int) $row->amount);
            $rows[] = [(string) $row->created_at, $side === null && $credit ? -$amount : $amount];
        }

        return $rows;
    }

    /**
     * Only the lines that point the way an event moves money (sales in, refunds out), so a gross figure is not netted
     * with its own reversal. `side` is 'debit' or 'credit'.
     *
     * @param  list<array{0: string, 1: int}>  $owners
     * @param  list<string>  $kinds
     */
    public function oneSide(string $type, array $owners, string $side, Period $period, ?array $kinds): int
    {
        $query = $this->lines($type, $owners, $period, $kinds);
        $query->where('ledger_lines.amount', $side === 'debit' ? '>' : '<', 0);

        return abs((int) $query->sum('ledger_lines.amount'));
    }

    /** @param  list<array{0: string, 1: int}>  $owners */
    private function lines(string $type, array $owners, Period $period, ?array $kinds): Builder
    {
        $query = DB::table('ledger_lines')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_lines.account_id')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_accounts.type', $type)
            ->where('ledger_accounts.currency', ProjectCurrency::code())
            ->where('ledger_entries.created_at', '>=', $period->fromUtc()->format('Y-m-d H:i:s'))
            ->where('ledger_entries.created_at', '<', $period->toUtc()->format('Y-m-d H:i:s'));

        if ($owners === []) {
            return $query->whereRaw('1 = 0');
        }

        $query->where(function (Builder $q) use ($owners): void {
            foreach ($owners as [$ownerType, $ownerId]) {
                $q->orWhere(fn (Builder $one) => $one->where('ledger_accounts.owner_type', $ownerType)->where('ledger_accounts.owner_id', $ownerId));
            }
        });

        if ($kinds !== null) {
            $query->whereIn('ledger_entries.kind', $kinds);
        }

        return $query;
    }
}
