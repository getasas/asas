<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Testing\CouponsHelpers;
use Modules\Ledger\Testing\RunsParallelWorkers;
use Tests\TestCase;

/**
 * Real concurrency, MySQL only: several processes take uses at once, each inside its own order transaction. On sqlite
 * this is SKIPPED, and a skip is not a pass: run it before trusting the module with
 * `php artisan test -c phpunit.mysql.xml --filter=CouponRace` against an EMPTY test database (it truncates).
 */
final class CouponRaceTest extends TestCase
{
    use CouponsHelpers, DatabaseTruncation, RunsParallelWorkers;

    private const SKIP = 'needs MySQL: sqlite in memory cannot prove row locks or parallel orders';

    protected function setUp(): void
    {
        // before parent::setUp(): DatabaseTruncation must not touch a database that cannot run this test
        if ((string) (getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? 'sqlite')) === 'sqlite') {
            $this->markTestSkipped(self::SKIP);
        }

        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped(self::SKIP);
        }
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

    private function user(): User
    {
        return User::query()->create([
            'full_name' => 'Client', 'email' => uniqid('', true).'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    /**
     * One worker: for each order, a transaction that has already read something (as an order transaction has, so its
     * snapshot is older than the other workers' commits), takes a use and stays open a moment.
     */
    private function orders(int $userId, string $code, int $firstOrder, int $count = 1): string
    {
        return sprintf(
            '$user = App\Models\User::findOrFail(%d); $checkout = app(Modules\Coupons\Services\CouponCheckout::class); '
            .'for ($order = %d; $order < %d; $order++) { try { '
            .'Illuminate\Support\Facades\DB::transaction(function () use ($checkout, $user, $order) { '
            .'Illuminate\Support\Facades\DB::table("coupons")->count(); '
            .'$quote = $checkout->quote(%s, $user, null, 10000); '
            .'$checkout->reserve($quote, $user, "test_order", $order, 1150, "15"); usleep(50000); }); echo "took;"; '
            .'} catch (Modules\Coupons\Exceptions\CouponException $e) { echo "refused;"; } '
            .'catch (Throwable $e) { echo "ERR ".$e->getMessage().";"; } }',
            $userId,
            $firstOrder,
            $firstOrder + $count,
            var_export($code, true),
        );
    }

    /**
     * @param  list<string>  $outputs
     * @return array<string, int> how many of each answer
     */
    private function answers(array $outputs): array
    {
        $answers = array_count_values(array_filter(explode(';', implode('', $outputs))));
        ksort($answers);

        return $answers;
    }

    public function test_eight_orders_race_for_the_last_use_and_one_takes_it(): void
    {
        $coupon = $this->coupon(['max_uses' => 1]);
        $codes  = [];

        for ($i = 0; $i < 8; $i++) {
            $codes[] = $this->orders($this->user()->id, 'SAVE10', 100 + $i);
        }

        $outputs = $this->runWorkers($codes);

        $this->assertSame(['refused' => 7, 'took' => 1], $this->answers($outputs), implode("\n", $outputs));
        $this->assertSame(1, $coupon->refresh()->used);
        $this->assertSame(1, CouponRedemption::query()->whereNull('released_at')->count());
    }

    public function test_one_person_ordering_six_times_at_once_uses_the_code_once(): void
    {
        $coupon = $this->coupon(['max_uses_per_user' => 1]);
        $user   = $this->user();
        $codes  = [];

        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->orders($user->id, 'SAVE10', 200 + $i);
        }

        $outputs = $this->runWorkers($codes);

        $this->assertSame(['refused' => 5, 'took' => 1], $this->answers($outputs), implode("\n", $outputs));
        $this->assertSame(1, $coupon->refresh()->used);
    }

    public function test_orders_with_different_codes_do_not_block_each_other_into_a_deadlock(): void
    {
        $codes = [];

        for ($i = 0; $i < 6; $i++) {
            $this->coupon(['code' => "CODE{$i}", 'max_uses_per_user' => 20]);
            $codes[] = $this->orders($this->user()->id, "CODE{$i}", 1000 + $i * 100, 10);
        }

        $outputs = $this->runWorkers($codes);

        $this->assertSame(['took' => 60], $this->answers($outputs), implode("\n", $outputs));
    }
}
