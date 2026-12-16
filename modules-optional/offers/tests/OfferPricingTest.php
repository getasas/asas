<?php

declare(strict_types=1);

namespace Modules\Offers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRestored;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferRedemption;
use Modules\Offers\Models\OfferService;
use Modules\Offers\Services\OfferPricing;
use Modules\Offers\Testing\OffersHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An offer lowers the price before VAT when a booking is made: which offer wins, when it is valid, what it records, how uses are counted. */
final class OfferPricingTest extends TestCase
{
    use OffersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootOffers();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_a_percent_offer_lowers_the_price_before_vat_and_the_item_keeps_the_proof(): void
    {
        [$provider, , $service] = $this->bookableProvider(); // 100.00 before VAT, 15% VAT
        $offer                  = $this->offer($provider, [$service], ['percent_bp' => 2500]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 7500)->assertJsonPath('data.vat.minor', 1125)->assertJsonPath('data.total.minor', 8625)
            ->assertJsonPath('data.items.0.list_price.minor', 10000)->assertJsonPath('data.items.0.discount.minor', 2500)->assertJsonPath('data.items.0.pricing_ref', 'offer:'.$offer->id);

        $this->assertSame(1, OfferRedemption::query()->where('offer_id', $offer->id)->whereNull('released_at')->count());
        $this->assertSame(1, $offer->openUses());
    }

    public function test_vat_is_per_line_on_the_discounted_price(): void
    {
        [$provider, , $a] = $this->bookableProvider([], 3333); // 33.33
        $b                = $this->service($provider, 1001, 30, 'حلاقة');      // 10.01, no offer
        $this->offer($provider, [$a], ['percent_bp' => 3333]);  // 33.33% of 3333 = 1110.89 -> 1111

        $this->book($this->client(), $provider, [$a->id, $b->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.items.0.price.minor', 2222)->assertJsonPath('data.items.0.vat.minor', 333)   // 22.22 * 15% = 3.333 -> 3.33
            ->assertJsonPath('data.items.1.price.minor', 1001)->assertJsonPath('data.items.1.vat.minor', 150)   // 10.01 * 15% = 1.5015 -> 1.50
            ->assertJsonPath('data.subtotal.minor', 3223)->assertJsonPath('data.vat.minor', 483)->assertJsonPath('data.total.minor', 3706);
    }

    public function test_a_fixed_offer_takes_the_amount_off_each_line_but_never_more_than_the_cap(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $this->offer($provider, [$service], ['discount_type' => Offer::FIXED, 'percent_bp' => null, 'amount_minor' => 2000]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 8000);

        // 99.00 off a 100.00 line: the cap (70%) stops it
        Offer::query()->delete();
        $this->offer($provider, [$service], ['discount_type' => Offer::FIXED, 'percent_bp' => null, 'amount_minor' => 9900]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '12:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 3000)->assertJsonPath('data.items.0.discount.minor', 7000);
    }

    public function test_a_lowered_cap_changes_the_live_offers(): void
    {
        config(['offers.max_discount_percent' => '50']);
        [$provider, , $service] = $this->bookableProvider();
        $this->offer($provider, [$service], ['percent_bp' => 7000]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 5000);
    }

    public function test_the_largest_money_discount_wins_and_offers_never_stack(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $this->offer($provider, [$service], ['percent_bp' => 1000]);                                                                       // 10.00
        $big = $this->offer($provider, [$service], ['discount_type' => Offer::FIXED, 'percent_bp' => null, 'amount_minor' => 3000]);    // 30.00
        $this->offer($provider, [$service], ['percent_bp' => 2000]);                                                                       // 20.00

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 7000)->assertJsonPath('data.items.0.pricing_ref', 'offer:'.$big->id);
    }

    public function test_equal_discounts_go_to_the_lowest_offer_id(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $first                  = $this->offer($provider, [$service], ['percent_bp' => 2000]);
        $this->offer($provider, [$service], ['discount_type' => Offer::FIXED, 'percent_bp' => null, 'amount_minor' => 2000]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.items.0.pricing_ref', 'offer:'.$first->id);
    }

    public function test_each_line_takes_its_own_best_offer_and_one_offer_over_two_lines_is_one_use(): void
    {
        [$provider, , $a] = $this->bookableProvider();
        $b                = $this->service($provider, 5000, 30, 'حلاقة');
        $both             = $this->offer($provider, [$a, $b], ['percent_bp' => 1000, 'max_uses' => 5]);
        $onlyB            = $this->offer($provider, [$b], ['percent_bp' => 5000]);

        $this->book($this->client(), $provider, [$a->id, $b->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.items.0.pricing_ref', 'offer:'.$both->id)->assertJsonPath('data.items.1.pricing_ref', 'offer:'.$onlyB->id);

        $this->assertSame(1, $both->openUses());
        $this->assertSame(1, $onlyB->openUses());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function notUsableOffers(): iterable
    {
        yield 'waiting for approval' => [['status' => Offer::PENDING]];
        yield 'rejected' => [['status' => Offer::REJECTED]];
        yield 'disabled by the admin' => [['status' => Offer::DISABLED]];
        yield 'switched off by the provider' => [['is_active' => false]];
        yield 'not started' => [['starts_at' => '2026-12-14 06:00:01']];
        yield 'ended' => [['ends_at' => '2026-12-14 06:00:00']];
        yield 'deleted' => [['deleted_at' => '2026-12-10 00:00:00']];
    }

    #[DataProvider('notUsableOffers')]
    public function test_an_offer_that_is_not_live_does_not_apply(array $attrs): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $this->offer($provider, [$service], $attrs);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 10000)->assertJsonPath('data.items.0.discount.minor', 0);
    }

    public function test_an_offer_does_not_apply_to_another_service_or_another_provider(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $other                  = $this->service($provider, 10000, 30, 'حلاقة');
        $this->offer($provider, [$other]);

        [$provider2, , $service2] = $this->bookableProvider();
        $this->offer($provider2, [$service2]);
        // a link pointing at a service of someone else is ignored at pricing time
        $stray = $this->offer($provider, []);
        OfferService::query()->forceCreate(['offer_id' => $stray->id, 'service_id' => $service2->id]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 10000);
        $this->book($this->client(), $provider2, [$service2->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 7500);
    }

    public function test_the_price_is_fixed_when_booked_a_later_offer_change_does_not_touch_it(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['percent_bp' => 2500]);

        $id = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->json('data.id');
        $offer->forceFill(['status' => Offer::DISABLED, 'percent_bp' => 5000])->save();

        $booking = Booking::query()->findOrFail($id);
        $this->assertSame(7500, $booking->subtotal_minor);
        $this->assertSame(2500, BookingItem::query()->where('booking_id', $id)->firstOrFail()->discount_minor);
    }

    public function test_a_limited_offer_stops_applying_when_its_uses_are_taken(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 2]);

        foreach (['10:00', '11:00'] as $time) {
            $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', $time))->assertCreated()->assertJsonPath('data.subtotal.minor', 7500);
        }

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '12:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 10000);
        $this->assertSame(2, $offer->openUses());
    }

    public function test_a_cancelled_or_rejected_booking_gives_the_use_back_and_a_replayed_event_gives_nothing_twice(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 1]);

        $id = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->json('data.id');
        $this->assertSame(1, $offer->openUses());

        $booking = Booking::query()->findOrFail($id);
        event(new BookingCancelled($booking));
        event(new BookingCancelled($booking));
        event(new BookingRejected($booking));

        $this->assertSame(0, $offer->openUses());
        $this->assertSame(1, OfferRedemption::query()->where('offer_id', $offer->id)->count(), 'the row stays as history');

        // the freed use is taken by the next customer
        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '12:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 7500);
    }

    public function test_a_booking_restored_after_a_late_payment_takes_its_use_back_once(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 1]);

        $id      = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->json('data.id');
        $booking = Booking::query()->findOrFail($id);
        event(new BookingCancelled($booking));
        $this->assertSame(0, $offer->openUses());

        event(new BookingRestored($booking));
        event(new BookingRestored($booking));

        $this->assertSame(1, $offer->openUses());
        $this->assertSame(1, OfferRedemption::query()->where('offer_id', $offer->id)->count());
    }

    public function test_a_provider_rejecting_a_requested_booking_releases_the_use_through_the_real_flow(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $offer                        = $this->offer($provider, [$service], ['max_uses' => 1]);

        $id = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->json('data.id');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$id}/reject", $owner, ['reason' => 'busy'])->assertOk();

        $this->assertSame(0, $offer->openUses());
    }

    public function test_completed_and_no_show_bookings_keep_their_use(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 5]);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated();
        $booking = Booking::query()->firstOrFail();
        $booking->forceFill(['status' => 'no_show'])->save();

        $this->assertSame(1, $offer->openUses());
    }

    public function test_a_stale_quote_is_refused_at_redeem_and_nothing_is_saved(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 1]);

        // The quote is taken, then another booking takes the last use, then the first one redeems.
        $pricing = app(OfferPricing::class);
        $quote   = $pricing->quote($provider, collect([$service->id => $service]), now());
        $this->assertSame(2500, $quote[$service->id]->minor);

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated();

        $booking = Booking::query()->firstOrFail();

        try {
            $pricing->redeem($booking, $quote, now());
            $this->fail('the second use of a one-use offer must be refused');
        } catch (BookingException $e) {
            $this->assertSame('BOOKING_PRICE_CHANGED', $e->errorCode);
            $this->assertSame(409, $e->httpStatus);
        }

        $this->assertSame(1, $offer->openUses());
    }

    public function test_a_quote_whose_offer_was_disabled_or_changed_is_refused_at_redeem(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service]);
        $pricing                = app(OfferPricing::class);
        $quote                  = $pricing->quote($provider, collect([$service->id => $service]), now());

        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated();
        $booking = Booking::query()->firstOrFail();
        OfferRedemption::query()->delete();

        // the discount changed from 25.00 to 30.00 meanwhile
        $offer->forceFill(['percent_bp' => 3000])->save();
        $this->assertRefused(fn () => $pricing->redeem($booking, $quote, now()));

        // the offer was disabled meanwhile
        $offer->forceFill(['percent_bp' => 2500, 'status' => Offer::DISABLED])->save();
        $this->assertRefused(fn () => $pricing->redeem($booking, $quote, now()));

        $this->assertSame(0, OfferRedemption::query()->count());
    }

    private function assertRefused(callable $call): void
    {
        try {
            $call();
            $this->fail('redeem should have been refused');
        } catch (BookingException $e) {
            $this->assertSame('BOOKING_PRICE_CHANGED', $e->errorCode);
        }
    }
}
