<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingProviderSetting;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Payments\Models\Payment;
use Tests\TestCase;

/**
 * Real concurrency, MySQL only. Several processes book the same slot at once: exactly the free places are taken,
 * whoever wins. On sqlite this is SKIPPED, and a skip is not a pass: run it before trusting the module with
 * `php artisan test -c phpunit.mysql.xml --filter=BookingRace` against an EMPTY test database (it truncates).
 */
final class BookingRaceTest extends TestCase
{
    use BookingsHelpers, DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel bookings');
        }

        $this->bootProviders(); // the real clock: the workers are other processes
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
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

    /** The day after tomorrow in Riyadh, at the given time, as the ISO string the workers parse. */
    private function when(string $time): string
    {
        return CarbonImmutable::now('Asia/Riyadh')->addDays(2)->format('Y-m-d')."T{$time}:00+03:00";
    }

    /** PHP for one worker: book as the given customer, print `ok` or the error code. */
    private function worker(int $customerId, int $providerId, int $serviceId, string $startsAt): string
    {
        return sprintf(
            '$u = App\Models\User::query()->findOrFail(%d); $p = Modules\Providers\Models\Provider::query()->findOrFail(%d); '
            .'try { app(Modules\Bookings\Services\BookingFlow::class)->create($u, $p, [%d], Carbon\CarbonImmutable::parse(%s)); echo "ok"; } '
            .'catch (Modules\Bookings\Exceptions\BookingException $e) { echo $e->errorCode; }',
            $customerId, $providerId, $serviceId, var_export($startsAt, true),
        );
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function race(array $codes): array
    {
        $barrier = storage_path('framework/testing/booking-race-'.uniqid().'.go');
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

    private function assertNoCrash(array $outputs): void
    {
        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => ! in_array($o, ['ok', 'BOOKING_SLOT_UNAVAILABLE'], true))), implode("\n", $outputs));
    }

    public function test_eight_clients_book_the_last_slot_at_once_and_exactly_one_wins(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $at                     = $this->when('10:00');

        $outputs = $this->race(array_map(fn () => $this->worker($this->client()->id, $provider->id, $service->id, $at), range(1, 8)));

        $this->assertNoCrash($outputs);
        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs));
        $this->assertSame(7, count(array_filter($outputs, fn ($o) => $o === 'BOOKING_SLOT_UNAVAILABLE')), implode(', ', $outputs));
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_overlapping_starts_race_and_only_one_gets_the_hour(): void
    {
        [$provider, , $service] = $this->bookableProvider();

        $codes = [];
        foreach (['10:00', '10:30', '10:00', '10:30', '10:00', '10:30'] as $time) {
            $codes[] = $this->worker($this->client()->id, $provider->id, $service->id, $this->when($time));
        }

        $outputs = $this->race($codes);

        $this->assertNoCrash($outputs);
        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs));
        $this->assertSame(1, Booking::query()->count());
    }

    /**
     * A payment lands after the system cancelled its booking (payment_expired) while new customers book the same slot,
     * and the webhook and the minute command settle it together: the provider lock makes exactly one live booking at
     * that time, and the late payment is decided once (restored and kept, or refunded and voided), never both.
     */
    public function test_a_late_payment_restore_and_new_bookings_race_for_the_slot_and_one_wins(): void
    {
        if (! class_exists(Payment::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $at                     = CarbonImmutable::parse($this->when('10:00'))->utc();

        $booking = Booking::query()->forceCreate([
            'provider_id'    => $provider->id, 'customer_id' => $customer->id, 'status' => 'cancelled', 'payment_mode' => 'online',
            'starts_at'      => $at, 'ends_at' => $at->addHour(), 'blocks_until' => $at->addHour(), 'duration_minutes' => 60, 'currency' => 'SAR',
            'subtotal_minor' => 10000, 'vat_minor' => 1500, 'total_minor' => 11500, 'cancelled_by' => 'system', 'reason' => 'payment_expired',
            'cancelled_at'   => now()->subMinute(), 'release_pending' => true,
        ]);
        $booking->forceFill(['payment_reference' => 'booking:'.$booking->id])->save();
        $payment = Payment::query()->forceCreate([
            'user_id'   => $customer->id, 'payable_type' => $booking->getMorphClass(), 'payable_id' => $booking->id, 'driver' => 'stub',
            'reference' => 'booking:'.$booking->id, 'gateway_reference' => 'stub_race_'.$booking->id, 'amount' => 11500, 'currency' => 'SAR',
            'status'    => 'authorized', 'meta' => ['stub_status' => 'authorized'],
        ]);

        $settle = sprintf('app(Modules\Bookings\Services\BookingFlow::class)->settleLatePayment(Modules\Bookings\Models\Booking::query()->findOrFail(%d)); echo "ok";', $booking->id);
        $codes  = [$settle, $settle, $settle];

        foreach (range(1, 5) as $i) {
            $codes[] = $this->worker($this->client()->id, $provider->id, $service->id, $this->when('10:00'));
        }

        $outputs = $this->race($codes);

        $this->assertNoCrash($outputs);
        $live = Booking::query()->where('provider_id', $provider->id)->where('starts_at', $at)->whereIn('status', ['awaiting_payment', 'requested', 'accepted'])->count();
        $this->assertSame(1, $live, implode(', ', $outputs));

        $booking->refresh();
        $payment->refresh();

        if ($booking->late_payment === Booking::LATE_RESTORED) {
            $this->assertSame('requested', $booking->status->value);
            $this->assertSame('authorized', $payment->status->value);
            $this->assertSame(3, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs)); // the settlers only
        } else {
            $this->assertSame(Booking::LATE_REFUNDED, $booking->late_payment, implode(', ', $outputs));
            $this->assertSame('cancelled', $booking->status->value);
            $this->assertSame('voided', $payment->status->value);
            $this->assertSame(4, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs)); // the settlers and one new booking
        }

        $this->assertFalse($booking->release_pending);
    }

    public function test_capacity_two_takes_exactly_two_of_six(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        BookingProviderSetting::query()->forceCreate(['provider_id' => $provider->id, 'capacity' => 2]);
        $at = $this->when('10:00');

        $outputs = $this->race(array_map(fn () => $this->worker($this->client()->id, $provider->id, $service->id, $at), range(1, 6)));

        $this->assertNoCrash($outputs);
        $this->assertSame(2, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs));
        $this->assertSame(2, Booking::query()->count());
    }
}
