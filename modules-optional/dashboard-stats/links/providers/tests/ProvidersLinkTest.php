<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\DashboardStats\Testing\StatsHelpers;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Platform;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

/** Providers: the admin counts, and the provider API: its own numbers only, staff see counts and never money. */
final class ProvidersLinkTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase, StatsHelpers {
        StatsHelpers::bootStats as private bootStatsOnly;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootStatsOnly();
    }

    protected function tearDown(): void
    {
        $this->tearDownStats();
        parent::tearDown();
    }

    private function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    /** Earnings of 100.00 posted on the 11th, and a 30.00 debt, to whoever holds this provider's ledger accounts. */
    private function earn(Provider $provider): void
    {
        $owners = app(ProviderMoneySeam::class)->ledgerOwners($provider);

        if ($owners === []) {
            $this->markTestSkipped('This provider has no ledger owner yet (payments destination rows); the test needs one.');
        }

        $platform = new Platform;
        Carbon::setTestNow('2026-12-11 10:00:00');
        app(Ledger::class)->post('t:earn:'.$provider->id, 'payment.paid_split', [Line::debit($platform, AccountType::RECEIVABLE, $this->sar(10000)), Line::credit($owners[0], AccountType::EARNINGS, $this->sar(10000))]);
        app(Ledger::class)->post('t:owe:'.$provider->id, 'payment.refund_split', [Line::debit($owners[0], AccountType::PROVIDER_OWES, $this->sar(3000)), Line::credit($platform, AccountType::REFUNDS, $this->sar(3000))]);
        Carbon::setTestNow('2026-12-14 06:00:00');
    }

    public function test_the_admin_sees_active_pending_and_new_providers(): void
    {
        $this->activeProvider();
        $this->activeProvider();
        Provider::query()->forceCreate(['name_ar' => 'ا', 'name_en' => 'P', 'status' => Provider::PENDING]);

        $metrics = collect($this->statsApi('GET', '/admin/stats?from=2026-12-14&to=2026-12-14', $this->statsSuperAdmin())->assertOk()->json('data.metrics'))->keyBy('key');

        $this->assertSame(2, $metrics['providers.active']['value']);
        $this->assertSame(1, $metrics['providers.pending']['value']);
        $this->assertSame(3, $metrics['providers.new']['value']);
        $this->assertArrayNotHasKey('providers.earned', $metrics->all()); // provider metrics are not in the admin response
    }

    public function test_the_routes_use_provider_can_and_never_rbac_auto(): void
    {
        foreach (['provider.stats.index' => 'provider.can:work.stats', 'provider.stats.money' => 'provider.can:earnings.view'] as $name => $middleware) {
            $route = app('router')->getRoutes()->getByName($name);

            $this->assertNotNull($route, $name);
            $this->assertContains($middleware, $route->gatherMiddleware());
            $this->assertNotContains('rbac.auto', $route->gatherMiddleware());
        }
    }

    public function test_the_owner_and_manager_see_the_provider_money_and_staff_do_not(): void
    {
        $manager  = $this->client();
        $staff    = $this->client();
        $provider = $this->activeProvider(null, [ProviderMember::MANAGER => $manager, ProviderMember::STAFF => $staff]);
        $owner    = $provider->members()->where('role', ProviderMember::OWNER)->firstOrFail()->user_id;
        $this->earn($provider);

        foreach ([$owner => 'owner', $manager->id => 'manager'] as $userId => $role) {
            $as      = User::findOrFail($userId);
            $metrics = collect($this->statsApi('GET', "/provider/{$provider->id}/stats/money?from=2026-12-10&to=2026-12-12&series=1", $as)->assertOk()->json('data.metrics'))->keyBy('key');

            $this->assertSame(10000, $metrics['providers.earned']['value']['minor'], $role);
            $this->assertSame(10000, $metrics['providers.earnings_balance']['value']['minor'], $role);
            $this->assertSame(3000, $metrics['providers.owes_balance']['value']['minor'], $role);
            $this->assertSame(7000, $metrics['providers.net_balance']['value']['minor'], $role);
            $this->assertSame(['at' => '2026-12-11', 'value' => ['minor' => 10000, 'amount' => '100.00']], $metrics['providers.earned']['series'][1], $role);
        }

        $this->statsApi('GET', "/provider/{$provider->id}/stats/money", $staff)->assertForbidden();
        $this->statsApi('GET', "/provider/{$provider->id}/stats", $staff)->assertOk(); // counts only
    }

    public function test_another_providers_member_cannot_read_these_numbers(): void
    {
        $mine  = $this->activeProvider($owner = $this->client());
        $other = $this->activeProvider();
        $this->earn($other);

        $this->statsApi('GET', "/provider/{$other->id}/stats", $owner)->assertNotFound();
        $this->statsApi('GET', "/provider/{$other->id}/stats/money", $owner)->assertNotFound();
        $this->statsApi('GET', "/provider/{$mine->id}/stats/money", $owner)->assertOk();
        $this->statsApi('GET', "/provider/{$mine->id}/stats", null)->assertUnauthorized();
    }

    public function test_a_provider_sees_only_its_own_money(): void
    {
        $a = $this->activeProvider($ownerA = $this->client());
        $b = $this->activeProvider();
        $this->earn($a);
        $this->earn($b);

        $money = collect($this->statsApi('GET', "/provider/{$a->id}/stats/money?from=2026-12-10&to=2026-12-12", $ownerA)->assertOk()->json('data.metrics'))->keyBy('key');

        $this->assertSame(10000, $money['providers.earned']['value']['minor']); // not 20000
    }

    public function test_the_provider_response_holds_no_admin_metric(): void
    {
        $provider = $this->activeProvider($owner = $this->client());

        $keys = collect($this->statsApi('GET', "/provider/{$provider->id}/stats/money", $owner)->assertOk()->json('data.metrics'))->pluck('key');

        $this->assertEmpty($keys->filter(fn (string $key) => str_starts_with($key, 'ledger.') || $key === 'providers.active'));
    }
}
