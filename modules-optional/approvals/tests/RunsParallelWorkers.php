<?php

declare(strict_types=1);

namespace Modules\Approvals\Tests;

/**
 * For race tests on a server database (MySQL or PostgreSQL): one PHP process cannot wait on a row lock it is
 * racing, so the competitors are separate processes booting the same app against the same database.
 * Each worker's code runs after the app booted; what it echoes, and "ERR <class>" for an uncaught throwable,
 * comes back as its output.
 */
trait RunsParallelWorkers
{
    /**
     * Starts every worker at once (a file barrier releases them together), waits for all, returns their outputs.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    protected function runWorkers(array $codes): array
    {
        $barrier = storage_path('framework/testing/race-'.uniqid().'.go');
        @mkdir(dirname($barrier), 0777, true);

        $workers = [];

        foreach ($codes as $code) {
            $workers[] = $this->startWorker(
                '$deadline = microtime(true) + 20; while (! is_file('.var_export($barrier, true).') && microtime(true) < $deadline) { usleep(2000); } '.$code
            );
        }

        usleep(1_500_000); // let every worker boot and wait at the barrier
        touch($barrier);

        $outputs = array_map(fn (array $worker): string => $this->finishWorker($worker), $workers);
        @unlink($barrier);

        return $outputs;
    }

    /**
     * Starts ONE worker that runs $whileLocked inside a transaction (take row locks there), signals once it
     * holds them, keeps them for $holdSeconds, then runs $beforeCommit in the same transaction and commits.
     * Returns once the locks are held, so this process can run into them. Collect it with finishWorker().
     *
     * @return array{proc: resource, out: resource, err: resource}
     */
    protected function holdLocksInWorker(string $whileLocked, string $beforeCommit = '', int $holdSeconds = 2): array
    {
        $signal = storage_path('framework/testing/locked-'.uniqid());
        @mkdir(dirname($signal), 0777, true);

        $worker = $this->startWorker(sprintf(
            'Illuminate\Support\Facades\DB::transaction(function () { %s touch(%s); sleep(%d); %s }); echo "done";',
            $whileLocked,
            var_export($signal, true),
            $holdSeconds,
            $beforeCommit,
        ));

        $deadline = microtime(true) + 30;

        while (! is_file($signal)) {
            if (microtime(true) > $deadline || ! proc_get_status($worker['proc'])['running']) {
                $this->fail('The worker never took its locks: '.$this->finishWorker($worker));
            }

            usleep(10_000);
        }

        @unlink($signal);

        return $worker;
    }

    /** @param  array{proc: resource, out: resource, err: resource}  $worker */
    protected function finishWorker(array $worker): string
    {
        $output = stream_get_contents($worker['out']).stream_get_contents($worker['err']);
        proc_close($worker['proc']);

        return trim($output);
    }

    /** @return array{proc: resource, out: resource, err: resource} */
    private function startWorker(string $code): array
    {
        $script = sprintf(
            'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
            .'try { %s } catch (Throwable $e) { echo "ERR ".get_class($e); }',
            var_export(base_path(), true),
            $code,
        );

        $proc = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        return ['proc' => $proc, 'out' => $pipes[1], 'err' => $pipes[2]];
    }
}
