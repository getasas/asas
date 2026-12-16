<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use App\Models\User;
use Modules\Coupons\CouponsServiceProvider;
use Modules\Coupons\Exceptions\CouponException;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Services\CouponLedger;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;

require_once __DIR__.'/CouponTestCase.php';

/** A use from reserve to release, the limits, and what the ledger records of a platform-funded discount. */
final class CouponCheckoutTest extends CouponTestCase
{
    private function reserve(User $user, int $order, string $code = 'SAVE10'): CouponRedemption
    {
        $checkout = app(CouponCheckout::class);

        return $checkout->reserve($checkout->quote($code, $user, null, 10000), $user, 'test_order', $order, 1150, '15');
    }

    private function refused(callable $do, string $error): void
    {
        try {
            $do();
            $this->fail("expected {$error}");
        } catch (CouponException $e) {
            $this->assertSame($error, $e->errorCode);
        }
    }

    private function spent(): int
    {
        return app(Ledger::class)->balance(new Platform, CouponsServiceProvider::DISCOUNTS, 'SAR')->minor;
    }

    public function test_reserving_the_same_order_again_takes_no_second_use(): void
    {
        $coupon   = $this->coupon();
        $checkout = app(CouponCheckout::class);
        $user     = $this->client();
        $quote    = $checkout->quote('SAVE10', $user, null, 10000);

        $first = $checkout->reserve($quote, $user, 'test_order', 1, 1150, '15');
        $again = $checkout->reserve($quote, $user, 'test_order', 1, 1150, '15');

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, $coupon->refresh()->used);

        $this->coupon(['code' => 'OTHER']);
        $this->refused(fn () => $this->reserve($user, 1, 'OTHER'), 'COUPON_ORDER_HAS_CODE');
    }

    public function test_the_total_limit_and_release_and_retake(): void
    {
        $coupon   = $this->coupon(['max_uses' => 1]);
        $checkout = app(CouponCheckout::class);

        $use = $this->reserve($this->client(), 1);
        $this->assertSame(1, $coupon->refresh()->used);
        $this->refused(fn () => $this->reserve($this->client(), 2), 'COUPON_USED_UP');

        $checkout->release($use, 'cancelled');
        $checkout->release($use, 'cancelled');
        $this->assertSame(0, $coupon->refresh()->used);
        $this->assertNull($checkout->held('test_order', 1));

        // Someone else takes the freed use; the first order comes back and keeps its price all the same.
        $this->reserve($this->client(), 2);
        $checkout->retake($use);
        $checkout->retake($use);
        $this->assertSame(2, $coupon->refresh()->used);
        $this->assertSame($use->id, $checkout->held('test_order', 1)?->id);
    }

    public function test_the_limit_per_person(): void
    {
        $this->coupon(['max_uses_per_user' => 1]);
        $user = $this->client();

        $use = $this->reserve($user, 1);
        $this->refused(fn () => $this->reserve($user, 2), 'COUPON_USER_LIMIT');

        app(CouponCheckout::class)->release($use, 'cancelled');
        $this->reserve($user, 2);
    }

    public function test_terms_that_changed_after_the_quote_are_refused_and_terms_of_a_use_stay(): void
    {
        $coupon   = $this->coupon();
        $checkout = app(CouponCheckout::class);
        $user     = $this->client();
        $quote    = $checkout->quote('SAVE10', $user, null, 10000);

        $coupon->forceFill(['percent_bp' => 2000])->save();
        $this->refused(fn () => $checkout->reserve($quote, $user, 'test_order', 1, 0), 'COUPON_CHANGED');

        $use = $this->reserve($user, 1);
        $coupon->forceFill(['percent_bp' => 500])->save();
        $this->assertSame(2000, $use->refresh()->discount_minor);
    }

    public function test_the_ledger_records_what_the_platform_paid_once_and_follows_refunds(): void
    {
        $this->coupon();
        $use    = $this->reserve($this->client(), 1);
        $ledger = app(CouponLedger::class);

        $ledger->settle($use, 'order:1', 10350);
        $ledger->settle($use, 'order:1', 10350);
        $this->assertSame(1150, $this->spent());
        $this->assertSame(1, LedgerEntry::query()->count());

        $ledger->settle($use, 'order:1', 10350, 5175); // half refunded
        $this->assertSame(575, $this->spent());

        $ledger->settle($use, 'order:1', 10350, 10350);
        $this->assertSame(0, $this->spent());
        $this->assertSame(3, LedgerEntry::query()->count());
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_a_provider_funded_discount_is_not_recorded(): void
    {
        config(['coupons.funded_by' => 'provider']);
        $this->coupon();
        $use = $this->reserve($this->client(), 1);

        app(CouponLedger::class)->settle($use, 'order:1', 10350);

        $this->assertSame([CouponRedemption::PROVIDER, 0], [$use->funder, $use->platform_minor]);
        $this->assertSame(0, LedgerEntry::query()->count());
    }
}
