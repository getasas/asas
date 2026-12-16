<?php

declare(strict_types=1);

namespace Modules\Providers\Services;

use App\Models\User;
use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Exceptions\ProviderDebtNotAllowed;
use Modules\Providers\Models\Provider;

/**
 * A provider's debt to the platform (`provider_owes`: a chargeback, a refund share the platform bore) and how an admin
 * closes it by hand (lead, 2026-12-13): the provider paid it by bank transfer, or it is written off with a reason. The
 * platform holds no provider money, so nothing is taken from the provider's earnings automatically; a smaller split
 * later is the `DebtRecovery` seam.
 *
 * Debts are cleared oldest first across every ledger owner of the provider (its own row and its payment destinations),
 * so the age of what is open is always the age of the oldest debit the credits so far do not cover.
 */
class ProviderDebts
{
    /** The provider paid the platform by transfer: platform account, debit-normal. */
    public const COLLECTED = 'debt_collected';

    /** The platform gave the debt up: platform account, debit-normal (an expense; its VAT treatment is for the accountant). */
    public const WRITTEN_OFF = 'debt_written_off';

    public const PAID = 'paid';

    public const WRITE_OFF = 'write_off';

    public function __construct(private readonly Ledger $ledger, private readonly ProviderMoneySeam $seam) {}

    /**
     * The debits still open, oldest first: what is left of each after the credits so far (taken oldest first).
     *
     * @return list<array{account_id: int, entry_id: int, open: int, amount: int, at: Carbon}>
     */
    public function openDebits(Provider $provider): array
    {
        $accounts = $this->accounts($provider);

        if ($accounts === []) {
            return [];
        }

        $lines = DB::table('ledger_lines')->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->whereIn('ledger_lines.account_id', array_keys($accounts))
            ->orderBy('ledger_entries.created_at')->orderBy('ledger_lines.id')
            ->get(['ledger_lines.account_id', 'ledger_lines.entry_id', 'ledger_lines.amount', 'ledger_entries.created_at']);
        $covered = -1 * (int) $lines->where('amount', '<', 0)->sum('amount'); // credits so far, as a positive number
        $open    = [];

        foreach ($lines->where('amount', '>', 0) as $line) {
            $take = min($covered, (int) $line->amount);
            $covered -= $take;

            if ((int) $line->amount > $take) {
                $open[] = ['account_id' => (int) $line->account_id, 'entry_id' => (int) $line->entry_id, 'open' => (int) $line->amount - $take, 'amount' => (int) $line->amount, 'at' => Carbon::parse($line->created_at)];
            }
        }

        return $open;
    }

    /** What is open and older than `$days` days (default providers.debt_block_after_days). */
    public function overdue(Provider $provider, ?int $days = null): Money
    {
        $limit = now()->subDays($days ?? (int) config('providers.debt_block_after_days', 30));
        $minor = 0;

        foreach ($this->openDebits($provider) as $debit) {
            if ($debit['at']->lessThanOrEqualTo($limit)) {
                $minor += $debit['open'];
            }
        }

        return Money::ofMinor($minor, ProjectCurrency::code());
    }

    /**
     * What an admin needs to collect a debt: the open and overdue amounts, every open debit with where it came from, and
     * what was paid or written off.
     *
     * @return array<string, mixed>
     */
    public function detail(Provider $provider): array
    {
        $currency = ProjectCurrency::code();
        $open     = $this->openDebits($provider);
        $entries  = LedgerEntry::query()->whereIn('id', array_column($open, 'entry_id'))->get()->keyBy('id');
        $money    = fn (int $minor): array => ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency)->toMajorString()];
        $closed   = LedgerEntry::query()->whereIn('kind', ['provider.debt_paid', 'provider.debt_written_off'])
            ->where('meta->provider_id', $provider->getKey())->orderBy('id')->get();

        return [
            'provider_id' => $provider->getKey(),
            'currency'    => $currency,
            'open'        => $money((int) array_sum(array_column($open, 'open'))),
            'overdue'     => $money($this->overdue($provider)->minor),
            'since'       => isset($open[0]) ? $open[0]['at']->toIso8601String() : null,
            'days_open'   => isset($open[0]) ? (int) $open[0]['at']->diffInDays(now()) : null,
            'debts'       => array_map(fn (array $d) => [
                'ledger_entry_id' => $d['entry_id'],
                'kind'            => $entries[$d['entry_id']]?->kind,
                'payment_id'      => $entries[$d['entry_id']]?->meta['payment_id']           ?? null,
                'refund_id'       => $entries[$d['entry_id']]?->meta['refund_id']            ?? null,
                'chargeback'      => $entries[$d['entry_id']]?->meta['chargeback_reference'] ?? null,
                'reference'       => $entries[$d['entry_id']]?->meta['reference']            ?? null,
                'amount'          => $money($d['amount']),
                'open'            => $money($d['open']),
                'at'              => $d['at']->toIso8601String(),
            ], $open),
            'closed' => $closed->map(fn (LedgerEntry $e) => [
                'ledger_entry_id' => $e->getKey(),
                'action'          => $e->meta['action']    ?? null,
                'reference'       => $e->meta['reference'] ?? null,
                'reason'          => $e->meta['reason']    ?? null,
                'amount'          => $money((int) ($e->meta['amount_minor'] ?? 0)),
                'by'              => $e->meta['by'] ?? null,
                'at'              => $e->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Records that `$amount` of the debt was paid by transfer (PAID) or written off (WRITE_OFF, reason required).
     * `$reference` (the bank transfer id, or the admin's own) makes it safe to repeat: the same reference with the
     * same action and amount returns the first entry; anything else under it is a 409.
     */
    public function close(Provider $provider, string $action, Money $amount, string $reference, ?string $reason = null, ?User $by = null): LedgerEntry
    {
        if (! in_array($action, [self::PAID, self::WRITE_OFF], true)) {
            throw new ProviderDebtNotAllowed(__('The action must be paid or write_off.'));
        }

        if ($action === self::WRITE_OFF && blank($reason)) {
            throw new ProviderDebtNotAllowed(__('A write-off needs a reason.'));
        }

        if (preg_match('/^[A-Za-z0-9._:\-\/]{1,120}$/', $reference) !== 1) {
            throw new ProviderDebtNotAllowed(__('The reference must be 1 to 120 letters, digits or . _ : - /.'));
        }

        $key = 'provider-debt:'.$reference;

        return DB::transaction(function () use ($provider, $action, $amount, $reference, $reason, $by, $key): LedgerEntry {
            $locked = Provider::query()->lockForUpdate()->findOrFail($provider->getKey());

            if ($existing = LedgerEntry::query()->where('idempotency_key', $key)->first()) {
                if ((int) ($existing->meta['provider_id'] ?? 0) === (int) $locked->getKey() && ($existing->meta['action'] ?? null) === $action && (int) ($existing->meta['amount_minor'] ?? -1) === $amount->minor) {
                    return $existing;
                }

                throw ProviderDebtNotAllowed::conflict($reference);
            }

            if ($amount->currency !== ProjectCurrency::code() || $amount->minor <= 0) {
                throw new ProviderDebtNotAllowed(__('The amount must be more than zero, in :currency.', ['currency' => ProjectCurrency::code()]));
            }

            $open = $this->openDebits($locked);

            if ($amount->minor > array_sum(array_column($open, 'open'))) {
                throw new ProviderDebtNotAllowed(__('The amount is more than the open debt (:open).', ['open' => array_sum(array_column($open, 'open'))]));
            }

            // Oldest first, account by account: each owner's provider_owes goes down by what it covers.
            $byAccount = [];
            $left      = $amount->minor;

            foreach ($open as $debit) {
                $take                            = min($left, $debit['open']);
                $byAccount[$debit['account_id']] = ($byAccount[$debit['account_id']] ?? 0) + $take;
                $left -= $take;

                if ($left === 0) {
                    break;
                }
            }

            $owners = $this->accounts($locked);
            $lines  = [Line::debit(new Platform, $action === self::PAID ? self::COLLECTED : self::WRITTEN_OFF, $amount)];

            foreach ($byAccount as $accountId => $minor) {
                $lines[] = Line::credit($owners[$accountId], AccountType::PROVIDER_OWES, Money::ofMinor($minor, $amount->currency))->noOverdraft();
            }

            $paid = $action === self::PAID;
            $meta = ['provider_id' => (int) $locked->getKey(), 'action' => $action, 'reference' => $reference, 'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null, 'amount_minor' => $amount->minor, 'by' => $by?->getKey()];

            return $this->ledger->post($key, $paid ? 'provider.debt_paid' : 'provider.debt_written_off', $lines, $paid ? "Provider {$locked->getKey()} paid its debt by transfer" : "Provider {$locked->getKey()} debt written off", $meta);
        });
    }

    /** @return array<int, Model> the provider's provider_owes accounts (id => ledger owner) */
    private function accounts(Provider $provider): array
    {
        $out = [];

        foreach ($this->seam->ledgerOwners($provider) as $owner) {
            $account = $this->ledger->account($owner, AccountType::PROVIDER_OWES, ProjectCurrency::code());

            if ($account instanceof LedgerAccount) {
                $out[(int) $account->getKey()] = $owner;
            }
        }

        return $out;
    }
}
