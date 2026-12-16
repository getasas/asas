<?php

declare(strict_types=1);

namespace Kit\Process;

use Kit\KitException;

/**
 * Runs external commands: an argument array (never a shell string), output streamed line by line, exit code returned.
 * stderr is merged into stdout so the caller sees one ordered stream.
 */
final class Runner
{
    /**
     * @param  list<string>  $command  program followed by its arguments
     * @param  callable(string): void|null  $onLine  gets each output line without its line ending
     * @param  array<string,string>|null  $env  extra environment on top of the current one
     * @return int the exit code
     */
    public function run(array $command, ?string $cwd = null, ?callable $onLine = null, ?array $env = null): int
    {
        if ($command === []) {
            throw new KitException('Cannot run an empty command.');
        }
        $command = array_values(array_map('strval', $command));

        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]];
        $process = @proc_open($command, $spec, $pipes, $cwd, $env === null ? null : $env + $this->currentEnv(), ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new KitException('Could not start: '.$command[0]);
        }

        fclose($pipes[0]);
        while (($line = fgets($pipes[1])) !== false) {
            if ($onLine !== null) {
                $onLine(rtrim($line, "\r\n"));
            }
        }
        fclose($pipes[1]);

        return proc_close($process);
    }

    /** Runs a command and returns [exit code, output lines]. */
    public function capture(array $command, ?string $cwd = null, ?array $env = null): array
    {
        $lines = [];
        $code = $this->run($command, $cwd, function (string $line) use (&$lines) {
            $lines[] = $line;
        }, $env);

        return [$code, $lines];
    }

    /** The composer to run: composer.bat on Windows, composer elsewhere. Null when it is not installed. */
    public function findComposer(): ?string
    {
        return $this->find($this->isWindows() ? 'composer.bat' : 'composer') ?? $this->find('composer');
    }

    public function findGit(): ?string
    {
        return $this->find('git');
    }

    /**
     * Full path of a program found on the PATH, or null. On Windows the PATHEXT endings are tried when the name has none.
     * A name with a folder part is checked as it is.
     */
    public function find(string $name): ?string
    {
        $windows = $this->isWindows();
        $exts = [''];
        if ($windows && pathinfo($name, PATHINFO_EXTENSION) === '') {
            $exts = array_merge($exts, array_filter(explode(';', strtolower((string) getenv('PATHEXT') ?: '.exe;.bat;.cmd;.com'))));
        }

        if (str_contains($name, '/') || str_contains($name, '\\')) {
            $dirs = [null];
        } else {
            $dirs = array_filter(explode(PATH_SEPARATOR, (string) getenv($windows ? 'Path' : 'PATH')), fn ($d) => $d !== '');
        }
        foreach ($dirs as $dir) {
            foreach ($exts as $ext) {
                $candidate = ($dir === null ? '' : rtrim($dir, '/\\').DIRECTORY_SEPARATOR).$name.$ext;
                if (is_file($candidate) && ($windows || is_executable($candidate))) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function isWindows(): bool
    {
        return DIRECTORY_SEPARATOR === '\\';
    }

    /** @return array<string,string> */
    private function currentEnv(): array
    {
        return getenv() ?: [];
    }
}
