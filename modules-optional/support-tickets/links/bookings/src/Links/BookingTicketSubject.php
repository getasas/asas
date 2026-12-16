<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Links;

use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\ProviderMember;
use Modules\SupportTickets\Contracts\TicketSubject;
use Modules\SupportTickets\SupportTickets;

/**
 * support-tickets + bookings link: a ticket may point to a booking. Copied in only when both modules are
 * installed; the support-tickets provider calls register() when this class exists. The booking's customer and the
 * members of its provider may attach it, in any status (a payment problem is a reason to ask for help).
 */
final class BookingTicketSubject implements TicketSubject
{
    public static function register(): void
    {
        SupportTickets::register('booking', self::class);
    }

    public function accessible(int $userId, int $id): bool
    {
        return Booking::query()->whereKey($id)
            ->where(fn ($q) => $q->where('customer_id', $userId)
                ->orWhereIn('provider_id', ProviderMember::query()->where('user_id', $userId)->select('provider_id')))
            ->exists();
    }

    public function label(int $id): string
    {
        return __('Booking #:id', ['id' => $id]);
    }
}
