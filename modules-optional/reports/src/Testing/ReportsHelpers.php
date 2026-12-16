<?php

declare(strict_types=1);

namespace Modules\Reports\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Reports\Contracts\ReportTarget;
use Modules\Reports\Support\ReportTargets;
use Modules\Reports\Targets\UserReportTarget;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For reports tests in a TestCase with RefreshDatabase. The registry is static, so a test that changes it calls
 * isolateTargets() in setUp() and restoreTargets() in tearDown() (the `user` target is always kept). The template pins the options in phpunit.xml;
 * a test that needs another value sets it itself.
 */
trait ReportsHelpers
{
    /** @var array<string, ReportTarget> */
    private array $targetsBefore = [];

    protected function isolateTargets(ReportTarget ...$only): void
    {
        $this->targetsBefore     = ReportTargets::all();
        TestReportTarget::$calls = [];
        $this->useTargets(new UserReportTarget, ...$only);
        config(['reports.auto_hide_after' => 'off', 'reports.limit_per_day' => 20, 'reports.extra_reasons' => []]);
    }

    protected function useTargets(ReportTarget ...$targets): void
    {
        array_map(ReportTargets::forget(...), ReportTargets::aliases());
        array_map(ReportTargets::register(...), $targets);
    }

    protected function restoreTargets(): void
    {
        $this->useTargets(...array_values($this->targetsBefore));
    }

    protected function api(string $method, string $path, ?User $as, array $data = [], array $headers = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data, $headers);
    }

    protected function member(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Sara Ali', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    /** @param  list<string>  $routeNames  needs `$this->seed()` first (permissions come from the seeder) */
    protected function staff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'staff-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => 'Staff', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }
}
