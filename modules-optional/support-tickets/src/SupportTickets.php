<?php

declare(strict_types=1);

namespace Modules\SupportTickets;

use Modules\SupportTickets\Contracts\TicketSubject;

/** The registry of records a ticket may point to: alias => subject class. */
final class SupportTickets
{
    /** @var array<string, class-string<TicketSubject>> */
    private static array $subjects = [];

    /** @param  class-string<TicketSubject>  $subject */
    public static function register(string $alias, string $subject): void
    {
        self::$subjects[$alias] = $subject;
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$subjects);
    }

    public static function subject(string $alias): ?TicketSubject
    {
        return isset(self::$subjects[$alias]) ? app(self::$subjects[$alias]) : null;
    }

    public static function forget(string $alias): void
    {
        unset(self::$subjects[$alias]);
    }
}
