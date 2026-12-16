<?php

declare(strict_types=1);

namespace Kit\Doctor;

use Kit\KitInstall;
use Kit\Program;
use Kit\Process\Runner;

/**
 * `asas doctor`: what the kit needs on this machine, each failure with the way to fix it. One source for the command
 * and for the web page (the page's /api/doctor runs `doctor --json`). It reads the machine and changes nothing.
 *
 * A check has a status: ok, warn (the kit works but something will not), fail (the kit or a project it makes will not
 * work) or info (not a problem, shown for the record). Only fail makes the result not ok.
 */
final class Doctor
{
    public const MIN_PHP_ID = 80300;

    /** The PHP extensions the engine itself needs to start (preflight.php checks the same two). */
    public const ENGINE_EXTENSIONS = ['json', 'mbstring'];

    /** What Laravel and Composer need to install and run a project the kit makes; without one `composer install` stops. */
    public const PROJECT_EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'openssl', 'pdo', 'tokenizer', 'xml'];

    /** Helpful, not required: Composer downloads zips faster, the tests use SQLite, the app uses MySQL. */
    public const OPTIONAL_EXTENSIONS = ['zip', 'pdo_sqlite', 'pdo_mysql'];

    /**
     * @param  callable(): ?int|null  $freePort  finds a free port on 127.0.0.1 (the page's own finder by default)
     */
    public function __construct(
        private readonly string $kitRoot,
        private readonly Runner $runner = new Runner(),
        private readonly int $phpVersionId = PHP_VERSION_ID,
        private readonly ?array $extensions = null,
        private $freePort = null,
    ) {
    }

    /** @return array{ok: bool, program: string, version: string, install: string, kitRoot: string, checks: list<array{id: string, label: string, status: string, detail: string, fix: string}>} */
    public function run(): array
    {
        $checks = [
            $this->php(),
            ...$this->extensionChecks(),
            $this->composer(),
            ...$this->git(),
            $this->port(),
            $this->phpOnPath(),
            $this->claude(),
        ];
        $ok = true;
        foreach ($checks as $c) {
            if ($c['status'] === 'fail') {
                $ok = false;
            }
        }

        return [
            'ok' => $ok,
            'program' => Program::name(),
            'version' => trim((string) @file_get_contents($this->kitRoot.DIRECTORY_SEPARATOR.'VERSION')),
            'install' => KitInstall::kind($this->kitRoot),
            'kitRoot' => $this->kitRoot,
            'checks' => $checks,
        ];
    }

    private static function check(string $id, string $label, string $status, string $detail = '', string $fix = ''): array
    {
        return ['id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail, 'fix' => $fix];
    }

    private function php(): array
    {
        $found = intdiv($this->phpVersionId, 10000).'.'.intdiv($this->phpVersionId % 10000, 100).'.'.($this->phpVersionId % 100);
        if ($this->phpVersionId >= self::MIN_PHP_ID) {
            return self::check('php', 'PHP 8.3 or newer', 'ok', 'PHP '.$found);
        }

        return self::check('php', 'PHP 8.3 or newer', 'fail', 'This is PHP '.$found.'.', 'Install PHP 8.3 or newer (Laravel Herd on Windows and Mac, or php.new), open a new terminal, and make sure `php --version` shows it.');
    }

    /** @return list<array> */
    private function extensionChecks(): array
    {
        $loaded = $this->extensions ?? get_loaded_extensions();
        $have = [];
        foreach ($loaded as $ext) {
            $have[strtolower((string) $ext)] = true;
        }
        $missing = fn (array $names) => array_values(array_filter($names, fn ($n) => ! isset($have[$n])));
        $fix = fn (array $names) => 'Enable '.implode(', ', array_map(fn ($n) => 'extension='.$n, $names)).' in php.ini (`php --ini` shows which file), then open a new terminal. With Herd or a PHP package, turn the extension on there.';

        $out = [];
        $engine = $missing(self::ENGINE_EXTENSIONS);
        $out[] = $engine === []
            ? self::check('ext-engine', 'PHP extensions the kit needs (json, mbstring)', 'ok')
            : self::check('ext-engine', 'PHP extensions the kit needs (json, mbstring)', 'fail', 'Missing: '.implode(', ', $engine).'.', $fix($engine));
        $project = $missing(self::PROJECT_EXTENSIONS);
        $out[] = $project === []
            ? self::check('ext-project', 'PHP extensions a Laravel project needs', 'ok')
            : self::check('ext-project', 'PHP extensions a Laravel project needs', 'fail', 'Missing: '.implode(', ', $project).'. Composer would stop when it installs the project.', $fix($project));
        $optional = $missing(self::OPTIONAL_EXTENSIONS);
        $out[] = $optional === []
            ? self::check('ext-optional', 'PHP extensions that help (zip, pdo_sqlite, pdo_mysql)', 'ok')
            : self::check('ext-optional', 'PHP extensions that help (zip, pdo_sqlite, pdo_mysql)', 'warn', 'Missing: '.implode(', ', $optional).'. zip makes Composer faster; pdo_sqlite runs the project tests; pdo_mysql connects the app to MySQL.', $fix($optional));

        return $out;
    }

    private function composer(): array
    {
        $composer = $this->runner->findComposer();
        $fix = 'Install Composer 2 (getcomposer.org), open a new terminal, and check `composer --version`.';
        if ($composer === null) {
            return self::check('composer', 'Composer', 'fail', 'composer was not found on the PATH.', $fix);
        }
        [$code, $lines] = $this->runner->capture([$composer, '--version', '--no-ansi']);
        $line = $this->firstMatching($lines, '/Composer.*version/i');
        if ($code !== 0 || $line === null) {
            return self::check('composer', 'Composer', 'fail', 'composer ('.$composer.') did not answer `--version`.', $fix);
        }
        if (preg_match('/version\s+(\d+)\./i', $line, $m) === 1 && (int) $m[1] < 2) {
            return self::check('composer', 'Composer 2', 'fail', $line, 'Update it: `composer self-update --2`.');
        }

        return self::check('composer', 'Composer 2', 'ok', $line);
    }

    /** @return list<array> */
    private function git(): array
    {
        $git = $this->runner->findGit();
        if ($git === null) {
            return [self::check('git', 'git', 'fail', 'git was not found on the PATH.', 'Install git (git-scm.com), open a new terminal, and check `git --version`. The kit makes the first commit of every project with it.')];
        }
        [$code, $lines] = $this->runner->capture([$git, '--version']);
        $out = [self::check('git', 'git', $code === 0 ? 'ok' : 'fail', trim($lines[0] ?? ''), $code === 0 ? '' : 'git ('.$git.') did not answer `--version`: reinstall it.')];

        $identity = [];
        foreach (['user.name', 'user.email'] as $key) {
            [$c, $l] = $this->runner->capture([$git, 'config', '--get', $key]);
            if ($c !== 0 || trim($l[0] ?? '') === '') {
                $identity[] = $key;
            }
        }
        $out[] = $identity === []
            ? self::check('git-identity', 'git name and e-mail', 'ok')
            : self::check('git-identity', 'git name and e-mail', 'warn', 'Not set: '.implode(', ', $identity).'. The first commit of a project would stop.', 'Run `git config --global user.name "Your Name"` and `git config --global user.email "you@example.com"`.');

        return $out;
    }

    private function port(): array
    {
        $find = $this->freePort ?? [\Kit\Command\UiCommand::class, 'freePort'];
        $port = $find();

        return $port !== null
            ? self::check('port', 'A free port for the web page', 'ok', '127.0.0.1:'.$port.' is free.')
            : self::check('port', 'A free port for the web page', 'fail', 'No port on 127.0.0.1 can be opened.', 'Close the program that holds the ports (a firewall or security tool may block local servers), or use the terminal wizard: `'.Program::command('wizard').'`.');
    }

    private function phpOnPath(): array
    {
        $php = $this->runner->find(DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php') ?? $this->runner->find('php');

        if ($php !== null) {
            // Two PHP versions on one machine are common (Composer's PHP is not always the one on the PATH): say which does what.
            $running = intdiv($this->phpVersionId, 10000).'.'.intdiv($this->phpVersionId % 10000, 100);
            [$code, $lines] = $this->runner->capture([$php, '-r', 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;']);
            $onPath = $code === 0 ? trim((string) ($lines[0] ?? '')) : '';
            if (preg_match('/^\d+\.\d+$/', $onPath) === 1 && version_compare($onPath, '8.3', '<')) {
                return self::check('php-path', '`php` on the PATH', 'warn', $php.' is PHP '.$onPath.', older than 8.3. '.Program::name().' runs on PHP '.$running.', but the project it makes and its commands use this one.', 'Put a PHP 8.3 or newer first on the PATH (Herd does it for you), then open a new terminal.');
            }
            if (preg_match('/^\d+\.\d+$/', $onPath) === 1 && $onPath !== $running) {
                return self::check('php-path', '`php` on the PATH', 'ok', $php.' (PHP '.$onPath.'). '.Program::name().' itself runs on PHP '.$running.'; the project it makes and its commands use the `php` on the PATH, so both must be 8.3 or newer.');
            }

            return self::check('php-path', '`php` on the PATH', 'ok', $php);
        }

        return self::check('php-path', '`php` on the PATH', 'warn', 'No `php` command was found on the PATH.', 'Add the folder of php to the PATH (Herd does it for you), open a new terminal. A project\'s artisan commands and Claude Code hooks call `php`.');
    }

    private function claude(): array
    {
        $claude = $this->runner->find(DIRECTORY_SEPARATOR === '\\' ? 'claude.exe' : 'claude') ?? $this->runner->find('claude') ?? $this->runner->find('claude.cmd');

        return $claude !== null
            ? self::check('claude', 'Claude Code (optional)', 'info', 'Found: '.$claude.'. `'.Program::command('install-skills').'` lets it start a project from a plan.')
            : self::check('claude', 'Claude Code (optional)', 'info', 'Not found. It is needed only to write a plan from a client document with AI; everything else works without it.');
    }

    /** @param  list<string>  $lines */
    private function firstMatching(array $lines, string $pattern): ?string
    {
        foreach ($lines as $line) {
            if (preg_match($pattern, $line) === 1) {
                return trim($line);
            }
        }

        return null;
    }
}
