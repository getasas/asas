<?php

declare(strict_types=1);

namespace Modules\Bookings\Support;

use App\Support\Money;
use Carbon\CarbonInterface;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Bookings\Services\Availability;

/** How the API shows a booking and a service: money as {minor, amount} in the project currency, times in the bookings timezone. */
final class Present
{
    /** @return array{minor: int, amount: string} */
    public static function money(int $minor, string $currency): array
    {
        return ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency)->toMajorString()];
    }

    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone(Availability::timezone())->toIso8601String();
    }

    /** A time for a person (a notification text): the booking timezone and the app locale, for example "Fri 18 Dec 2026, 10:00". */
    public static function readable(?CarbonInterface $time): string
    {
        return $time === null ? '' : $time->copy()->setTimezone(Availability::timezone())->locale(app()->getLocale())->isoFormat('ddd D MMM YYYY, HH:mm');
    }

    /** @return array<string, mixed> */
    public static function service(BookableService $service, string $currency): array
    {
        return [
            'id'               => $service->getKey(),
            'provider_id'      => $service->provider_id,
            'category_id'      => $service->category_id,
            'name_ar'          => $service->name_ar,
            'name_en'          => $service->name_en,
            'description_ar'   => $service->description_ar,
            'description_en'   => $service->description_en,
            'duration_minutes' => $service->duration_minutes,
            'price'            => self::money($service->price_minor, $currency), // before VAT
            'is_active'        => $service->is_active,
            'sort_order'       => $service->sort_order,
        ];
    }

    /** @return array<string, mixed> */
    public static function booking(Booking $booking, bool $withCustomer = false): array
    {
        $c = $booking->currency;

        $data = [
            'id'               => $booking->getKey(),
            'status'           => $booking->status->value,
            'provider_id'      => $booking->provider_id,
            'provider'         => $booking->relationLoaded('provider') ? ['id' => $booking->provider->id, 'name_ar' => $booking->provider->name_ar, 'name_en' => $booking->provider->name_en] : null,
            'customer_id'      => $booking->customer_id,
            'starts_at'        => self::time($booking->starts_at),
            'ends_at'          => self::time($booking->ends_at),
            'duration_minutes' => $booking->duration_minutes,
            'currency'         => $c,
            'subtotal'         => self::money($booking->subtotal_minor, $c),
            'vat'              => self::money($booking->vat_minor, $c),
            'total'            => self::money($booking->total_minor, $c),
            'payment_mode'     => $booking->payment_mode,
            'notes'            => $booking->notes,
            'cancelled_by'     => $booking->cancelled_by,
            'reason'           => $booking->reason,
            'hold_expires_at'  => self::time($booking->hold_expires_at),
            'requested_at'     => self::time($booking->requested_at),
            'accepted_at'      => self::time($booking->accepted_at),
            'started_at'       => self::time($booking->started_at),
            'completed_at'     => self::time($booking->completed_at),
            'cancelled_at'     => self::time($booking->cancelled_at),
            'late_payment'     => $booking->late_payment, // null, restored or refunded: a payment that landed after the hold ran out
            'restored_at'      => self::time($booking->restored_at),
            'items'            => $booking->items->map(fn (BookingItem $i) => [
                'service_id'       => $i->service_id,
                'name_ar'          => $i->name_ar,
                'name_en'          => $i->name_en,
                'duration_minutes' => $i->duration_minutes,
                'price'            => self::money($i->price_minor, $c), // what is charged before VAT (after any discount)
                'list_price'       => $i->list_price_minor === null ? null : self::money($i->list_price_minor, $c),
                'discount'         => self::money((int) $i->discount_minor, $c),
                'pricing_ref'      => $i->pricing_ref,
                'vat_rate'         => $i->vat_rate,
                'vat'              => self::money($i->vat_minor, $c),
                'total'            => self::money($i->total_minor, $c),
            ])->all(),
        ];

        if ($withCustomer && $booking->relationLoaded('customer')) {
            $data['customer'] = ['id' => $booking->customer?->id, 'full_name' => $booking->customer?->full_name, 'phone' => $booking->customer?->phone];
        }

        return $data;
    }
}
