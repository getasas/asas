<?php

declare(strict_types=1);

namespace Modules\Ledger;

use InvalidArgumentException;

/**
 * Account types, stored as strings in ledger_accounts.type. The core list is frozen (council
 * 2026-12-09-foundation-build): renaming one later is a data migration in every project.
 * Another module adds its own types with register() in its provider boot (wallet adds customer_credit).
 *
 * The platform holds no users' money (lead, 2026-12-09): the gateway splits each payment. These accounts
 * record who earned, owes and was paid what; none of them is a balance a user can spend or withdraw.
 *
 * `normal` is the side on which the account grows: a debit-normal account's balance is debits minus
 * credits, a credit-normal one's is credits minus debits. Balances read positive in the normal case.
 */
final class AccountType
{
    /** The gateway owes the platform this; money in settlement. Debit on capture, credit on settlement. */
    public const RECEIVABLE = 'receivable';

    /** What a provider earned from a sale (the gateway pays it to them directly). */
    public const EARNINGS = 'earnings';

    /** Platform revenue: its cut of each sale. */
    public const COMMISSION = 'commission';

    /** Output VAT owed to the tax authority by the account's owner (the platform for its commission). */
    public const VAT_PAYABLE = 'vat_payable';

    /** Fees the gateway deducted. */
    public const GATEWAY_FEES = 'gateway_fees';

    /** Money returned to customers. */
    public const REFUNDS = 'refunds';

    /** A provider's debt to the platform after a refund or chargeback of an already-split payment. */
    public const PROVIDER_OWES = 'provider_owes';

    /** What the gateway paid into the platform's own bank account (closes receivable at settlement). */
    public const SETTLED = 'settled';

    /** A manual correction, always posted with a reason. */
    public const ADJUSTMENT = 'adjustment';

    public const DEBIT = 'debit';

    public const CREDIT = 'credit';

    /** @var array<string, array{normal: string, meaning: string}> */
    private static array $types = [
        self::RECEIVABLE    => ['normal' => self::DEBIT, 'meaning' => 'The gateway owes the platform this; money in settlement.'],
        self::EARNINGS      => ['normal' => self::CREDIT, 'meaning' => 'What a provider earned from a sale.'],
        self::COMMISSION    => ['normal' => self::CREDIT, 'meaning' => 'Platform revenue: its cut of each sale.'],
        self::VAT_PAYABLE   => ['normal' => self::CREDIT, 'meaning' => 'Output VAT owed by the account owner.'],
        self::GATEWAY_FEES  => ['normal' => self::DEBIT, 'meaning' => 'Fees the gateway deducted.'],
        self::REFUNDS       => ['normal' => self::DEBIT, 'meaning' => 'Money returned to customers.'],
        self::PROVIDER_OWES => ['normal' => self::DEBIT, 'meaning' => 'A provider\'s debt to the platform after a refund or chargeback.'],
        self::SETTLED       => ['normal' => self::DEBIT, 'meaning' => 'What the gateway paid into the platform\'s own bank account.'],
        self::ADJUSTMENT    => ['normal' => self::DEBIT, 'meaning' => 'A manual correction, always with a reason.'],
    ];

    /** Adds a module's own type. Registering the same type twice with the same normal side is allowed. */
    public static function register(string $type, string $normal, string $meaning): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,39}$/', $type) !== 1) {
            throw new InvalidArgumentException("Account type [{$type}] must be snake_case, 2 to 40 characters.");
        }

        if (! in_array($normal, [self::DEBIT, self::CREDIT], true)) {
            throw new InvalidArgumentException('Normal side must be debit or credit.');
        }

        if (isset(self::$types[$type]) && self::$types[$type]['normal'] !== $normal) {
            throw new InvalidArgumentException("Account type [{$type}] is already registered with the other normal side.");
        }

        self::$types[$type] = ['normal' => $normal, 'meaning' => $meaning];
    }

    public static function exists(string $type): bool
    {
        return isset(self::$types[$type]);
    }

    public static function assertExists(string $type): void
    {
        if (! self::exists($type)) {
            throw new InvalidArgumentException("Unknown ledger account type [{$type}]. Register it with AccountType::register().");
        }
    }

    /** +1 for a debit-normal type, -1 for a credit-normal one: balance = sign x sum(lines). */
    public static function sign(string $type): int
    {
        self::assertExists($type);

        return self::$types[$type]['normal'] === self::DEBIT ? 1 : -1;
    }

    /** @return array<string, array{normal: string, meaning: string}> */
    public static function all(): array
    {
        return self::$types;
    }
}
