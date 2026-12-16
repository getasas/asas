<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Bookings\Support\NoCheckoutCode;
use Modules\Bookings\Testing\BookingsHelpers;
use Tests\TestCase;

/** The code seam without a module behind it: a code is refused, never ignored, and a booking without one is as before. */
final class CheckoutCodeSeamTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
        // A project with a module that takes codes binds its own: the default is what is tested here.
        $this->app->bind(CheckoutCode::class, NoCheckoutCode::class);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_a_code_is_refused_and_nothing_is_saved(): void
    {
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'), ['coupon_code' => 'SAVE10'])
            ->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_CODE_NOT_ACCEPTED')->assertJsonPath('message', 'Discount codes are not accepted.');

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_without_a_code_nothing_changes(): void
    {
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'), ['coupon_code' => ''])->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 10000)->assertJsonPath('data.total.minor', 11500);

        $item = BookingItem::query()->firstOrFail();
        $this->assertNull($item->list_price_minor);
        $this->assertSame(0, $item->discount_minor);
        $this->assertNull($item->pricing_ref);
    }
}
