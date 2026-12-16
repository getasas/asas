<?php

namespace Tests\Feature;

use App\Models\SmsDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmsPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_rows_older_than_the_window_are_deleted(): void
    {
        foreach ([100, 10] as $age) {
            SmsDelivery::query()->create([
                'driver'     => 'log',
                'phone'      => '+966*******78',
                'status'     => 'sent',
                'created_at' => now()->subDays($age),
            ]);
        }

        $this->artisan('sms:prune', ['--days' => 90])->assertSuccessful();

        $this->assertSame(1, SmsDelivery::count());
    }
}
