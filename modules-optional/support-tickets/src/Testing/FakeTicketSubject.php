<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Testing;

use Modules\SupportTickets\Contracts\TicketSubject;

/** For tests only: record n belongs to user n. */
final class FakeTicketSubject implements TicketSubject
{
    public function accessible(int $userId, int $id): bool
    {
        return $userId === $id;
    }

    public function label(int $id): string
    {
        return 'Test record #'.$id;
    }
}
