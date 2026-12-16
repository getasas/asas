<?php

declare(strict_types=1);

namespace Modules\Coupons\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the coupons module: a machine code, a message and the HTTP status. */
final class CouponException extends DomainException
{
    /** Unknown, switched off, deleted or outside its dates: one answer, so codes cannot be probed. */
    public static function invalid(): self
    {
        return new self('COUPON_INVALID', __('This code is not valid.'), 422);
    }

    public static function wrongTarget(): self
    {
        return new self('COUPON_WRONG_TARGET', __('This code cannot be used here.'), 422);
    }

    public static function belowMinimum(): self
    {
        return new self('COUPON_MIN_AMOUNT', __('The order is below the minimum for this code.'), 422);
    }

    public static function usedUp(): self
    {
        return new self('COUPON_USED_UP', __('This code has reached its use limit.'), 409);
    }

    public static function userLimit(): self
    {
        return new self('COUPON_USER_LIMIT', __('You have already used this code.'), 409);
    }

    public static function noStacking(): self
    {
        return new self('COUPON_NO_STACKING', __('This code cannot be combined with an offer.'), 422);
    }

    public static function needsOnlinePayment(): self
    {
        return new self('COUPON_NEEDS_ONLINE_PAYMENT', __('This code works only when you pay in the app.'), 422);
    }

    public static function notUsable(): self
    {
        return new self('COUPON_NOT_USABLE', __('This code cannot be used for this order.'), 422);
    }

    public static function changed(): self
    {
        return new self('COUPON_CHANGED', __('This code has just changed. Check the price and try again.'), 409);
    }

    public static function orderHasCode(): self
    {
        return new self('COUPON_ORDER_HAS_CODE', __('This order already has a code.'), 409);
    }
}
