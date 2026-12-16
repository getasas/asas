<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Support\NoPeriodCode;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** The code seam without a module behind it: a code is refused, never ignored, and paying without one is as before. */
final class PeriodCodeSeamTest extends TestCase
{
    use RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
        // A project with a module that takes codes binds its own: the default is what is tested here.
        $this->app->bind(PeriodCode::class, NoPeriodCode::class);
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    public function test_subscribing_with_a_code_is_refused_and_nothing_is_saved(): void
    {
        $plan = $this->plan();

        $this->api('POST', '/client/subscriptions', $this->client(), ['plan_id' => $plan->id, 'coupon_code' => 'SAVE10'])
            ->assertStatus(422)->assertJsonPath('data.error_code', 'SUBSCRIPTION_CODE_NOT_ACCEPTED')->assertJsonPath('message', 'Discount codes are not accepted.');

        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_paying_with_a_code_is_refused(): void
    {
        $user         = $this->client();
        $subscription = $this->activeSubscription($user);
        $periods      = SubscriptionPeriod::query()->count();

        $this->api('POST', "/client/subscriptions/{$subscription->id}/pay", $user, ['coupon_code' => 'SAVE10'])
            ->assertStatus(422)->assertJsonPath('data.error_code', 'SUBSCRIPTION_CODE_NOT_ACCEPTED');

        $this->assertSame($periods, SubscriptionPeriod::query()->count());
    }

    public function test_without_a_code_nothing_changes(): void
    {
        $plan = $this->plan();

        $this->api('POST', '/client/subscriptions', $this->client(), ['plan_id' => $plan->id, 'coupon_code' => ''])->assertCreated();

        $period = SubscriptionPeriod::query()->firstOrFail();
        $this->assertSame([10000, 1500, 11500], [(int) $period->net_minor, (int) $period->vat_minor, (int) $period->total_minor]);
    }
}
