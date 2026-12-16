<?php

declare(strict_types=1);

namespace Modules\Providers\Contracts;

use App\Support\Money;
use Modules\Providers\Models\Provider;

/**
 * Seam for recovering a provider's debt from its next payments by giving it a smaller split (lead, 2026-12-13: not
 * built; debts are collected by hand for now). A module that creates split payments may ask how much of the
 * provider's share to keep back; the default `NoDebtRecovery` keeps nothing. A project that turns recovery on binds its
 * own implementation, records what it kept as a payment of the debt, and tells the provider in its terms.
 */
interface DebtRecovery
{
    /** How much of `$share` (the provider's part of a new payment) to keep for the platform. Zero: nothing. */
    public function withhold(Provider $provider, Money $share): Money;
}
