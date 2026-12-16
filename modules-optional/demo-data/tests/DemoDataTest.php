<?php

declare(strict_types=1);

namespace Modules\DemoData\Tests;

use App\Models\User;
use App\Support\ProductionChecks;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\DemoData\Database\Seeders\DemoDataSeeder;
use Modules\DemoData\Demo;
use Modules\DemoData\Exceptions\DemoDataRefused;
use Tests\TestCase;

/**
 * The demo-data module with whatever modules the project has: every installed link runs, its rows are marked, seeding
 * again adds nothing, demo:purge removes them all, and the production check fails while any is left.
 */
final class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(); // permissions, roles, the identity sample admin; DemoDataSeeder itself does nothing in testing
    }

    protected function tearDown(): void
    {
        @unlink(Demo::loginsFile());
        parent::tearDown();
    }

    /** @return list<string> the production problems about demo rows or demo accounts */
    private function demoProblems(): array
    {
        return array_values(array_filter(ProductionChecks::problems(), fn (string $p) => str_contains($p, 'demo')));
    }

    public function test_db_seed_does_not_add_demo_data_outside_local(): void
    {
        $this->assertSame(0, app(Demo::class)->count());

        $this->seed(DemoDataSeeder::class);

        $this->assertSame(0, app(Demo::class)->count());
    }

    public function test_seed_marks_every_row_and_seeding_again_adds_nothing(): void
    {
        $demo = app(Demo::class);
        $made = $demo->seed();

        $this->assertNotNull($made);
        $this->assertGreaterThan(0, $demo->count());
        $this->assertNotEmpty($made->logins);

        // Every demo account signs in with the one printed password; the file holds it, the database only its hash.
        $customer = User::query()->where('email', 'customer1@demo.test')->firstOrFail();
        $this->assertTrue(Hash::check($made->password, $customer->password));
        $this->assertStringContainsString($made->password, (string) file_get_contents(Demo::loginsFile()));

        // Each marked row exists.
        foreach (DB::table('demo_records')->get() as $row) {
            $class = Relation::getMorphedModel($row->model_type) ?? $row->model_type;
            $this->assertTrue((new $class)->newQueryWithoutScopes()->whereKey($row->model_id)->exists(), "{$row->model_type} #{$row->model_id} ({$row->link})");
        }

        $count = $demo->count();
        $users = User::query()->count();

        $this->assertNull($demo->seed());
        $this->assertSame($count, $demo->count());
        $this->assertSame($users, User::query()->count());
    }

    public function test_no_notification_leaves_while_seeding(): void
    {
        Notification::fake();

        app(Demo::class)->seed();

        Notification::assertNothingSent();
    }

    public function test_purge_removes_every_demo_row_and_the_production_check_passes_again(): void
    {
        $demo = app(Demo::class);
        $demo->seed();
        $users = User::query()->where('email', 'like', '%@demo.test')->pluck('id');

        $this->assertNotEmpty($this->demoProblems());
        $this->assertStringContainsString('demo:purge', $this->demoProblems()[0]);

        $this->artisan('demo:purge')->assertSuccessful();

        $this->assertSame(0, $demo->count());
        $this->assertSame(0, $demo->accounts());
        $this->assertSame(0, User::query()->whereKey($users)->count());
        $this->assertFileDoesNotExist(Demo::loginsFile());
        $this->assertSame([], $this->demoProblems());
        $this->assertTrue(User::query()->where('email', 'admin@info.com')->exists(), 'the identity sample admin is not demo data');
    }

    public function test_reset_rebuilds_with_a_new_password(): void
    {
        $demo  = app(Demo::class);
        $first = $demo->seed();

        $this->artisan('demo:reset')->assertSuccessful();

        $customer = User::query()->where('email', 'customer1@demo.test')->firstOrFail();
        $this->assertFalse(Hash::check($first->password, $customer->password));
        $this->assertGreaterThan(0, $demo->count());
    }

    public function test_seed_is_refused_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';

        try {
            app(Demo::class)->seed();
            $this->fail('seeded in production');
        } catch (DemoDataRefused) {
            $this->assertSame(0, app(Demo::class)->count());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_bookings_are_made_in_several_states_and_never_paid(): void
    {
        if (! class_exists('Modules\\DemoData\\Links\\BookingsDemo')) {
            $this->markTestSkipped('bookings is not installed');
        }

        config(['bookings.payment' => 'online']);
        $made = app(Demo::class)->seed();

        $states = array_unique(array_map(fn ($b) => $b->status->value, $made->bookings));
        foreach (['completed', 'no_show', 'accepted', 'cancelled'] as $state) {
            $this->assertContains($state, $states);
        }

        $this->assertSame('online', config('bookings.payment'), 'the payment mode is put back');

        foreach (['payments', 'ledger_entries', 'invoices'] as $table) {
            if (Schema::hasTable($table)) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
        }
    }
}
