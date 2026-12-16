<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Plan\Options;
use Kit\Process\Runner;
use Kit\Support\Ps;

/**
 * The files of a piece that is not a backend module, in a project that exists: where each comes from in the kit,
 * its text with the placeholders filled, its hash, and the one rule that decides what happens to a file on disk.
 *
 * The rule compares three things: the hash recorded in kit.lock.json (the file as the kit last wrote it), the file
 * on disk, and the kit's file today.
 *   - disk equals the kit's file: nothing to do
 *   - the kit's file equals the recorded one: the kit did not change it; a local edit stays
 *   - disk equals the recorded one: nobody edited it; the kit's file replaces it
 *   - all three differ: the local file stays and the kit's file is written beside it as <file>.kit-new
 */
final class PieceFiles
{
    /** The owner name of a JSON file several pieces build together (as Installer::lockFiles writes it). */
    public const SHARED = '(shared)';

    public const NEW_SUFFIX = '.kit-new';

    /**
     * Files a piece installs once and the project then keeps writing itself (the install rewrites them too). They
     * are never updated and never reported as edited. The second path is where a project made before 2026-12-14
     * has it.
     */
    public const LIVING = ['.docs/current-status.md', 'docs/current-status.md'];

    /**
     * Files of a piece the install changes after copying them: the option envs of every installed backend module
     * are pinned in them (ModuleFiles::testPins). The kit's file is compared and written with the same pins.
     */
    public const PINNED = ['backend/phpunit.xml', 'backend/phpunit.mysql.xml'];

    /**
     * The folders of the module guides: .docs/modules/<module>.md comes from a module's README, not from a piece
     * (docs/modules/ in a project made before 2026-12-14).
     */
    public const MODULE_GUIDES = ['.docs/modules/', 'docs/modules/'];

    /**
     * The kit's content of a file as this project gets it: render(), then, for a phpunit file, the test pins of the
     * installed backend modules in install order (as `kit new` does after it copies the file). A module the kit no
     * longer has is left out.
     *
     * @param  array<string,string>  $values  {{NAME}} => value
     */
    public static function content(ProjectState $state, Catalog $catalog, string $source, string $rel, array $values): string
    {
        return self::pin($state, $catalog, self::render((string) file_get_contents($source), $rel, $values), $rel);
    }

    /** A rendered kit file with the test pins of the installed backend modules, when it is a phpunit file. */
    public static function pin(ProjectState $state, Catalog $catalog, string $text, string $rel): string
    {
        if (! in_array($rel, self::PINNED, true)) {
            return $text;
        }
        foreach ($state->moduleNames() as $name) {
            if ($catalog->has($name)) {
                $text = ModuleFiles::pinText($text, $name, array_values(Ps::list(Ps::prop($catalog->rawInfo($name), 'options'))));
            }
        }

        return $text;
    }

    /**
     * True for a path the kit may write to or delete in a project: relative, with no `..` part, no drive letter and
     * no leading slash. Paths come from the project's own kit.lock.json, which anyone can edit.
     */
    public static function safe(string $rel): bool
    {
        $rel = str_replace('\\', '/', $rel);
        if ($rel === '' || str_starts_with($rel, '/') || preg_match('/^[A-Za-z]:/', $rel) === 1 || str_contains($rel, "\0")) {
            return false;
        }

        return ! in_array('..', explode('/', $rel), true);
    }

    /**
     * Stops when a path is not safe() or, through a link, lands outside the project folder.
     */
    public static function requireInside(ProjectState $state, string $rel): void
    {
        $ok = self::safe($rel);
        if ($ok) {
            // The deepest folder that exists must be inside the project (a link could point elsewhere).
            $dir = dirname($state->path($rel));
            while (! is_dir($dir) && strlen($dir) > strlen($state->root)) {
                $dir = dirname($dir);
            }
            $real = realpath($dir);
            $root = realpath($state->root) ?: $state->root;
            $norm = fn (string $p) => rtrim(str_replace('\\', '/', DIRECTORY_SEPARATOR === '\\' ? mb_strtolower($p) : $p), '/').'/';
            $ok = $real !== false && str_starts_with($norm($real), $norm($root));
            // The file itself must not be a link that leaves the project either.
            $file = file_exists($state->path($rel)) ? realpath($state->path($rel)) : null;
            $ok = $ok && ($file === null || ($file !== false && str_starts_with($norm($file), $norm($root))));
        }
        if (! $ok) {
            throw new KitException("Refusing the path '$rel' (from kit.lock.json or a piece): it is not inside the project folder.");
        }
    }

    /**
     * True for a lock entry that is not a kit file of any piece: the guide of an installed module in .docs/modules/
     * (a lock written before the fix listed them under the docs-modules piece). Such an entry is dropped from the
     * lock and its file is never touched.
     */
    public static function isModuleGuide(ProjectState $state, string $rel): bool
    {
        foreach (self::MODULE_GUIDES as $folder) {
            if (str_starts_with($rel, $folder) && str_ends_with($rel, '.md')) {
                $name = substr($rel, strlen($folder), -3);

                return ! str_contains($name, '/') && Ps::contains($state->moduleNames(), $name);
            }
        }

        return false;
    }

    /** The sentence printed when a command stopped half way (the project's tree was clean before it started). */
    public const UNDO = 'Nothing was committed. To go back to the state before: `git reset --hard` and `git clean -fd` in the project (its tree was clean before).';

    /** sha256 of a text with CRLF made LF, as Installer::lockFiles records it. */
    public static function hash(string $content): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $content));
    }

    /** The hash of a file on disk, null when it is not there. */
    public static function hashFile(string $path): ?string
    {
        return is_file($path) ? self::hash((string) file_get_contents($path)) : null;
    }

    /**
     * Where each file of a piece comes from: project path (with /) => full path in the kit. Its template files
     * (piece.json "template", from the kit's template/ folder; _gitignore lands as .gitignore), then its files/.
     * The kit records in .docs/kit/ are never a piece's files, also when a piece lists a folder around them (`.docs/**`).
     *
     * @return array<string,string>
     */
    public static function sources(string $kitRoot, ResolvedModule $piece): array
    {
        $template = $kitRoot.DIRECTORY_SEPARATOR.'template';
        $out = [];
        foreach ($piece->template as $entry) {
            $entry = str_replace('\\', '/', $entry);
            if (str_ends_with($entry, '/**')) {
                $dir = $template.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, substr($entry, 0, -3));
                foreach (is_dir($dir) ? Fs::files($dir, ['vendor', 'node_modules', '.git']) : [] as $file) {
                    $rel = str_replace('\\', '/', ltrim(substr($file, strlen($template)), '/\\'));
                    if (! str_starts_with($rel, ProjectState::KIT_DIR.'/')) {
                        $out[$rel] = $file;
                    }
                }

                continue;
            }
            $file = $template.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entry);
            if (is_file($file)) {
                $out[$entry === '_gitignore' ? '.gitignore' : $entry] = $file;
            }
        }
        $own = $piece->dir.DIRECTORY_SEPARATOR.'files';
        foreach (is_dir($own) ? Fs::files($own) : [] as $file) {
            $rel = str_replace('\\', '/', ltrim(substr($file, strlen($own)), '/\\'));
            if (isset($out[$rel])) {
                throw new KitException("Piece {$piece->name}: $rel is in its files/ folder and in template/ too");
            }
            $out[$rel] = $file;
        }

        return $out;
    }

    /** True for a file whose placeholders the install fills (Installer::textFiles). */
    public static function isText(string $rel): bool
    {
        $base = basename($rel);

        return str_contains($base, '.')
            && in_array(mb_strtolower(pathinfo($base, PATHINFO_EXTENSION)), Installer::TEXT_EXT, true)
            && ! Ps::contains(['composer.lock', 'package-lock.json'], $base);
    }

    /**
     * The content of a kit file as a project gets it: bytes as they are, or with the placeholders filled when it is
     * a text file that has any.
     *
     * @param  array<string,string>  $values  {{NAME}} => value
     */
    public static function render(string $content, string $rel, array $values): string
    {
        if (! self::isText($rel) || ! str_contains($content, '{{')) {
            return $content;
        }

        return strtr(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content, $values);
    }

    /**
     * The placeholder values of a project that exists: the kit's five as the lock recorded them at creation (so a
     * file added or updated later reads the same as one installed at the start), and the var of every option.
     *
     * @param  list<ResolvedModule>  $pieces  the installed pieces (their options name the vars)
     * @param  array<string,string>  $options  option id => value
     * @return array<string,string> {{NAME}} => value
     */
    public static function values(ProjectState $state, array $pieces, array $options): array
    {
        $lock = $state->lock;
        $kit = is_array($lock['kit'] ?? null) ? $lock['kit'] : [];
        $values = array_combine(Installer::PLACEHOLDERS, [
            (string) ($lock['project'] ?? basename($state->root)),
            (string) ($lock['client'] ?? Ps::str(Ps::prop($state->profile, 'client'))),
            (string) ($lock['createdAt'] ?? Ps::str(Ps::prop($state->profile, 'createdAt'))),
            (string) ($kit['version'] ?? Ps::str(Ps::prop($state->profile, 'kitVersion'))),
            (string) ($kit['commit'] ?? Ps::str(Ps::prop($state->profile, 'kitCommit'))),
        ]);
        foreach (Options::vars($pieces, $options) as $var => $value) {
            $values['{{'.$var.'}}'] = $value;
        }

        return $values;
    }

    /**
     * Puts the kit's content of one file into the project by the rule of this class and records its hash.
     * With $dry nothing is written and the state is not changed.
     *
     * @return string added, same, kept (a local edit stays, the kit did not change the file), updated,
     *                conflict (the kit's file is beside it as .kit-new) or gone (the project deleted the file; it stays deleted)
     */
    public static function place(ProjectState $state, string $rel, string $content, string $owner, bool $dry = false): string
    {
        self::requireInside($state, $rel);
        $path = $state->path($rel);
        $new = self::hash($content);
        $base = $state->files()[$rel]['sha256'] ?? null;
        $disk = self::hashFile($path);

        if ($disk === null && $base !== null) {
            $outcome = 'gone';
        } elseif ($disk === null) {
            $outcome = 'added';
        } elseif ($disk === $new) {
            $outcome = 'same';
        } elseif ($base !== null && $new === $base) {
            $outcome = 'kept';
        } elseif ($base !== null && $disk === $base) {
            $outcome = 'updated';
        } else {
            $outcome = 'conflict';
        }
        if ($dry) {
            return $outcome;
        }
        if ($outcome === 'added' || $outcome === 'updated') {
            Fs::mkdir(dirname($path));
            Fs::write($path, $content);
        } elseif ($outcome === 'conflict') {
            Fs::write($path.self::NEW_SUFFIX, $content);
        }
        // The recorded hash is always the kit's last version of the file, also when the local one was kept.
        $state->setFile($rel, $owner, $new);

        return $outcome;
    }

    /**
     * Takes a file the kit no longer gives this project out of it: deleted when nobody edited it, kept otherwise.
     * Either way the lock stops listing it.
     *
     * @return string deleted, left (edited, so it stays in place) or absent (it was not on disk)
     */
    public static function retire(ProjectState $state, string $rel, bool $dry = false): string
    {
        self::requireInside($state, $rel);
        $path = $state->path($rel);
        $base = $state->files()[$rel]['sha256'] ?? null;
        $disk = self::hashFile($path);
        $outcome = $disk === null ? 'absent' : ($disk === $base ? 'deleted' : 'left');
        if ($dry) {
            return $outcome;
        }
        if ($outcome === 'deleted') {
            if (! @unlink($path)) {
                throw new KitException("Cannot delete $path");
            }
            // A folder left empty goes too (.claude/rules/ when no rule is left).
            for ($dir = dirname($path); strlen($dir) > strlen($state->root) && is_dir($dir) && count(scandir($dir) ?: []) === 2; $dir = dirname($dir)) {
                @rmdir($dir);
            }
        }
        $state->dropFile($rel);

        return $outcome;
    }

    /**
     * Rebuilds the JSON files several pieces share (.claude/settings.json, .mcp.json) from ALL installed pieces. A
     * file edited by hand is kept: the new version is written beside it as <file>.kit-new. A shared file no piece
     * builds any more is deleted when nobody edited it.
     *
     * @param  list<ResolvedModule>  $pieces  every installed piece, in install order
     * @param  array<string,string>  $values  placeholder values
     * @return array<string,string> path => outcome of place() or retire()
     */
    public static function rebuildShared(ProjectState $state, array $pieces, array $values, bool $dry = false): array
    {
        $built = JsonMerge::build($pieces);
        $report = [];
        foreach ($built as $rel => $text) {
            $report[$rel] = self::place($state, $rel, self::render($text, $rel, $values), self::SHARED, $dry);
        }
        foreach ($state->files() as $rel => $file) {
            if (($file['piece'] ?? null) === self::SHARED && ! isset($built[$rel])) {
                $report[$rel] = self::retire($state, (string) $rel, $dry);
            }
        }

        return $report;
    }

    /**
     * One line a person reads for an outcome of place() or retire(), or null when there is nothing to say.
     */
    public static function line(string $rel, string $outcome): ?string
    {
        return match (true) {
            $outcome === 'added' => "added    $rel",
            $outcome === 'updated' => "updated  $rel",
            $outcome === 'conflict' => "kept     $rel (edited in the project); the kit's version is beside it: $rel".self::NEW_SUFFIX,
            $outcome === 'deleted' => "deleted  $rel",
            $outcome === 'left' => "kept     $rel (edited in the project; the kit no longer manages it)",
            $outcome === 'gone' => "skipped  $rel (deleted in the project; it stays deleted)",
            default => null,
        };
    }

    /** The kit's version (the VERSION file). */
    public static function kitVersion(string $kitRoot): string
    {
        return trim((string) @file_get_contents($kitRoot.DIRECTORY_SEPARATOR.'VERSION'));
    }

    /** The kit's short commit, or "unknown" when the kit folder is not itself a git checkout (a Composer install). */
    public static function kitCommit(string $kitRoot, Runner $runner): string
    {
        return KitGit::first($runner, $kitRoot, ['rev-parse', '--short', 'HEAD']) ?? 'unknown';
    }
}
