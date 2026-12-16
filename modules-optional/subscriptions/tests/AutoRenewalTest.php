<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Subscriptions\Enums\SubscriptionStatus as S;
use Modules\Subscriptions\Exceptions\SubscriptionException;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** Automatic renewal with a saved card: the stub gateway charges, declines, hangs. Never a network call. */
final class AutoRenewalTest extends TestCase
{
    use RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
        config(['subscriptions.renewal' => 'auto', 'payments.saved_cards' => 'on']);
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
    }

    private function renew(): void
    {
        $this->artisan('subscriptions:renew')->assertSuccessful();
    }

    private function charges(string $reference): int
    {
        return (int) Cache::get('payments.stub.charge_calls.'.$reference, 0);
    }

    public function test_automatic_renewal_needs_the_card_and_the_consent_at_the_start(): void
    {
        $user = $this->client();

        try {
            $this->flow()->subscribe($this->plan(), $user, $user);
            $this->fail('no card, no automatic renewal');
        } catch (SubscriptionException $e) {
            $this->assertSame('SUBSCRIPTION_NEEDS_CARD', $e->errorCode);
        }

        $this->expectException(SubscriptionException::class);
        $this->flow()->subscribe($this->plan(), $user, $user, true, false); // a card without the customer's agreement
    }

    public function test_the_card_of_the_first_payment_is_kept_on_the_subscription(): void
    {
        $subscription = $this->activeSubscription(null, null, true);

        $card = PaymentCard::query()->firstOrFail();
        $this->assertSame($card->id, $subscription->payment_card_id);
        $this->assertNotNull($card->consented_at);
    }

    public function test_the_card_is_charged_when_the_period_ends_once(): void
    {
        $subscription = $this->activeSubscription(null, null, true);

        $this->at('2027-01-16 10:00:01');
        $this->renew();
        $this->renew();

        $subscription->refresh();
        $reference = "subscription:{$subscription->id}:period:2:1";
        $this->assertSame(S::Active, $subscription->status);
        $this->assertSame(2, $subscription->period_number);
        $this->assertSame('2027-02-16 10:00:00', $subscription->current_period_end->toDateTimeString());
        $this->assertSame(1, $this->charges($reference), 'the card is charged once, however often the command runs');
        $payment = Payment::query()->where('reference', $reference)->firstOrFail();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(11500, $payment->amount);
        $this->assertSame(['vat_rate' => '15', 'net_minor' => 10000], $payment->meta['sale']);
        $this->assertSame(2, SubscriptionPeriod::query()->where('subscription_id', $subscription->id)->where('status', 'paid')->count());
    }

    public function test_a_declined_charge_goes_past_due_and_is_retried_on_the_schedule(): void
    {
        $subscription = $this->activeSubscription(null, null, true);
        config(['payments.stub_charge' => 'declined']);

        $this->at('2027-01-16 10:00:01');
        $this->renew();

        $subscription->refresh();
        $this->assertSame(S::PastDue, $subscription->status);
        $this->assertSame(1, $subscription->retry_count);
        $this->assertSame('2027-01-17 10:00:01', $subscription->next_retry_at->toDateTimeString());
        $this->assertTrue($subscription->isEntitled());

        $this->at('2027-01-17 09:00:00');
        $this->renew();
        $this->assertSame(1, $subscription->refresh()->retry_count, 'not before the day');

        $this->at('2027-01-17 10:00:02'); // the second try is declined too: the next one is three days later
        $this->renew();
        $subscription->refresh();
        $this->assertSame(2, $subscription->retry_count);
        $this->assertSame('2027-01-20 10:00:02', $subscription->next_retry_at->toDateTimeString());
        $this->assertSame(1, $this->charges("subscription:{$subscription->id}:period:2:1"));
        $this->assertSame(1, $this->charges("subscription:{$subscription->id}:period:2:2"), 'a failed attempt is a new reference, tried once');

        config(['payments.stub_charge' => 'paid']); // the bank accepts now
        $this->at('2027-01-20 10:00:03');
        $this->renew();

        $subscription->refresh();
        $this->assertSame(S::Active, $subscription->status);
        $this->assertSame(0, $subscription->retry_count);
        $this->assertNull($subscription->next_retry_at);
        $this->assertSame('2027-01-16 10:00:00', $subscription->current_period_start->toDateTimeString());
        $this->assertSame('2027-02-16 10:00:00', $subscription->current_period_end->toDateTimeString());
    }

    public function test_retries_stop_when_the_grace_days_end_and_the_subscription_expires(): void
    {
        $subscription = $this->activeSubscription(null, null, true);
        config(['payments.stub_charge' => 'declined']);

        foreach (['2027-01-16 10:00:01', '2027-01-17 10:00:02', '2027-01-20 10:00:03'] as $time) {
            $this->at($time);
            $this->renew();
        }

        $this->assertSame(3, $subscription->refresh()->retry_count);
        $this->at('2027-01-23 10:00:04');
        $this->renew();

        $this->assertSame(S::Expired, $subscription->refresh()->status);
        $this->assertNull($subscription->next_retry_at);
    }

    public function test_a_charge_in_doubt_is_never_charged_again(): void
    {
        $subscription = $this->activeSubscription(null, null, true);
        config(['payments.stub_charge' => 'timeout']);

        $this->at('2027-01-16 10:00:01');
        $this->renew();
        $this->assertSame(S::Active, $subscription->refresh()->status, 'the answer may still come: not past due yet');

        $this->at('2027-01-18 10:00:00');
        $this->renew();
        $this->assertSame(S::PastDue, $subscription->refresh()->status, 'a day later with no answer it must not stay free');

        $reference = "subscription:{$subscription->id}:period:2:1";
        $payment   = Payment::query()->where('reference', $reference)->firstOrFail();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertTrue($payment->meta['charge_in_doubt']);
        $this->assertSame(1, $this->charges($reference));
        $this->assertSame(1, Payment::query()->where('reference', 'like', "subscription:{$subscription->id}:period:2:%")->count());
    }

    public function test_a_trial_has_no_card_so_the_subscriber_pays_by_hand_when_it_ends(): void
    {
        $user           = $this->client();
        [$subscription] = $this->flow()->subscribe($this->plan(['trial_days' => 7]), $user, $user);

        $this->at('2026-12-23 10:00:01');
        $this->renew();

        $subscription->refresh();
        $this->assertSame(S::PastDue, $subscription->status);
        $this->assertSame(0, Payment::query()->count(), 'nothing is charged without a card');

        $payment = $this->flow()->pay($subscription, true, true); // pays and keeps the card for the next time
        $this->settle($payment);

        $subscription->refresh();
        $this->assertSame(S::Active, $subscription->status);
        $this->assertNotNull($subscription->payment_card_id);
    }

    public function test_an_expired_card_is_not_charged(): void
    {
        $subscription = $this->activeSubscription(null, null, true);
        PaymentCard::query()->update(['exp_year' => 2020, 'exp_month' => 1]);

        $this->at('2027-01-16 10:00:01');
        $this->renew();

        $this->assertSame(S::PastDue, $subscription->refresh()->status);
        $this->assertSame(0, $this->charges("subscription:{$subscription->id}:period:2:1"));
    }
}
