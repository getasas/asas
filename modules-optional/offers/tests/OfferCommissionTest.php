<?php

declare(strict_types=1);

namespace Modules\Offers\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\BookingFlow;
use Modules\Offers\Testing\OffersHelpers;
use Modules\Payments\Models\Payment;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** An offer and the commission together: the commission (the bookings rate, or a subscription plan's) is taken on the price AFTER the offer. */
final class OfferCommissionTest extends TestCase
{
    use OffersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootOffers();

        if (! class_exists(Payment::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        config([
            'bookings.payment' => 'online', 'payments.driver' => 'stub', 'payments.currency' => 'SAR', 'payments.return_url' => 'https://app.example.test/return',
            'payments.capture' => 'manual', 'payments.split' => 'on', 'bookings.commission_percent' => '10',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_the_bookings_rate_is_taken_on_the_discounted_net(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();
        $this->offer($provider, [$service], ['percent_bp' => 2500]); // 100.00 -> 75.00

        $id = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-18', '10:00'))->assertCreated()->json('data.id');

        // 10% of 75.00 = 7.50, VAT 15% on it 1.125 -> 1.13: the platform's part is 8.63 (it is 11.50 on the list price)
        $this->assertSame(863, Booking::query()->findOrFail($id)->commission_minor);
        $this->assertSame(8625, Payment::query()->where('reference', "booking:{$id}")->firstOrFail()->amount);
    }

    /** What a plan's commission (the subscriptions link) is given: the discounted net and gross, so its percent is of the price after the offer. */
    public function test_the_commission_contract_receives_the_discounted_net_and_gross(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();
        $this->offer($provider, [$service], ['percent_bp' => 2500]);

        $spy = new class implements BookingCommission
        {
            /** @var list<int> */
            public array $seen = [];

            public function platformPart(Provider $provider, Money $net, Money $total): Money
            {
                $this->seen = [$net->minor, $total->minor];

                return Money::ofMinor(intdiv($net->minor * 45, 1000), $net->currency); // a plan of 4.5%
            }
        };
        $this->app->instance(BookingCommission::class, $spy);
        $this->app->forgetInstance(BookingFlow::class);

        $id = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-18', '10:00'))->assertCreated()->json('data.id');

        $this->assertSame([7500, 8625], $spy->seen);
        $this->assertSame(337 + 51, Booking::query()->findOrFail($id)->commission_minor); // 4.5% of 75.00 = 3.375 -> 337, plus 15% VAT on it = 50.55 -> 51
    }
}
