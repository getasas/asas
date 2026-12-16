<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Auth\UserTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Extra user types (identity.user-types): each signs in and works on its own routes, is refused everywhere else,
 * and nobody becomes one through a request. The app is booted with three of them.
 */
class UserTypesTest extends TestCase
{
    use RefreshDatabase;

    private const TYPES = 'driver:self,courier:admin,manager:staff';

    private const CODE = '111111';

    private const PASSWORD = 'a-good-pass-1';

    /** @var array{0: mixed, 1: mixed, 2: string|false}|null */
    private ?array $pinned = null;

    # Routes are registered at boot, so the types must be there before the app is created.
    public function createApplication()
    {
        $this->pinned ??= [$_ENV['IDENTITY_USER_TYPES'] ?? null, $_SERVER['IDENTITY_USER_TYPES'] ?? null, getenv('IDENTITY_USER_TYPES')];
        $_ENV['IDENTITY_USER_TYPES'] = $_SERVER['IDENTITY_USER_TYPES'] = self::TYPES;
        putenv('IDENTITY_USER_TYPES='.self::TYPES);

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config([
            'identity.login_field'        => 'both',
            'identity.registration'       => 'open',
            'identity.code_signin'        => 'off',
            'verification.fixed_code'     => self::CODE,
            'rate-limit.login_per_minute' => 0,
            'rate-limit.auth_per_minute'  => 0,
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        [$env, $server, $process] = $this->pinned;
        unset($_ENV['IDENTITY_USER_TYPES'], $_SERVER['IDENTITY_USER_TYPES']);

        if ($env !== null) {
            $_ENV['IDENTITY_USER_TYPES'] = $env;
        }

        if ($server !== null) {
            $_SERVER['IDENTITY_USER_TYPES'] = $server;
        }

        putenv($process === false ? 'IDENTITY_USER_TYPES' : 'IDENTITY_USER_TYPES='.$process);
    }

    # ── Helpers ───────────────────────────────────────────────────────────────

    /** Each call starts like a new HTTP request. */
    private function send(string $method, string $uri, ?string $token = null, array $data = [], array $headers = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        return $this->json($method, '/api/v1/'.$uri, $data, $headers + ($token ? ['Authorization' => 'Bearer '.$token] : []));
    }

    private function account(string $type, string $email): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone', 'email' => $email, 'password' => self::PASSWORD,
            'user_type' => $type, 'is_active' => true,
        ])->save();

        return $user;
    }

    private function token(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    private function login(string $door, string $email)
    {
        return $this->send('POST', "{$door}/auth/login", null, ['login' => $email, 'password' => self::PASSWORD]);
    }

    private function register(string $door, string $email, array $extra = []): string
    {
        return $this->send('POST', "{$door}/auth/register", null, [
            'full_name' => 'New Person', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, ...$extra,
        ])->assertStatus(201)->json('data.verification_token');
    }

    private function verify(string $door, string $email, string $token)
    {
        return $this->send('POST', "{$door}/auth/verify", null, ['login' => $email, 'code' => self::CODE, 'token' => $token]);
    }

    private function forgot(string $door, string $email): string
    {
        return $this->send('POST', "{$door}/auth/forgot-password", null, ['login' => $email])->assertOk()->json('data.verification_token');
    }

    # ── Sign-up and sign-in ───────────────────────────────────────────────────

    public function test_a_self_type_signs_up_signs_in_and_uses_its_own_routes(): void
    {
        $code  = $this->register('driver', 'driver@example.test', ['user_type' => 'super_admin']);
        $token = $this->verify('driver', 'driver@example.test', $code)->assertOk()->json('data.token');

        $this->assertNotEmpty($token);
        $this->assertSame('driver', User::where('email', 'driver@example.test')->value('user_type'));

        $this->send('GET', 'driver/profile', $token)->assertOk();
        $this->send('PUT', 'driver/profile', $token, ['full_name' => 'Renamed'])->assertOk();
        $this->send('POST', 'driver/auth/refresh', $token)->assertOk();

        $signedIn = $this->login('driver', 'driver@example.test')->assertOk();
        $this->send('POST', 'driver/auth/logout', $signedIn->json('data.token'))->assertOk();
    }

    public function test_a_client_cannot_become_an_extra_type_from_a_request(): void
    {
        $code  = $this->register('client', 'client@example.test', ['user_type' => 'driver']);
        $token = $this->verify('client', 'client@example.test', $code)->assertOk()->json('data.token');
        $this->send('PUT', 'client/profile', $token, ['user_type' => 'driver'])->assertOk();

        $this->assertSame('client', User::where('email', 'client@example.test')->value('user_type'));
        $this->send('GET', 'driver/profile', $token)->assertForbidden()->assertJsonPath('data.error_code', 'wrong_user_type');
    }

    public function test_a_sign_up_is_confirmed_only_at_its_own_door(): void
    {
        $code = $this->register('driver', 'new@example.test');
        $this->verify('client', 'new@example.test', $code)->assertStatus(422);

        $code = $this->register('client', 'other@example.test');
        $this->verify('driver', 'other@example.test', $code)->assertStatus(422);

        $this->assertSame(0, User::whereIn('email', ['new@example.test', 'other@example.test'])->count());
    }

    public function test_an_admin_created_type_has_no_sign_up(): void
    {
        $this->send('POST', 'courier/auth/register', null, [])->assertNotFound();
        $this->send('POST', 'manager/auth/login', null, [])->assertNotFound();
    }

    public function test_the_wrong_door_answers_like_a_wrong_password(): void
    {
        $this->account('driver', 'driver@example.test');
        $this->account('client', 'client@example.test');

        $wrong = $this->send('POST', 'client/auth/login', null, ['login' => 'client@example.test', 'password' => 'not-the-pass'])
            ->assertStatus(422)->json('message');

        $this->assertSame($wrong, $this->login('client', 'driver@example.test')->assertStatus(422)->json('message'));
        $this->assertSame($wrong, $this->login('driver', 'client@example.test')->assertStatus(422)->json('message'));
        $this->assertSame($wrong, $this->login('courier', 'driver@example.test')->assertStatus(422)->json('message'));
    }

    public function test_a_code_at_another_door_changes_nothing_and_signs_nobody_in(): void
    {
        config(['identity.code_signin' => 'on']);
        $client = $this->account('client', 'client@example.test');

        $code   = $this->forgot('client', 'client@example.test');
        $answer = $this->verify('driver', 'client@example.test', $code)->assertOk();

        $this->assertNull($answer->json('data.token'));
        $this->assertNull($client->fresh()->email_verified_at);
        $this->assertSame('client', $client->fresh()->user_type);
    }

    public function test_a_password_is_reset_only_at_the_accounts_door(): void
    {
        $driver = $this->account('driver', 'driver@example.test');
        $reset  = ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];

        # Another door treats the address like one without an account.
        $blind = $this->forgot('client', 'driver@example.test');
        $this->assertDatabaseMissing('verifications', ['token' => $blind]);

        $code = $this->forgot('driver', 'driver@example.test');
        $this->verify('driver', 'driver@example.test', $code)->assertOk();
        $this->send('POST', 'client/auth/reset-password', null, ['token' => $code] + $reset)->assertStatus(422);
        $this->assertTrue(password_verify(self::PASSWORD, $driver->fresh()->password));

        $this->send('POST', 'driver/auth/reset-password', null, ['token' => $code] + $reset)->assertOk();
        $this->assertTrue(password_verify('brand-new-pass', $driver->fresh()->password));
    }

    public function test_refresh_is_refused_on_another_types_door(): void
    {
        $driver = $this->token($this->account('driver', 'driver@example.test'));
        $client = $this->token($this->account('client', 'client@example.test'));

        $this->send('POST', 'client/auth/refresh', $driver)->assertStatus(401);
        $this->send('POST', 'courier/auth/refresh', $driver)->assertStatus(401);
        $this->send('POST', 'driver/auth/refresh', $client)->assertStatus(401);
        $this->send('POST', 'driver/auth/refresh', $driver)->assertOk();
    }

    public function test_sign_in_to_a_type_is_limited_like_the_clients(): void
    {
        config(['rate-limit.login_per_minute' => 2]);

        $this->login('driver', 'nobody@example.test')->assertStatus(422);
        $this->login('driver', 'nobody@example.test')->assertStatus(422);
        $this->login('driver', 'nobody@example.test')->assertStatus(429);
    }

    public function test_a_type_that_is_not_in_the_list_has_no_access(): void
    {
        $token = $this->token($this->account('ghost', 'ghost@example.test'));

        $this->send('GET', 'client/profile', $token)->assertForbidden();
        $this->login('client', 'ghost@example.test')->assertStatus(422);
    }

    public function test_the_refusal_is_arabic_when_asked(): void
    {
        $token = $this->token($this->account('driver', 'driver@example.test'));

        $this->send('GET', 'client/profile', $token, [], ['Accept-Language' => 'ar'])
            ->assertForbidden()
            ->assertJsonPath('message', 'هذا الحساب لا يمكنه استخدام هذا الجزء من التطبيق.');
    }

    # ── Every protected route ─────────────────────────────────────────────────

    public function test_every_protected_route_refuses_the_types_it_is_not_for(): void
    {
        $shared      = ['client.upload', 'client.consent.*', 'client.notifications.*', 'shared.notifications.*'];
        $adminRoute  = fn (string $name, array $middleware): bool => str_starts_with($name, 'admin.') && in_array('rbac.auto', $middleware, true);
        $ofExtraType = fn (string $name): bool => Str::is(['driver.*', 'courier.*', 'manager.*'], $name);

        # For each token: may this account use the route? Written here on its own, not taken from TypeAccess.
        $allowed = [
            'driver'     => fn (string $name, array $m): bool => Str::is(['driver.*', ...$shared], $name),
            'courier'    => fn (string $name, array $m): bool => Str::is(['courier.*', ...$shared], $name),
            'manager'    => $adminRoute,
            'client'     => fn (string $name, array $m): bool => ! $ofExtraType($name),
            'supervisor' => fn (string $name, array $m): bool => ! $ofExtraType($name),
        ];

        foreach ($allowed as $type => $may) {
            $token  = $this->token($this->account($type, "{$type}@walk.test"));
            $walked = 0;

            foreach (Route::getRoutes()->getRoutes() as $route) {
                $middleware = $route->middleware();
                $name       = (string) $route->getName();

                if (! in_array('auth:api', $middleware, true) || $may($name, $middleware)) {
                    continue;
                }

                # A parameter limited to a few words (social-login's {provider}) needs one of them, or nothing matches.
                $uri = (string) preg_replace_callback(
                    '/\{([^}?]+)\??\}/',
                    fn (array $p): string => preg_match('/^\(?([a-z]+)(\|[a-z]+)*\)?$/', $route->wheres[$p[1]] ?? '', $word) === 1 ? $word[1] : '1',
                    $route->uri(),
                );
                $uri      = Str::after($uri, 'api/v1/');
                $response = $this->send($route->methods()[0], $uri, $token);

                $this->assertSame('wrong_user_type', $response->json('data.error_code'), "{$type} reached {$name} ({$route->methods()[0]} {$uri}): {$response->status()}");
                $walked++;
            }

            $this->assertGreaterThan(0, $walked, "no route was closed to {$type}");
        }
    }

    # ── Admin screens ─────────────────────────────────────────────────────────

    public function test_an_admin_creates_the_accounts_and_each_stays_in_its_own_list(): void
    {
        $this->requiresAdmin();
        $admin  = $this->token($this->account('super_admin', 'boss@example.test'));
        $client = $this->account('client', 'client@example.test');

        $id = $this->send('POST', 'admin/courier-accounts', $admin, [
            'full_name' => 'Courier', 'email' => 'Courier@Example.test', 'password' => self::PASSWORD, 'user_type' => 'super_admin',
        ])->assertStatus(201)->json('data.id');

        $courier = User::findOrFail($id);
        $this->assertSame('courier', $courier->user_type);
        $this->assertSame('courier@example.test', $courier->email);

        $this->send('GET', "admin/courier-accounts/{$id}", $admin)->assertOk();
        $this->send('GET', "admin/courier-accounts/{$client->id}", $admin)->assertNotFound();
        $this->send('PUT', "admin/courier-accounts/{$client->id}", $admin, ['full_name' => 'x'])->assertNotFound();
        $this->send('DELETE', "admin/courier-accounts/{$client->id}", $admin)->assertNotFound();

        # An app account takes no role.
        $role = Role::query()->create(['slug' => 'any-role', 'is_active' => true]);
        $this->send('PUT', "admin/courier-accounts/{$id}", $admin, ['role_id' => $role->id])->assertStatus(422);

        $token = $this->login('courier', 'courier@example.test')->assertOk()->json('data.token');
        $this->send('GET', 'courier/profile', $token)->assertOk();
        $this->send('GET', 'client/profile', $token)->assertForbidden();
        $this->send('GET', 'admin/profile', $token)->assertForbidden();
        $this->login('admin', 'courier@example.test')->assertStatus(422);
    }

    public function test_a_staff_type_signs_in_to_the_admin_panel_and_follows_its_permissions(): void
    {
        $this->requiresAdmin();
        $this->artisan('permissions:sync')->assertSuccessful();
        $admin = $this->token($this->account('super_admin', 'boss@example.test'));

        $role = Role::query()->create(['slug' => 'managers', 'is_active' => true]);
        $role->permissions()->sync([Permission::query()->where('route_name', 'admin.driver-accounts.index')->firstOrFail()->id]);

        $this->send('POST', 'admin/manager-accounts', $admin, ['full_name' => 'No Role', 'email' => 'norole@example.test', 'password' => self::PASSWORD])
            ->assertStatus(422);
        $id = $this->send('POST', 'admin/manager-accounts', $admin, [
            'full_name' => 'Manager', 'email' => 'manager@example.test', 'password' => self::PASSWORD, 'role_id' => $role->id,
        ])->assertStatus(201)->json('data.id');
        $this->assertSame('manager', User::findOrFail($id)->user_type);

        $login = $this->login('admin', 'manager@example.test')->assertOk();
        $token = $login->json('data.token');

        $this->send('GET', 'admin/profile', $token)->assertOk();
        $this->send('GET', 'admin/driver-accounts', $token)->assertOk();
        $this->send('GET', 'admin/courier-accounts', $token)->assertForbidden();
        $this->send('GET', 'client/profile', $token)->assertForbidden();
        $this->send('GET', 'driver/profile', $token)->assertForbidden();
        $this->login('client', 'manager@example.test')->assertStatus(422);
    }

    # ── The list itself ───────────────────────────────────────────────────────

    public function test_the_list_is_read_strictly(): void
    {
        $this->assertSame(['driver' => 'self', 'courier' => 'admin', 'manager' => 'staff'], UserTypes::all());
        $this->assertSame([], UserTypes::parse('none'));

        foreach (['client:self', 'admin:staff', 'driver', 'driver:boss', 'driver:self,driver:admin', 'Driver:self'] as $bad) {
            try {
                UserTypes::parse($bad);
                $this->fail("{$bad} was accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
