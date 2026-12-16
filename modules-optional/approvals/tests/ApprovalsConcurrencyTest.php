<?php

declare(strict_types=1);

namespace Modules\Approvals\Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Testing\TestItem;
use Tests\TestCase;

require_once __DIR__.'/RunsParallelWorkers.php';

/**
 * Two admins deciding one request at the same time: exactly one decision wins, the other gets AlreadyDecided,
 * and the live record matches the winner. Needs a server database (MySQL) whose committed rows a second
 * process sees, so it is skipped on sqlite. A skip is NOT a pass: run it on MySQL on an empty test database
 * (it deletes rows): php vendor/bin/phpunit -c phpunit.mysql.xml --filter ApprovalsConcurrencyTest
 *
 * Uses its own copy of the parallel-worker helper (tests/RunsParallelWorkers.php), so it needs no other module.
 */
final class ApprovalsConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RunsParallelWorkers;

    private const SETUP = 'Modules\Approvals\Testing\TestItem::register(); $a = app(Modules\Approvals\Approvals::class); $r = Modules\Approvals\Models\ApprovalRequest::query()->findOrFail(%d);';

    /** Skips before the app boots: see MODULE-CONVENTIONS section 5 (DatabaseTruncation on sqlite in memory). */
    protected function setUp(): void
    {
        if ((getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? null)) === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks');
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && DB::connection()->getDriverName() !== 'sqlite') {
            DB::table('approval_requests')->delete();
            DB::table('approval_test_items')->delete();
        }

        parent::tearDown();
    }

    public function test_two_admins_approving_one_request_exactly_one_wins(): void
    {
        [$item, $request] = $this->pending();

        $outputs = $this->runWorkers(array_fill(0, 2, sprintf(self::SETUP, $request->id).' $a->approve($r); echo "ok";'));

        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => $o === 'ok')), implode(' | ', $outputs));
        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => str_contains($o, 'AlreadyDecided'))), implode(' | ', $outputs));
        $this->assertSame('New name', $item->fresh()->name);
        $this->assertSame(ApprovalRequest::APPROVED, $request->fresh()->status);
    }

    public function test_an_approve_and_a_reject_at_once_leave_one_consistent_outcome(): void
    {
        [$item, $request] = $this->pending();

        $outputs = $this->runWorkers([
            sprintf(self::SETUP, $request->id).' $a->approve($r); echo "ok";',
            sprintf(self::SETUP, $request->id).' $a->reject($r, "no"); echo "ok";',
        ]);

        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => $o === 'ok')), implode(' | ', $outputs));
        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => str_contains($o, 'AlreadyDecided'))), implode(' | ', $outputs));

        $status = $request->fresh()->status;
        $this->assertContains($status, [ApprovalRequest::APPROVED, ApprovalRequest::REJECTED]);
        $this->assertSame($status === ApprovalRequest::APPROVED ? 'New name' : 'Old name', $item->fresh()->name, 'the live record must match the winning decision');
    }

    public function test_many_admins_at_once_still_exactly_one_winner(): void
    {
        [, $request] = $this->pending();

        $outputs = $this->runWorkers(array_fill(0, 6, sprintf(self::SETUP, $request->id).' $a->approve($r); echo "ok";'));

        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => $o === 'ok')), implode(' | ', $outputs));
        $this->assertSame(5, count(array_filter($outputs, fn (string $o) => str_contains($o, 'AlreadyDecided'))), implode(' | ', $outputs));
    }

    /** @return array{TestItem, ApprovalRequest} */
    private function pending(): array
    {
        $item = TestItem::make();

        return [$item, app(Approvals::class)->submit($item, ['name' => 'New name'])];
    }
}
