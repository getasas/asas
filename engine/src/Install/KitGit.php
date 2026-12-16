<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\KitInstall;
use Kit\Process\Runner;
use Symfony\Component\Process\Process;

/**
 * Asks git about the kit's own folder, and only when that folder is itself a git checkout (KitInstall::gitDir). A
 * Composer install has no history, and a git repository around it (a dotfiles repository that holds a Composer home)
 * must never be taken for the kit's: its commit would be recorded in a client's project. The git folder is named
 * explicitly, so an exported GIT_DIR cannot point git elsewhere.
 */
final class KitGit
{
    public static function available(string $kitRoot): bool
    {
        return KitInstall::gitDir($kitRoot) !== null;
    }

    /** The first output line of `git <args>` run in the kit's own checkout; null when there is none or git fails. */
    public static function first(Runner $runner, string $kitRoot, array $args): ?string
    {
        $lines = self::lines($runner, $kitRoot, $args);

        return $lines !== null && trim($lines[0] ?? '') !== '' ? trim($lines[0]) : null;
    }

    /** @return list<string>|null */
    public static function lines(Runner $runner, string $kitRoot, array $args): ?array
    {
        $dir = KitInstall::gitDir($kitRoot);
        $git = $runner->findGit();
        if ($dir === null || $git === null) {
            return null;
        }
        [$code, $lines] = $runner->capture(
            [$git, '-C', $kitRoot, ...$args],
            $kitRoot,
            ['GIT_DIR' => $dir, 'GIT_WORK_TREE' => $kitRoot, 'GIT_CEILING_DIRECTORIES' => dirname($kitRoot)],
        );

        return $code === 0 ? $lines : null;
    }

    /** A file of the kit as it was at a commit (raw bytes), or null when there is no history or the commit does not have it. */
    public static function show(Runner $runner, string $kitRoot, string $commit, string $path): ?string
    {
        $dir = KitInstall::gitDir($kitRoot);
        $git = $runner->findGit();
        if ($dir === null || $git === null) {
            return null;
        }
        $process = new Process([$git, '-C', $kitRoot, 'show', "$commit:$path"], $kitRoot, ['GIT_DIR' => $dir, 'GIT_WORK_TREE' => $kitRoot, 'GIT_CEILING_DIRECTORIES' => dirname($kitRoot)]);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : null;
    }
}
