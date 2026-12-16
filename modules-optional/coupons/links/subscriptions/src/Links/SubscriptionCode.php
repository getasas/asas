<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use App\Models\User;
use App\Support\Money;
use Modules\Coupons\Exceptions\CouponException;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Support\Code;
use Modules\Ledger\Support\VatLine;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Models\SubscriptionPeriod;

/**
 * The coupons side of the subscriptions code seam. A subscription is the platform's own sale, so the platform always
 * pays for the discount here, whatever `funded-by` says.
 */
final class SubscriptionCode implements PeriodCode
{
    public const ORDER = 'subscription_period';

    public function __construct(private readonly CouponCheckout $checkout) {}

    public function assertAccepted(): void {}

    public function apply(User $payer, string $code, SubscriptionPeriod $period): int
    {
        $net   = (int) $period->net_minor;
        $quote = $this->checkout->quote($code, $payer, 'subscriptions', $net);

        // A free period is not a payment: there is nothing to send to the gateway.
        if ($quote->discountMinor >= $net) {
            throw CouponException::notUsable();
        }

        $after = VatLine::fromNet(Money::ofMinor($net - $quote->discountMinor, $period->currency), (string) $period->vat_rate);

        $this->checkout->reserve(
            $quote,
            $payer,
            self::ORDER,
            (int) $period->getKey(),
            (int) $period->total_minor - $after->gross->minor,
            (string) $period->vat_rate,
            $period->payment_reference,
            CouponRedemption::PLATFORM,
        );

        return $quote->discountMinor;
    }

    public function holds(SubscriptionPeriod $period, string $code): bool
    {
        return $this->checkout->held(self::ORDER, (int) $period->getKey())?->code === Code::normalize($code);
    }

    public function release(SubscriptionPeriod $period): void
    {
        if ($use = $this->checkout->held(self::ORDER, (int) $period->getKey())) {
            $this->checkout->release($use, 'new_attempt');
        }
    }
}
