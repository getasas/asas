<?php

declare(strict_types=1);

namespace Modules\Wallet\Services;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;
use Modules\Ledger\AccountType;
use Modules\Ledger\Exceptions\IdempotencyConflict;
use Modules\Ledger\Exceptions\Overdraft;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerLine;
use Modules\Ledger\Platform;
use Modules\Wallet\Events\WalletCredited;
use Modules\Wallet\Events\WalletDebited;
use Modules\Wallet\Exceptions\BalanceLimitExceeded;
use Modules\Wallet\Exceptions\InsufficientFunds;
use Modules\Wallet\Exceptions\ReferenceConflict;
use Modules\Wallet\Models\Wallet;

/**
 * In-app credit on the ledger. The platform holds no users' money: this is non-cash credit
 * (compensation, promotion, refund as credit), spent inside the app and never withdrawn.
 *
 * Every movement is one ledger entry between the owner's customer_credit account and the
 * platform's credit_issued account, so the ledger's locks, idempotency and append-only rules apply.
 * A `reference` names the business event (an order id, a refund id, ...); repeating it with the
 * same movement returns the first line and changes nothing.
 */
class WalletService
{
    public function __construct(private readonly Ledger $ledger) {}

    public function walletFor(Model $owner): Wallet
    {
        if (! $owner->exists) {
            throw new InvalidArgumentException('A wallet owner must be saved first.');
        }

        $key = ['owner_type' => $owner->getMorphClass(), 'owner_id' => (int) $owner->getKey(), 'currency' => ProjectCurrency::code()];

        $wallet = Wallet::query()->where($key)->first();

        if ($wallet) {
            return $wallet;
        }

        $account = $this->ledger->open($owner, Wallet::ACCOUNT_TYPE, $key['currency']);

        try {
            return Wallet::query()->forceCreate($key + ['ledger_account_id' => $account->getKey()]);
        } catch (UniqueConstraintViolationException) {
            return Wallet::query()->where($key)->firstOrFail(); // a concurrent request created it first
        }
    }

    /** Current balance. Creates nothing for an owner who has no wallet. */
    public function balance(Model $owner): Money
    {
        return $this->ledger->balance($owner, Wallet::ACCOUNT_TYPE);
    }

    /** @param  array<string, mixed>  $meta */
    public function credit(Model $owner, int $amount, string $reference, ?string $description = null, array $meta = []): LedgerLine
    {
        return $this->move($owner, true, $amount, $reference, $description, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     *
     * @throws InsufficientFunds when the balance would go below zero
     */
    public function debit(Model $owner, int $amount, string $reference, ?string $description = null, array $meta = []): LedgerLine
    {
        return $this->move($owner, false, $amount, $reference, $description, $meta);
    }

    /**
     * The wallet's lines, newest first, each with `balance_after` (the running balance up to it).
     *
     * @return Builder<LedgerLine>
     */
    public function history(Wallet $wallet): Builder
    {
        $sign = AccountType::sign(Wallet::ACCOUNT_TYPE);

        return LedgerLine::query()
            ->where('account_id', $wallet->ledger_account_id)
            ->select('ledger_lines.*')
            ->selectSub(
                fn ($query) => $query->from('ledger_lines as running')
                    ->whereColumn('running.account_id', 'ledger_lines.account_id')
                    ->whereColumn('running.id', '<=', 'ledger_lines.id')
                    ->selectRaw("{$sign} * sum(running.amount)"),
                'balance_after',
            )
            ->with('entry')
            ->orderByDesc('id');
    }

    /** @param  array<string, mixed>  $meta */
    private function move(Model $owner, bool $credit, int $amount, string $reference, ?string $description, array $meta): LedgerLine
    {
        if ($amount < 1 || $amount > Money::MAX) {
            throw new InvalidArgumentException('Amount must be a positive integer in minor units within the allowed range.');
        }

        if ($reference === '' || strlen($reference) > 120) {
            throw new InvalidArgumentException('Reference must be 1 to 120 characters.');
        }

        $wallet = $this->walletFor($owner);
        $money  = Money::ofMinor($amount, $wallet->currency);

        // Checked before the lock: only a race at the 9e15 ceiling could pass it, which no real wallet reaches.
        if ($credit && $this->balance($owner)->minor > Money::MAX - $amount) {
            throw new BalanceLimitExceeded;
        }

        $lines = $credit
            ? [Line::debit(new Platform, Wallet::COUNTER_TYPE, $money), Line::credit($owner, Wallet::ACCOUNT_TYPE, $money)]
            : [Line::debit($owner, Wallet::ACCOUNT_TYPE, $money)->noOverdraft(), Line::credit(new Platform, Wallet::COUNTER_TYPE, $money)];

        try {
            $entry = $this->ledger->post(
                "wallet:{$wallet->getKey()}:{$reference}",
                $credit ? 'wallet.credit' : 'wallet.debit',
                $lines,
                $description,
                ['reference' => $reference] + $meta,
            );
        } catch (IdempotencyConflict) {
            throw new ReferenceConflict;
        } catch (Overdraft) {
            throw new InsufficientFunds;
        }

        $line = $this->history($wallet)->where('ledger_lines.entry_id', $entry->getKey())->firstOrFail();

        if (! $entry->replayed) {
            event($credit ? new WalletCredited($wallet, $line) : new WalletDebited($wallet, $line));
        }

        return $line;
    }
}
