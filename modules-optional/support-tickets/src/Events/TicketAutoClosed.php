<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Events;

use Modules\SupportTickets\Models\Ticket;

final class TicketAutoClosed
{
    public function __construct(public readonly Ticket $ticket) {}
}
