<?php

declare(strict_types=1);

namespace Modules\Exports\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Modules\Exports\Models\Export;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tymon\JWTAuth\Facades\JWTAuth;

/** For exports tests in a TestCase with RefreshDatabase. Call bootExports() in setUp(). Files go to a fake disk. */
trait ExportsHelpers
{
    protected function bootExports(): void
    {
        $this->requiresAdmin();
        $this->seed();

        Storage::fake('local');
        config(['exports.disk' => 'local', 'exports.keep_days' => '7', 'exports.link_minutes' => 15, 'exports.max_rows' => 10000]);
    }

    protected function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    protected function person(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Sara Ali', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** @param  list<string>  $routeNames */
    protected function staff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'staff-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return $this->person(['full_name' => 'Staff', 'user_type' => 'supervisor', 'role_id' => $role->id]);
    }

    /** POST /admin/exports. */
    protected function export(User $admin, string $list, array $filters = [], string $format = 'xlsx')
    {
        return $this->api('POST', '/admin/exports', $admin, ['list' => $list, 'format' => $format, 'filters' => $filters]);
    }

    protected function latestExport(): Export
    {
        return Export::query()->orderByDesc('id')->firstOrFail();
    }

    /** @return list<list<mixed>> every row of the export's file, the heading row first */
    protected function sheet(Export $export): array
    {
        $path   = Storage::disk('local')->path($export->file_path);
        $reader = $export->format === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);

        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            break;
        }

        $reader->close();

        return $rows;
    }
}
