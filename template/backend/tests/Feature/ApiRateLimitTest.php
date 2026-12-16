<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * The `api` limiter is on every API route (shell and modules, however they are loaded), webhooks keep
 * their own limit, and the upload endpoint needs a login unless media.public_upload is on.
 */
class ApiRateLimitTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->setEnv('MEDIA_PUBLIC_UPLOAD', null);
        $this->setEnv('MEDIA_GUEST_UPLOAD_LIMIT', null);

        parent::tearDown();
    }

    public function test_every_api_route_is_in_the_rate_limited_api_group(): void
    {
        $this->assertContains('throttle:api', app('router')->getMiddlewareGroups()['api'] ?? []);

        $outside = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/') || in_array('auth:api', $route->gatherMiddleware(), true))
            ->reject(fn (Route $route) => in_array('api', $route->gatherMiddleware(), true))
            ->map(fn (Route $route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $outside, 'API routes outside the `api` group (no rate limit): '.implode(', ', $outside));
    }

    public function test_no_api_route_lives_outside_api_v1(): void
    {
        $stray = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('api', $route->gatherMiddleware(), true) && ! str_starts_with($route->uri(), 'api/v1/'))
            ->map(fn (Route $route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $stray);
    }

    public function test_over_the_limit_answers_429_in_the_envelope(): void
    {
        config(['api.rate_limit.per_minute' => 2]);

        $this->getJson('/api/v1/health')->assertOk();
        $this->getJson('/api/v1/health')->assertOk();

        $this->getJson('/api/v1/health')
            ->assertStatus(429)
            ->assertJsonPath('status', 'fail')
            ->assertHeader('Retry-After');
    }

    public function test_webhook_routes_are_not_counted_by_the_api_limiter(): void
    {
        config(['api.rate_limit.per_minute' => 2]);
        Router::middleware('api')->post('api/v1/webhooks/test-gateway', fn () => response()->json(['ok' => true]))->name('webhooks.test-gateway');

        foreach (range(1, 4) as $_) {
            $this->postJson('/api/v1/webhooks/test-gateway')->assertOk();
        }
    }

    public function test_upload_needs_a_login_by_default(): void
    {
        $this->requiresIdentity();

        $this->postJson('/api/v1/client/upload')->assertUnauthorized();
    }

    public function test_guest_upload_when_public_upload_is_on_is_limited_per_hour(): void
    {
        $this->setEnv('MEDIA_PUBLIC_UPLOAD', 'true');
        $this->setEnv('MEDIA_GUEST_UPLOAD_LIMIT', '2');

        # The first boot of this test loaded .env through a cached Env repository, which remembers the keys it
        # loaded and writes them again on the next boot, over the values set above (a project has a .env; the
        # template has none). A fresh repository sees the values as already defined and keeps them.
        Env::enablePutenv();
        $this->refreshApplication();

        # No file: the validation answers 422, so the request passed the route without a login.
        $this->postJson('/api/v1/client/upload')->assertStatus(422);
        $this->postJson('/api/v1/client/upload')->assertStatus(422);
        $this->postJson('/api/v1/client/upload')->assertStatus(429);
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}
