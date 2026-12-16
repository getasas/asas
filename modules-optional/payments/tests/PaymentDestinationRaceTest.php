<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Tests\TestCase;

require_once __DIR__.'/RunsParallelWorkers.php';

/**
 * Real concurrency, MySQL only (skipped on sqlite; a skip is not a pass). Several processes pay different payments
 * that all split to the SAME destination the ledger has never seen: the first-use creation of its payment_destinations
 * row races. Every payment must post and there must be one destination row. Without a locking read after the unique
 * violation, the loser reads its own REPEATABLE READ snapshot, misses the winner's committed row and its payment rolls back.
 * Use an empty test database only: DatabaseTruncation wipes it.
 */
final class PaymentDestinationRaceTest extends TestCase
{
    use DatabaseTruncation, RunsParallelWorkers;

    private const WORKERS = 6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->requiresServerDatabase();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            foreach (['ledger_lines', 'ledger_entries', 'ledger_accounts', 'payment_destinations', 'payment_splits'] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            $this->cleanRaceTables();
        }

        parent::tearDown();
    }

    public function test_payments_that_pay_one_new_destination_at_once_all_post_and_make_one_destination(): void
    {
        config(['payments.split' => 'on']);
        $user    = User::query()->create(['full_name' => 'Race', 'email' => 'pay@example.test', 'is_active' => true, 'user_type' => 'client']);
        $service = app(PaymentService::class);
        $ids     = [];

        for ($i = 1; $i <= self::WORKERS; $i++) {
            $ids[] = $service->create(
                Money::ofMinor(10000, 'SAR'), "race-dest-{$i}", $user, null, [],
                [['destination' => 'dest_new', 'amount' => Money::ofMinor(6000, 'SAR')]],
            )->getKey();
        }

        $codes = array_map(
            fn (int $id): string => 'echo app(Modules\Payments\Services\PaymentService::class)->apply(Modules\Payments\Models\Payment::query()->findOrFail('.$id.'), new Modules\Payments\Support\PaymentResult(Modules\Payments\Enums\PaymentStatus::Paid))->status->value;',
            $ids,
        );

        $outputs = $this->runWorkers($codes);

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => $o !== 'paid')), implode("\n", $outputs));
        $this->assertSame(self::WORKERS, Payment::query()->where('status', PaymentStatus::Paid)->count());
        $this->assertSame(1, DB::table('payment_destinations')->where('destination', 'dest_new')->count());
        $this->assertSame(self::WORKERS, DB::table('ledger_entries')->where('idempotency_key', 'like', 'payment:race-dest-%:paid:to:dest_new')->count());
        $this->assertSame(self::WORKERS, DB::table('ledger_entries')->where('idempotency_key', 'like', 'payment:race-dest-%:paid:platform')->count());
    }
}
