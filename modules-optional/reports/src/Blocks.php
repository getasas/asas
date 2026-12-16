<?php

declare(strict_types=1);

namespace Modules\Reports;

use Modules\Reports\Services\BlockService;

/**
 * The one small door for other modules: "is there a block between A and B". A module that uses it asks with
 * `class_exists(\Modules\Reports\Blocks::class)` first, so it keeps working when reports is not installed.
 */
final class Blocks
{
    /** A blocks B or B blocks A. */
    public static function between(int $a, int $b): bool
    {
        return app(BlockService::class)->between($a, $b);
    }

    /**
     * Of these users, the ones this user has a block with, in either direction.
     *
     * @param  list<int>  $others
     * @return list<int>
     */
    public static function among(int $userId, array $others): array
    {
        return app(BlockService::class)->blockedAmong($userId, $others);
    }
}
