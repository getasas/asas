<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/**
 * Opens a finished project on this machine (POST /api/run-open): its folder in the file manager, VS Code, a terminal,
 * or Claude Code in a terminal. Only the target of a run that ended "done" is opened. Every program gets an argument
 * array (no shell parses the path); a terminal is started in the folder (its working folder), so the path is never
 * part of a command line a shell reads.
 */
final class Opener
{
    public const WITH = ['folder', 'vscode', 'terminal', 'claude'];

    public function __construct(private readonly string $os)
    {
    }

    /** @return array{ok:true, opened:string, target:string} @throws UiError E_OPEN */
    public function open(string $target, string $with): array
    {
        if (! in_array($with, self::WITH, true)) {
            throw new UiError('E_OPEN', 'Give "with": one of '.implode(', ', self::WITH).'.');
        }
        $real = realpath($target);
        if ($real === false || ! is_dir($real)) {
            throw new UiError('E_OPEN', 'The project folder is not there any more: '.$target);
        }
        $command = $this->command($real, $with);
        if ($command === null) {
            throw new UiError('E_OPEN', $this->missing($with));
        }
        $this->launch($command, $real);

        return ['ok' => true, 'opened' => $with, 'target' => $real];
    }

    /**
     * Starts Claude Code in a new terminal in the document's folder, running `/brd-to-plan <document>` (POST /api/ai-start).
     * The kit's skills must be installed (`install-skills`); they find the kit with its `path` command.
     * Windows only for now. The command goes into a small .cmd file in $scratch (written as UTF-8 with "%" doubled), so
     * no shell parses the document path from our own command line; wt.exe gets only the .cmd path, which must hold no
     * ";" (wt splits its command line there). $doc has passed PlanPaths::forDocument (no double quote, no control
     * character). @throws UiError E_OPEN
     */
    public function claudeOnDocument(string $folder, string $doc, string $scratch): void
    {
        if ($this->os !== 'windows') {
            throw new UiError('E_OPEN', 'Starting Claude Code from the page works on Windows only for now. Copy the command below and run it in a terminal in the document\'s folder.');
        }
        if ($this->which('claude.exe') === null && $this->which('claude.cmd') === null) {
            throw new UiError('E_OPEN', 'Claude Code was not found (the "claude" command is not on the PATH). Install it, or copy the command below and run it in a terminal in the document\'s folder.');
        }
        if (! is_dir($scratch) && ! @mkdir($scratch, 0700, true)) {
            throw new UiError('E_OPEN', 'Could not create the folder for the start file: '.$scratch);
        }
        $bat = rtrim($scratch, '\\/').DIRECTORY_SEPARATOR.'brd-to-plan.cmd';
        if (str_contains($bat, ';') || str_contains($bat, '"')) {
            throw new UiError('E_OPEN', 'The page\'s records folder has a ";" or a double quote in its path: '.$bat);
        }
        $text = self::startFile($folder, $doc);
        if (@file_put_contents($bat, $text) !== strlen($text)) {
            throw new UiError('E_OPEN', 'Could not write the start file: '.$bat);
        }
        $wt = $this->which('wt.exe');
        $this->launch($wt !== null ? [$wt, '-d', '.', 'cmd.exe', '/k', $bat] : ['cmd.exe', '/c', 'start', 'Claude Code', 'cmd.exe', '/k', $bat], $folder);
    }

    /** The .cmd text claudeOnDocument writes: UTF-8 code page, the document's folder, then claude with "%" doubled. */
    public static function startFile(string $folder, string $doc, string $program = 'claude'): string
    {
        $esc = fn (string $s) => str_replace('%', '%%', $s);

        return "@echo off\r\nchcp 65001 >nul\r\ncd /d \"".$esc($folder)."\"\r\n"
            ."echo Claude Code writes the plan for the client document. The page opens it when it is written.\r\n"
            ."echo If Claude does not know /brd-to-plan, install the skills from the page (AI tab) and start again.\r\n"
            .$program." \"/brd-to-plan ".$esc($doc)."\"\r\n";
    }

    /** @return ?list<string> */
    private function command(string $dir, string $with): ?array
    {
        if ($this->os === 'windows') {
            return match ($with) {
                'folder' => ['explorer.exe', $dir],
                'vscode' => ($code = $this->vscodeExe()) !== null ? [$code, $dir] : null,
                'terminal' => ($wt = $this->which('wt.exe')) !== null ? [$wt, '-d', '.'] : ['cmd.exe', '/c', 'start', 'cmd.exe'],
                'claude' => $this->which('claude.exe') === null && $this->which('claude.cmd') === null ? null
                    : (($wt = $this->which('wt.exe')) !== null ? [$wt, '-d', '.', 'cmd.exe', '/k', 'claude'] : ['cmd.exe', '/c', 'start', 'cmd.exe', '/k', 'claude']),
            };
        }
        if ($this->os === 'mac') {
            return match ($with) {
                'folder' => ['open', $dir],
                'vscode' => $this->which('code') !== null ? [(string) $this->which('code'), $dir] : ['open', '-a', 'Visual Studio Code', $dir],
                'terminal' => ['open', '-a', 'Terminal', $dir],
                'claude' => null,
            };
        }

        return match ($with) {
            'folder' => $this->which('xdg-open') !== null ? ['xdg-open', $dir] : null,
            'vscode' => $this->which('code') !== null ? [(string) $this->which('code'), $dir] : null,
            'terminal' => $this->which('x-terminal-emulator') !== null ? ['x-terminal-emulator'] : null,
            'claude' => null,
        };
    }

    private function missing(string $with): string
    {
        return match ($with) {
            'vscode' => 'VS Code was not found on this machine (the "code" command is not on the PATH). Copy the folder path and open it yourself.',
            'claude' => $this->os === 'windows'
                ? 'Claude Code was not found (the "claude" command is not on the PATH). Install it, or copy the command below and run it.'
                : 'Opening Claude Code from the page works on Windows only for now. Copy the command below and run it in a terminal.',
            default => 'This machine has no program the kit knows for this. Copy the folder path and open it yourself.',
        };
    }

    /** Code.exe beside the "code" command on the PATH (bin\code.cmd sits one folder below Code.exe). */
    private function vscodeExe(): ?string
    {
        $cmd = $this->which('code.cmd');
        if ($cmd !== null) {
            $exe = dirname($cmd, 2).DIRECTORY_SEPARATOR.'Code.exe';
            if (is_file($exe)) {
                return $exe;
            }
        }
        $local = getenv('LOCALAPPDATA');
        foreach ([is_string($local) ? $local.'\\Programs\\Microsoft VS Code\\Code.exe' : '', 'C:\\Program Files\\Microsoft VS Code\\Code.exe'] as $exe) {
            if ($exe !== '' && is_file($exe)) {
                return $exe;
            }
        }

        return null;
    }

    /** The full path of a program on the PATH, or null. */
    private function which(string $name): ?string
    {
        $path = getenv('PATH');
        if (! is_string($path) || $path === '') {
            return null;
        }
        foreach (explode(PATH_SEPARATOR, $path) as $dir) {
            $dir = trim($dir, " \"");
            if ($dir === '') {
                continue;
            }
            $full = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$name;
            // file_exists, not is_file: an app alias in WindowsApps (wt.exe) is a reparse point is_file does not see.
            if (file_exists($full) && ! is_dir($full)) {
                return $full;
            }
        }

        return null;
    }

    /**
     * Starts the program and does not wait for it: the process handle is dropped without proc_close, which does not
     * wait (PHP waits only inside proc_close).
     *
     * @param  list<string>  $command
     */
    private function launch(array $command, string $cwd): void
    {
        $null = $this->os === 'windows' ? 'NUL' : '/dev/null';
        $spec = [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']];
        $options = $this->os === 'windows' ? ['bypass_shell' => true, 'create_process_group' => true] : [];
        $process = @proc_open($command, $spec, $pipes, $cwd, null, $options);
        if (! is_resource($process)) {
            throw new UiError('E_OPEN', 'Could not start '.basename($command[0]).'.');
        }
    }
}
