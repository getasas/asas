<?php

declare(strict_types=1);

namespace Modules\Providers\Support;

use App\Support\Money;
use Modules\Providers\Contracts\DebtRecovery;
use Modules\Providers\Models\Provider;

/** The default: a provider's debt is never taken from its payments; an admin collects it by hand. */
final class NoDebtRecovery implements DebtRecovery
{
    public function withhold(Provider $provider, Money $share): Money
    {
        return Money::ofMinor(0, $share->currency);
    }
}
