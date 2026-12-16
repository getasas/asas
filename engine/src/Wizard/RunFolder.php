<?php

declare(strict_types=1);

namespace Kit\Wizard;

use Kit\Command\UiCommand;
use KitUi\Runs;

// The run folders (web/server/Runs.php) are shared with kit ui's page.
if (is_file(dirname(__DIR__, 3).'/web/server/Runs.php')) {
    require_once dirname(__DIR__, 3).'/web/server/Runs.php';
}

/**
 * The wizard's side of kit ui's runs folder (web/README.md, "Run folders"): the same run ids, files and one-run lock
 * (active.lock), launched with kit ui's own launcher (KitUi\Runs::kitNewCommand and launch). It writes no request.json,
 * so kit ui never launches a wizard run again; it shows it and can cancel it. run.json says "face": "wizard".
 */
final class RunFolder
{
    private const JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    private readonly string $root;

    /** @var \Closure(string, array{destination:string, replaceFailed:bool}): list<string> */
    private readonly \Closure $commandFor;

    /**
     * $commandFor is a test hook: the run folder and the request (destination, replaceFailed) give the command line.
     * The default is Runs::kitNewCommand with PHP_BINARY (setsid in front on Mac and Linux when it exists).
     *
     * @param  (callable(string, array{destination:string, replaceFailed:bool}): list<string>)|null  $commandFor
     */
    public function __construct(string $root, private readonly string $kitRoot, ?callable $commandFor = null)
    {
        $this->root = rtrim($root, '\\/');
        $this->commandFor = $commandFor !== null ? \Closure::fromCallable($commandFor) : function (string $dir, array $request): array {
            $setsid = PHP_OS_FAMILY === 'Windows' ? null : UiCommand::findOnPath('setsid');

            return Runs::kitNewCommand(PHP_BINARY, $this->kitRoot, $dir, $request, PHP_OS_FAMILY, $setsid);
        };
    }

    /** kit ui's runs folder: KIT_UI_RUNS when set, else %LOCALAPPDATA%\Asas\runs or ~/.local/state/asas/runs. */
    public static function defaultRoot(): string
    {
        return Runs::defaultRoot(getenv() ?: []);
    }

    public function root(): string
    {
        return $this->root;
    }

    /** The live run (from kit ui or another wizard), attached without a process handle; null when none is live. */
    public function live(): ?RunHandle
    {
        if (! is_dir($this->root)) {
            return null;
        }
        try {
            $live = (new Runs($this->root))->current()['live'];
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($live) || ! is_string($live['run'] ?? null)) {
            return null;
        }
        $pid = (int) ((Runs::readJson($this->root.DIRECTORY_SEPARATOR.$live['run'].DIRECTORY_SEPARATOR.'pid.json') ?? [])['pid'] ?? 0);

        return new RunHandle($this->root, $live['run'], $live['target'] ?? null, $pid, null, false, $live['project'] ?? null);
    }

    /**
     * Makes the run folder (plan.json, run.json with "face": "wizard"), takes active.lock, launches `kit new` and
     * returns the handle. When the process cannot start, the handle is of a run that has ended (exit.json, the reason
     * in stderr.txt): watching it shows it as stopped.
     *
     * @throws RunBusy when a run is live
     * @throws \RuntimeException when the runs folder, the run folder or the lock cannot be written
     */
    public function start(\stdClass $plan, string $planPath, string $destination, string $target, bool $replaceFailed): RunHandle
    {
        if (! is_dir($this->root) && ! @mkdir($this->root, 0700, true) && ! is_dir($this->root)) {
            throw new \RuntimeException('Could not create the runs folder: '.$this->root);
        }
        $run = gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        $this->takeLock($run);
        $dir = $this->root.DIRECTORY_SEPARATOR.$run;
        $request = ['destination' => $destination, 'replaceFailed' => $replaceFailed];
        try {
            if (! @mkdir($dir, 0700)) {
                throw new \RuntimeException('mkdir');
            }
            self::write($dir.DIRECTORY_SEPARATOR.'plan.json', json_encode($plan, self::JSON)."\n");
            self::write($dir.DIRECTORY_SEPARATOR.'run.json', json_encode([
                'run' => $run, 'plan' => $planPath, 'destination' => $destination, 'target' => $target,
                'replaceFailed' => $replaceFailed, 'created' => gmdate('Y-m-d\TH:i:s\Z'), 'face' => 'wizard',
            ], self::JSON)."\n");
            $command = ($this->commandFor)($dir, $request);
        } catch (\Throwable) {
            Runs::removeTree($dir);
            $this->releaseLock($run);
            throw new \RuntimeException('Could not write the run folder: '.$dir);
        }

        $started = Runs::launch($dir, $command, $this->kitRoot, getenv() ?: []);
        if ($started === null) {
            // Runs::launch wrote stderr.txt and exit.json: the run ended at once; the lock is not needed.
            $this->releaseLock($run);

            return new RunHandle($this->root, $run, $target, 0, null, false, self::baseName($target));
        }

        return new RunHandle($this->root, $run, $target, $started[1], $started[0], true, self::baseName($target));
    }

    /** As kit ui: runs/active.lock made with an exclusive create holds the live run; a lock whose run is not live is replaced. */
    private function takeLock(string $run): void
    {
        $lock = $this->root.DIRECTORY_SEPARATOR.'active.lock';
        for ($try = 0; $try < 5; $try++) {
            $handle = @fopen($lock, 'x');
            if ($handle !== false) {
                fwrite($handle, $run);
                fclose($handle);

                return;
            }
            clearstatcache(true, $lock);
            $held = trim((string) @file_get_contents($lock));
            if ($held === '' && is_file($lock) && time() - (int) @filemtime($lock) < 5) {
                usleep(100000); // another face is writing it right now

                continue;
            }
            if (preg_match(Runs::ID, $held) && is_file($this->root.DIRECTORY_SEPARATOR.$held.DIRECTORY_SEPARATOR.'run.json')
                && in_array((new Runs($this->root))->inspect($held)['state'], Runs::LIVE, true)) {
                throw new RunBusy($held);
            }
            // Stale: move it aside (only one mover wins the rename), then try the exclusive create again.
            $aside = $lock.'.'.bin2hex(random_bytes(4)).'.old';
            if (@rename($lock, $aside)) {
                @unlink($aside);
            }
        }

        throw new \RuntimeException('Could not take the run lock: '.$lock);
    }

    private function releaseLock(string $run): void
    {
        $lock = $this->root.DIRECTORY_SEPARATOR.'active.lock';
        if (trim((string) @file_get_contents($lock)) === $run) {
            @unlink($lock);
        }
    }

    private static function write(string $file, string $text): void
    {
        if (@file_put_contents($file, $text) !== strlen($text)) {
            throw new \RuntimeException('Could not write '.$file);
        }
    }

    private static function baseName(string $path): string
    {
        $parts = preg_split('#[\\\\/]#', rtrim($path, '\\/')) ?: [];

        return (string) end($parts);
    }
}
