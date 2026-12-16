<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** The HTTP side: the public plan list, the admin plan and subscription API, the paying user's API and who may touch what. */
final class SubscriptionApiTest extends TestCase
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

    private function planBody(array $extra = []): array
    {
        return $extra + ['name_ar' => 'الأساسية', 'name_en' => 'Basic', 'price_minor' => 5000, 'period' => 'monthly', 'trial_days' => 0, 'features' => ['max_staff' => 3, 'priority' => false]];
    }

    public function test_the_public_list_shows_active_plans_in_order(): void
    {
        $this->plan(['name_en' => 'Second', 'sort_order' => 2]);
        $this->plan(['name_en' => 'First', 'sort_order' => 1]);
        $this->plan(['name_en' => 'Old', 'status' => Plan::ARCHIVED]);

        $response = $this->api('GET', '/client/plans', null)->assertOk();

        $this->assertSame(['First', 'Second'], array_column($response->json('data'), 'name_en'));
        $this->assertSame(['minor' => 10000, 'amount' => '100.00'], $response->json('data.0.price'));
        $this->assertArrayNotHasKey('commission_percent', $response->json('data.0'), 'the commission is not a public matter');
    }

    public function test_the_admin_creates_edits_and_archives_a_plan(): void
    {
        $admin = $this->superAdmin();

        $id = $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['commission_percent' => 5]))->assertCreated()->json('data.id');
        $this->assertSame('SAR', Plan::query()->findOrFail($id)->currency);

        $this->api('PUT', "/admin/subscription-plans/{$id}", $admin, ['price_minor' => 7000, 'status' => 'archived'])->assertOk()->assertJsonPath('data.price.minor', 7000)->assertJsonPath('data.status', 'archived');
        $this->api('GET', '/admin/subscription-plans?status=archived', $admin)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', '/client/plans', null)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_plan_validation(): void
    {
        $admin = $this->superAdmin();

        $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['period' => 'days']))->assertStatus(422); // days need period_days
        $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['price_minor' => 0]))->assertStatus(422);
        $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['features' => ['bad key!' => true]]))->assertStatus(422);
        $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['commission_percent' => 101]))->assertStatus(422);
        $this->api('POST', '/admin/subscription-plans', $admin, $this->planBody(['period' => 'days', 'period_days' => 10]))->assertCreated();
    }

    public function test_a_client_cannot_use_the_admin_api(): void
    {
        $this->api('POST', '/admin/subscription-plans', $this->client(), $this->planBody())->assertForbidden();
        $this->api('GET', '/admin/subscriptions', $this->client())->assertForbidden();
        $this->api('GET', '/admin/subscriptions', null)->assertUnauthorized();
    }

    public function test_the_client_subscribes_pays_and_sees_it(): void
    {
        $user = $this->client();
        $plan = $this->plan();

        $created = $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $plan->id])->assertCreated();
        $id      = $created->json('data.subscription.id');
        $created->assertJsonPath('data.subscription.status', 'pending')->assertJsonPath('data.payment.amount', 11500);

        $this->settle(Payment::query()->firstOrFail());

        $this->api('GET', "/client/subscriptions/{$id}", $user)->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.entitled', true);
        $this->api('GET', '/client/subscriptions', $user)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_client_cancels_resumes_and_changes_plan(): void
    {
        $user         = $this->client();
        $subscription = $this->activeSubscription($user);
        $other        = $this->plan(['name_en' => 'Other', 'price_minor' => 30000]);

        $this->api('POST', "/client/subscriptions/{$subscription->id}/change-plan", $user, ['plan_id' => $other->id])->assertOk()->assertJsonPath('data.next_plan_id', $other->id);
        $this->api('POST', "/client/subscriptions/{$subscription->id}/cancel", $user)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->api('POST', "/client/subscriptions/{$subscription->id}/change-plan", $user, ['plan_id' => $other->id])->assertStatus(409);
        $this->api('POST', "/client/subscriptions/{$subscription->id}/resume", $user)->assertOk()->assertJsonPath('data.status', 'active');
        $this->api('POST', "/client/subscriptions/{$subscription->id}/resume", $user)->assertStatus(409);
        $this->api('POST', "/client/subscriptions/{$subscription->id}/pay", $user)->assertCreated()->assertJsonPath('data.payment.amount', 11500); // cancelling dropped the waiting plan change
    }

    public function test_a_second_subscription_is_a_409_and_an_archived_plan_a_422(): void
    {
        $user = $this->client();
        $plan = $this->plan();

        $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $plan->id])->assertCreated();
        $this->api('POST', '/client/subscriptions', $user, ['plan_id' => $plan->id])->assertStatus(409)->assertJsonPath('data.error_code', 'SUBSCRIPTION_ALREADY_EXISTS');

        $archived = $this->plan(['status' => Plan::ARCHIVED]);
        $this->api('POST', '/client/subscriptions', $this->client(), ['plan_id' => $archived->id])->assertStatus(422);
    }

    public function test_nobody_reads_or_changes_another_users_subscription(): void
    {
        $subscription = $this->activeSubscription();
        $stranger     = $this->client();

        $this->api('GET', "/client/subscriptions/{$subscription->id}", $stranger)->assertNotFound();
        $this->api('POST', "/client/subscriptions/{$subscription->id}/cancel", $stranger)->assertNotFound();
        $this->api('POST', "/client/subscriptions/{$subscription->id}/pay", $stranger)->assertNotFound();
        $this->api('GET', '/client/subscriptions', $stranger)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_provider_subscriber_is_refused_when_only_users_subscribe(): void
    {
        $this->api('POST', '/client/subscriptions', $this->client(), ['plan_id' => $this->plan()->id, 'subscriber' => 'provider', 'provider_id' => 1])->assertForbidden();
    }

    public function test_the_admin_lists_filters_shows_and_cancels(): void
    {
        $admin = $this->superAdmin();
        $one   = $this->activeSubscription();
        $this->activeSubscription();

        $this->api('GET', '/admin/subscriptions', $admin)->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->api('GET', '/admin/subscriptions?subscriber_id='.$one->subscriber_id.'&subscriber_type=user&status=active', $admin)->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->api('GET', "/admin/subscriptions/{$one->id}", $admin)->assertOk()->assertJsonPath('data.payer_id', $one->payer_id);
        $this->api('POST', "/admin/subscriptions/{$one->id}/cancel", $admin)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('cancelled', Subscription::query()->findOrFail($one->id)->status->value);
    }
}
