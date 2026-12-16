<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Controllers\Client;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Modules\Coupons\Http\Requests\CheckCouponRequest;
use Modules\Coupons\Http\Resources\CouponResource;
use Modules\Coupons\Services\CouponCheckout;

class CouponController
{
    public function __construct(private readonly CouponCheckout $checkout) {}

    /**
     * What a code would give for an order of this amount (before VAT). Nothing is used. Offers on the order and the
     * use limit at the moment of paying are checked when the order is made.
     */
    public function check(CheckCouponRequest $request): JsonResponse
    {
        $data     = $request->validated();
        $currency = ProjectCurrency::code();
        $amount   = Money::fromMajor($data['amount'], $currency)->minor;
        $quote    = $this->checkout->quote($data['code'], $request->user(), $data['target'] ?? null, $amount);

        return json([
            'code'     => $quote->code,
            'currency' => $currency,
            'amount'   => CouponResource::money($quote->amountMinor),
            'discount' => CouponResource::money($quote->discountMinor),
            'total'    => CouponResource::money($quote->amountMinor - $quote->discountMinor),
        ]);
    }
}
