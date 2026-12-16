<?php

declare(strict_types=1);

namespace Modules\Reviews\Contracts;

use Carbon\CarbonInterface;

/**
 * What makes a review possible: a completed booking, order or ride. A module (or a link such as links/bookings)
 * implements it and registers it with ReviewSources::register(). The module never reads another module's tables itself.
 */
interface ReviewSource
{
    /** The morph alias stored as `source_type` (booking). */
    public function alias(): string;

    /**
     * The source with this id as ['author_id' => int, 'reviewable_type' => alias, 'reviewable_id' => int,
     * 'completed_at' => CarbonInterface|null (null = not finished: it cannot be reviewed)], or null when it does not exist.
     *
     * @return array{author_id: int, reviewable_type: string, reviewable_id: int, completed_at: CarbonInterface|null}|null
     */
    public function find(int $id): ?array;
}
