<?php

declare(strict_types=1);

namespace Modules\Ledger;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Ledger\Events\EntryPosted;
use Modules\Ledger\Exceptions\AlreadyReversed;
use Modules\Ledger\Exceptions\IdempotencyConflict;
use Modules\Ledger\Exceptions\Overdraft;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Models\LedgerLine;

/**
 * The only writer of the journal. Modules never write ledger tables or balances any other way.
 *
 * post() writes one balanced entry in one transaction: lines sum to zero, one currency, accounts locked
 * (in id order, so two postings never deadlock), unique idempotency key. The same key with the same
 * content returns the first entry and writes nothing; the same key with other content is refused.
 * Use the business event or the gateway's own id as the key (`payment:<gateway id>:captured`,
 * `refund:<gateway refund id>`, `settlement:<gateway settlement id>`), so reconciliation matches one to one.
 */
class Ledger
{
    /**
     * @param  list<Line>  $lines
     * @param  array<string, mixed>  $meta
     * @param  string|null  $rule  the rounding rule the amounts came from (Rounding::*), recorded with the entry
     * @param  string|null  $vatRate  the VAT rate used, a decimal string, recorded with the entry
     *
     * @throws IdempotencyConflict when the key was used for a different posting
     * @throws Overdraft when a noOverdraft() line would take its account below zero
     */
    public function post(string $key, string $kind, array $lines, ?string $description = null, array $meta = [], ?string $rule = null, ?string $vatRate = null): LedgerEntry
    {
        foreach ($lines as $line) {
            if (! $line instanceof Line) {
                throw new InvalidArgumentException('post() takes a list of Line objects.');
            }
        }

        $rows = array_map(fn (Line $line): array => [
            'key'        => $line->accountKey(),
            'owner_type' => $line->ownerType,
            'owner_id'   => $line->ownerId,
            'type'       => $line->type,
            'currency'   => $line->amount->currency,
            'signed'     => $line->signed(),
            'guard'      => $line->guardsOverdraft(),
        ], $lines);

        return $this->write($key, $kind, $rows, $description, $meta, $rule, $vatRate, null);
    }

    /**
     * Posts the exact opposite of an entry. An entry is reversed at most once.
     *
     * @throws AlreadyReversed when the entry was already reversed under another key
     */
    public function reverse(LedgerEntry $entry, string $key, string $reason): LedgerEntry
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reversal needs a reason.');
        }

        $rows = $entry->lines()->with('account')->orderBy('id')->get()->map(fn (LedgerLine $line): array => [
            'key'        => "{$line->account->owner_type}|{$line->account->owner_id}|{$line->account->type}|{$line->account->currency}",
            'owner_type' => $line->account->owner_type,
            'owner_id'   => (int) $line->account->owner_id,
            'type'       => $line->account->type,
            'currency'   => $line->account->currency,
            'signed'     => -$line->amount,
            'guard'      => false,
        ])->all();

        return $this->write($key, 'reversal', $rows, $reason, ['reverses_kind' => $entry->kind], $entry->rule, $entry->vat_rate, (int) $entry->getKey());
    }

    /** Balance on the account's normal side; zero when the account does not exist yet. Creates nothing. */
    public function balance(Model|Platform $owner, string $type, ?string $currency = null): Money
    {
        $currency = strtoupper($currency ?? ProjectCurrency::code());
        $account  = $this->account($owner, $type, $currency);

        return $account?->balance() ?? Money::ofMinor(0, $currency);
    }

    /** The account, or null. Creates nothing. */
    public function account(Model|Platform $owner, string $type, ?string $currency = null): ?LedgerAccount
    {
        AccountType::assertExists($type);
        [$ownerType, $ownerId] = self::owner($owner);

        return LedgerAccount::query()->where([
            'owner_type' => $ownerType,
            'owner_id'   => $ownerId,
            'type'       => $type,
            'currency'   => strtoupper($currency ?? ProjectCurrency::code()),
        ])->first();
    }

    /** The account, created empty when it does not exist yet (for a module that keeps a key to it, like a wallet). */
    public function open(Model|Platform $owner, string $type, ?string $currency = null): LedgerAccount
    {
        AccountType::assertExists($type);
        [$ownerType, $ownerId] = self::owner($owner);

        if (! $owner instanceof Platform && ! $owner->exists) {
            throw new InvalidArgumentException('A ledger owner must be saved first.');
        }

        return $this->findOrCreateAccount([
            'owner_type' => $ownerType,
            'owner_id'   => $ownerId,
            'type'       => $type,
            'currency'   => strtoupper($currency ?? ProjectCurrency::code()),
        ]);
    }

    /** @return array{0: string, 1: int} */
    public static function owner(Model|Platform $owner): array
    {
        return $owner instanceof Platform ? [Platform::TYPE, Platform::ID] : [$owner->getMorphClass(), (int) $owner->getKey()];
    }

    /**
     * @param  list<array{key: string, owner_type: string, owner_id: int, type: string, currency: string, signed: int, guard: bool}>  $rows
     * @param  array<string, mixed>  $meta
     */
    private function write(string $key, string $kind, array $rows, ?string $description, array $meta, ?string $rule, ?string $vatRate, ?int $reverses): LedgerEntry
    {
        $this->validate($key, $kind, $rows);
        $fingerprint = $this->fingerprint($kind, $rows, $reverses);

        // Under MySQL's REPEATABLE READ a plain SELECT reads the snapshot of the transaction's first read, which
        // may predate a posting that committed while this one waited for the account locks. So nothing decided
        // after the locks comes from a plain read: the balances come from the locked account rows, and a
        // same-key posting that committed meanwhile shows up as a unique violation on the entry insert, which
        // is answered with a locking read (it sees committed rows). No locking read is made on a key that does
        // not exist yet: its gap lock would make unrelated postings deadlock each other.
        return DB::transaction(function () use ($key, $kind, $rows, $description, $meta, $rule, $vatRate, $reverses, $fingerprint): LedgerEntry {
            if ($existing = $this->replay($key, $fingerprint)) {
                return $existing;
            }

            $accounts = $this->lockAccounts($rows);

            try {
                // A savepoint: a unique violation or an overdraft rolls back only this posting, on every database.
                $entry = DB::transaction(function () use ($key, $kind, $rows, $description, $meta, $rule, $vatRate, $reverses, $fingerprint, $accounts): LedgerEntry {
                    // First, so a same-key posting that committed while this one waited is found before any check.
                    $entry = LedgerEntry::query()->forceCreate([
                        'idempotency_key'   => $key,
                        'fingerprint'       => $fingerprint,
                        'kind'              => $kind,
                        'description'       => $description,
                        'reverses_entry_id' => $reverses,
                        'rule'              => $rule,
                        'vat_rate'          => $vatRate,
                        'meta'              => $meta === [] ? null : $meta,
                    ]);

                    $deltas = $this->deltas($rows, $accounts);
                    $this->checkOverdraft($rows, $accounts, $deltas);

                    foreach ($rows as $row) {
                        LedgerLine::query()->forceCreate([
                            'entry_id'   => $entry->getKey(),
                            'account_id' => $accounts[$row['key']]->getKey(),
                            'amount'     => $row['signed'],
                        ]);
                    }

                    foreach ($deltas as $accountKey => $delta) {
                        if ($delta !== 0) {
                            LedgerAccount::query()->whereKey($accounts[$accountKey]->getKey())->increment('balance_minor', $delta);
                        }
                    }

                    return $entry;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($existing = $this->replay($key, $fingerprint, locking: true)) {
                    return $existing;
                }

                if ($reverses !== null) {
                    throw new AlreadyReversed;
                }

                throw $e;
            }

            event(new EntryPosted($entry)); // dispatched after the outermost commit (ShouldDispatchAfterCommit)

            return $entry;
        });
    }

    /** @param  list<array{key: string, type: string, currency: string, signed: int}>  $rows */
    private function validate(string $key, string $kind, array $rows): void
    {
        if ($key === '' || strlen($key) > 191) {
            throw new InvalidArgumentException('The idempotency key must be 1 to 191 characters.');
        }

        if ($kind === '' || strlen($kind) > 60) {
            throw new InvalidArgumentException('The kind must be 1 to 60 characters.');
        }

        if (count($rows) < 2) {
            throw new InvalidArgumentException('An entry needs at least two lines.');
        }

        if (count(array_unique(array_column($rows, 'currency'))) !== 1) {
            throw new InvalidArgumentException('All lines of an entry must use one currency.');
        }

        if (array_sum(array_column($rows, 'signed')) !== 0) {
            throw new InvalidArgumentException('An entry must balance: debits must equal credits.');
        }
    }

    /** @param  list<array{key: string, signed: int}>  $rows */
    private function fingerprint(string $kind, array $rows, ?int $reverses): string
    {
        $lines = array_map(fn (array $row): string => $row['key'].'|'.$row['signed'], $rows);
        sort($lines);

        return hash('sha256', json_encode([$kind, $reverses, $lines], JSON_THROW_ON_ERROR));
    }

    /** $locking reads committed rows past the transaction's snapshot; use it only once the key is known to exist. */
    private function replay(string $key, string $fingerprint, bool $locking = false): ?LedgerEntry
    {
        $existing = LedgerEntry::query()->where('idempotency_key', $key)->when($locking, fn ($query) => $query->sharedLock())->first();

        if (! $existing) {
            return null;
        }

        if ($existing->fingerprint !== $fingerprint) {
            throw new IdempotencyConflict($key);
        }

        $existing->replayed = true;

        return $existing;
    }

    /**
     * Finds or creates every account, then locks them all in id order.
     *
     * @param  list<array{key: string, owner_type: string, owner_id: int, type: string, currency: string}>  $rows
     * @return array<string, LedgerAccount> by account key
     */
    private function lockAccounts(array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $ids[$row['key']] ??= $this->findOrCreateAccount($row)->getKey();
        }

        $locked = LedgerAccount::query()->whereKey(array_values($ids))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return array_map(fn ($id): LedgerAccount => $locked[$id], $ids);
    }

    /** @param  array{owner_type: string, owner_id: int, type: string, currency: string}  $row */
    private function findOrCreateAccount(array $row): LedgerAccount
    {
        $attributes = ['owner_type' => $row['owner_type'], 'owner_id' => $row['owner_id'], 'type' => $row['type'], 'currency' => $row['currency']];

        $account = LedgerAccount::query()->where($attributes)->first();

        if ($account) {
            return $account;
        }

        try {
            return DB::transaction(fn (): LedgerAccount => LedgerAccount::query()->forceCreate($attributes));
        } catch (UniqueConstraintViolationException) {
            // Created by a concurrent posting. A locking read: inside a caller's transaction a plain read uses its
            // REPEATABLE READ snapshot and would miss the row the other transaction just committed.
            return LedgerAccount::query()->where($attributes)->sharedLock()->firstOrFail();
        }
    }

    /**
     * The change of each account's normal-side balance.
     *
     * @param  list<array{key: string, signed: int}>  $rows
     * @param  array<string, LedgerAccount>  $accounts
     * @return array<string, int> by account key
     */
    private function deltas(array $rows, array $accounts): array
    {
        $deltas = [];

        foreach ($rows as $row) {
            $deltas[$row['key']] = ($deltas[$row['key']] ?? 0) + AccountType::sign($accounts[$row['key']]->type) * $row['signed'];
        }

        return $deltas;
    }

    /**
     * Reads the balances of the rows lockAccounts() returned: a locking read, so they include every committed posting.
     *
     * @param  list<array{key: string, guard: bool}>  $rows
     * @param  array<string, LedgerAccount>  $accounts
     * @param  array<string, int>  $deltas
     */
    private function checkOverdraft(array $rows, array $accounts, array $deltas): void
    {
        foreach ($rows as $row) {
            if ($row['guard'] && $accounts[$row['key']]->balance_minor + $deltas[$row['key']] < 0) {
                throw new Overdraft;
            }
        }
    }
}
