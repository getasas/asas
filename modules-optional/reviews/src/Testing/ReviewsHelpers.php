<?php

declare(strict_types=1);

namespace Modules\Reviews\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Support\ReviewSources;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For reviews tests in a TestCase with RefreshDatabase. Call bootReviews() in setUp() and tearDownReviews() in tearDown().
 * The clock is frozen on 2026-12-14 06:00 UTC. The reviewed model is the alias `provider` with an id that need not exist
 * (a source is trusted); the tests need only identity (and admin for the admin tests).
 */
trait ReviewsHelpers
{
    protected FakeSource $source;

    /** @param  array<string, mixed>  $config  reviews.* values for this test */
    protected function bootReviews(array $config = []): void
    {
        $this->requiresAdmin();
        $this->seed();

        CarbonImmutable::setTestNow('2026-12-14 06:00:00');
        Carbon::setTestNow('2026-12-14 06:00:00');

        // The template pins the module's options in phpunit.xml; a test says what it needs.
        config(['reviews.criteria' => 'single', 'reviews.moderation' => 'publish', 'reviews.window_days' => '30', 'reviews.edit_hours' => '48', 'reviews.direct_types' => []]);

        foreach ($config as $key => $value) {
            config(["reviews.{$key}" => $value]);
        }

        ReviewSources::register($this->source = new FakeSource);
    }

    protected function tearDownReviews(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    protected function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    protected function client(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Sara Ali', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** @param  list<string>  $routeNames */
    protected function staff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'staff-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => 'Staff', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    protected function criterion(string $key, int $sort = 0, bool $active = true): ReviewCriterion
    {
        $criterion = new ReviewCriterion;
        $criterion->forceFill(['key' => $key, 'name_ar' => "معيار {$key}", 'name_en' => ucfirst($key), 'sort_order' => $sort, 'is_active' => $active])->save();

        return $criterion;
    }

    /** A finished fake order of the customer for the reviewed id (completed 1 day ago unless given). Returns its source id. */
    protected function finished(User $customer, int $reviewableId = 7, ?CarbonImmutable $completedAt = null): int
    {
        return $this->source->add($customer->id, $reviewableId, $completedAt ?? CarbonImmutable::now()->subDay());
    }

    /** POST /client/reviews for a source. */
    protected function review(User $customer, int $sourceId, array $body = [])
    {
        return $this->api('POST', '/client/reviews', $customer, $body + ['source_type' => 'fake_order', 'source_id' => $sourceId, 'stars' => 5]);
    }
}
