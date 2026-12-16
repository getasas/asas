<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use App\Notifications\GeneralNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Exceptions\CardNotAllowed;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Modules\Subscriptions\Enums\SubscriptionStatus as S;
use Modules\Subscriptions\Events\SubscriptionCancelled;
use Modules\Subscriptions\Events\SubscriptionExpired;
use Modules\Subscriptions\Events\SubscriptionPastDue;
use Modules\Subscriptions\Events\SubscriptionRenewed;
use Modules\Subscriptions\Events\SubscriptionStarted;
use Modules\Subscriptions\Exceptions\SubscriptionException;
use Modules\Subscriptions\Exceptions\SubscriptionsMisconfigured;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Modules\Subscriptions\Services\SubscriptionPayments;
use Modules\Subscriptions\Subscriptions;
use Modules\Subscriptions\SubscriptionsServiceProvider;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** Subscribe, pay, trial, the status machine, manual renewal, grace, cancel and resume, plan change, features. Stub gateway only. */
final class SubscriptionFlowTest extends TestCase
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

    private function at(string $time): void
    {
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
    }

    private function renew(): void
    {
        $this->artisan('subscriptions:renew')->assertSuccessful();
    }

    public function test_a_first_payment_that_cannot_be_created_leaves_no_subscription_no_event_and_the_customer_can_retry(): void
    {
        Event::fake([SubscriptionExpired::class, SubscriptionStarted::class]);
        $user = $this->client();
        $plan = $this->plan();

        config(['payments.saved_cards' => 'off']); // a saved card is asked for but the project does not allow it: payments refuses

        try {
            $this->flow()->subscribe($plan, $user, $user, true, true);
            $this->fail('payments should have refused');
        } catch (CardNotAllowed) {
        }

        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, SubscriptionPeriod::query()->count());
        $this->assertSame(0, Payment::query()->count());
        Event::assertNotDispatched(SubscriptionExpired::class);

        [$subscription, $payment] = $this->flow()->subscribe($plan, $user, $user); // the same subscriber is not blocked
        $this->assertSame(S::Pending, $subscription->status);
        $this->assertNotNull($payment);
    }

    public function test_a_payment_create_that_throws_also_rolls_the_subscription_back(): void
    {
        // Payments throws only for a create that never began (it removes its row). A gateway that does not answer is kept
        // in doubt and returned instead: the subscription stays pending (SubscriptionLatePaymentTest).
        Event::fake([SubscriptionExpired::class]);
        $user = $this->client();

        $this->mock(PaymentService::class)->shouldReceive('create')->andThrow(new GatewayError('stub', 'HTTP 422 refused by the stub', 422));
        app()->forgetInstance(SubscriptionPayments::class);
        app()->forgetInstance(SubscriptionFlow::class);

        $this->expectException(GatewayError::class);

        try {
            $this->flow()->subscribe($this->plan(), $user, $user);
        } finally {
            $this->assertSame(0, Subscription::query()->count());
            $this->assertSame(0, SubscriptionPeriod::query()->count());
            Event::assertNotDispatched(SubscriptionExpired::class);
        }
    }

    public function test_subscribing_makes_a_pending_subscription_and_a_payment_with_vat_per_line(): void
    {
        Event::fake([SubscriptionStarted::class]);
        $user = $this->client();

        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);

        $this->assertSame(S::Pending, $subscription->status);
        $this->assertSame(11500, $payment->amount); // 100.00 before VAT plus 15.00 VAT
        $this->assertSame(['vat_rate' => '15', 'net_minor' => 10000], $payment->meta['sale']);
        $this->assertSame("subscription:{$subscription->id}:period:1:1", $payment->reference);
        $this->assertSame($user->id, $payment->user_id);
        $this->assertFalse($subscription->isEntitled(), 'nothing is given before the first payment');
        Event::assertNotDispatched(SubscriptionStarted::class);
    }

    public function test_a_project_with_split_payments_on_still_sells_a_period_as_all_the_platforms(): void
    {
        config(['payments.split' => 'on']);
        $user = $this->client();

        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);

        $this->assertSame(11500, $payment->amount);
        $this->assertFalse($payment->splits()->exists(), 'an empty split: the whole payment is the platform\'s');

        $this->settle($payment);
        $this->flow()->periodPaid($payment->refresh());

        $this->assertSame(S::Active, $subscription->refresh()->status);
    }

    public function test_the_first_payment_makes_it_active_for_one_period_and_fires_started_once(): void
    {
        Event::fake([SubscriptionStarted::class, SubscriptionRenewed::class]);
        $user                     = $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);

        $this->settle($payment);
        $this->flow()->periodPaid($payment->refresh()); // a repeated event changes nothing

        $subscription->refresh();
        $this->assertSame(S::Active, $subscription->status);
        $this->assertSame(1, $subscription->period_number);
        $this->assertSame('2026-12-16 10:00:00', $subscription->current_period_start->toDateTimeString());
        $this->assertSame('2027-01-16 10:00:00', $subscription->current_period_end->toDateTimeString());
        $this->assertTrue($subscription->isEntitled());
        $this->assertSame(1, SubscriptionPeriod::query()->where('status', 'paid')->count());
        Event::assertDispatchedTimes(SubscriptionStarted::class, 1);
        Event::assertNotDispatched(SubscriptionRenewed::class);
    }

    public function test_a_failed_first_payment_leaves_nothing_held(): void
    {
        Event::fake([SubscriptionExpired::class]);
        $user                     = $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);

        $this->failPayment($payment);

        $this->assertSame(S::Expired, $subscription->refresh()->status);
        Event::assertDispatched(SubscriptionExpired::class);

        // and the same person can try again
        [$again] = $this->flow()->subscribe($this->plan(), $user, $user);
        $this->assertSame(S::Pending, $again->status);
    }

    public function test_an_unpaid_first_payment_expires_after_the_hold_and_a_late_payment_is_refunded(): void
    {
        $user                     = $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(), $user, $user);

        $this->at('2026-12-16 11:01:00');
        $this->renew();
        $this->assertSame(S::Expired, $subscription->refresh()->status);

        $this->settle($payment); // the customer paid at the gateway after all

        $this->assertSame(S::Expired, $subscription->refresh()->status, 'an expired subscription is never revived by money');
        $this->assertSame(SubscriptionPeriod::REFUNDED, SubscriptionPeriod::query()->firstOrFail()->status);
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
    }

    public function test_one_subscriber_has_one_live_subscription(): void
    {
        $user = $this->client();
        $this->flow()->subscribe($this->plan(), $user, $user);

        $this->expectException(SubscriptionException::class);
        $this->flow()->subscribe($this->plan(), $user, $user);
    }

    public function test_an_archived_plan_cannot_be_bought(): void
    {
        $user = $this->client();

        $this->expectException(SubscriptionException::class);
        $this->flow()->subscribe($this->plan(['status' => Plan::ARCHIVED]), $user, $user);
    }

    public function test_a_trial_needs_no_payment_and_is_given_once(): void
    {
        Event::fake([SubscriptionStarted::class]);
        $user = $this->client();
        $plan = $this->plan(['trial_days' => 14]);

        [$subscription, $payment] = $this->flow()->subscribe($plan, $user, $user);

        $this->assertNull($payment);
        $this->assertSame(S::Trialing, $subscription->status);
        $this->assertSame('2026-12-30 10:00:00', $subscription->current_period_end->toDateTimeString());
        $this->assertTrue($subscription->isEntitled());
        Event::assertDispatched(SubscriptionStarted::class);

        $this->flow()->cancel($subscription);
        $this->at('2026-12-31 10:00:00');
        $this->renew();
        $this->assertSame(S::Expired, $subscription->refresh()->status);

        [$second, $pay] = $this->flow()->subscribe($plan, $user, $user);
        $this->assertSame(S::Pending, $second->status, 'the trial is once per subscriber');
        $this->assertNotNull($pay);
    }

    public function test_trial_per_plan_gives_a_trial_on_another_plan(): void
    {
        config(['subscriptions.trial' => 'per-plan']);
        $user = $this->client();
        $a    = $this->plan(['trial_days' => 7]);
        $b    = $this->plan(['trial_days' => 7, 'name_en' => 'Other']);

        [$first] = $this->flow()->subscribe($a, $user, $user);
        $this->flow()->cancel($first);
        $this->at('2026-12-24 10:00:00');
        $this->renew();

        [$second] = $this->flow()->subscribe($b, $user, $user);
        $this->assertSame(S::Trialing, $second->status);
    }

    public function test_trial_off_ignores_the_plans_trial_days(): void
    {
        config(['subscriptions.trial' => 'off']);
        $user = $this->client();

        [$subscription] = $this->flow()->subscribe($this->plan(['trial_days' => 14]), $user, $user);

        $this->assertSame(S::Pending, $subscription->status);
    }

    public function test_the_first_payment_after_a_trial_starts_when_the_trial_ends(): void
    {
        $user           = $this->client();
        [$subscription] = $this->flow()->subscribe($this->plan(['trial_days' => 14]), $user, $user);

        $this->at('2026-12-28 10:00:00');
        $payment = $this->flow()->pay($subscription);
        $this->settle($payment);

        $subscription->refresh();
        $this->assertSame(S::Active, $subscription->status);
        $this->assertSame('2026-12-30 10:00:00', $subscription->current_period_start->toDateTimeString(), 'the trial days are not lost by paying early');
        $this->assertSame('2027-01-30 10:00:00', $subscription->current_period_end->toDateTimeString());
    }

    public function test_the_status_machine_refuses_what_it_does_not_list(): void
    {
        $this->assertTrue(S::Active->canMoveTo(S::PastDue));
        $this->assertFalse(S::Expired->canMoveTo(S::Active));
        $this->assertFalse(S::Pending->canMoveTo(S::Cancelled));

        $subscription = $this->activeSubscription();
        $this->flow()->cancel($subscription);
        $this->at('2027-01-17 10:00:00');
        $this->renew();

        try {
            $this->flow()->cancel($subscription->refresh());
            $this->fail('an expired subscription cannot be cancelled');
        } catch (SubscriptionException $e) {
            $this->assertSame('SUBSCRIPTION_ILLEGAL_TRANSITION', $e->errorCode);
            $this->assertSame(409, $e->httpStatus);
        }
    }

    public function test_cancel_runs_to_the_period_end_then_expires_and_resume_works_until_then(): void
    {
        Event::fake([SubscriptionCancelled::class, SubscriptionExpired::class]);
        $subscription = $this->activeSubscription();

        $this->flow()->cancel($subscription);
        $this->flow()->cancel($subscription->refresh()); // again: nothing happens, nothing fires twice

        $subscription->refresh();
        $this->assertSame(S::Cancelled, $subscription->status);
        $this->assertTrue($subscription->isEntitled());
        Event::assertDispatchedTimes(SubscriptionCancelled::class, 1);

        $this->flow()->resume($subscription);
        $this->assertSame(S::Active, $subscription->refresh()->status);
        $this->assertFalse($subscription->cancel_at_period_end);

        $this->flow()->cancel($subscription);
        $this->at('2027-01-10 10:00:00');
        $this->renew();
        $this->assertSame(S::Cancelled, $subscription->refresh()->status, 'still inside the paid period');

        $this->at('2027-01-16 10:00:01');
        $this->renew();
        $this->renew();
        $this->assertSame(S::Expired, $subscription->refresh()->status);
        $this->assertFalse($subscription->isEntitled());
        Event::assertDispatchedTimes(SubscriptionExpired::class, 1);

        $this->expectException(SubscriptionException::class);
        $this->flow()->resume($subscription);
    }

    public function test_an_unpaid_period_goes_past_due_then_expires_after_the_grace_days(): void
    {
        Event::fake([SubscriptionPastDue::class, SubscriptionExpired::class]);
        $subscription = $this->activeSubscription();

        $this->at('2027-01-16 10:00:01');
        $this->renew();
        $this->renew();

        $subscription->refresh();
        $this->assertSame(S::PastDue, $subscription->status);
        $this->assertTrue($subscription->isEntitled(), 'the grace days keep the plan');
        Event::assertDispatchedTimes(SubscriptionPastDue::class, 1);

        $this->at('2027-01-23 10:00:00');
        $this->renew();
        $this->assertSame(S::PastDue, $subscription->refresh()->status, 'seven days from the moment it became past due, not before');

        $this->at('2027-01-23 10:00:02');
        $this->renew();
        $this->assertSame(S::Expired, $subscription->refresh()->status);
        Event::assertDispatched(SubscriptionExpired::class);
    }

    public function test_paying_in_the_grace_days_renews_from_the_old_end(): void
    {
        Event::fake([SubscriptionRenewed::class]);
        $subscription = $this->activeSubscription();

        $this->at('2027-01-17 10:00:00');
        $this->renew();
        $payment = $this->flow()->pay($subscription->refresh());
        $this->assertSame("subscription:{$subscription->id}:period:2:1", $payment->reference);
        $this->settle($payment);

        $subscription->refresh();
        $this->assertSame(S::Active, $subscription->status);
        $this->assertSame(2, $subscription->period_number);
        $this->assertSame('2027-01-16 10:00:00', $subscription->current_period_start->toDateTimeString());
        $this->assertSame('2027-02-16 10:00:00', $subscription->current_period_end->toDateTimeString());
        $this->assertNull($subscription->past_due_at);
        Event::assertDispatchedTimes(SubscriptionRenewed::class, 1);
    }

    public function test_paying_the_same_period_twice_gives_the_same_payment_and_one_period(): void
    {
        $subscription = $this->activeSubscription();

        $a = $this->flow()->pay($subscription);
        $b = $this->flow()->pay($subscription);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(2, SubscriptionPeriod::query()->where('subscription_id', $subscription->id)->count());
    }

    public function test_a_failed_attempt_makes_the_next_one_a_new_reference(): void
    {
        $subscription = $this->activeSubscription();
        $first        = $this->flow()->pay($subscription);
        $this->failPayment($first);

        $second = $this->flow()->pay($subscription);

        $this->assertNotSame($first->reference, $second->reference);
        $this->assertSame("subscription:{$subscription->id}:period:2:2", $second->reference);
        $this->assertSame(S::Active, $subscription->refresh()->status, 'a failed early payment does not hurt a running period');
    }

    public function test_a_plan_change_applies_at_the_next_renewal_at_the_new_price(): void
    {
        $subscription = $this->activeSubscription();
        $bigger       = $this->plan(['price_minor' => 20000, 'name_en' => 'Bigger', 'features' => ['max_staff' => 20]]);

        $this->flow()->changePlan($subscription, $bigger);

        $subscription->refresh();
        $this->assertSame($bigger->id, $subscription->next_plan_id);
        $this->assertSame(10000, $subscription->price_minor, 'nothing changes now');
        $this->assertSame(5, Subscriptions::limit($subscription->subscriber, 'max_staff'));

        $payment = $this->flow()->pay($subscription);
        $this->assertSame(23000, $payment->amount); // 200.00 plus 15% VAT
        $this->settle($payment);

        $subscription->refresh();
        $this->assertSame($bigger->id, $subscription->plan_id);
        $this->assertNull($subscription->next_plan_id);
        $this->assertSame(20, Subscriptions::limit($subscription->subscriber, 'max_staff'));
    }

    public function test_choosing_the_current_plan_again_cancels_a_waiting_change(): void
    {
        $subscription = $this->activeSubscription();
        $other        = $this->plan(['name_en' => 'Other']);

        $this->flow()->changePlan($subscription, $other);
        $this->flow()->changePlan($subscription->refresh(), $subscription->plan);

        $this->assertNull($subscription->refresh()->next_plan_id);
    }

    public function test_editing_a_plan_never_changes_a_running_subscription(): void
    {
        $plan         = $this->plan();
        $subscription = $this->activeSubscription(null, $plan);

        $plan->forceFill(['price_minor' => 99900, 'features' => ['max_staff' => 1]])->save();
        $payment = $this->flow()->pay($subscription->refresh());

        $this->assertSame(11500, $payment->amount);
        $this->assertSame(5, Subscriptions::limit($subscription->subscriber, 'max_staff'));
    }

    public function test_plan_features_are_read_with_allows_and_limit(): void
    {
        $user         = $this->client();
        $subscription = $this->activeSubscription($user);

        $this->assertTrue(Subscriptions::allows($user, 'priority'));
        $this->assertFalse(Subscriptions::allows($user, 'no_such_feature'));
        $this->assertSame(5, Subscriptions::limit($user, 'max_staff'));
        $this->assertNull(Subscriptions::limit($user, 'no_such_limit'));

        $this->at('2027-01-16 10:00:01');
        $this->flow()->cancel($subscription);
        $this->renew();
        $this->assertFalse(Subscriptions::allows($user, 'priority'), 'an ended subscription gives nothing');
    }

    public function test_periods_by_days_and_by_year(): void
    {
        $user   = $this->client();
        [$days] = $this->flow()->subscribe($this->plan(['period' => Plan::DAYS, 'period_days' => 10]), $user, $user);
        $this->settle(Payment::query()->firstOrFail());
        $this->assertSame('2026-12-26 10:00:00', $days->refresh()->current_period_end->toDateTimeString());

        $other        = $this->client();
        [$year, $pay] = $this->flow()->subscribe($this->plan(['period' => Plan::YEARLY, 'name_en' => 'Y']), $other, $other);
        $this->settle($pay);
        $this->assertSame('2027-12-16 10:00:00', $year->refresh()->current_period_end->toDateTimeString());
    }

    public function test_the_reminder_is_sent_once_per_step_and_period(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('needs the notifications module');
        }

        $user         = $this->client();
        $subscription = $this->activeSubscription($user);

        $this->at('2027-01-09 12:00:00'); // 6.9 days left: the 7-day step
        $this->artisan('subscriptions:remind')->expectsOutput('Reminders sent: 1.');
        $this->artisan('subscriptions:remind')->expectsOutput('Reminders sent: 0.');

        $this->at('2027-01-15 12:00:00'); // under a day: the 1-day step
        $this->artisan('subscriptions:remind')->expectsOutput('Reminders sent: 1.');
        $this->artisan('subscriptions:remind')->expectsOutput('Reminders sent: 0.');

        $this->assertSame(3, $user->notifications()->count()); // the started notice and the two reminders
        $this->assertSame(1, $subscription->refresh()->reminded_days);
    }

    public function test_the_provider_refuses_to_boot_with_automatic_renewal_and_no_saved_cards(): void
    {
        config(['subscriptions.renewal' => 'auto', 'payments.saved_cards' => 'off']);

        $this->expectException(SubscriptionsMisconfigured::class);
        (new SubscriptionsServiceProvider($this->app))->boot();
    }
}
