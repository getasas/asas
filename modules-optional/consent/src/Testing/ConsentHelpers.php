<?php

declare(strict_types=1);

namespace Modules\Consent\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Services\ConsentService;
use Tymon\JWTAuth\Facades\JWTAuth;

/** For consent tests in a TestCase with RefreshDatabase. Call bootConsent() in setUp(). */
trait ConsentHelpers
{
    protected function bootConsent(): void
    {
        $this->requiresIdentity();

        config(['consent.guard' => 'client', 'consent.signup' => 'required', 'consent.on_delete' => 'clear', 'consent.retention_years' => '5']);

        // Routes of the project's own: a signed-in client one and a provider one.
        foreach (['api/v1/client/consent-probe', 'api/v1/provider/consent-probe'] as $uri) {
            Route::middleware(['api', 'set_locale', 'auth:api'])->get($uri, fn () => response()->json(['ok' => true]));
        }
    }

    protected function api(string $method, string $path, ?User $as = null, array $data = [], array $headers = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data, $headers);
    }

    protected function member(): User
    {
        return User::query()->create([
            'full_name' => 'Sara Ali', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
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

    /** @return array<string, mixed> */
    protected function draftData(string $kind = 'privacy', bool $requires = true): array
    {
        return [
            'kind'                => $kind,
            'title'               => ['ar' => "عنوان {$kind}", 'en' => "Title {$kind}"],
            'content'             => ['ar' => 'النص', 'en' => 'The text'],
            'requires_acceptance' => $requires,
        ];
    }

    protected function publish(string $kind = 'privacy', bool $requires = true): ConsentDocument
    {
        return app(ConsentService::class)->publish(ConsentDocument::query()->create($this->draftData($kind, $requires)), null);
    }
}
