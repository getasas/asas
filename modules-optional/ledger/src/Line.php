<?php

declare(strict_types=1);

namespace Modules\Ledger;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * One side of a posting: an owner (a model or the Platform), an account type, a direction and an amount.
 * Build with Line::debit() or Line::credit(); the ledger finds or creates the account.
 */
final class Line
{
    public readonly string $ownerType;

    public readonly int $ownerId;

    private bool $noOverdraft = false;

    private function __construct(Model|Platform $owner, public readonly string $type, public readonly string $direction, public readonly Money $amount)
    {
        AccountType::assertExists($type);

        if ($amount->minor < 1) {
            throw new InvalidArgumentException('A ledger line amount must be a positive number of minor units.');
        }

        if ($owner instanceof Platform) {
            $this->ownerType = Platform::TYPE;
            $this->ownerId   = Platform::ID;
        } else {
            if (! $owner->exists) {
                throw new InvalidArgumentException('A ledger owner must be saved first.');
            }

            $this->ownerType = $owner->getMorphClass();
            $this->ownerId   = (int) $owner->getKey();
        }
    }

    public static function debit(Model|Platform $owner, string $type, Money $amount): self
    {
        return new self($owner, $type, AccountType::DEBIT, $amount);
    }

    public static function credit(Model|Platform $owner, string $type, Money $amount): self
    {
        return new self($owner, $type, AccountType::CREDIT, $amount);
    }

    /** Refuse the posting if this line would take the account's balance below zero (checked under the lock). */
    public function noOverdraft(): self
    {
        $this->noOverdraft = true;

        return $this;
    }

    public function guardsOverdraft(): bool
    {
        return $this->noOverdraft;
    }

    /** Signed amount as stored: debit positive, credit negative. */
    public function signed(): int
    {
        return $this->direction === AccountType::DEBIT ? $this->amount->minor : -$this->amount->minor;
    }

    public function accountKey(): string
    {
        return "{$this->ownerType}|{$this->ownerId}|{$this->type}|{$this->amount->currency}";
    }
}
