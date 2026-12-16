<?php

declare(strict_types=1);

namespace Modules\Coupons\Support;

/** What a code would give for one order. Amounts are minor units before VAT. A quote holds nothing: reserve() does. */
final readonly class CouponQuote
{
    public function __construct(
        public int $couponId,
        public string $code,
        public ?string $target,
        public int $amountMinor,
        public int $discountMinor,
    ) {}
}
