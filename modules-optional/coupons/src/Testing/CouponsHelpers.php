<?php

declare(strict_types=1);

namespace Modules\Coupons\Testing;

use Modules\Coupons\Models\Coupon;

/** For tests that need a coupon. It holds nothing else, so it sits beside any other module's helpers. */
trait CouponsHelpers
{
    /** 10% on everything, no limits, unless told otherwise. */
    protected function coupon(array $values = []): Coupon
    {
        $coupon = new Coupon;
        $coupon->forceFill($values + [
            'code' => 'SAVE10', 'kind' => Coupon::PERCENT, 'percent_bp' => 1000, 'is_active' => true,
        ])->save();

        return $coupon->refresh();
    }
}
