<?php

declare(strict_types=1);

namespace Modules\Consent\Tests;

use App\Models\User;
use App\Services\Client\AccountDeletionService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Testing\ConsentHelpers;
use Tests\TestCase;

/** How long acceptance records live (option retention-years) and what consent:prune may remove. */
final class ConsentRetentionTest extends TestCase
{
    use ConsentHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootConsent();
    }

    public function test_the_records_of_an_existing_account_are_never_removed(): void
    {
        config(['consent.retention_years' => '1']);
        $user = $this->accepted();
        // Even a wrong mark (an account deleted once and restored) is taken off, not acted on.
        DB::table('consent_acceptances')->update(['accepted_at' => now()->subYears(20), 'account_closed_at' => now()->subYears(20)]);

        $this->prune();
        $this->travel(30)->years();
        $this->prune();

        $record = ConsentAcceptance::query()->sole();
        $this->assertNull($record->account_closed_at);
        $this->assertSame([(int) $user->id, '127.0.0.1'], [(int) $record->user_id, $record->ip]);
    }

    public function test_a_deleted_account_keeps_its_records_for_the_retention_and_no_longer(): void
    {
        $this->freezeSecond();
        $user = $this->accepted();
        DB::table('consent_acceptances')->update(['accepted_at' => now()->subYears(20)]);

        $this->erase($user);

        $record = ConsentAcceptance::query()->sole();
        $this->assertTrue($record->account_closed_at->equalTo(now()));
        $this->assertSame([null, null], [$record->ip, $record->user_agent]);

        $this->travel(31)->days();
        User::onlyTrashed()->findOrFail($user->id)->forceDelete();
        $this->travel(5)->years();
        $this->travel(-32)->days();
        $this->prune();
        $this->assertDatabaseCount('consent_acceptances', 1);

        $this->travel(2)->days();
        $this->prune();
        $this->assertDatabaseCount('consent_acceptances', 0);
    }

    public function test_a_second_deletion_of_a_restored_account_counts_again(): void
    {
        $user = $this->accepted();
        $this->erase($user);
        $this->travel(4)->years();
        User::onlyTrashed()->findOrFail($user->id)->restore();

        $this->erase($user->fresh());
        $this->travel(2)->years();
        $this->prune();

        $this->assertDatabaseCount('consent_acceptances', 1);
    }

    /** A deletion that did not run the erasers, and records made before 0.2.0. */
    public function test_prune_dates_the_records_of_accounts_deleted_without_the_eraser(): void
    {
        $this->freezeSecond();
        [$trashed, $purged] = [$this->accepted(), $this->accepted()];
        $trashed->delete();
        $deletedAt = now();
        $purged->forceDelete();

        $this->travel(10)->days();
        $this->prune();

        $records = ConsentAcceptance::query()->get()->keyBy('user_id');
        $this->assertTrue($records[$trashed->id]->account_closed_at->equalTo($deletedAt));
        $this->assertTrue($records[$purged->id]->account_closed_at->equalTo(now()));
        $this->assertSame([null, null], [$records[$trashed->id]->ip, $records[$purged->id]->user_agent]);
    }

    public function test_forever_removes_nothing(): void
    {
        config(['consent.retention_years' => 'forever']);
        $this->erase($this->accepted());

        $this->travel(50)->years();
        $this->prune();

        $this->assertDatabaseCount('consent_acceptances', 1);
    }

    public function test_keep_leaves_the_ip_and_user_agent_until_the_record_goes(): void
    {
        config(['consent.on_delete' => 'keep', 'consent.retention_years' => '1']);
        $this->erase($this->accepted());

        $this->prune();
        $this->assertSame('127.0.0.1', ConsentAcceptance::query()->sole()->ip);

        $this->travel(2)->years();
        $this->prune();
        $this->assertDatabaseCount('consent_acceptances', 0);
    }

    public function test_the_prune_runs_every_day(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'consent:prune'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
    }

    private function accepted(): User
    {
        $document = ConsentDocument::query()->published()->first() ?? $this->publish();
        $user     = $this->member();
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], ['User-Agent' => 'first-app'])->assertOk();

        return $user;
    }

    private function erase(User $user): void
    {
        app(AccountDeletionService::class)->erase($user);
    }

    private function prune(): void
    {
        $this->artisan('consent:prune')->assertSuccessful();
    }
}
