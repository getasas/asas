<?php

declare(strict_types=1);

namespace Kit;

/**
 * How this copy of the kit got here: from Composer (`composer global config repositories.asas vcs https://github.com/getasas/asas`, then `composer global require "asas/asas:~1.0@beta"`; a folder under
 * vendor/asas/asas that Composer replaces at every update), from a git checkout (our own repository, or a clone), or
 * as a plain copy. It decides what `update-self` says, whether git may be asked about the kit folder, and which
 * folders a plan or a project may be saved in.
 */
final class KitInstall
{
    public const COMPOSER = 'composer';

    public const GIT = 'git';

    public const COPY = 'copy';

    /** The environment variable that forces the kind (tests, and a Composer package built by hand). */
    public const ENV = 'KIT_INSTALL';

    public static function kind(?string $root = null): string
    {
        $forced = getenv(self::ENV);
        if (is_string($forced) && in_array($forced, [self::COMPOSER, self::GIT, self::COPY], true)) {
            return $forced;
        }
        $root ??= Paths::kitRoot();
        if (self::insideVendor($root)) {
            return self::COMPOSER;
        }

        return self::gitDir($root) !== null ? self::GIT : self::COPY;
    }

    /**
     * The kit folders nothing may be saved or created in: the kit's own folder in a Composer install, which Composer
     * replaces at every update (plans and projects, KitUi\PlanPaths). Empty for a git checkout or a plain copy.
     *
     * @return list<string>
     */
    public static function protectedFolders(?string $root = null): array
    {
        $root ??= Paths::kitRoot();

        return self::isComposer($root) ? [$root] : [];
    }

    public static function isComposer(?string $root = null): bool
    {
        return self::kind($root) === self::COMPOSER;
    }

    /** True for `<anything>/vendor/asas/asas`: where Composer puts the package, whatever the home folder is. */
    public static function insideVendor(string $root): bool
    {
        $path = rtrim(str_replace('\\', '/', $root), '/');

        return preg_match('#/vendor/asas/asas$#i', $path) === 1;
    }

    /**
     * The git folder of the kit itself: `<root>/.git` when it is a folder, or the folder a worktree's `.git` file names.
     * Null when the kit folder is not the top of a checkout, so a repository around it (for example a dotfiles
     * repository that holds a Composer home) is never read, and always null for a Composer install.
     */
    public static function gitDir(string $root): ?string
    {
        if (self::insideVendor($root) && getenv(self::ENV) !== self::GIT) {
            return null;
        }
        $dot = rtrim($root, '/\\').DIRECTORY_SEPARATOR.'.git';
        if (is_dir($dot)) {
            return $dot;
        }
        if (is_file($dot)) {
            $text = (string) @file_get_contents($dot);
            if (preg_match('/^gitdir:\s*(.+?)\s*$/m', $text, $m) === 1) {
                $dir = $m[1];
                $absolute = preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/]|/)#', $dir) === 1;
                $dir = $absolute ? $dir : rtrim($root, '/\\').DIRECTORY_SEPARATOR.$dir;

                return is_dir($dir) ? $dir : null;
            }
        }

        return null;
    }
}
