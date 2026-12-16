<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Links\PlanCommission;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** subscriptions + bookings link: the commission of an online booking is the provider's plan percent, else the bookings rate. */
final class PlanCommissionLinkTest extends TestCase
{
    use RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
        config(['subscriptions.subscribers' => 'providers', 'bookings.commission_percent' => '10']);
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    /** @return array{0: Provider, 1: User} */
    private function provider(): array
    {
        $owner    = $this->client();
        $provider = Provider::query()->forceCreate(['name_ar' => 'مزود', 'name_en' => 'Provider', 'status' => Provider::ACTIVE, 'approved_at' => now()]);
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $owner->id, 'role' => ProviderMember::OWNER]);

        return [$provider, $owner];
    }

    private function commission(Provider $provider): int
    {
        return app(BookingCommission::class)->platformPart($provider, Money::ofMinor(20000, 'SAR'), Money::ofMinor(23000, 'SAR'))->minor;
    }

    public function test_the_link_binds_the_plan_commission(): void
    {
        $this->assertInstanceOf(PlanCommission::class, app(BookingCommission::class));
    }

    public function test_a_provider_without_a_subscription_pays_the_bookings_rate(): void
    {
        [$provider] = $this->provider();

        $this->assertSame(2000, $this->commission($provider)); // 10% of 200.00
    }

    public function test_an_active_plan_with_a_percent_replaces_the_bookings_rate(): void
    {
        [$provider, $owner]       = $this->provider();
        [$subscription, $payment] = $this->flow()->subscribe($this->plan(['commission_percent' => '4.5']), $provider, $owner);

        $this->assertSame(2000, $this->commission($provider), 'nothing is paid yet: no discount yet');

        $this->settle($payment);

        $this->assertSame(900, $this->commission($provider)); // 4.5% of 200.00
        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
    }

    public function test_a_plan_without_a_percent_keeps_the_bookings_rate(): void
    {
        [$provider, $owner] = $this->provider();
        [, $payment]        = $this->flow()->subscribe($this->plan(['commission_percent' => null]), $provider, $owner);
        $this->settle($payment);

        $this->assertSame(2000, $this->commission($provider));
    }

    public function test_the_percent_applies_during_the_trial_and_a_cancelled_period_but_not_past_due(): void
    {
        [$provider, $owner] = $this->provider();
        [$subscription]     = $this->flow()->subscribe($this->plan(['commission_percent' => '2', 'trial_days' => 7]), $provider, $owner);

        $this->assertSame(400, $this->commission($provider), 'during the trial');

        $this->flow()->cancel($subscription);
        $this->assertSame(400, $this->commission($provider), 'a cancelled subscription keeps its rate to the end of what it paid');

        $this->flow()->resume($subscription->refresh());
        Subscription::query()->whereKey($subscription->id)->update(['status' => SubscriptionStatus::PastDue->value]);
        $this->assertSame(2000, $this->commission($provider), 'past due: the bookings rate again');
    }

    public function test_the_percent_is_taken_from_the_snapshot_not_from_the_plan_row(): void
    {
        [$provider, $owner] = $this->provider();
        $plan               = $this->plan(['commission_percent' => '3']);
        [, $payment]        = $this->flow()->subscribe($plan, $provider, $owner);
        $this->settle($payment);

        $plan->forceFill(['commission_percent' => '0'])->save();

        $this->assertSame(600, $this->commission($provider));
    }
}
