<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Enums;

enum TicketStatus: string
{
    case Open     = 'open';     // support's turn
    case Answered = 'answered'; // the user's turn
    case Closed   = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open     => __('Waiting for support'),
            self::Answered => __('Answered'),
            self::Closed   => __('Closed'),
        };
    }
}
