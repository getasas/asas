<?php

declare(strict_types=1);

namespace Modules\Reviews\Support;

use Modules\Reviews\Contracts\ReviewSource;

/** Registry of the sources that can be reviewed (like UserRelations in core). A source registers in its provider's boot. */
final class ReviewSources
{
    /** @var array<string, ReviewSource> */
    private static array $sources = [];

    public static function register(ReviewSource $source): void
    {
        self::$sources[$source->alias()] = $source;
    }

    public static function get(string $alias): ?ReviewSource
    {
        return self::$sources[$alias] ?? null;
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$sources);
    }
}
