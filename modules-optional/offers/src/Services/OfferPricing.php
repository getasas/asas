<?php

declare(strict_types=1);

namespace Modules\Offers\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Bookings\Contracts\ServiceDiscount;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferRedemption;
use Modules\Offers\Models\OfferService;
use Modules\Providers\Models\Provider;

/**
 * The bookings pricing seam, bound by this module. Per service line the largest money discount wins (ties: the
 * lowest offer id); offers never stack. quote() only reads. redeem() runs inside the booking transaction, after the
 * provider row is locked: it locks the offers in ascending id order, checks again that each is still valid, still
 * has uses left and still gives the same integer, and takes one use per booking (a quote can be stale).
 * Lock order everywhere: provider, then offers ascending.
 */
final class OfferPricing implements ServicePricing
{
    public function quote(Provider $provider, Collection $services, CarbonInterface $now): array
    {
        $offers = Offer::query()->live($now)->where('provider_id', $provider->getKey())
            ->whereHas('services', fn ($q) => $q->whereIn('service_id', $services->keys()->all()))
            ->with(['services' => fn ($q) => $q->whereIn('service_id', $services->keys()->all())])
            ->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])
            ->orderBy('id')->get()
            ->filter(fn (Offer $o) => $o->max_uses === null || (int) $o->open_uses < $o->max_uses);

        $best = [];

        foreach ($offers as $offer) {
            foreach ($offer->services as $link) {
                /** @var BookableService|null $service */
                $service = $services->get($link->service_id);

                // The service must be the offer's provider's own: ownership is checked again here, not only when the offer was saved.
                if ($service === null || (int) $service->provider_id !== (int) $offer->provider_id) {
                    continue;
                }

                $minor = $offer->discountFor((int) $service->price_minor);

                if ($minor > 0 && (! isset($best[$link->service_id]) || $minor > $best[$link->service_id]->minor)) {
                    $best[$link->service_id] = new ServiceDiscount($minor, 'offer:'.$offer->getKey());
                }
            }
        }

        return $best;
    }

    public function redeem(Booking $booking, array $quote, CarbonInterface $now): void
    {
        $byOffer = [];

        foreach ($quote as $serviceId => $discount) {
            if (str_starts_with($discount->ref, 'offer:')) {
                $byOffer[(int) substr($discount->ref, 6)][(int) $serviceId] = $discount->minor;
            }
        }

        if ($byOffer === []) {
            return;
        }

        ksort($byOffer);

        $offers = Offer::query()->whereIn('id', array_keys($byOffer))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $items  = BookingItem::query()->where('booking_id', $booking->getKey())->get()->keyBy('service_id');

        foreach ($byOffer as $offerId => $lines) {
            /** @var Offer|null $offer */
            $offer = $offers->get($offerId);

            if ($offer === null || ! $offer->isLive($now) || (int) $offer->provider_id !== (int) $booking->provider_id) {
                throw BookingException::priceChanged();
            }

            if ($offer->max_uses !== null && $offer->openUses() >= $offer->max_uses) {
                throw BookingException::priceChanged();
            }

            $linked = OfferService::query()->where('offer_id', $offerId)->whereIn('service_id', array_keys($lines))->pluck('service_id')->map(fn ($id) => (int) $id)->all();

            foreach ($lines as $serviceId => $minor) {
                $item = $items->get($serviceId);

                if (! in_array($serviceId, $linked, true) || $item === null || $offer->discountFor((int) ($item->list_price_minor ?? $item->price_minor)) !== $minor) {
                    throw BookingException::priceChanged();
                }
            }

            OfferRedemption::query()->forceCreate(['offer_id' => $offerId, 'booking_id' => $booking->getKey(), 'discount_minor' => array_sum($lines)]);
        }
    }
}
