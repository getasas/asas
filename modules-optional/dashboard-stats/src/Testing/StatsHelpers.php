<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\MetricRegistry;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For dashboard-stats tests in a TestCase with RefreshDatabase. Call bootStats() in setUp(). The clock is frozen on
 * Monday 2026-12-14 06:00 UTC (09:00 in Riyadh), the cache is off and the timezone is Asia/Riyadh, whatever the
 * project's `.env` says: a test that needs another value sets it itself.
 */
trait StatsHelpers
{
    protected function bootStats(): void
    {
        CarbonImmutable::setTestNow('2026-12-14 06:00:00');
        Carbon::setTestNow('2026-12-14 06:00:00');
        $this->requiresAdmin();

        if (! User::query()->where('email', 'admin@info.com')->exists()) { // another helper (providers, bookings) may have seeded already
            $this->seed();
        }

        config(['dashboard-stats.cache_ttl' => 0, 'dashboard-stats.timezone' => 'Asia/Riyadh', 'dashboard-stats.max_days' => 366, 'dashboard-stats.default_days' => 30]);
    }

    protected function tearDownStats(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    /** @param  string  $path  after /api/v1 */
    protected function statsApi(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    protected function statsSuperAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** @param  list<string>  $routeNames */
    protected function statsStaff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'stats-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => 'Staff', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    /** A test-only metric, registered once per application (the registry is a singleton rebuilt per test). */
    protected function addMetric(string $key, string $scope, string $type, callable $value, ?callable $rows = null): void
    {
        app(MetricRegistry::class)->add(new Metric($key, ['ar' => $key, 'en' => $key], $scope, $type, \Closure::fromCallable($value), $rows === null ? null : \Closure::fromCallable($rows)));
    }

    /** A metric closure's context argument, for tests that call a link's metric directly. */
    protected function metricValue(string $key, Context $context): mixed
    {
        foreach (['admin', 'provider'] as $scope) {
            foreach ([false, true] as $money) {
                foreach (app(MetricRegistry::class)->for($scope, $money) as $metric) {
                    if ($metric->key === $key) {
                        return ($metric->value)($context);
                    }
                }
            }
        }

        $this->fail("Metric [{$key}] is not registered.");
    }
}
