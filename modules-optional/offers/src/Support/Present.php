<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Support\Present as BookingsPresent;
use Modules\Offers\Models\Offer;

/** How the API shows an offer: money as {minor, amount}, times in the bookings timezone. */
final class Present
{
    /** @param  array<int, BookableService>  $services  id => service, for the public view with prices */
    public static function offer(Offer $offer, string $currency, ?array $services = null, bool $withUses = true): array
    {
        $data = [
            'id'             => $offer->getKey(),
            'provider_id'    => $offer->provider_id,
            'name_ar'        => $offer->name_ar,
            'name_en'        => $offer->name_en,
            'description_ar' => $offer->description_ar,
            'description_en' => $offer->description_en,
            'discount_type'  => $offer->discount_type,
            'percent'        => $offer->percentString(),
            'amount'         => $offer->amount_minor === null ? null : BookingsPresent::money($offer->amount_minor, $currency),
            'starts_at'      => BookingsPresent::time($offer->starts_at),
            'ends_at'        => BookingsPresent::time($offer->ends_at),
            'max_uses'       => $offer->max_uses,
            'status'         => $offer->status,
            'is_active'      => $offer->is_active,
        ];

        if ($withUses) {
            $data['uses']          = $offer->open_uses ?? $offer->openUses();
            $data['reject_reason'] = $offer->reject_reason;
        }

        $links = $offer->relationLoaded('services') ? $offer->services : collect();

        $data['service_ids'] = $links->pluck('service_id')->map(fn ($id) => (int) $id)->values()->all();

        // The shopper's view: each service with the price now and the price with this offer (before VAT).
        if ($services !== null) {
            $data['services'] = $links->map(function ($link) use ($services, $offer, $currency) {
                $service = $services[(int) $link->service_id] ?? null;

                if ($service === null) {
                    return null;
                }

                $after = (int) $service->price_minor - $offer->discountFor((int) $service->price_minor);

                return [
                    'id'          => $service->getKey(),
                    'name_ar'     => $service->name_ar,
                    'name_en'     => $service->name_en,
                    'price'       => BookingsPresent::money((int) $service->price_minor, $currency),
                    'price_after' => BookingsPresent::money($after, $currency),
                ];
            })->filter()->values()->all();
        }

        return $data;
    }
}
