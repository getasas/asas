<?php

declare(strict_types=1);

namespace Modules\Coupons\Services;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Coupons\CouponsServiceProvider;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Platform;

/**
 * The record of what the platform paid for coupons. No money moves here: the customer simply paid less, and payments
 * already posted what was really paid. These two memo accounts answer "how much did coupons cost us" and follow refunds.
 */
final class CouponLedger
{
    public const RULE = 'coupon_platform_funded';

    public function __construct(private readonly Ledger $ledger) {}

    /**
     * Bring the ledger to what it should hold for this order: the platform's part of the discount, less the share of
     * it that was refunded. Safe to call any number of times, in any order.
     *
     * @param  string  $reference  the payment reference (the business key of the entry)
     * @param  int  $paidMinor  what was paid, VAT included
     * @param  int  $refundedMinor  of that, what has been refunded so far
     */
    public function settle(CouponRedemption $redemption, string $reference, int $paidMinor, int $refundedMinor = 0): void
    {
        if ($redemption->platform_minor < 1 || $paidMinor < 1) {
            return;
        }

        DB::transaction(function () use ($redemption, $reference, $paidMinor, $refundedMinor): void {
            $row    = CouponRedemption::query()->whereKey($redemption->getKey())->lockForUpdate()->firstOrFail();
            $kept   = max(0, $paidMinor - $refundedMinor);
            $target = intdiv($row->platform_minor * $kept * 2 + $paidMinor, $paidMinor * 2); // half up
            $delta  = $target - $row->posted_minor;

            if ($delta === 0) {
                return;
            }

            [$debit, $credit] = $delta > 0
                ? [CouponsServiceProvider::DISCOUNTS, CouponsServiceProvider::DISCOUNTS_CONTRA]
                : [CouponsServiceProvider::DISCOUNTS_CONTRA, CouponsServiceProvider::DISCOUNTS];
            $money = Money::ofMinor(abs($delta), $row->currency);

            $this->ledger->post(
                $delta > 0 ? "coupon:{$reference}:paid" : "coupon:{$reference}:refunded:{$refundedMinor}",
                $delta > 0 ? 'coupon.discount' : 'coupon.discount_reversed',
                [Line::debit(new Platform, $debit, $money), Line::credit(new Platform, $credit, $money)],
                "Coupon {$row->code}",
                ['redemption_id' => $row->getKey(), 'order' => "{$row->order_type}:{$row->order_id}"],
                self::RULE,
                $row->vat_rate,
            );

            $row->forceFill(['posted_minor' => $target])->save();
        });
    }
}
