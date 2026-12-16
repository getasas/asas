<?php

declare(strict_types=1);

namespace Modules\Reports\Links;

use App\Models\User;
use Modules\Chat\Chat;
use Modules\Chat\Exceptions\ChatException;
use Modules\Reports\Blocks;

/**
 * reports + chat link: a block stops new messages, both ways, also the first one of a thread. Copied in only when both
 * modules are installed. Old messages stay readable. The sender is never told it was a block.
 *
 * A conversation has more than two people (a provider's team) and `participants` says which side each is on. A message is
 * addressed to the OTHER side(s): it is refused when the sender has a block with everyone there (nobody it is written to
 * would receive it), so a team member the customer blocked cannot write to that customer even though the owner is not
 * blocked, while the customer can still write to the provider. When everyone is on one side, the others are everyone else.
 * Otherwise the message is sent and the people with a block to or from the sender are left out of the notification; they
 * can still read the thread, which is shared.
 */
final class ChatBlockHooks
{
    public static function register(): void
    {
        Chat::guardSend('reports.blocks', function (User $sender, array $participants): void {
            $addressed = self::addressed($sender, $participants);

            if ($addressed !== [] && count(Blocks::among((int) $sender->getKey(), $addressed)) === count($addressed)) {
                throw ChatException::refused();
            }
        });

        Chat::filterRecipients('reports.blocks', function (User $sender, array $recipients): array {
            $blocked = Blocks::among((int) $sender->getKey(), $recipients);

            return array_values(array_diff($recipients, $blocked));
        });
    }

    /**
     * The people a message of this sender is written to: the other side(s), or everyone else when all are on one side.
     *
     * @param  array<int, string>  $participants  user id => side
     * @return list<int>
     */
    private static function addressed(User $sender, array $participants): array
    {
        $me     = (int) $sender->getKey();
        $side   = $participants[$me] ?? null;
        $others = array_filter(array_keys($participants), fn ($id) => (int) $id !== $me);

        $otherSide = array_filter($others, fn ($id) => $side !== null && $participants[$id] !== $side);

        return array_values(array_map('intval', $otherSide !== [] ? $otherSide : $others));
    }
}
