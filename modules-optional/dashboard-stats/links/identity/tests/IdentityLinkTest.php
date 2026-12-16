<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DashboardStats\Testing\StatsHelpers;
use Tests\TestCase;

/** Customers: total, and new in the period by local day. Admins and supervisors are not customers. */
final class IdentityLinkTest extends TestCase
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

    private function customer(string $createdAtUtc, string $type = 'client'): void
    {
        $user = User::query()->create(['full_name' => 'C', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999), 'password' => 'secret-pass-1', 'user_type' => $type, 'is_active' => true]);
        User::query()->whereKey($user->getKey())->toBase()->update(['created_at' => $createdAtUtc]);
    }

    public function test_total_and_new_customers_with_a_zero_filled_series(): void
    {
        $before = User::query()->where('user_type', 'client')->count(); // the seeded sample client

        $this->customer('2026-12-09 20:59:00');                 // the 9th in Riyadh: before the range
        $this->customer('2026-12-10 21:00:00');                 // the 11th
        $this->customer('2026-12-11 10:00:00');                 // the 11th
        $this->customer('2026-12-11 10:00:00', 'supervisor');   // staff, not a customer

        $metrics = collect($this->statsApi('GET', '/admin/stats?from=2026-12-10&to=2026-12-12&series=1', $this->statsSuperAdmin())->assertOk()->json('data.metrics'))->keyBy('key');

        $this->assertSame($before + 3, $metrics['identity.users_total']['value']);
        $this->assertSame(2, $metrics['identity.users_new']['value']);
        $this->assertSame([['at' => '2026-12-10', 'value' => 0], ['at' => '2026-12-11', 'value' => 2], ['at' => '2026-12-12', 'value' => 0]], $metrics['identity.users_new']['series']);
    }
}
