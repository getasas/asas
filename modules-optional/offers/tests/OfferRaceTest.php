<?php

declare(strict_types=1);

namespace Modules\Offers\Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Models\Booking;
use Modules\Offers\Models\OfferRedemption;
use Modules\Offers\Testing\OffersHelpers;
use Tests\TestCase;

/**
 * Real concurrency, MySQL only. Six customers book six different hours with a one-three-use offer at once: no more
 * bookings than the limit get the discount, the others are refused cleanly (409 BOOKING_PRICE_CHANGED) and nothing is
 * left half saved. On sqlite this is SKIPPED, and a skip is not a pass: run it before trusting the module with
 * `php artisan test -c phpunit.mysql.xml --filter=OfferRace` against an EMPTY test database (it truncates).
 */
final class OfferRaceTest extends TestCase
{
    use DatabaseTruncation, OffersHelpers;

    protected function setUp(): void
    {
        // Skip BEFORE the framework boots the database (docs/MODULE-CONVENTIONS.md section 5).
        if ((getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? null)) === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel writes');
        }

        parent::setUp();
        $this->bootOffers();
    }

    protected function tearDown(): void
    {
        if (! isset($this->app)) {
            return; // skipped before the app booted
        }

        $this->tearDownBookings();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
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

    /** @param  list<string>  $codes */
    private function race(array $codes): array
    {
        $barrier = storage_path('framework/testing/offers-race-'.uniqid().'.go');
        @mkdir(dirname($barrier), 0777, true);

        $procs = [];
        $pipes = [];

        foreach ($codes as $i => $code) {
            $script = sprintf(
                'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
                .'$deadline = microtime(true) + 20; while (! is_file(%s) && microtime(true) < $deadline) { usleep(2000); } '
                .'try { %s } catch (Throwable $e) { echo "ERR ".get_class($e).": ".$e->getMessage(); }',
                var_export(base_path(), true), var_export($barrier, true), 'config(["offers.approval" => "required", "offers.max_discount_percent" => "70", "bookings.payment" => "at-venue", "bookings.accept" => "manual", "bookings.timezone" => "Asia/Riyadh", "bookings.lead_hours" => 1, "project.vat_rate" => "15"]); '.$code,
            );
            $procs[$i] = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }

        usleep(1_500_000);
        touch($barrier);

        $results = [];

        foreach ($procs as $i => $proc) {
            $results[] = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            proc_close($proc);
        }

        @unlink($barrier);

        return $results;
    }

    private function bookCode(int $customer, int $provider, int $service, string $time): string
    {
        return sprintf(
            '$u = App\Models\User::query()->findOrFail(%d); $p = Modules\Providers\Models\Provider::query()->findOrFail(%d); '
            .'try { $b = app(Modules\Bookings\Services\BookingFlow::class)->create($u, $p, [%d], Carbon\CarbonImmutable::parse("2026-12-15T%s:00+03:00")); echo "ok:".$b->subtotal_minor; } '
            .'catch (Modules\Bookings\Exceptions\BookingException $e) { echo $e->errorCode; }',
            $customer, $provider, $service, $time,
        );
    }

    public function test_a_limited_offer_is_used_no_more_often_than_its_limit_under_a_race(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 3]);
        $codes                  = [];

        foreach (['09:00', '10:00', '11:00', '12:00', '13:00', '14:00'] as $time) {
            $codes[] = $this->bookCode($this->client()->id, $provider->id, $service->id, $time);
        }

        $outputs    = $this->race($codes);
        $discounted = count(array_filter($outputs, fn ($o) => $o === 'ok:7500'));
        $full       = count(array_filter($outputs, fn ($o) => $o === 'ok:10000'));
        $refused    = count(array_filter($outputs, fn ($o) => $o === 'BOOKING_PRICE_CHANGED'));

        $this->assertSame(6, $discounted + $full + $refused, implode(', ', $outputs));
        $this->assertLessThanOrEqual(3, $discounted, implode(', ', $outputs));
        $this->assertSame($discounted, $offer->openUses());
        $this->assertSame($discounted, OfferRedemption::query()->where('offer_id', $offer->id)->count());
        $this->assertSame($discounted + $full, Booking::query()->count(), 'a refused booking leaves nothing behind');
    }

    public function test_the_last_use_goes_to_exactly_one_of_two_customers(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 1]);

        $outputs = $this->race([
            $this->bookCode($this->client()->id, $provider->id, $service->id, '10:00'),
            $this->bookCode($this->client()->id, $provider->id, $service->id, '12:00'),
        ]);

        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'ok:7500')), implode(', ', $outputs));
        $this->assertSame(1, $offer->openUses());
        $this->assertCount(2, array_filter($outputs, fn ($o) => in_array($o, ['ok:7500', 'ok:10000', 'BOOKING_PRICE_CHANGED'], true)), implode(', ', $outputs));
    }
}
