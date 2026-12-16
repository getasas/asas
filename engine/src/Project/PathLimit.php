<?php

declare(strict_types=1);

namespace Kit\Project;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\Install\Fs;
use Kit\Install\PieceFiles;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;

/**
 * Windows stops a path at 260 characters (MAX_PATH, the end mark included) unless long paths are on. A project whose folder
 * is too deep fails late, at git's first commit, with "Filename too long" and no hint. This checks before anything is
 * created (found by a stranger trial, 2026-12-16): the folder the project is made in, plus the longest path the project
 * will really hold. Other systems have no such limit here.
 *
 * Long paths are allowed when both the system and git say yes: LongPathsEnabled in the registry and git's
 * core.longpaths. They are only read; nothing about the person's settings is ever changed.
 */
final class PathLimit
{
    /** The longest path Windows takes without long paths: MAX_PATH 260 minus the end mark. */
    public const MAX = 259;

    /** `.git\objects\xx\` and the 38 characters of an object name: what git writes in every project. */
    private const GIT_OBJECT = 55;

    /**
     * The longest path the project holds below its folder, in characters (a folder and a file are counted the same way):
     * git's own files and the files the template and the chosen pieces and modules put in. vendor/ is left out on purpose:
     * it is not in git, and Composer wrote a 354-character path in the trial; only git failed.
     *
     * @param  list<ResolvedModule>  $modules  the chosen modules and pieces
     */
    public static function longestInside(string $kitRoot, array $modules): int
    {
        $best = self::GIT_OBJECT;
        $consider = function (string $rel) use (&$best): void {
            $best = max($best, mb_strlen(str_replace('/', '\\', ltrim($rel, '/\\')), 'UTF-8'));
        };

        $chosen = array_map(fn (ResolvedModule $m) => mb_strtolower($m->name), $modules);
        $left = self::leftOut($kitRoot, $chosen);

        // The template, minus the files of the pieces that were not chosen (the installer deletes those).
        $template = $kitRoot.DIRECTORY_SEPARATOR.'template';
        foreach (is_dir($template) ? Fs::files($template, ['vendor', 'node_modules', '.git']) : [] as $file) {
            $rel = str_replace('\\', '/', ltrim(substr($file, strlen($template)), '/\\'));
            if (! self::isLeftOut($rel, $left)) {
                $consider($rel);
            }
        }

        foreach ($modules as $m) {
            if ($m->isModule()) {
                $base = $m->type === 'copy-in' ? 'backend' : 'backend/modules/'.$m->studly;
                $root = $m->type === 'copy-in' ? $m->dir.DIRECTORY_SEPARATOR.'files' : $m->dir;
                foreach (is_dir($root) ? Fs::files($root, ['vendor', 'node_modules', '.git']) : [] as $file) {
                    $rel = str_replace('\\', '/', ltrim(substr($file, strlen($root)), '/\\'));
                    if ($m->type !== 'copy-in' && str_starts_with($rel, 'links/')) {
                        // A link's files land in the module's folder once the other module is there too: links/<other>/<path>.
                        $rel = substr($rel, strlen('links/'));
                        $rel = str_contains($rel, '/') ? substr($rel, (int) strpos($rel, '/') + 1) : $rel;
                    }
                    $consider($base.'/'.$rel);
                }
            } else {
                foreach (array_keys(PieceFiles::sources($kitRoot, $m)) as $rel) {
                    $consider($rel);
                }
            }
        }

        return $best;
    }

    /**
     * Why this target cannot be made on this machine, or null when it can (always null off Windows).
     *
     * @param  list<ResolvedModule>  $modules
     */
    public static function refusal(string $kitRoot, string $target, array $modules, ?Runner $runner = null, ?bool $windows = null, ?bool $longPaths = null): ?string
    {
        if (! ($windows ?? DIRECTORY_SEPARATOR === '\\')) {
            return null;
        }
        $inside = self::longestInside($kitRoot, $modules);
        $length = mb_strlen($target, 'UTF-8');
        if ($length + 1 + $inside <= self::MAX) {
            return null;
        }
        if ($longPaths ?? self::longPathsOn($runner ?? new Runner())) {
            return null;
        }
        $room = self::MAX - 1 - $inside;

        return "The project folder is too deep for Windows. $target is $length characters, and Windows stops a path at ".(self::MAX + 1).' characters. '
            ."This project has files with paths of up to $inside characters below its folder, so the project folder, with its name, may be at most $room characters; otherwise git stops at the end with \"Filename too long\". "
            .'Choose a shorter folder (for example C:\\work) and run '.Program::command('new').' again. '
            .'To keep this folder instead, turn on Windows long paths (the LongPathsEnabled setting) and run `git config --global core.longpaths true`.';
    }

    /** True when Windows long paths and git's core.longpaths are both on. Read only. */
    public static function longPathsOn(Runner $runner): bool
    {
        [$code, $lines] = $runner->capture(['reg', 'query', 'HKLM\\SYSTEM\\CurrentControlSet\\Control\\FileSystem', '/v', 'LongPathsEnabled']);
        if ($code !== 0 || preg_match('/LongPathsEnabled\s+REG_DWORD\s+0x1\b/i', implode("\n", $lines)) !== 1) {
            return false;
        }
        $git = $runner->findGit() ?? 'git';
        [$code, $lines] = $runner->capture([$git, 'config', '--get', 'core.longpaths']);

        return $code === 0 && in_array(strtolower(trim((string) ($lines[0] ?? ''))), ['true', '1', 'yes', 'on'], true);
    }

    /**
     * The template entries of the pieces that were not chosen: a folder prefix (ending in /) or a file.
     *
     * @param  list<string>  $chosen  lower-case names
     * @return list<string>
     */
    private static function leftOut(string $kitRoot, array $chosen): array
    {
        $out = [];
        $catalog = new Catalog(Paths::modulesOptional($kitRoot));
        foreach ($catalog->pieceNames() as $name) {
            if (in_array(mb_strtolower($name), $chosen, true)) {
                continue;
            }
            foreach (Ps::list(Ps::prop($catalog->rawInfo($name), 'template')) as $entry) {
                $entry = str_replace('\\', '/', Ps::str($entry));
                $out[] = str_ends_with($entry, '/**') ? substr($entry, 0, -2) : $entry;
            }
        }

        return $out;
    }

    /** @param  list<string>  $left */
    private static function isLeftOut(string $rel, array $left): bool
    {
        foreach ($left as $entry) {
            if ($rel === $entry || (str_ends_with($entry, '/') && str_starts_with($rel, $entry))) {
                return true;
            }
        }

        return false;
    }
}
