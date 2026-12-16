<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\KitInstall;
use Kit\Paths;
use KitUi\Runs;
use Kit\Program;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

// The run folders (web/server/Runs.php) are shared with the page's server; execute() refuses to start without it.
if (is_file(dirname(__DIR__, 3).'/web/server/Runs.php')) {
    require_once dirname(__DIR__, 3).'/web/server/Runs.php';
}

/**
 * `kit ui`: the plan-review page (web/README.md). Starts `php -S 127.0.0.1:<port>` with web/server/router.php, a fresh
 * random token in its environment, and a watchdog that stops that server if kit ui dies; prints (and opens) the link.
 * Every 200 ms it launches the `kit new` runs the page asked for (web/README.md, "Run API"): the server never starts
 * them. Ctrl+C stops the server; a running install goes on by itself.
 */
#[AsCommand(name: 'ui', description: 'Open the plan-review page in the browser (a local server on 127.0.0.1)')]
final class UiCommand extends Command
{
    private bool $stop = false;

    protected function configure(): void
    {
        $this
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port on 127.0.0.1 (default: a free one)')
            ->addOption('no-open', null, InputOption::VALUE_NONE, 'Do not open the browser; only print the link')
            ->addOption('allow', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Also allow plan files and project folders under this folder, even a hidden one (repeatable). Any other folder that may hold a project works without it: not a drive root, system folder, hidden folder or AppData');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $error = fn (string $text) => $output->writeln('<error>'.OutputFormatter::escape($text).'</error>');

        $allow = [];
        foreach ((array) $input->getOption('allow') as $dir) {
            $real = realpath((string) $dir);
            if ($real === false || ! is_dir($real)) {
                $error('--allow '.$dir.': not an existing folder.');

                return Command::FAILURE;
            }
            $allow[] = $real;
        }

        $kitRoot = Paths::kitRoot();
        foreach (['router.php', 'Runs.php', 'watchdog.php'] as $file) {
            if (! is_file($kitRoot.'/web/server/'.$file)) {
                $error(Program::name().' ui cannot start: web/server/'.$file.' is missing from the kit.');

                return Command::FAILURE;
            }
        }
        require_once $kitRoot.'/web/server/Runs.php';

        $portOption = $input->getOption('port');
        if ($portOption !== null) {
            if (! ctype_digit((string) $portOption) || (int) $portOption < 1 || (int) $portOption > 65535) {
                $error('--port must be a number from 1 to 65535.');

                return Command::FAILURE;
            }
        }

        $runsRoot = Runs::defaultRoot(getenv() ?: []);
        if (! is_dir($runsRoot) && ! @mkdir($runsRoot, 0700, true) && ! is_dir($runsRoot)) {
            $error(Program::name().' ui cannot create its runs folder: '.$runsRoot);

            return Command::FAILURE;
        }
        $stateDir = dirname($runsRoot);
        foreach (self::stopStaleServers($stateDir) as $pid) {
            $output->writeln('Stopped an old '.Program::name().' ui server that was left running (pid '.$pid.').');
        }

        if ($portOption !== null) {
            $port = (int) $portOption;
            if (! self::portIsFree($port)) {
                $error('Port '.$port.' on 127.0.0.1 is in use. Fix: give another --port, or leave it out to use a free one.');

                return Command::FAILURE;
            }
        } else {
            $port = self::freePort();
            if ($port === null) {
                $error(Program::name().' ui could not find a free port on 127.0.0.1. Fix: close what uses the ports, or run `'.Program::command('doctor').'` to see which.');

                return Command::FAILURE;
            }
        }

        $token = bin2hex(random_bytes(16));
        $parentEnv = getenv() ?: [];
        $env = self::serverEnv($parentEnv, $token, $port, $kitRoot, self::roots(self::homeFolder(), $kitRoot, $allow), $runsRoot);
        $null = self::nullDevice();
        $process = @proc_open(
            self::serverCommand(PHP_BINARY, $port, $kitRoot),
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            $kitRoot,
            $env,
            // Own process group on Windows: Ctrl+C reaches only kit ui, which then stops the server itself.
            ['bypass_shell' => true, 'create_process_group' => true],
        );
        if (! is_resource($process)) {
            $error(Program::name().' ui could not start the PHP server ('.PHP_BINARY.').');

            return Command::FAILURE;
        }

        if (! self::waitForServer($process, $port, 3.0)) {
            self::stopProcess($process);
            $error('The PHP server did not start on 127.0.0.1:'.$port.'.');

            return Command::FAILURE;
        }

        // The watchdog kills the server when kit ui dies without stopping it (a hard kill, a crash).
        $serverPid = (int) proc_get_status($process)['pid'];
        $watchdog = self::startWatchdog(PHP_BINARY, $kitRoot, $serverPid);
        $record = self::writeRecord($stateDir, $port, (int) getmypid(), $serverPid);

        $url = self::url($port, $token);
        $output->writeln(self::linkBlock($port, $url), OutputInterface::OUTPUT_RAW);
        if (! $input->getOption('no-open')) {
            $output->writeln(self::openBrowser($url)
                ? 'The browser was asked to open this link. If no page shows, open the link above yourself.'
                : 'Could not open the browser: open the link above yourself.');
        }

        $runs = new Runs($runsRoot);
        $live = self::liveRun($runs);
        if ($live !== null) {
            $output->writeln('A project is being created: '.($live['project'] ?? '?').' ('.$live['state'].', run '.$live['run'].'). The page shows it.');
            $output->writeln('  Its log: '.$runsRoot.DIRECTORY_SEPARATOR.$live['run'].DIRECTORY_SEPARATOR.'events.ndjson.log');
        }
        $output->writeln('Press Ctrl+C to stop.');

        $children = [];
        $code = Command::SUCCESS;
        $this->listenForStop();
        while (! $this->stop) {
            if (! proc_get_status($process)['running']) {
                // Ctrl+C may reach the child first (Unix): give the handler a moment before calling it a crash.
                usleep(300000);
                if ($this->stop) {
                    break;
                }
                $error('The PHP server stopped by itself. '.Program::name().' ui stopped.');
                $code = Command::FAILURE;
                break;
            }
            self::launchPending($runsRoot, PHP_BINARY, $kitRoot, $parentEnv, $children);
            self::reapChildren($children);
            usleep(200000);
        }

        self::stopWatchdog($watchdog);
        self::stopProcess($process);
        if ($record !== null) {
            @unlink($record);
        }
        self::reapChildren($children);
        if ($code === Command::SUCCESS) {
            $output->writeln(Program::name().' ui stopped.');
        }
        $live = self::liveRun($runs);
        if ($live !== null) {
            $dir = $runsRoot.DIRECTORY_SEPARATOR.$live['run'].DIRECTORY_SEPARATOR;
            $output->writeln('The install of '.($live['project'] ?? 'the project').' goes on by itself (run '.$live['run'].', '.($live['target'] ?? '').').');
            $output->writeln('  To cancel it, create this file: '.$dir.'events.ndjson.cancel');
            $output->writeln('  Its log: '.$dir.'events.ndjson.log');
            $output->writeln('  Run '.Program::command('ui').' again to follow it.');
        }

        return $code;
    }

    /** The link block: always printed, whether or not the browser opens. */
    public static function linkBlock(int $port, string $url): string
    {
        return Program::name().' ui running on 127.0.0.1:'.$port."\n\nOpen this link in your browser:\n    ".$url."\n";
    }

    /** @return array{run:string, state:string, target:?string, project:?string, created:?string, plan:?string, destination:?string, replaceFailed:bool}|null */
    private static function liveRun(Runs $runs): ?array
    {
        try {
            return $runs->current()['live'];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Takes every waiting request in the runs folder and launches its `kit new` (Runs::kitNewCommand, Runs::launch).
     * kit ui does this, not the server: kit ui holds no listening socket for the install to inherit.
     *
     * @param  array<string,string>  $env  kit ui's environment (composer must be found)
     * @param  array<string,resource>  $children  run folder => process, for reapChildren
     * @return list<string> the run folders launched
     */
    public static function launchPending(string $runsRoot, string $php, string $kitRoot, array $env, array &$children, string $osFamily = PHP_OS_FAMILY): array
    {
        $launched = [];
        foreach (Runs::pending($runsRoot) as $dir) {
            $request = Runs::takeRequest($dir);
            if ($request === null) {
                continue;
            }
            $setsid = $osFamily === 'Windows' ? null : self::findOnPath('setsid');
            $started = Runs::launch($dir, Runs::kitNewCommand($php, $kitRoot, $dir, $request, $osFamily, $setsid), $kitRoot, $env, $osFamily);
            if ($started !== null) {
                $children[$dir] = $started[0];
                $launched[] = $dir;
            }
        }

        return $launched;
    }

    /**
     * Writes exit.json for each launched run that has ended while kit ui watched it. Runs still going are left as
     * they are: kit ui never waits for them and never stops them.
     *
     * @param  array<string,resource>  $children
     */
    public static function reapChildren(array &$children): void
    {
        foreach ($children as $dir => $child) {
            $status = proc_get_status($child);
            if ($status['running']) {
                continue;
            }
            Runs::writeExit($dir, (int) $status['exitcode']);
            proc_close($child);
            unset($children[$dir]);
        }
    }

    public static function findOnPath(string $name): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $file = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$name;
            if ($dir !== '' && is_file($file) && is_executable($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Starts the watchdog (web/server/watchdog.php) with a stdin pipe: it kills the server when that pipe ends without
     * a "stop" line.
     *
     * @return array{0:resource, 1:resource}|null the process and the pipe kit ui writes to
     */
    public static function startWatchdog(string $php, string $kitRoot, int $serverPid): ?array
    {
        $null = self::nullDevice();
        $process = @proc_open(
            [$php, $kitRoot.DIRECTORY_SEPARATOR.'web'.DIRECTORY_SEPARATOR.'server'.DIRECTORY_SEPARATOR.'watchdog.php', (string) $serverPid],
            [0 => ['pipe', 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            $kitRoot,
            null,
            ['bypass_shell' => true, 'create_process_group' => true],
        );

        return is_resource($process) ? [$process, $pipes[0]] : null;
    }

    /** @param array{0:resource, 1:resource}|null $watchdog */
    public static function stopWatchdog(?array $watchdog): void
    {
        if ($watchdog === null) {
            return;
        }
        @fwrite($watchdog[1], "stop\n");
        @fclose($watchdog[1]);
        proc_close($watchdog[0]);
    }

    /** Records this kit ui and its server (ui-<port>.json next to the runs folder), for stopStaleServers. */
    public static function writeRecord(string $stateDir, int $port, int $kitUiPid, int $serverPid): ?string
    {
        $file = $stateDir.DIRECTORY_SEPARATOR.'ui-'.$port.'.json';
        $json = json_encode(['kitUiPid' => $kitUiPid, 'serverPid' => $serverPid, 'port' => $port, 'started' => gmdate('Y-m-d\TH:i:s\Z')], JSON_PRETTY_PRINT);

        return @file_put_contents($file, $json."\n") === false ? null : $file;
    }

    /**
     * At start: for each ui-<port>.json whose kit ui is gone, kill its server when it still answers on its port as a
     * kit ui server (GET / without a cookie gives 403 E_TOKEN), then delete the file.
     *
     * @param  (callable(int): bool)|null  $alive
     * @param  (callable(int): bool)|null  $answers  whether a kit ui server answers on this port
     * @return list<int> the server pids killed
     */
    public static function stopStaleServers(string $stateDir, ?callable $alive = null, ?callable $answers = null): array
    {
        $alive ??= static fn (int $pid): bool => Runs::pidAlive($pid);
        $answers ??= static fn (int $port): bool => self::answersAsKitUi($port);
        $killed = [];
        foreach (@scandir($stateDir) ?: [] as $entry) {
            if (! preg_match('/^ui-\d+\.json$/', $entry)) {
                continue;
            }
            $file = $stateDir.DIRECTORY_SEPARATOR.$entry;
            $data = Runs::readJson($file) ?? [];
            $kitUi = (int) ($data['kitUiPid'] ?? 0);
            $server = (int) ($data['serverPid'] ?? 0);
            $port = (int) ($data['port'] ?? 0);
            if ($kitUi > 0 && $alive($kitUi)) {
                continue;
            }
            if ($server > 0 && $port > 0 && $alive($server) && $answers($port)) {
                Runs::killTree($server);
                $killed[] = $server;
            }
            @unlink($file);
        }

        return $killed;
    }

    /** Whether a kit ui server answers on 127.0.0.1:$port: GET / without a cookie gives 403 with code E_TOKEN. */
    public static function answersAsKitUi(int $port): bool
    {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1.0);
        if ($socket === false) {
            return false;
        }
        stream_set_timeout($socket, 2);
        fwrite($socket, "GET / HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nConnection: close\r\n\r\n");
        $raw = (string) stream_get_contents($socket, 65536);
        fclose($socket);
        [$head, $body] = explode("\r\n\r\n", $raw, 2) + [1 => ''];

        return (bool) preg_match('#^HTTP/\S+ 403 #', $head) && (json_decode($body, true)['error']['code'] ?? null) === 'E_TOKEN';
    }

    /** A free port on 127.0.0.1 (the system picks it), or null. */
    public static function freePort(): ?int
    {
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($server === false) {
            return null;
        }
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);

        return $port > 0 ? $port : null;
    }

    /**
     * Whether nothing listens on 127.0.0.1:$port. A connect test comes first: on Windows a second bind to a port in use
     * can succeed (SO_REUSEADDR), so a bind test alone would miss a running server.
     */
    public static function portIsFree(int $port): bool
    {
        $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.3);
        if ($probe !== false) {
            fclose($probe);

            return false;
        }
        $context = stream_context_create(['socket' => ['so_reuseaddr' => false]]);
        $server = @stream_socket_server('tcp://127.0.0.1:'.$port, $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        if ($server === false) {
            return false;
        }
        fclose($server);

        return true;
    }

    public static function url(int $port, string $token): string
    {
        return 'http://127.0.0.1:'.$port.'/?t='.$token;
    }

    /** USERPROFILE on Windows, HOME elsewhere; null when unset or missing. */
    public static function homeFolder(): ?string
    {
        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');
        $real = is_string($home) && $home !== '' ? realpath($home) : false;

        return $real === false ? null : $real;
    }

    /**
     * The folders open and save may touch whatever their place: home, the kit, then the --allow folders (realpath'd, no duplicates). A kit
     * installed by Composer is left out: Composer replaces its folder at every update, so nothing may be saved there.
     *
     * @param  list<string>  $allow
     * @return list<string>
     */
    public static function roots(?string $home, string $kitRoot, array $allow): array
    {
        $roots = [];
        foreach (array_merge([$home, KitInstall::isComposer($kitRoot) ? null : $kitRoot], $allow) as $dir) {
            $real = $dir === null ? false : realpath($dir);
            if ($real !== false && ! in_array($real, $roots, true)) {
                $roots[] = $real;
            }
        }

        return $roots;
    }

    /**
     * The server's environment: this process's (PATH, SystemRoot, TEMP must survive) plus the KIT_UI_* settings.
     *
     * @param  array<string,string>  $parent  getenv()
     * @param  list<string>  $roots
     * @return array<string,string>
     */
    public static function serverEnv(array $parent, string $token, int $port, string $kitRoot, array $roots, ?string $runsRoot = null): array
    {
        $settings = [
            'KIT_UI_TOKEN' => $token,
            'KIT_UI_PORT' => (string) $port,
            'KIT_UI_KIT_ROOT' => $kitRoot,
            // What the page tells the user to type: the program's name (asas or kit) and the command that runs it from any folder.
            'KIT_PROGRAM' => Program::name(),
            'KIT_UI_COMMAND' => Program::command(),
            'KIT_UI_ROOTS' => json_encode(array_values($roots), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            // The kit's own folder in a Composer install: Composer replaces it at every update, so no plan or project goes there.
            'KIT_UI_NEVER' => json_encode(KitInstall::protectedFolders($kitRoot), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        if ($runsRoot !== null) {
            $settings['KIT_UI_RUNS'] = $runsRoot;
        }

        return array_merge($parent, $settings);
    }

    /**
     * The php -S command line. POST data is not parsed by PHP (the router reads the raw body) and PHP errors are not
     * shown in answers.
     *
     * @return list<string>
     */
    public static function serverCommand(string $php, int $port, string $kitRoot): array
    {
        $web = $kitRoot.DIRECTORY_SEPARATOR.'web';

        return [
            $php,
            '-d', 'display_errors=0',
            '-d', 'enable_post_data_reading=0',
            '-S', '127.0.0.1:'.$port,
            '-t', $web,
            $web.DIRECTORY_SEPARATOR.'server'.DIRECTORY_SEPARATOR.'router.php',
        ];
    }

    /**
     * The command that opens $url in the default browser. On Windows it is PowerShell's Start-Process with the link in
     * the environment (browserEnv), never in the command text: `rundll32 url.dll,FileProtocolHandler` lost the ?t=
     * token, so the page answered E_TOKEN.
     *
     * @return list<string>
     */
    public static function browserCommand(string $url, string $osFamily = PHP_OS_FAMILY): array
    {
        return match ($osFamily) {
            'Windows' => ['powershell', '-NoProfile', '-NonInteractive', '-Command', 'Start-Process $env:KIT_UI_URL'],
            'Darwin' => ['open', $url],
            default => ['xdg-open', $url],
        };
    }

    /**
     * The environment of the browser command: on Windows kit ui's own plus KIT_UI_URL; null (inherit) elsewhere.
     *
     * @param  array<string,string>  $parent  getenv()
     * @return array<string,string>|null
     */
    public static function browserEnv(string $url, array $parent, string $osFamily = PHP_OS_FAMILY): ?array
    {
        return $osFamily === 'Windows' ? array_merge($parent, ['KIT_UI_URL' => $url]) : null;
    }

    /** @return list<string> the Windows fallback when PowerShell cannot start */
    public static function browserFallbackCommand(string $url): array
    {
        return ['rundll32', 'url.dll,FileProtocolHandler', $url];
    }

    public static function nullDevice(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    }

    /** Polls until the server accepts a connection. False when the server exits first or $seconds pass. */
    public static function waitForServer($process, int $port, float $seconds): bool
    {
        $deadline = microtime(true) + $seconds;
        while (microtime(true) < $deadline) {
            if (! proc_get_status($process)['running']) {
                return false;
            }
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return proc_get_status($process)['running'];
            }
            usleep(50000);
        }

        return false;
    }

    /** Stops the server and anything it started: proc_terminate, then on Windows taskkill /F /T when it still runs. */
    public static function stopProcess($process): void
    {
        $status = proc_get_status($process);
        if ($status['running']) {
            proc_terminate($process);
            if (PHP_OS_FAMILY === 'Windows') {
                usleep(200000);
                if (proc_get_status($process)['running']) {
                    self::taskkill((int) $status['pid']);
                }
            }
        }
        proc_close($process);
    }

    public static function taskkill(int $pid): void
    {
        if ($pid < 1) {
            return;
        }
        $null = self::nullDevice();
        $kill = @proc_open(['taskkill', '/F', '/T', '/PID', (string) $pid], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (is_resource($kill)) {
            proc_close($kill);
        }
    }

    /** Opens the browser; true when the command ran and did not report a failure (it waits at most 15 s for it). */
    private static function openBrowser(string $url): bool
    {
        $null = self::nullDevice();
        $spec = [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']];
        $process = @proc_open(self::browserCommand($url), $spec, $pipes, null, self::browserEnv($url, getenv() ?: []), ['bypass_shell' => true]);
        if (! is_resource($process)) {
            if (PHP_OS_FAMILY !== 'Windows') {
                return false;
            }
            // PowerShell could not start: rundll32 (it gives no useful exit code).
            $fallback = @proc_open(self::browserFallbackCommand($url), $spec, $pipes, null, null, ['bypass_shell' => true]);
            if (! is_resource($fallback)) {
                return false;
            }
            proc_close($fallback);

            return true;
        }
        $deadline = microtime(true) + 15;
        while (($status = proc_get_status($process))['running'] && microtime(true) < $deadline) {
            usleep(50000);
        }
        if ($status['running']) {
            return true; // still busy: leave it, the printed link is there anyway
        }
        proc_close($process);

        // PowerShell exits 1 when Start-Process fails; open and xdg-open exit 127 when missing.
        return $status['exitcode'] === 0;
    }

    /** Ctrl+C (and SIGTERM on Unix) set the stop flag; the run loop then stops the server. */
    private function listenForStop(): void
    {
        if (function_exists('sapi_windows_set_ctrl_handler')) {
            @sapi_windows_set_ctrl_handler(function (int $event): void {
                $this->stop = true;
            });
        }
        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            $handler = function (): void {
                $this->stop = true;
            };
            pcntl_signal(SIGINT, $handler);
            pcntl_signal(SIGTERM, $handler);
        }
    }
}
