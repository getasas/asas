<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Modules\Bookings\Contracts\ServiceDiscount;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** The pricing seam: a module that lowers a price before VAT. VAT is per line on the discounted net, the commission follows it. */
final class ServicePricingSeamTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** Binds a pricing that discounts every service by $minor and refuses to redeem when $refuse. */
    private function pricing(int $minor, bool $refuse = false): void
    {
        $this->app->instance(ServicePricing::class, new class($minor, $refuse) implements ServicePricing
        {
            public function __construct(private int $minor, private bool $refuse) {}

            public function quote(Provider $provider, Collection $services, CarbonInterface $now): array
            {
                return $services->map(fn ($s) => new ServiceDiscount($this->minor, 'test:1'))->all();
            }

            public function redeem(Booking $booking, array $quote, CarbonInterface $now): void
            {
                if ($this->refuse) {
                    throw BookingException::priceChanged();
                }
            }
        });
    }

    public function test_without_a_pricing_module_nothing_is_discounted(): void
    {
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 10000);

        $item = BookingItem::query()->firstOrFail();
        $this->assertNull($item->list_price_minor);
        $this->assertSame(0, $item->discount_minor);
        $this->assertNull($item->pricing_ref);
    }

    public function test_the_discount_comes_off_before_vat_and_the_item_keeps_the_list_price(): void
    {
        $this->pricing(2500);
        [$provider, , $service] = $this->bookableProvider(); // 100.00 before VAT, 15% VAT

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 7500)->assertJsonPath('data.vat.minor', 1125)->assertJsonPath('data.total.minor', 8625)
            ->assertJsonPath('data.items.0.list_price.minor', 10000)->assertJsonPath('data.items.0.discount.minor', 2500)->assertJsonPath('data.items.0.pricing_ref', 'test:1');

        $item = BookingItem::query()->firstOrFail();
        $this->assertSame(7500, $item->price_minor);
        $this->assertSame(10000, $item->list_price_minor);
    }

    public function test_a_discount_larger_than_the_price_is_clamped_to_the_price(): void
    {
        $this->pricing(99999);
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 0)->assertJsonPath('data.total.minor', 0)->assertJsonPath('data.items.0.discount.minor', 10000);
    }

    public function test_a_refused_redeem_rolls_the_whole_booking_back(): void
    {
        $this->pricing(2500, refuse: true);
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertStatus(409)->assertJsonPath('data.error_code', 'BOOKING_PRICE_CHANGED');

        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(0, BookingItem::query()->count());
    }
}
