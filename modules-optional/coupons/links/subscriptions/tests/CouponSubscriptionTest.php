<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Coupons\CouponsServiceProvider;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Testing\CouponsHelpers;
use Modules\Ledger\Ledger;
use Modules\Ledger\Platform;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** A code on a subscription's payment: the period's price, the use, a failed payment, a trial. */
final class CouponSubscriptionTest extends TestCase
{
    use CouponsHelpers, RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
        // Even so the platform pays: a subscription is its own sale.
        config(['coupons.funded_by' => 'provider', 'coupons.stacking' => 'off', 'payments.stub_charge' => 'pending']);
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    private function subscribeWith(string $code, $user, array $plan = [])
    {
        return $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $this->plan($plan)->id, 'coupon_code' => $code]);
    }

    private function figures(): array
    {
        $period = SubscriptionPeriod::query()->firstOrFail();

        return [(int) $period->net_minor, (int) $period->vat_minor, (int) $period->total_minor];
    }

    private function spent(): int
    {
        return app(Ledger::class)->balance(new Platform, CouponsServiceProvider::DISCOUNTS, 'SAR')->minor;
    }

    public function test_the_first_period_is_discounted_and_recorded_once_it_is_paid(): void
    {
        $coupon = $this->coupon();

        $this->subscribeWith('save10', $this->client())->assertCreated();

        $this->assertSame([9000, 1350, 10350], $this->figures());
        $payment = Payment::query()->firstOrFail();
        $this->assertSame(10350, $payment->amount);
        $this->assertSame(0, $this->spent());

        $this->settle($payment);

        $use = CouponRedemption::query()->firstOrFail();
        $this->assertSame(['subscription_period', 'platform', 1150], [$use->order_type, $use->funder, $use->platform_minor]);
        $this->assertNotNull($use->confirmed_at);
        $this->assertSame(1150, $this->spent());
        $this->assertSame('active', Subscription::query()->firstOrFail()->status->value);
        $this->assertSame(1, $coupon->refresh()->used);
    }

    public function test_a_failed_payment_gives_the_use_back(): void
    {
        $coupon = $this->coupon();
        $this->subscribeWith('SAVE10', $this->client())->assertCreated();

        $this->failPayment(Payment::query()->firstOrFail());

        $this->assertSame(0, $coupon->refresh()->used);
        $this->assertNotNull(CouponRedemption::query()->firstOrFail()->released_at);
    }

    public function test_a_trial_and_a_free_period_take_no_code(): void
    {
        $this->coupon(['code' => 'ALL', 'percent_bp' => 10000]);

        $this->subscribeWith('ALL', $this->client(), ['trial_days' => 14])->assertStatus(422)->assertJsonPath('data.error_code', 'SUBSCRIPTION_CODE_ON_TRIAL');
        $this->subscribeWith('ALL', $this->client())->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_NOT_USABLE');

        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_an_open_payment_takes_no_other_code_and_a_new_attempt_starts_at_the_full_price(): void
    {
        $this->coupon();
        $this->coupon(['code' => 'OTHER', 'percent_bp' => 2000]);
        $user = $this->client();
        $this->subscribeWith('SAVE10', $user)->assertCreated();
        $id = Subscription::query()->firstOrFail()->id;

        $this->api('POST', "/client/subscriptions/{$id}/pay", $user, ['coupon_code' => 'OTHER'])->assertStatus(409)->assertJsonPath('data.error_code', 'SUBSCRIPTION_PAYMENT_OPEN');
        // The same code asked again is the same payment.
        $this->api('POST', "/client/subscriptions/{$id}/pay", $user, ['coupon_code' => 'save10'])->assertCreated();
        $this->assertSame([9000, 1350, 10350], $this->figures());
        $this->assertSame(1, Payment::query()->count());
    }
}
