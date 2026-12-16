<?php

declare(strict_types=1);

namespace Modules\Chat\Events;

use Modules\Chat\Models\Message;
use Modules\Chat\Models\Thread;

/** A message was stored. $recipients are the other participants (user ids); $label names the record. */
final class MessageSent
{
    /** @param  list<int>  $recipients */
    public function __construct(public readonly Message $message, public readonly Thread $thread, public readonly array $recipients, public readonly string $label) {}
}
