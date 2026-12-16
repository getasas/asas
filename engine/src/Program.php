<?php

declare(strict_types=1);

namespace Kit;

/**
 * What the program is called and how a user types it, learned from how it was started (council 2026-12-15,
 * the decision record of 2026-12-15). `asas` when the kit came from Composer or was started as `asas`; `kit` for
 * our own repository. A text that tells the user to run something uses command(): `asas new ...`, or for our own
 * repository `php "<full path>/engine/bin/kit" new ...` (plain `kit` needs the optional shim). A label uses name().
 */
final class Program
{
    public const ASAS = 'asas';

    public const KIT = 'kit';

    /** Set by `bin/asas` (a constant) or the environment: wins over every guess. */
    public const ENV = 'KIT_PROGRAM';

    private static ?string $forced = null;

    /** For tests: null puts the detection back. */
    public static function force(?string $name): void
    {
        self::$forced = $name;
    }

    public static function name(): string
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        $env = getenv(self::ENV);
        if (is_string($env) && in_array($env, [self::ASAS, self::KIT], true)) {
            return $env;
        }
        if (defined('ASAS_PROGRAM')) {
            return ASAS_PROGRAM === self::ASAS ? self::ASAS : self::KIT;
        }
        if (KitInstall::isComposer()) {
            return self::ASAS;
        }
        $entry = strtolower(pathinfo((string) ($_SERVER['argv'][0] ?? ''), PATHINFO_FILENAME));

        return $entry === self::ASAS ? self::ASAS : self::KIT;
    }

    public static function isAsas(): bool
    {
        return self::name() === self::ASAS;
    }

    /**
     * What to type to run a sub-command of the kit from any folder: `asas new`, or for our own repository the PHP
     * command that always works.
     */
    public static function command(string $sub = ''): string
    {
        $prefix = self::isAsas() ? self::ASAS : 'php '.self::quote(self::entryFile());
        $sub = trim($sub);

        return $sub === '' ? $prefix : $prefix.' '.$sub;
    }

    /** The launcher of this copy: engine/bin/kit. */
    public static function entryFile(): string
    {
        return Paths::kitRoot().DIRECTORY_SEPARATOR.'engine'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'kit';
    }

    private static function quote(string $path): string
    {
        return preg_match('/[\s&()^%!;,]/', $path) === 1 ? '"'.$path.'"' : $path;
    }
}
