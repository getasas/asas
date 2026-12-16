<?php

declare(strict_types=1);

namespace Modules\Exports\Tests;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Jobs\RunExport;
use Modules\Exports\Models\Export;
use Modules\Exports\Services\ExportRunner;
use Modules\Exports\Support\ExportLists;
use Modules\Exports\Testing\ExportsHelpers;
use Modules\Exports\Testing\ProbeList;
use Tests\TestCase;

/** Who may export what, the file that comes out, the link, and what happens to the file later. */
final class ExportsApiTest extends TestCase
{
    use ExportsHelpers, RefreshDatabase;

    private const ALL = ['admin.exports.lists', 'admin.exports.index', 'admin.exports.show', 'admin.exports.store', 'admin.exports.link'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootExports();
        ExportLists::register(new ProbeList);
    }

    protected function tearDown(): void
    {
        ExportLists::forget('probe');
        parent::tearDown();
    }

    public function test_the_lists_an_admin_is_offered_follow_their_permissions(): void
    {
        $this->api('GET', '/admin/exports/lists', $this->superAdmin())->assertOk()->assertJsonFragment(['key' => 'users']);

        $this->api('GET', '/admin/exports/lists', $this->staff([...self::ALL, 'admin.users.index']))
            ->assertOk()->assertJsonFragment(['key' => 'users']);

        $this->api('GET', '/admin/exports/lists', $this->staff(self::ALL))->assertOk()->assertJsonPath('data.items', []);

        $this->api('GET', '/admin/exports/lists', $this->staff([]))->assertForbidden();
        $this->api('GET', '/admin/exports/lists', $this->person())->assertForbidden();
    }

    public function test_an_export_is_built_and_keeps_text_numbers_and_dates_apart(): void
    {
        $this->person(['full_name' => '=HYPERLINK("http://bad")', 'phone' => '0551234567']);

        $this->export($this->superAdmin(), 'probe', ['name' => '=HYPERLINK("http://bad")'])->assertCreated()
            ->assertJsonPath('data.status', 'ready')->assertJsonPath('data.rows', 1);

        $export = $this->latestExport();
        Storage::disk('local')->assertExists($export->file_path);
        $rows = $this->sheet($export);

        $this->assertSame(['ID', 'Name', 'Phone', 'Amount', 'Created'], $rows[0]);
        $this->assertSame('=HYPERLINK("http://bad")', $rows[1][1]);
        $this->assertSame('0551234567', $rows[1][2]);
        $this->assertSame(-1234.5, $rows[1][3]);

        // A text cell, not a formula.
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($export->file_path));
        $this->assertStringNotContainsString('<f>', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
    }

    public function test_a_csv_starts_with_a_bom_and_defuses_formulas(): void
    {
        $this->person(['full_name' => '=1+1', 'phone' => '0551234567']);

        $this->export($this->superAdmin(), 'probe', ['name' => '=1+1'], 'csv')->assertCreated();

        $export = $this->latestExport();
        $raw    = Storage::disk('local')->get($export->file_path);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $raw);
        $this->assertStringContainsString("'=1+1", $raw);
        $this->assertStringContainsString('0551234567', $raw);
        $this->assertStringContainsString('-1234.50', $raw);
        $this->assertStringNotContainsString("'-1234.50", $raw);
    }

    public function test_bad_requests_are_refused_and_nothing_is_queued(): void
    {
        $admin = $this->superAdmin();

        $this->export($admin, 'nothing')->assertNotFound()->assertJsonPath('data.error_code', 'EXPORT_UNKNOWN_LIST');
        $this->export($admin, 'users', ['colour' => 'red'])->assertStatus(422)->assertJsonPath('data.error_code', 'EXPORT_UNKNOWN_FILTER');
        $this->export($admin, 'users', ['from' => 'yesterday'])->assertStatus(422);
        $this->export($admin, 'users', [], 'pdf')->assertStatus(422);
        $this->export($this->staff(self::ALL), 'users')->assertForbidden()->assertJsonPath('data.error_code', 'EXPORT_NOT_ALLOWED');

        config(['exports.max_rows' => 0]);
        $this->export($admin, 'users')->assertStatus(422)->assertJsonPath('data.error_code', 'EXPORT_TOO_MANY_ROWS');

        $this->assertSame(0, Export::query()->count());
    }

    public function test_one_export_at_a_time_per_admin(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();

        $this->export($admin, 'probe')->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->export($admin, 'probe')->assertStatus(409)->assertJsonPath('data.error_code', 'EXPORT_BUSY');

        Queue::assertPushed(RunExport::class, 1);
    }

    public function test_an_admin_who_lost_the_permission_before_the_job_runs_gets_no_file(): void
    {
        Queue::fake();
        $staff = $this->staff([...self::ALL, 'admin.users.index']);
        $this->export($staff, 'probe')->assertCreated();

        $staff->forceFill(['is_active' => false])->save();
        app(ExportRunner::class)->run($this->latestExport()->id);

        $export = $this->latestExport();
        $this->assertSame(ExportStatus::Failed, $export->status);
        $this->assertSame('forbidden', $export->error);
        $this->assertNull($export->file_path);
    }

    public function test_the_signed_link_downloads_without_a_login(): void
    {
        $admin = $this->superAdmin();
        $this->export($admin, 'probe')->assertCreated();
        $id = $this->latestExport()->id;

        $url = $this->api('POST', "/admin/exports/{$id}/link", $admin)->assertOk()->json('data.url');

        app('auth')->forgetGuards();
        $response = $this->withoutToken()->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('probe-', (string) $response->headers->get('Content-Disposition'));

        $this->get($url.'x')->assertNotFound();
        $this->get("/api/v1/exports/{$id}/download")->assertNotFound();

        $this->travel(16)->minutes();
        $this->get($url)->assertNotFound();
    }

    public function test_a_link_stops_working_when_its_owner_loses_the_permission(): void
    {
        $staff = $this->staff([...self::ALL, 'admin.users.index']);
        $this->export($staff, 'probe')->assertCreated();
        $url = $this->api('POST', '/admin/exports/'.$this->latestExport()->id.'/link', $staff)->assertOk()->json('data.url');

        User::query()->whereKey($staff->id)->update(['role_id' => null]);

        app('auth')->forgetGuards();
        $this->withoutToken()->getJson($url)->assertForbidden();
    }

    public function test_an_admin_sees_only_their_own_exports(): void
    {
        $owner = $this->superAdmin();
        $this->export($owner, 'probe')->assertCreated();
        $id    = $this->latestExport()->id;
        $other = $this->staff([...self::ALL, 'admin.users.index']);

        $this->api('GET', '/admin/exports', $owner)->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->api('GET', "/admin/exports/{$id}", $owner)->assertOk()->assertJsonPath('data.list', 'probe');

        $this->api('GET', '/admin/exports', $other)->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->api('GET', "/admin/exports/{$id}", $other)->assertNotFound();
        $this->api('POST', "/admin/exports/{$id}/link", $other)->assertNotFound();
    }

    public function test_prune_deletes_old_files_and_fails_exports_that_never_ran(): void
    {
        $admin = $this->superAdmin();
        $this->export($admin, 'probe')->assertCreated();
        $done = $this->latestExport();
        $path = $done->file_path;

        Queue::fake();
        $this->export($admin, 'probe')->assertCreated();
        $waiting = $this->latestExport();

        $this->travel(8)->days();
        $this->artisan('exports:prune')->assertSuccessful();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(ExportStatus::Expired, $done->refresh()->status);
        $this->assertSame(ExportStatus::Failed, $waiting->refresh()->status);
        $this->api('POST', "/admin/exports/{$done->id}/link", $admin)->assertStatus(409);
    }

    public function test_erasing_an_account_removes_its_files(): void
    {
        $staff = $this->staff([...self::ALL, 'admin.users.index']);
        $this->export($staff, 'probe')->assertCreated();
        $path = $this->latestExport()->file_path;

        AccountEraser::run($staff);

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, Export::query()->count());
    }
}
