<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use App\Models\User;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Services\CouponLedger;
use Modules\Ledger\Testing\LedgerConformance;

require_once __DIR__.'/CouponTestCase.php';

/** The shared money checks, through the module's own API: an order takes a code, its payment is recorded. */
final class CouponsConformanceTest extends CouponTestCase
{
    use LedgerConformance;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coupon();
        $this->customer = $this->client();
    }

    protected function conformancePost(string $key): void
    {
        $checkout = app(CouponCheckout::class);
        $quote    = $checkout->quote('SAVE10', $this->customer, null, 10000);
        $use      = $checkout->reserve($quote, $this->customer, 'test_order', crc32($key), 1150, '15');

        app(CouponLedger::class)->settle($use, $key, 10350);
    }
}
