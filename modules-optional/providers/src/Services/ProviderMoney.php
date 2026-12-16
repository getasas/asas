<?php

declare(strict_types=1);

namespace Modules\Providers\Services;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Carbon\CarbonInterface;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Models\Provider;

/**
 * Earnings and debts of a provider, read from the ledger over the owners the seam names. The platform holds no
 * money here: `earnings` is what the provider earned (a split refund lowers it), `provider_owes` is what it owes the
 * platform after a chargeback or a refund the platform bore, closed by hand (ProviderDebts: paid by transfer or
 * written off).
 */
class ProviderMoney
{
    public function __construct(private readonly Ledger $ledger, private readonly ProviderMoneySeam $seam, private readonly ProviderDebts $debts) {}

    public function earnings(Provider $provider): Money
    {
        return $this->sum($provider, AccountType::EARNINGS);
    }

    public function owes(Provider $provider): Money
    {
        return $this->sum($provider, AccountType::PROVIDER_OWES);
    }

    public function hasDebt(Provider $provider): bool
    {
        return $this->owes($provider)->isPositive();
    }

    /** Part of the debt is older than providers.debt_block_after_days (30): what block-on-debt looks at (lead, 2026-12-13). */
    public function hasOverdueDebt(Provider $provider): bool
    {
        return $this->hasDebt($provider) && $this->debts->overdue($provider)->isPositive();
    }

    /**
     * When the oldest part of the open debt was posted: debts are cleared oldest first, so the age of what is
     * still open is the age of the first debit line the credits so far do not cover. Null without a debt.
     */
    public function oldestOpenDebtAt(Provider $provider): ?CarbonInterface
    {
        return $this->debts->openDebits($provider)[0]['at'] ?? null;
    }

    private function sum(Provider $provider, string $type): Money
    {
        $total = Money::ofMinor(0, ProjectCurrency::code());

        foreach ($this->seam->ledgerOwners($provider) as $owner) {
            $total = $total->add($this->ledger->balance($owner, $type));
        }

        return $total;
    }
}
