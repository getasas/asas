<?php

declare(strict_types=1);

namespace Modules\Sliders\Targets;

/** The registry of banner targets. Without any, a banner can only carry a web link. */
final class BannerTargets
{
    /** @var array<string, BannerTarget> */
    private static array $targets = [];

    public static function register(BannerTarget $target): void
    {
        self::$targets[$target->alias()] = $target;
    }

    public static function get(string $alias): ?BannerTarget
    {
        return self::$targets[$alias] ?? null;
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$targets);
    }
}
