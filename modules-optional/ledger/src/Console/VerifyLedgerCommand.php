<?php

declare(strict_types=1);

namespace Modules\Ledger\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;

/**
 * Checks the whole journal. Schedule it daily and alert on a non-zero exit. It catches raw SQL edits,
 * which the append-only model guards cannot: an entry whose lines do not sum to zero, an entry with fewer
 * than two lines, an entry that mixes currencies, a reversal that is not the exact opposite of its entry,
 * and an account whose stored balance differs from the sum of its lines.
 */
class VerifyLedgerCommand extends Command
{
    protected $signature = 'ledger:verify';

    protected $description = 'Check that every journal entry balances, uses one currency and every reversal mirrors its entry and every stored balance matches its lines (exit 1 on a problem)';

    public function handle(): int
    {
        $problems = [];

        foreach (DB::table('ledger_lines')->select('entry_id', DB::raw('SUM(amount) as total'))->groupBy('entry_id')->havingRaw('SUM(amount) <> 0')->get() as $row) {
            $problems[] = [$row->entry_id, 'lines do not sum to zero', (string) $row->total];
        }

        $short = DB::table('ledger_entries as e')
            ->leftJoin('ledger_lines as l', 'l.entry_id', '=', 'e.id')
            ->select('e.id', DB::raw('COUNT(l.id) as line_count'))
            ->groupBy('e.id')
            ->havingRaw('COUNT(l.id) < 2')
            ->get();

        foreach ($short as $row) {
            $problems[] = [$row->id, 'fewer than two lines', (string) $row->line_count];
        }

        $mixed = DB::table('ledger_lines as l')
            ->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->select('l.entry_id', DB::raw('COUNT(DISTINCT a.currency) as currencies'))
            ->groupBy('l.entry_id')
            ->havingRaw('COUNT(DISTINCT a.currency) > 1')
            ->get();

        foreach ($mixed as $row) {
            $problems[] = [$row->entry_id, 'mixes currencies', (string) $row->currencies];
        }

        // Each reversal's per-account sums must be the negation of its entry's.
        $reversals = DB::table('ledger_entries')->whereNotNull('reverses_entry_id')->pluck('reverses_entry_id', 'id');

        foreach ($reversals as $reversalId => $originalId) {
            if ($this->perAccount((int) $reversalId) !== array_map(fn (int $sum): int => -$sum, $this->perAccount((int) $originalId))) {
                $problems[] = [$reversalId, "is not the exact opposite of entry {$originalId}", ''];
            }
        }

        // Each account's stored balance must equal the sum of its lines on its normal side.
        $sums = DB::table('ledger_lines')->groupBy('account_id')->select('account_id', DB::raw('SUM(amount) as total'))->pluck('total', 'account_id');

        foreach (DB::table('ledger_accounts')->select('id', 'type', 'balance_minor')->orderBy('id')->cursor() as $account) {
            $expected = AccountType::sign($account->type) * (int) ($sums[$account->id] ?? 0);

            if ((int) $account->balance_minor !== $expected) {
                $problems[] = ["account {$account->id}", "stored balance differs from its lines ({$expected})", (string) $account->balance_minor];
            }
        }

        $entries = DB::table('ledger_entries')->count();

        if ($problems === []) {
            $this->info("Ledger consistent: {$entries} entr".($entries === 1 ? 'y' : 'ies').' checked.');

            return self::SUCCESS;
        }

        $this->table(['entry', 'problem', 'value'], $problems);
        $this->error(count($problems).' problem(s) in '.$entries.' entries.');

        return self::FAILURE;
    }

    /** @return array<int, int> account id => sum of the entry's lines on it */
    private function perAccount(int $entryId): array
    {
        $sums = DB::table('ledger_lines')->where('entry_id', $entryId)->groupBy('account_id')
            ->select('account_id', DB::raw('SUM(amount) as total'))->pluck('total', 'account_id')
            ->map(fn ($total): int => (int) $total)->all();

        ksort($sums);

        return $sums;
    }
}
