<?php

declare(strict_types=1);

namespace Modules\Providers\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Approvals\Approvals;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Tymon\JWTAuth\Facades\JWTAuth;

/** For tests in a TestCase with RefreshDatabase: call bootProviders() in setUp(); then users, providers and API calls. */
trait ProvidersHelpers
{
    protected function bootProviders(): void
    {
        $this->requiresAdmin();
        $this->seed();
    }

    protected function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    protected function client(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Client', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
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

        return User::query()->create([
            'full_name' => 'Staff', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    /** An active provider with its owner (and any extra members as [role => user]). */
    protected function activeProvider(?User $owner = null, array $others = []): Provider
    {
        $owner ??= $this->client();
        $provider = Provider::query()->forceCreate(['name_ar' => 'مزود', 'name_en' => 'Provider', 'status' => Provider::ACTIVE, 'approved_at' => now()]);
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $owner->id, 'role' => ProviderMember::OWNER]);

        foreach ($others as $role => $user) {
            ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $user->id, 'role' => $role]);
        }

        return $provider;
    }

    protected function approve(Provider $provider): void
    {
        $request = $provider->pendingApproval()->firstOrFail();
        app(Approvals::class)->approve($request, $this->superAdmin());
    }
}
