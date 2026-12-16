<?php

declare(strict_types=1);

namespace Modules\Wallet\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Platform;
use Modules\Wallet\Models\Wallet;

/**
 * Checks the wallets against the ledger. Run it from the scheduler with ledger:verify and alert on a
 * non-zero exit. Checks: each wallet points at its own customer_credit account (same owner and currency),
 * no customer_credit balance is negative, and per currency the platform's credit_issued balance equals
 * all customer_credit outstanding. Entry-level checks (balanced, mirrored reversals) are ledger:verify's.
 */
class VerifyWalletLedgerCommand extends Command
{
    protected $signature = 'wallet:verify-ledger';

    protected $description = 'Check wallets against the ledger and report any mismatch (exit 1)';

    public function handle(): int
    {
        $problems = [];
        $credit   = Wallet::ACCOUNT_TYPE;

        $mismatched = DB::table('wallets')
            ->leftJoin('ledger_accounts', 'ledger_accounts.id', '=', 'wallets.ledger_account_id')
            ->where(fn ($q) => $q->whereNull('ledger_accounts.id')
                ->orWhere('ledger_accounts.type', '!=', $credit)
                ->orWhereColumn('ledger_accounts.owner_type', '!=', 'wallets.owner_type')
                ->orWhereColumn('ledger_accounts.owner_id', '!=', 'wallets.owner_id')
                ->orWhereColumn('ledger_accounts.currency', '!=', 'wallets.currency'))
            ->pluck('wallets.id');

        foreach ($mismatched as $id) {
            $problems[] = ["wallet {$id}", 'does not point at its own customer_credit account', '', ''];
        }

        $sign = AccountType::sign($credit);

        $negative = DB::table('ledger_accounts')
            ->join('ledger_lines', 'ledger_lines.account_id', '=', 'ledger_accounts.id')
            ->where('ledger_accounts.type', $credit)
            ->groupBy('ledger_accounts.id')
            ->havingRaw("{$sign} * sum(ledger_lines.amount) < 0")
            ->selectRaw("ledger_accounts.id, {$sign} * sum(ledger_lines.amount) as balance")
            ->get();

        foreach ($negative as $row) {
            $problems[] = ["account {$row->id}", 'negative customer credit', (string) $row->balance, '>= 0'];
        }

        $outstanding = $this->sumsByCurrency(fn ($q) => $q->where('ledger_accounts.type', $credit), $sign);
        $issued      = $this->sumsByCurrency(fn ($q) => $q->where('ledger_accounts.type', Wallet::COUNTER_TYPE)
            ->where('ledger_accounts.owner_type', Platform::TYPE), AccountType::sign(Wallet::COUNTER_TYPE));

        foreach (array_unique([...array_keys($outstanding), ...array_keys($issued)]) as $currency) {
            if (($issued[$currency] ?? 0) !== ($outstanding[$currency] ?? 0)) {
                $problems[] = [$currency, 'platform credit_issued differs from credit outstanding', (string) ($issued[$currency] ?? 0), (string) ($outstanding[$currency] ?? 0)];
            }
        }

        $checked = Wallet::query()->count();

        if ($problems === []) {
            $this->info("Wallets consistent: {$checked} wallet(s) checked.");

            return self::SUCCESS;
        }

        $this->table(['where', 'problem', 'found', 'expected'], $problems);
        $this->error(count($problems).' problem(s) in '.$checked.' wallet(s).');

        return self::FAILURE;
    }

    /** @return array<string, int> balance on the normal side, by currency */
    private function sumsByCurrency(callable $filter, int $sign): array
    {
        $query = DB::table('ledger_accounts')
            ->join('ledger_lines', 'ledger_lines.account_id', '=', 'ledger_accounts.id')
            ->groupBy('ledger_accounts.currency')
            ->selectRaw('ledger_accounts.currency, sum(ledger_lines.amount) as total');

        $filter($query);

        return $query->pluck('total', 'currency')->map(fn ($total): int => $sign * (int) $total)->all();
    }
}
