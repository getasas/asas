<?php

declare(strict_types=1);

namespace Modules\Chat\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a module tells chat about its record. One implementation per morph alias, registered with
 * `Chat::register('booking', BookingChatRecord::class)` in the module's provider (or its link to chat).
 *
 * Access follows current membership: chat asks `participants()` on every request and never stores the answer, so a
 * removed member loses the thread at once and a new member sees its whole history. Keep every method cheap.
 */
interface ChatRecord
{
    /** The record, or null when it does not exist (chat answers 404). */
    public function find(int $id): ?Model;

    /**
     * Who may read and write now, as user id => side (`customer`, `provider`, ...: shown to the client, kept on each message).
     *
     * @return array<int, string>
     */
    public function participants(Model $record): array;

    /** A query on the record's model that matches the records this user takes part in (chat selects its key). It must agree with participants(). */
    public function recordsFor(int $userId): Builder;

    /** When the record reached its final state (the thread closes `close-after-hours` later), or null while it is live. A record that reopens reopens the thread. */
    public function closedAt(Model $record): ?CarbonInterface;

    /** A short name for notifications and lists, for example "Booking #12". */
    public function label(Model $record): string;
}
