<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentRefund;
use Modules\Subscriptions\Enums\SubscriptionStatus as S;
use Modules\Subscriptions\Events\SubscriptionStarted;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/**
 * A first payment whose gateway create got no answer (payments keeps it in doubt): the subscription stays pending with
 * it, the customer is told not to pay again, paying again never calls the gateway twice, and a charge that succeeds after
 * the subscription expired is refunded (subscriptions never revive on late money). Stub gateway only.
 */
final class SubscriptionLatePaymentTest extends TestCase
{
    use RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    /** Every payment made from here on gets this stub create answer. */
    private function gatewayCreate(string $mode): void
    {
        Payment::creating(fn (Payment $p) => $p->meta = array_merge($p->meta ?? [], ['stub_create' => $mode]));
    }

    private function createCalls(Payment $payment): int
    {
        return (int) Cache::get('payments.stub.create_calls.'.$payment->reference, 0);
    }

    public function test_a_gateway_that_does_not_answer_keeps_the_subscription_pending_and_tells_the_customer_not_to_pay_again(): void
    {
        $this->gatewayCreate('timeout');
        $user = $this->client();
        $plan = $this->plan();

        $response = $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $plan->id])->assertCreated()
            ->assertJsonPath('data.subscription.status', 'pending')
            ->assertJsonPath('data.payment.in_doubt', true)
            ->assertJsonPath('data.payment.redirect_url', null);
        $this->assertStringContainsString('do not pay again', (string) $response->json('message'));

        $payment = Payment::query()->sole();
        $this->assertTrue($payment->isInDoubt());
        $this->assertSame(1, $this->createCalls($payment));
        $this->assertSame(1, SubscriptionPeriod::query()->count());
    }

    public function test_a_normal_subscribe_says_in_doubt_false(): void
    {
        $user = $this->client();

        $response = $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $this->plan()->id])->assertCreated()
            ->assertJsonPath('data.payment.in_doubt', false);
        $this->assertStringNotContainsString('do not pay again', (string) $response->json('message'));
    }

    public function test_paying_again_while_the_first_payment_is_in_doubt_gives_the_same_payment_and_no_second_gateway_create(): void
    {
        $this->gatewayCreate('timeout');
        $user                     = $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);
        $this->assertTrue($payment->isInDoubt());

        $response = $this->api('POST', "/client/subscriptions/{$subscription->id}/pay", $user)->assertCreated()
            ->assertJsonPath('data.payment.id', $payment->id)
            ->assertJsonPath('data.payment.in_doubt', true);
        $this->assertStringContainsString('do not pay again', (string) $response->json('message'));

        $this->assertSame($payment->id, $this->flow()->pay($subscription)->id);
        $this->assertSame(1, Payment::query()->count(), 'one payment for the period, never a second');
        $this->assertSame(1, $this->createCalls($payment), 'the gateway create is never called again for a payment in doubt');
        $this->assertSame(S::Pending, $subscription->refresh()->status);
    }

    public function test_a_charge_made_without_an_answer_that_succeeds_after_the_subscription_expired_is_refunded_once(): void
    {
        Event::fake([SubscriptionStarted::class]);
        $this->gatewayCreate('timeout_created'); // the gateway made the charge, the answer never came
        $user                     = $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);
        $this->assertTrue($payment->isInDoubt());

        CarbonImmutable::setTestNow('2026-12-16 11:01:00');
        Carbon::setTestNow('2026-12-16 11:01:00');
        $this->artisan('subscriptions:renew')->assertSuccessful();
        $this->assertSame(S::Expired, $subscription->refresh()->status);

        $this->settle($payment->refresh()); // the customer paid at the gateway after all; reconcile (or a webhook) finds the charge
        $this->settle($payment->refresh()); // a second run changes nothing

        $this->assertSame(S::Expired, $subscription->refresh()->status, 'an expired subscription is never revived by money');
        $this->assertSame(SubscriptionPeriod::REFUNDED, SubscriptionPeriod::query()->sole()->status);
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertSame(1, PaymentRefund::query()->where('payment_id', $payment->id)->count(), 'refunded once');
        $this->assertSame(1, $this->createCalls($payment));
        Event::assertNotDispatched(SubscriptionStarted::class);
    }
}
