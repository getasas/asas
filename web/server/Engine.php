<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/**
 * Runs the kit engine's command line (`engine/bin/kit ... --json`) with PHP_BINARY and an argument array, never a shell
 * string. The page talks to the engine only through this JSON, so engine internals can change freely.
 *
 * stdout and stderr go to temp files, not pipes: on Windows proc_open pipes cannot be read without blocking
 * (stream_select fails on them), and a file never fills up, so a chatty stderr cannot deadlock the call.
 */
final class Engine
{
    public const MAX_OUTPUT = 4194304;

    private readonly string $kitRoot;

    private readonly string $php;

    public function __construct(?string $kitRoot = null, ?string $php = null)
    {
        $this->kitRoot = $kitRoot ?? dirname(__DIR__, 2);
        $this->php = $php ?? PHP_BINARY;
    }

    /**
     * @param  list<string>  $args  arguments after `kit` (for example ['plan:check', $file, '--json'])
     * @return array<string,mixed> the JSON object the engine printed, objects as arrays (also when it exits 1)
     *
     * @throws UiError E_ENGINE when it does not start, takes over $timeout seconds, prints over 4 MB or no JSON object
     */
    public function run(array $args, int $timeout = 20): array
    {
        $out = tempnam(sys_get_temp_dir(), 'kui');
        $err = tempnam(sys_get_temp_dir(), 'kui');
        if ($out === false || $err === false) {
            throw new UiError('E_ENGINE', 'Could not create a temp file for the engine output.');
        }

        try {
            $command = array_merge([$this->php, $this->kitRoot.DIRECTORY_SEPARATOR.'engine'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'kit'], array_map('strval', $args));
            $spec = [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']];
            $process = @proc_open($command, $spec, $pipes, $this->kitRoot, null, ['bypass_shell' => true]);
            if (! is_resource($process)) {
                throw new UiError('E_ENGINE', 'The kit engine did not start ('.$this->php.').');
            }
            fclose($pipes[0]);

            $deadline = microtime(true) + $timeout;
            $problem = null;
            while (true) {
                $status = proc_get_status($process);
                if (! $status['running']) {
                    break;
                }
                clearstatcache(true, $out);
                clearstatcache(true, $err);
                if ((int) @filesize($out) > self::MAX_OUTPUT || (int) @filesize($err) > self::MAX_OUTPUT) {
                    $problem = 'The kit engine printed over 4 MB; it was stopped.';
                } elseif (microtime(true) > $deadline) {
                    $problem = 'The kit engine took over '.$timeout.' s; it was stopped.';
                }
                if ($problem !== null) {
                    $this->kill($process, (int) $status['pid']);
                    throw new UiError('E_ENGINE', $problem);
                }
                usleep(10000);
            }
            proc_close($process);

            clearstatcache(true, $out);
            if ((int) filesize($out) > self::MAX_OUTPUT) {
                throw new UiError('E_ENGINE', 'The kit engine printed over 4 MB.');
            }
            $stdout = (string) file_get_contents($out);
            if (str_starts_with($stdout, "\xEF\xBB\xBF")) {
                $stdout = substr($stdout, 3);
            }
            $data = json_decode($stdout, true);
            if (! is_array($data) || array_is_list($data) && $data !== []) {
                $stderr = trim((string) file_get_contents($err, false, null, 0, 65536));
                $text = $stderr !== '' ? $stderr : trim(substr($stdout, 0, 65536));
                throw new UiError('E_ENGINE', 'The kit engine did not answer with JSON'.($text !== '' ? ': '.$text : '.'));
            }

            return $data;
        } finally {
            @unlink($out);
            @unlink($err);
        }
    }

    /** @param resource $process */
    private function kill($process, int $pid): void
    {
        proc_terminate($process);
        if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
            usleep(100000);
            if (proc_get_status($process)['running']) {
                $kill = @proc_open(['taskkill', '/F', '/T', '/PID', (string) $pid], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $p, null, null, ['bypass_shell' => true]);
                if (is_resource($kill)) {
                    proc_close($kill);
                }
            }
        }
        proc_close($process);
    }
}
