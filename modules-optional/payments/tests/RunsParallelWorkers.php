<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use Illuminate\Support\Facades\DB;

/**
 * Race tests: one PHP process cannot wait on a row lock it is racing, so the competitors are separate processes
 * booting the same app against the same database. They need a real server database (MySQL or PostgreSQL) with
 * committed rows visible to the workers, so the tests skip on sqlite. A skip is NOT a pass: run them with
 * `php artisan test -c phpunit.mysql.xml --filter=PaymentRace` before marking a driver tested.
 */
trait RunsParallelWorkers
{
    protected function requiresServerDatabase(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel claims');
        }
    }

    /**
     * Start every worker at once, wait for all, return their outputs. Each item is PHP run after the app booted.
     * A file barrier makes them start the racing part together.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    protected function runWorkers(array $codes): array
    {
        $barrier = storage_path('framework/testing/race-'.uniqid().'.go');
        @mkdir(dirname($barrier), 0777, true);

        $procs   = [];
        $outputs = [];

        foreach ($codes as $code) {
            $script = sprintf(
                'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
                .'$deadline = microtime(true) + 20; while (! is_file(%s) && microtime(true) < $deadline) { usleep(2000); } '
                .'try { %s } catch (Throwable $e) { echo "ERR ".get_class($e).": ".$e->getMessage(); }',
                var_export(base_path(), true),
                var_export($barrier, true),
                $code,
            );
            $procs[]   = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $outputs[] = $pipes;
        }

        usleep(1_500_000); // let every worker boot and wait at the barrier
        touch($barrier);

        $results = [];

        foreach ($procs as $i => $proc) {
            $results[] = stream_get_contents($outputs[$i][1]).stream_get_contents($outputs[$i][2]);
            proc_close($proc);
        }

        @unlink($barrier);

        return $results;
    }

    /**
     * Start ONE worker that runs $whileLocked inside a transaction, signals once it holds its locks, keeps them
     * for $holdSeconds and commits. Returns once the locks are held, so this process can run into them.
     * Read its output with stream_get_contents($worker['out']) after proc_close-ing via finishWorker().
     *
     * @return array{proc: resource, out: resource, err: resource}
     */
    protected function holdLocksInWorker(string $whileLocked, int $holdSeconds = 2): array
    {
        $signal = storage_path('framework/testing/locked-'.uniqid());
        @mkdir(dirname($signal), 0777, true);

        $script = sprintf(
            'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
            .'try { Illuminate\Support\Facades\DB::transaction(function () { %s touch(%s); sleep(%d); }); echo "done"; } catch (Throwable $e) { echo "ERR ".get_class($e).": ".$e->getMessage(); }',
            var_export(base_path(), true),
            $whileLocked,
            var_export($signal, true),
            $holdSeconds,
        );

        $proc     = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $deadline = microtime(true) + 30;

        while (! is_file($signal)) {
            if (microtime(true) > $deadline || ! proc_get_status($proc)['running']) {
                $this->fail('The worker never took its locks: '.stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
            }

            usleep(10_000);
        }

        @unlink($signal);

        return ['proc' => $proc, 'out' => $pipes[1], 'err' => $pipes[2]];
    }

    /** @param array{proc: resource, out: resource, err: resource} $worker */
    protected function finishWorker(array $worker): string
    {
        $output = stream_get_contents($worker['out']).stream_get_contents($worker['err']);
        proc_close($worker['proc']);

        return $output;
    }

    /**
     * Remove the rows a race test committed (workers are other processes, so no transaction can roll them back). The ledger
     * tables are included: a refund or payment posts to the platform's accounts, and a balance left behind breaks the
     * next test that wraps itself in a transaction and reads an absolute balance.
     */
    protected function cleanRaceTables(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            foreach (['ledger_lines', 'ledger_entries', 'ledger_accounts', 'payment_chargebacks', 'payment_splits', 'payment_refunds', 'payment_events', 'payments', 'payment_destinations'] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            DB::table('users')->where('email', 'pay@example.test')->delete();
        }
    }
}
