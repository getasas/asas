<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/**
 * Which files /api/open and /api/save may touch (web/README.md, "Which files open and save may touch").
 * A path must be an absolute .json path with no Windows traps (UNC, streams, device names, 8.3 short names); after
 * realpath (the file for open, its folder for save) its folder must be one that may hold a project (lead, 2026-12-16:
 * the plan follows the project folder rule: not a drive root, a system folder, a hidden or "$" part, AppData), or be
 * inside an allowed root (home, a --allow folder) with no "." part or AppData below that root. A folder in $never (the
 * kit's own folder in a Composer install, which Composer replaces at every update) is refused for plans and projects.
 * With $anywhere false (the MCP server, which an AI client drives) only the allowed roots count.
 */
final class PlanPaths
{
    private const RESERVED = '/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])[ .]*(\..*)?$/i';

    /** @var list<string> */
    private array $roots = [];

    private bool $isWindows;

    /** @var list<string> */
    private array $never = [];

    private bool $anywhere;

    /**
     * @param list<string> $roots allowed folders; each is realpath'd, and one that does not exist is dropped
     * @param list<string> $never folders nothing may be saved in or created in (the kit's folder in a Composer install)
     * @param bool $anywhere true: any folder that may hold a project is allowed too; false: only the roots
     */
    public function __construct(array $roots, ?bool $isWindows = null, array $never = [], bool $anywhere = true)
    {
        $this->isWindows = $isWindows ?? PHP_OS_FAMILY === 'Windows';
        $this->anywhere = $anywhere;
        foreach ($never as $folder) {
            $real = is_string($folder) && $folder !== '' ? realpath($folder) : false;
            if ($real !== false && is_dir($real)) {
                $this->never[] = rtrim($real, '\\/');
            }
        }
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
        $this->checkPlace($folder.DIRECTORY_SEPARATOR.$this->basename($path));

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
        $this->checkPlace($real);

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
        $this->checkPlace($full);

        if (is_link($full) || file_exists($full)) {
            $real = realpath($full);
            if ($real === false || ! is_file($real)) {
                throw new UiError('E_FILE', 'Not a regular file: '.$full);
            }
            $this->checkText($real);
            $this->checkPlace($real);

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
        $this->checkPlace($real, true);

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
        $this->checkNever($real);
        if (($problem = $this->folderProblem($real, 'project')) !== null) {
            throw new UiError('E_PATH', $problem);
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

    /**
     * One new folder directly under a Windows drive root ("C:\work"): the root and the name, or null. Text only: nothing is
     * looked at on disk. The drive itself is never the destination, and the name may not be a system name (SYSTEM), hidden
     * or "$", AppData, or hold a character Windows refuses. The new folder still has to pass forProjectFolder() once made.
     *
     * @return array{0: string, 1: string}|null
     */
    public function rootChild(string $dest): ?array
    {
        if (! $this->isWindows || preg_match('#^([A-Za-z]):[\\\\/]+([^\\\\/]+)[\\\\/]*$#', trim($dest), $m) !== 1) {
            return null;
        }
        $name = $m[2];
        if (in_array(strtolower($name), self::SYSTEM, true) || str_starts_with($name, '.') || str_starts_with($name, '$')
            || strcasecmp($name, 'AppData') === 0 || preg_match('#[<>:"|?*\x00-\x1f]#', $name) === 1 || preg_match('/[. ]$/', $name) === 1) {
            return null;
        }

        return [strtoupper($m[1]).':\\', $name];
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
     * Why a real folder cannot hold a project or a plan, or null when it can: not a drive or file system root, not a system
     * folder (right under a root), no part starting with "." or "$", not AppData. $what is "project" or "plan".
     */
    private function folderProblem(string $real, string $what): ?string
    {
        if ($this->isRoot($real)) {
            return 'Pick a folder on the drive, not the drive itself: '.$real;
        }
        $parts = $this->parts($this->isWindows ? substr($real, 2) : $real);
        if (isset($parts[0]) && in_array(strtolower($parts[0]), self::SYSTEM, true)) {
            return "A system folder cannot hold a $what: ".$real;
        }
        foreach ($parts as $part) {
            if (str_starts_with($part, '.') || str_starts_with($part, '$') || strcasecmp($part, 'AppData') === 0) {
                return 'Not in a hidden folder or AppData: '.$real;
            }
        }

        return null;
    }

    /** A folder in $never (the kit's own, in a Composer install) or inside one: refused for plans and projects. @throws UiError E_PATH */
    private function checkNever(string $realFolder): void
    {
        foreach ($this->never as $never) {
            $prefix = $never.DIRECTORY_SEPARATOR;
            $folder = rtrim($realFolder, '\\/').DIRECTORY_SEPARATOR;
            $inside = $this->isWindows ? strncasecmp($folder, $prefix, strlen($prefix)) === 0 : str_starts_with($folder, $prefix);
            if ($inside) {
                throw new UiError('E_PATH', 'Not inside the folder '.Program::name().' is installed in ('.$never.'): Composer replaces it at every update, so a plan or a project saved there would be lost. Choose another folder: '.$realFolder);
            }
        }
    }

    /**
     * The place of a plan file, or of a folder when $isFolder: the kit's own folder never; inside an allowed root (no
     * "." part or AppData below it); else, when $anywhere, any folder that may hold a project. @throws UiError E_PATH
     */
    private function checkPlace(string $real, bool $isFolder = false): void
    {
        $folder = $isFolder ? $real : $this->dirname($real);
        $this->checkNever($folder);
        if (! $isFolder && str_starts_with($this->basename($real), '.')) {
            throw new UiError('E_PATH', 'A plan file name cannot start with a dot: '.$real);
        }
        if ($this->insideRoots($real, $isFolder)) {
            return;
        }
        if ($this->anywhere) {
            $problem = $this->folderProblem($folder, $isFolder ? 'project' : 'plan');
            if ($problem === null) {
                return;
            }
            throw new UiError('E_PATH', $problem.'. Choose another folder.');
        }

        throw new UiError(
            'E_PATH',
            'Not an allowed place: '.$real.'. Plan files and project folders must be under '.implode(' or ', $this->roots)
                .', not in a folder starting with "." or in AppData. Start '.Program::name().' with --allow <folder> to add a folder.',
        );
    }

    /** Inside a root (or the root itself when $rootItself), and below that root no part starts with "." or is AppData. */
    private function insideRoots(string $real, bool $rootItself = false): bool
    {
        foreach ($this->roots as $root) {
            $prefix = rtrim($root, '\\/').DIRECTORY_SEPARATOR;
            $same = $this->isWindows ? strcasecmp($real.DIRECTORY_SEPARATOR, $prefix) === 0 : $real.DIRECTORY_SEPARATOR === $prefix;
            if ($rootItself && $same) {
                return true;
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
                return true;
            }
        }

        return false;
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
