<?php

declare(strict_types=1);

namespace Modules\Coupons\Support;

use Closure;

/**
 * What a coupon can apply to. A link registers its name (bookings, subscriptions); a project that sells something of
 * its own registers it the same way and calls CouponCheckout. A guard may refuse codes for its target right now
 * (bookings does, when the platform pays and bookings are not paid in the app): it throws a CouponException.
 */
final class CouponTargets
{
    /** @var array<string, Closure|null> */
    private array $targets = [];

    public function register(string $name, ?Closure $guard = null): void
    {
        $this->targets[$name] = $guard;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->targets);
    }

    public function check(string $name): void
    {
        ($this->targets[$name] ?? null)?->__invoke();
    }
}
