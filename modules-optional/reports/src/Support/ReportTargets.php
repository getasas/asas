<?php

declare(strict_types=1);

namespace Modules\Reports\Support;

use LogicException;
use Modules\Reports\Contracts\ReportTarget;

/** Registry of what can be reported (like FavoriteTypes). A target registers in a provider's boot. */
final class ReportTargets
{
    /** @var array<string, ReportTarget> */
    private static array $targets = [];

    /** Registering the same class again replaces it; another class under a taken alias is a mistake and throws. */
    public static function register(ReportTarget $target): void
    {
        $alias = $target->alias();

        if (preg_match('/^[a-z0-9_]{1,40}$/', $alias) !== 1) {
            throw new LogicException("Report target alias [{$alias}] must be lowercase letters, digits or _, up to 40.");
        }

        if (isset(self::$targets[$alias]) && $target::class !== self::$targets[$alias]::class) {
            throw new LogicException("Report target alias [{$alias}] is already registered by ".self::$targets[$alias]::class.'.');
        }

        self::$targets[$alias] = $target;
    }

    public static function forget(string $alias): void
    {
        unset(self::$targets[$alias]);
    }

    public static function get(string $alias): ?ReportTarget
    {
        return self::$targets[$alias] ?? null;
    }

    /** @return array<string, ReportTarget> */
    public static function all(): array
    {
        return self::$targets;
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$targets);
    }
}
