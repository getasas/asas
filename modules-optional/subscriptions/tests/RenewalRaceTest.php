<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Platform;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/**
 * Real concurrency, MySQL only. Several processes run the automatic renewal of the same subscription at once: the card
 * is charged for the period once, the period is billed once, the ledger holds one sale for it. On sqlite this is
 * SKIPPED, and a skip is not a pass: run it before trusting the module with
 * `php artisan test -c phpunit.mysql.xml --filter=RenewalRace` against an EMPTY test database (it truncates).
 */
final class RenewalRaceTest extends TestCase
{
    use DatabaseTruncation, SubscriptionsHelpers;

    protected function setUp(): void
    {
        // before parent::setUp(): DatabaseTruncation must not touch a database that cannot run this test
        if ((string) (getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? 'sqlite')) === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel renewals');
        }

        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel renewals');
        }

        $this->bootSubscriptions();
        CarbonImmutable::setTestNow(); // the workers are other processes: the real clock
        Carbon::setTestNow();
        config(['subscriptions.renewal' => 'auto', 'payments.saved_cards' => 'on']);
    }

    protected function tearDown(): void
    {
        // a test skipped before the app booted has nothing to clean
        if (isset($this->app) && DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            // only the tables of THIS database: on MySQL a bare table listing spans every schema on the server
            $tables = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('table_type', 'BASE TABLE')->select('table_name as name')->pluck('name');

            foreach ($tables as $table) {
                if ($table !== 'migrations') {
                    DB::table($table)->truncate();
                }
            }

            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        parent::tearDown();
    }

    /** What every worker sets first: the workers boot the app with the environment, not with this test's config(). */
    private const WORKER_CONFIG = "config(['payments.driver' => 'stub', 'payments.currency' => 'SAR', 'payments.saved_cards' => 'on', 'payments.stub_charge' => 'paid', 'project.vat_rate' => '15', 'subscriptions.renewal' => 'auto']); ";

    private function worker(int $subscriptionId): string
    {
        return self::WORKER_CONFIG.sprintf('$r = app(Modules\Subscriptions\Services\SubscriptionFlow::class)->chargeNext(%d); echo $r === null ? "none" : $r->value;', $subscriptionId);
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function race(array $codes): array
    {
        $barrier = storage_path('framework/testing/renewal-race-'.uniqid().'.go');
        @mkdir(dirname($barrier), 0777, true);

        $procs = [];
        $pipes = [];

        foreach ($codes as $i => $code) {
            $script = sprintf(
                'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
                .'$deadline = microtime(true) + 20; while (! is_file(%s) && microtime(true) < $deadline) { usleep(2000); } '
                .'try { %s } catch (Throwable $e) { echo "ERR ".get_class($e).": ".$e->getMessage(); }',
                var_export(base_path(), true), var_export($barrier, true), $code,
            );
            $procs[$i] = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }

        usleep(1_500_000); // every worker has booted and waits at the barrier
        touch($barrier);

        $results = [];

        foreach ($procs as $i => $proc) {
            $results[] = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            proc_close($proc);
        }

        @unlink($barrier);

        return $results;
    }

    /** An active subscription with a saved card whose period ended a minute ago. */
    private function dueSubscription(): Subscription
    {
        $subscription = $this->activeSubscription(null, null, true);
        $subscription->forceFill(['current_period_start' => now()->subMonth()->subMinute(), 'current_period_end' => now()->subMinute()])->save();

        return $subscription->refresh();
    }

    public function test_six_runs_at_once_charge_the_period_once(): void
    {
        $subscription = $this->dueSubscription();

        $outputs = $this->race(array_fill(0, 6, $this->worker($subscription->id)));

        // A loser sees the winner's payment in flight (pending), already paid, or the subscription already moved on (none): never a second charge.
        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => ! in_array($o, ['paid', 'pending', 'none'], true))), implode("\n", $outputs));
        $this->assertGreaterThanOrEqual(1, count(array_filter($outputs, fn ($o) => $o === 'paid')), implode(', ', $outputs));

        $this->assertSame(1, Payment::query()->where('reference', 'like', "subscription:{$subscription->id}:period:2:%")->count());
        $this->assertSame(1, SubscriptionPeriod::query()->where('subscription_id', $subscription->id)->where('number', 2)->count());

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status, 'a run that lost the race never marks a renewing subscription past due');
        $this->assertNull($subscription->past_due_at);
        $this->assertSame(2, $subscription->period_number);
        $this->assertTrue($subscription->current_period_end->isFuture());
    }

    public function test_the_renewal_posts_one_sale_with_its_vat_to_the_ledger(): void
    {
        $subscription = $this->dueSubscription();

        $this->race(array_fill(0, 4, $this->worker($subscription->id)));

        $ledger = app(Ledger::class);
        $this->assertSame(20000, $ledger->balance(new Platform, 'sales', 'SAR')->minor, 'the first period and the renewal, 100.00 each before VAT');
        $this->assertSame(3000, $ledger->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor);
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_a_declined_renewal_run_in_parallel_goes_past_due_once(): void
    {
        $subscription = $this->dueSubscription();
        $declined     = str_replace("'payments.stub_charge' => 'paid'", "'payments.stub_charge' => 'declined'", self::WORKER_CONFIG);

        $outputs = $this->race(array_fill(0, 4, $declined.sprintf('$r = app(Modules\Subscriptions\Services\SubscriptionFlow::class)->chargeNext(%d); echo $r === null ? "none" : $r->value;', $subscription->id)));

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => ! in_array($o, ['failed', 'pending', 'none'], true))), implode("\n", $outputs));
        $this->assertGreaterThanOrEqual(1, count(array_filter($outputs, fn ($o) => $o === 'failed')), implode(', ', $outputs));

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertSame(1, $subscription->retry_count, 'one failure counts once');
        $this->assertSame(1, Payment::query()->where('reference', 'like', "subscription:{$subscription->id}:period:2:%")->count());
    }
}
