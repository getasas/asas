<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

use App\Models\User;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Exceptions\SubscriptionException;
use Modules\Subscriptions\Models\SubscriptionPeriod;

/** The default: no module takes codes, so a request that carries one is refused rather than charged in full. */
final class NoPeriodCode implements PeriodCode
{
    public function assertAccepted(): void
    {
        throw SubscriptionException::codeNotAccepted();
    }

    public function apply(User $payer, string $code, SubscriptionPeriod $period): int
    {
        throw SubscriptionException::codeNotAccepted();
    }

    public function holds(SubscriptionPeriod $period, string $code): bool
    {
        return false;
    }

    public function release(SubscriptionPeriod $period): void {}
}
