<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Contracts;

/**
 * A record a ticket may point to (a booking, a payment). One implementation per alias, registered with
 * `SupportTickets::register('booking', BookingTicketSubject::class)` in the module's provider (or its link).
 */
interface TicketSubject
{
    /** True when this user may attach this record to their ticket. A record that does not exist is false too. */
    public function accessible(int $userId, int $id): bool;

    /** A short name, for example "Booking #12". It must not need the record to still exist. */
    public function label(int $id): string;
}
