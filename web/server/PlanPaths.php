<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/**
 * Which files /api/open and /api/save may touch (web/README.md, "Which files open and save may touch").
 * A path must be an absolute .json path with no Windows traps (UNC, streams, device names, 8.3 short names); after
 * realpath (the file for open, its folder for save) it must be inside an allowed root, and below that root no part may
 * start with "." or be "AppData".
 */
final class PlanPaths
{
    private const RESERVED = '/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])[ .]*(\..*)?$/i';

    /** @var list<string> */
    private array $roots = [];

    private bool $isWindows;

    /** @param list<string> $roots allowed folders; each is realpath'd, and one that does not exist is dropped */
    public function __construct(array $roots, ?bool $isWindows = null)
    {
        $this->isWindows = $isWindows ?? PHP_OS_FAMILY === 'Windows';
        foreach ($roots as $root) {
            $real = is_string($root) && $root !== '' ? realpath($root) : false;
            if ($real !== false && is_dir($real) && ! in_array($real, $this->roots, true)) {
                $this->roots[] = $real;
            }
        }
    }

    /** @return list<string> */
    public function roots(): array
    {
        return $this->roots;
    }

    /** The resolved full path of an existing plan file the page may read. @throws UiError E_PATH or E_FILE */
    public function forOpen(string $path): string
    {
        $this->checkText($path);
        $folder = $this->realFolder($path);
        $this->checkInside($folder.DIRECTORY_SEPARATOR.$this->basename($path));

        $full = $folder.DIRECTORY_SEPARATOR.$this->basename($path);
        if (! file_exists($full)) {
            throw new UiError('E_FILE', 'File not found: '.$full);
        }
        $real = realpath($full);
        if ($real === false || ! is_file($real)) {
            throw new UiError('E_FILE', 'Not a regular file: '.$full);
        }
        // A link or junction may point elsewhere: the target must pass the same rules.
        $this->checkText($real);
        $this->checkInside($real);

        return $real;
    }

    /**
     * The full path a plan may be written to: realpath of the folder plus the file name, or the file's own realpath when
     * it exists already (so a link is checked, and written, at its target). @throws UiError E_PATH or E_FILE
     */
    public function forSave(string $path): string
    {
        $this->checkText($path);
        $full = $this->realFolder($path).DIRECTORY_SEPARATOR.$this->basename($path);
        $this->checkInside($full);

        if (is_link($full) || file_exists($full)) {
            $real = realpath($full);
            if ($real === false || ! is_file($real)) {
                throw new UiError('E_FILE', 'Not a regular file: '.$full);
            }
            $this->checkText($real);
            $this->checkInside($real);

            return $real;
        }

        return $full;
    }

    /**
     * The resolved folder a project may be created in (the run-start destination): the save folder rules without the
     * .json ending. The folder must exist; it may be a root itself, never a drive or file system root.
     *
     * @throws UiError E_PATH
     */
    public function forFolder(string $path): string
    {
        $this->checkText($path, false);
        $real = realpath($path);
        if ($real === false || ! is_dir($real)) {
            throw new UiError('E_PATH', 'Folder not found: '.$path);
        }
        // A link or junction may point elsewhere: the target must pass the same rules.
        $this->checkText($real, false);
        $real = rtrim($real, '\\/');
        if ($real === '' || preg_match('#^[A-Za-z]:$#', $real)) {
            throw new UiError('E_PATH', 'A drive or file system root is not allowed: '.$path);
        }
        $this->checkInside($real, true);

        return $real;
    }

    /** The most folders the picker lists in one folder. */
    private const MAX_FOLDERS = 400;

    /** Folders right under a drive or file system root that hold the system: never a project folder. */
    private const SYSTEM = [
        'windows', 'program files', 'program files (x86)', 'programdata', '$recycle.bin', 'system volume information',
        'recovery', 'perflogs', 'boot', 'bin', 'sbin', 'etc', 'usr', 'lib', 'lib32', 'lib64', 'libx32', 'proc', 'sys',
        'dev', 'run', 'var', 'private', 'system', 'library', 'applications', 'cores', 'snap',
    ];

    /**
     * The folder kit ui creates a project in (lead, 2026-12-14: any folder on the machine, not only the allowed roots).
     * The text rules of forFolder; the folder must exist; never a drive or file system root, a system folder (SYSTEM,
     * right under a root), a part starting with "." or "$", or AppData. Links and junctions are checked at their target.
     *
     * @throws UiError E_PATH
     */
    public function forProjectFolder(string $path): string
    {
        $this->checkText($path, false);
        $real = realpath($path);
        if ($real === false || ! is_dir($real)) {
            throw new UiError('E_PATH', 'Folder not found: '.$path);
        }
        $this->checkText($real, false);
        $real = $this->isRoot($real) ? $real : rtrim($real, '\\/');
        if ($this->isRoot($real)) {
            throw new UiError('E_PATH', 'Pick a folder on the drive, not the drive itself: '.$real);
        }
        $parts = $this->parts($this->isWindows ? substr($real, 2) : $real);
        if (isset($parts[0]) && in_array(strtolower($parts[0]), self::SYSTEM, true)) {
            throw new UiError('E_PATH', 'A system folder cannot hold a project: '.$real);
        }
        foreach ($parts as $part) {
            if (str_starts_with($part, '.') || str_starts_with($part, '$') || strcasecmp($part, 'AppData') === 0) {
                throw new UiError('E_PATH', 'Not in a hidden folder or AppData: '.$real);
            }
        }

        return $real;
    }

    /**
     * The folder picker of "Create it in", one level at a time, over the whole machine. With no path: home, then every
     * drive (Windows) or "/" (others). With a path: a drive or file system root, or a folder that passes
     * forProjectFolder; its subfolders that may be opened; its parent; and whether it may hold a project. Reads only.
     *
     * With $docs, the client documents in the folder too (DOC_TYPES, the files forDocument accepts), under "files".
     *
     * @return array{path: ?string, parent: ?string, usable: bool, folders: list<array{name: string, path: string}>, more: bool, files?: list<array{name: string, path: string}>}
     *
     * @throws UiError E_PATH
     */
    public function folders(?string $path, bool $docs = false): array
    {
        $none = $docs ? ['files' => []] : [];
        if ($path === null || trim($path) === '') {
            return ['path' => null, 'parent' => null, 'usable' => false, 'folders' => $this->places(), 'more' => false] + $none;
        }
        $real = $this->browsable(trim($path));
        $root = $this->isRoot($real);
        $out = [];
        $files = [];
        $more = false;
        foreach (@scandir($real) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $full = ($root ? rtrim($real, '\\/') : $real).DIRECTORY_SEPARATOR.$name;
            if ($docs && ! $root && count($files) < self::MAX_FOLDERS && $this->isDocName($name) && @is_file($full)) {
                $files[] = ['name' => $name, 'path' => $full];

                continue;
            }
            if (! @is_dir($full)) {
                continue;
            }
            try {
                $ok = $this->forProjectFolder($full);
            } catch (UiError) {
                continue;
            }
            if (count($out) >= self::MAX_FOLDERS) {
                $more = true;
                if ($docs) {
                    continue; // the documents after the 400th folder are still listed
                }
                break;
            }
            $out[] = ['name' => $name, 'path' => $ok];
        }
        usort($out, fn (array $x, array $y) => strnatcasecmp($x['name'], $y['name']));
        $parent = null;
        if (! $root) {
            try {
                $parent = $this->browsable(dirname($real));
            } catch (UiError) {
            }
        }

        if ($docs) {
            usort($files, fn (array $x, array $y) => strnatcasecmp($x['name'], $y['name']));
        }

        return ['path' => $real, 'parent' => $parent, 'usable' => ! $root, 'folders' => $out, 'more' => $more] + ($docs ? ['files' => $files] : []);
    }

    /** The client documents kit brd:text reads (a folder of Markdown files is left to the terminal). */
    public const DOC_TYPES = ['docx', 'pdf', 'md', 'markdown', 'txt'];

    /** A document name the picker lists: a DOC_TYPES ending, not hidden, not an Office lock file (~$name). */
    private function isDocName(string $name): bool
    {
        return ! str_starts_with($name, '.') && ! str_starts_with($name, '~$')
            && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::DOC_TYPES, true);
    }

    /**
     * A client document Claude Code may be started on (POST /api/ai-start): an existing DOC_TYPES file whose folder
     * passes forProjectFolder. The path goes into a command line, so a double quote or a control character is refused.
     * Returns its realpath. @throws UiError E_PATH or E_FILE
     */
    public function forDocument(string $path): string
    {
        $this->checkText($path, false);
        $real = realpath($path);
        if ($real === false || ! is_file($real)) {
            throw new UiError('E_FILE', 'File not found: '.$path);
        }
        $this->checkText($real, false);
        if (preg_match('#["\x00-\x1f]#', $real)) {
            throw new UiError('E_PATH', 'The document path holds a double quote or a control character; rename the file or its folder: '.$real);
        }
        if (! $this->isDocName($this->basename($real))) {
            throw new UiError('E_FILE', 'Pick a Word (.docx), PDF, Markdown or text file: '.$real);
        }
        $this->forProjectFolder($this->dirname($real));

        return $real;
    }

    /** A drive or file system root, or a folder that passes forProjectFolder. @throws UiError E_PATH */
    private function browsable(string $path): string
    {
        $this->checkText($path, false);
        $real = realpath($path);
        if ($real !== false && is_dir($real) && $this->isRoot($real)) {
            return $this->isWindows ? strtoupper($real[0]).':\\' : '/';
        }

        return $this->forProjectFolder($path);
    }

    private function isRoot(string $real): bool
    {
        return $this->isWindows ? (bool) preg_match('#^[A-Za-z]:[\\\\/]?$#', $real) : rtrim($real, '/') === '';
    }

    /** @return list<array{name: string, path: string}> home (when it is usable), then every drive or "/" */
    private function places(): array
    {
        $out = [];
        $home = getenv('USERPROFILE') ?: getenv('HOME');
        if (is_string($home) && $home !== '') {
            try {
                $out[] = ['name' => 'Home ('.$this->forProjectFolder($home).')', 'path' => $this->forProjectFolder($home)];
            } catch (UiError) {
            }
        }
        if (! $this->isWindows) {
            $out[] = ['name' => '/', 'path' => '/'];

            return $out;
        }
        foreach (range('A', 'Z') as $letter) {
            if (@is_dir($letter.':\\')) {
                $out[] = ['name' => $letter.':\\', 'path' => $letter.':\\'];
            }
        }

        return $out;
    }

    /**
     * The rules that need no file system: absolute, .json (for a file), no UNC, no stream colon, no device name, no 8.3
     * short name.
     */
    private function checkText(string $path, bool $json = true): void
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new UiError('E_PATH', $json ? 'Give the full path of a .json plan file.' : 'Give the full path of a folder.');
        }
        if (str_starts_with($path, '\\\\') || str_starts_with($path, '//') || ($this->isWindows && preg_match('#^[\\\\/]{2}#', $path))) {
            throw new UiError('E_PATH', 'Network (UNC) paths are not allowed: '.$path);
        }
        if ($this->isWindows) {
            if (! preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
                throw new UiError('E_PATH', 'The path must be absolute (for example C:\\Users\\me\\plan.json): '.$path);
            }
            $rest = substr($path, 2);
        } else {
            if (! str_starts_with($path, '/')) {
                throw new UiError('E_PATH', 'The path must be absolute (for example /home/me/plan.json): '.$path);
            }
            $rest = $path;
        }
        if (str_contains($rest, ':')) {
            throw new UiError('E_PATH', 'A ":" is only allowed after the drive letter: '.$path);
        }
        if ($json && strtolower(substr($path, -5)) !== '.json') {
            throw new UiError('E_PATH', 'Only .json plan files can be opened or saved: '.$path);
        }
        foreach ($this->parts($rest) as $part) {
            if (preg_match(self::RESERVED, $part)) {
                throw new UiError('E_PATH', 'A device name ('.$part.') is not allowed in the path: '.$path);
            }
            if (preg_match('/~\d/', $part)) {
                throw new UiError('E_PATH', 'Short (8.3) names like '.$part.' are not allowed; give the full name: '.$path);
            }
        }
    }

    /** realpath of the file's folder, which must exist, without a trailing separator (C:\ gives "C:"). */
    private function realFolder(string $path): string
    {
        $folder = $this->dirname($path);
        $real = realpath($folder);
        if ($real === false || ! is_dir($real)) {
            throw new UiError('E_PATH', 'Folder not found: '.$folder);
        }

        return rtrim($real, '\\/');
    }

    /**
     * The resolved path must be inside a root (or be the root itself when $rootItself), and below that root no part
     * starts with "." or is AppData.
     */
    private function checkInside(string $real, bool $rootItself = false): void
    {
        foreach ($this->roots as $root) {
            $prefix = rtrim($root, '\\/').DIRECTORY_SEPARATOR;
            $same = $this->isWindows ? strcasecmp($real.DIRECTORY_SEPARATOR, $prefix) === 0 : $real.DIRECTORY_SEPARATOR === $prefix;
            if ($rootItself && $same) {
                return;
            }
            $inside = $this->isWindows
                ? strncasecmp($real, $prefix, strlen($prefix)) === 0
                : str_starts_with($real, $prefix);
            if (! $inside) {
                continue;
            }
            $hidden = false;
            foreach ($this->parts(substr($real, strlen($prefix))) as $part) {
                if (str_starts_with($part, '.') || strcasecmp($part, 'AppData') === 0) {
                    $hidden = true;
                    break;
                }
            }
            if (! $hidden) {
                return;
            }
        }

        throw new UiError(
            'E_PATH',
            'Not an allowed place: '.$real.'. Plan files and project folders must be under '.implode(' or ', $this->roots)
                .', not in a folder starting with "." or in AppData. Start '.Program::name().' ui with --allow <folder> to add a folder.',
        );
    }

    /** @return list<string> */
    private function parts(string $path): array
    {
        $split = $this->isWindows ? preg_split('#[\\\\/]#', $path) : explode('/', $path);

        return array_values(array_filter($split ?: [], fn ($p) => $p !== ''));
    }

    private function basename(string $path): string
    {
        $parts = $this->parts($path);

        return (string) end($parts);
    }

    private function dirname(string $path): string
    {
        $cut = $this->isWindows ? max(strrpos($path, '\\'), strrpos($path, '/')) : strrpos($path, '/');
        $folder = substr($path, 0, (int) $cut);
        if ($this->isWindows && preg_match('#^[A-Za-z]:$#', $folder)) {
            return $folder.'\\';
        }

        return $folder === '' ? '/' : $folder;
    }
}
