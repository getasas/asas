<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\Testing\StatsHelpers;
use RuntimeException;
use Tests\TestCase;

/**
 * The admin API over test-only metrics (keys start with `t.`; the real metrics of installed links are ignored here,
 * the links have their own tests): permissions, shape, series, validation, a broken metric, the cache.
 */
final class StatsApiTest extends TestCase
{
    use RefreshDatabase, StatsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootStats();
    }

    protected function tearDown(): void
    {
        $this->tearDownStats();
        parent::tearDown();
    }

    /** The test-only metrics of a response, by key. @return array<string, array<string, mixed>> */
    private function mine($response): array
    {
        $out = [];

        foreach ($response->json('data.metrics') as $metric) {
            if (str_starts_with($metric['key'], 't.')) {
                $out[$metric['key']] = $metric;
            }
        }

        return $out;
    }

    public function test_the_routes_are_named_and_under_rbac_auto(): void
    {
        foreach (['admin.stats.index', 'admin.stats.money'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);

            $this->assertNotNull($route, $name);
            $this->assertContains('rbac.auto', $route->gatherMiddleware());
        }
    }

    public function test_only_the_permission_holder_sees_the_numbers_and_money_is_its_own_permission(): void
    {
        $this->addMetric('t.count', Metric::ADMIN, Metric::COUNT, fn () => 4);
        $this->addMetric('t.money', Metric::ADMIN, Metric::MONEY, fn () => 12345);

        $this->statsApi('GET', '/admin/stats', null)->assertUnauthorized();

        $counts = $this->statsStaff(['admin.stats.index']);
        $money  = $this->statsStaff(['admin.stats.money']);

        $this->assertSame(4, $this->mine($this->statsApi('GET', '/admin/stats', $counts)->assertOk())['t.count']['value']);
        $this->statsApi('GET', '/admin/stats/money', $counts)->assertForbidden();
        $this->statsApi('GET', '/admin/stats', $money)->assertForbidden();
        $this->assertSame(['minor' => 12345, 'amount' => '123.45'], $this->mine($this->statsApi('GET', '/admin/stats/money', $money)->assertOk())['t.money']['value']);
    }

    public function test_money_never_appears_on_the_counts_route_and_counts_never_on_the_money_route(): void
    {
        $this->addMetric('t.count', Metric::ADMIN, Metric::COUNT, fn () => 1);
        $this->addMetric('t.money', Metric::ADMIN, Metric::MONEY, fn () => 1);
        $this->addMetric('t.provider', Metric::PROVIDER, Metric::COUNT, fn () => 1);

        $admin = $this->statsSuperAdmin();

        $this->assertSame(['t.count'], array_keys($this->mine($this->statsApi('GET', '/admin/stats', $admin)->assertOk())));
        $this->assertSame(['t.money'], array_keys($this->mine($this->statsApi('GET', '/admin/stats/money', $admin)->assertOk())));
    }

    public function test_the_default_period_is_the_last_30_days_in_the_project_timezone(): void
    {
        $data = $this->statsApi('GET', '/admin/stats', $this->statsSuperAdmin())->assertOk()->json('data');

        $this->assertSame('2026-11-15', $data['from']);
        $this->assertSame('2026-12-14', $data['to']);
        $this->assertSame('day', $data['group']);
        $this->assertSame('Asia/Riyadh', $data['timezone']);
    }

    public function test_a_series_is_built_from_rows_by_local_day_and_zero_filled(): void
    {
        $this->addMetric('t.events', Metric::ADMIN, Metric::COUNT, fn () => 3, fn () => [['2026-12-10 20:59:59', 1], ['2026-12-10 21:00:00', 1], ['2026-12-12 05:00:00', 1]]);

        $metric = $this->mine($this->statsApi('GET', '/admin/stats?from=2026-12-10&to=2026-12-12&series=1', $this->statsSuperAdmin())->assertOk())['t.events'];

        $this->assertSame([['at' => '2026-12-10', 'value' => 1], ['at' => '2026-12-11', 'value' => 1], ['at' => '2026-12-12', 'value' => 1]], $metric['series']);
    }

    public function test_a_month_series_groups_by_local_month(): void
    {
        $this->addMetric('t.events', Metric::ADMIN, Metric::COUNT, fn () => 3, fn () => [['2026-11-30 20:59:59', 1], ['2026-11-30 21:00:00', 2]]);

        $metric = $this->mine($this->statsApi('GET', '/admin/stats?from=2026-11-01&to=2026-12-31&group=month&series=1', $this->statsSuperAdmin())->assertOk())['t.events'];

        $this->assertSame([['at' => '2026-11', 'value' => 1], ['at' => '2026-12', 'value' => 2]], $metric['series']);
    }

    public function test_without_series_the_rows_are_not_read(): void
    {
        $this->addMetric('t.events', Metric::ADMIN, Metric::COUNT, fn () => 3, fn () => throw new RuntimeException('rows must not run'));

        $metric = $this->mine($this->statsApi('GET', '/admin/stats', $this->statsSuperAdmin())->assertOk())['t.events'];

        $this->assertSame(3, $metric['value']);
        $this->assertArrayNotHasKey('series', $metric);
    }

    public function test_a_money_series_carries_minor_units_and_amounts(): void
    {
        $this->addMetric('t.money', Metric::ADMIN, Metric::MONEY, fn () => 250, fn () => [['2026-12-11 10:00:00', 250]]);

        $metric = $this->mine($this->statsApi('GET', '/admin/stats/money?from=2026-12-11&to=2026-12-11&series=1', $this->statsSuperAdmin())->assertOk())['t.money'];

        $this->assertSame(['at' => '2026-12-11', 'value' => ['minor' => 250, 'amount' => '2.50']], $metric['series'][0]);
    }

    public function test_the_range_is_checked(): void
    {
        $admin = $this->statsSuperAdmin();

        $this->statsApi('GET', '/admin/stats?from=2026-12-11&to=2026-12-10', $admin)->assertUnprocessable()->assertJsonPath('status', 'fail');
        $this->statsApi('GET', '/admin/stats?from=10-12-2026', $admin)->assertUnprocessable()->assertJsonPath('status', 'fail');
        $this->statsApi('GET', '/admin/stats?group=week', $admin)->assertUnprocessable()->assertJsonPath('status', 'fail');

        config(['dashboard-stats.max_days' => 10]);
        $this->statsApi('GET', '/admin/stats?from=2026-12-01&to=2026-12-10', $admin)->assertOk();
        $this->statsApi('GET', '/admin/stats?from=2026-12-01&to=2026-12-11', $admin)->assertUnprocessable()->assertJsonPath('status', 'fail');
    }

    public function test_a_broken_metric_is_left_out_and_the_rest_is_served(): void
    {
        $this->addMetric('t.broken', Metric::ADMIN, Metric::COUNT, fn () => throw new RuntimeException('boom'));
        $this->addMetric('t.fine', Metric::ADMIN, Metric::COUNT, fn () => 2);

        $this->assertSame(['t.fine'], array_keys($this->mine($this->statsApi('GET', '/admin/stats', $this->statsSuperAdmin())->assertOk())));
    }

    public function test_counts_are_cached_for_the_ttl_and_money_never(): void
    {
        config(['dashboard-stats.cache_ttl' => 60]);
        $counts = 0;
        $money  = 0;
        $this->addMetric('t.count', Metric::ADMIN, Metric::COUNT, function () use (&$counts) {
            return ++$counts;
        });
        $this->addMetric('t.money', Metric::ADMIN, Metric::MONEY, function () use (&$money) {
            return ++$money;
        });

        $admin = $this->statsSuperAdmin();
        $value = fn (string $path, string $key) => $this->mine($this->statsApi('GET', $path, $admin)->assertOk())[$key]['value'];

        $this->assertSame(1, $value('/admin/stats', 't.count'));
        $this->assertSame(1, $value('/admin/stats', 't.count'));                                  // served from the cache
        $this->assertSame(2, $value('/admin/stats?from=2026-12-01&to=2026-12-02', 't.count'));    // another range, another key

        $this->assertSame(1, $value('/admin/stats/money', 't.money')['minor']);
        $this->assertSame(2, $value('/admin/stats/money', 't.money')['minor']);                   // never cached
    }

    public function test_with_the_ttl_at_zero_nothing_is_cached(): void
    {
        $counts = 0;
        $this->addMetric('t.count', Metric::ADMIN, Metric::COUNT, function () use (&$counts) {
            return ++$counts;
        });

        $admin = $this->statsSuperAdmin();

        $this->assertSame(1, $this->mine($this->statsApi('GET', '/admin/stats', $admin))['t.count']['value']);
        $this->assertSame(2, $this->mine($this->statsApi('GET', '/admin/stats', $admin))['t.count']['value']);
    }

    public function test_a_breakdown_cannot_have_a_series(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->addMetric('t.bad', Metric::ADMIN, Metric::BREAKDOWN, fn () => [], fn () => []);
    }

    public function test_the_same_key_cannot_be_registered_twice(): void
    {
        $this->addMetric('t.once', Metric::ADMIN, Metric::COUNT, fn () => 1);

        $this->expectException(\InvalidArgumentException::class);
        $this->addMetric('t.once', Metric::ADMIN, Metric::COUNT, fn () => 1);
    }
}
