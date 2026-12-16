<?php

declare(strict_types=1);

namespace Modules\Offers\Testing;

use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferService;
use Modules\Providers\Models\Provider;

/**
 * For offers tests in a TestCase with RefreshDatabase. Call bootOffers() in setUp() and tearDownBookings() in tearDown().
 * The clock is the bookings helpers' clock: Monday 2026-12-14 06:00 UTC; "tomorrow" is 2026-12-15.
 */
trait OffersHelpers
{
    use BookingsHelpers;

    protected function bootOffers(array $config = []): void
    {
        $this->bootBookings();

        // The template pins the module's options in phpunit.xml; a test says what it needs.
        config(['offers.approval' => 'required', 'offers.max_discount_percent' => '70', ...$config]);
    }

    /**
     * A live offer made directly (approved, on, inside its period). $attrs overrides any column.
     *
     * @param  list<BookableService>  $services
     * @param  array<string, mixed>  $attrs
     */
    protected function offer(Provider $provider, array $services, array $attrs = []): Offer
    {
        $offer = new Offer;
        $offer->forceFill($attrs + [
            'provider_id' => $provider->id, 'name_ar' => 'عرض', 'name_en' => 'Offer', 'discount_type' => Offer::PERCENT, 'percent_bp' => 2500,
            'starts_at'   => '2026-12-01 00:00:00', 'ends_at' => '2026-12-31 00:00:00', 'is_active' => true, 'status' => Offer::ACTIVE,
        ])->save();

        foreach ($services as $service) {
            OfferService::query()->forceCreate(['offer_id' => $offer->id, 'service_id' => $service->id]);
        }

        return $offer;
    }

    /** The body of POST /provider/{id}/offers; $over replaces keys. */
    protected function offerBody(array $serviceIds, array $over = []): array
    {
        return $over + [
            'name_ar'   => 'عرض الشتاء', 'name_en' => 'Winter', 'discount_type' => 'percent', 'percent' => '20',
            'starts_at' => '2026-12-14T00:00:00+03:00', 'ends_at' => '2026-12-30T00:00:00+03:00', 'service_ids' => $serviceIds,
        ];
    }
}
