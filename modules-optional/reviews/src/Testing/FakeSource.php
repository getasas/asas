<?php

declare(strict_types=1);

namespace Modules\Reviews\Testing;

use Carbon\CarbonInterface;
use Modules\Reviews\Contracts\ReviewSource;

/** A source for tests: `add()` a finished (or unfinished) thing and review it, with no other module installed. */
final class FakeSource implements ReviewSource
{
    /** @var array<int, array{author_id: int, reviewable_type: string, reviewable_id: int, completed_at: CarbonInterface|null}> */
    private array $items = [];

    private int $next = 1;

    public function alias(): string
    {
        return 'fake_order';
    }

    public function find(int $id): ?array
    {
        return $this->items[$id] ?? null;
    }

    /** @return int the new source id */
    public function add(int $authorId, int $reviewableId, ?CarbonInterface $completedAt, string $reviewableType = 'provider'): int
    {
        $id               = $this->next++;
        $this->items[$id] = ['author_id' => $authorId, 'reviewable_type' => $reviewableType, 'reviewable_id' => $reviewableId, 'completed_at' => $completedAt];

        return $id;
    }
}
