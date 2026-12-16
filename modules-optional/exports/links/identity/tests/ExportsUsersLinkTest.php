<?php

declare(strict_types=1);

namespace Modules\Exports\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Exports\Testing\ExportsHelpers;
use Tests\TestCase;

/** The users export is the admin users list: its filters, every row once, and nothing left changed behind it. */
final class ExportsUsersLinkTest extends TestCase
{
    use ExportsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootExports();
    }

    /** @return list<int> the ids in the first column of the latest export */
    private function exportedIds(): array
    {
        return array_map(fn (array $row) => (int) $row[0], array_slice($this->sheet($this->latestExport()), 1));
    }

    public function test_every_filtered_user_is_written_once_when_many_share_one_created_at(): void
    {
        $moment = now()->subDays(3)->startOfSecond();

        for ($i = 0; $i < 260; $i++) {
            $this->person(['full_name' => "Bulk {$i}"]);
        }
        User::query()->where('full_name', 'like', 'Bulk %')->update(['created_at' => $moment]);

        $expected = User::query()->where('full_name', 'like', 'Bulk %')->orderByDesc('id')->pluck('id')->all();
        $admin    = $this->superAdmin();

        $this->api('GET', '/admin/users?search=Bulk&user_type=client', $admin)->assertOk()->assertJsonPath('data.meta.total', 260);
        $this->export($admin, 'users', ['search' => 'Bulk', 'user_type' => 'client'])->assertCreated()->assertJsonPath('data.status', 'ready');

        $this->assertSame($expected, $this->exportedIds());
        $this->assertArrayNotHasKey('exports.tie-break', User::getAllGlobalScopes()[User::class] ?? []);
    }

    public function test_the_filters_of_the_list_are_applied(): void
    {
        $inactive = $this->person(['full_name' => 'Gone', 'is_active' => false]);
        $old      = $this->person(['full_name' => 'Old']);
        User::query()->whereKey($old->id)->update(['created_at' => '2020-05-05 10:00:00']);
        $admin = $this->superAdmin();

        $this->export($admin, 'users', ['is_active' => false])->assertCreated();
        $this->assertSame([$inactive->id], $this->exportedIds());

        $this->export($admin, 'users', ['from' => '2020-05-01', 'to' => '2020-05-31'])->assertCreated();
        $this->assertSame([$old->id], $this->exportedIds());

        $row = $this->sheet($this->latestExport())[1];
        $this->assertSame('Old', $row[1]);
        $this->assertSame('Client', $row[5]);
        // 10:00 UTC is 13:00 in Riyadh.
        $this->assertSame('2020-05-05 13:00', $row[8]->format('Y-m-d H:i'));
    }
}
