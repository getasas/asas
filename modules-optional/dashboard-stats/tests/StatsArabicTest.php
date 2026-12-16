<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DashboardStats\Testing\StatsHelpers;
use Tests\TestCase;

/** Dashboard statistics answer in Arabic when the request asks for it: the lines come from the module's lang/ar.json. */
final class StatsArabicTest extends TestCase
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

    public function test_a_reversed_range_is_explained_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->statsApi('GET', '/admin/stats?from=2026-12-10&to=2026-12-01', $this->statsSuperAdmin())
            ->assertStatus(422)
            ->assertJsonPath('message', 'يجب ألا يكون تاريخ البداية بعد تاريخ النهاية.');
    }
}
