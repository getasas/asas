<?php

declare(strict_types=1);

namespace Modules\Chat;

use App\Models\User;
use Closure;
use Modules\Chat\Contracts\ChatRecord;
use Modules\Chat\Exceptions\ChatException;

/**
 * The registry of chat records (morph alias => resolver class) and the two hooks another module may add to sending.
 * Chat knows nothing about what a hook is for; with none registered, sending is exactly what it was.
 */
final class Chat
{
    /** @var array<string, class-string<ChatRecord>> */
    private static array $records = [];

    /** @var array<string, Closure(User, array<int, string>, string, int): void> */
    private static array $senderGuards = [];

    /** @var array<string, Closure(User, list<int>, string, int): list<int>> */
    private static array $recipientFilters = [];

    /** @param  class-string<ChatRecord>  $resolver */
    public static function register(string $alias, string $resolver): void
    {
        self::$records[$alias] = $resolver;
    }

    public static function has(string $alias): bool
    {
        return isset(self::$records[$alias]);
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$records);
    }

    /** An unknown alias is a 404, the same as a record that does not exist. */
    public static function resolver(string $alias): ChatRecord
    {
        if (! isset(self::$records[$alias])) {
            throw ChatException::notFound();
        }

        return app(self::$records[$alias]);
    }

    public static function flush(): void
    {
        self::$records = [];
    }

    /**
     * Before a message is sent (also the first one of a thread): the guard gets the sender, the record's participants
     * (user id => side), the record type and id, and throws ChatException::refused() to stop the message. Registered
     * under a name, so registering again (a provider booting twice) replaces instead of adding.
     *
     * @param  Closure(User, array<int, string>, string, int): void  $guard
     */
    public static function guardSend(string $name, Closure $guard): void
    {
        self::$senderGuards[$name] = $guard;
    }

    /**
     * After a message is sent, who is told about it (the notification): the filter gets the sender, the recipients, the
     * record type and id, and returns the recipients to keep. It does not change who can read the thread.
     *
     * @param  Closure(User, list<int>, string, int): list<int>  $filter
     */
    public static function filterRecipients(string $name, Closure $filter): void
    {
        self::$recipientFilters[$name] = $filter;
    }

    /** @param  array<int, string>  $participants */
    public static function assertCanSend(User $sender, array $participants, string $type, int $recordId): void
    {
        foreach (self::$senderGuards as $guard) {
            $guard($sender, $participants, $type, $recordId);
        }
    }

    /**
     * @param  list<int>  $recipients
     * @return list<int>
     */
    public static function recipientsFor(User $sender, array $recipients, string $type, int $recordId): array
    {
        foreach (self::$recipientFilters as $filter) {
            $recipients = array_values($filter($sender, $recipients, $type, $recordId));
        }

        return $recipients;
    }

    public static function flushHooks(): void
    {
        self::$senderGuards     = [];
        self::$recipientFilters = [];
    }
}
