<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    private function client(): User
    {
        return User::where('email', 'client@info.com')->firstOrFail();
    }

    public function test_route_name_and_url_are_unchanged(): void
    {
        $route = app('router')->getRoutes()->getByName('client.profile.delete');

        $this->assertSame('api/v1/client/profile', $route->uri());
        $this->assertContains('DELETE', $route->methods());
    }

    public function test_wrong_or_missing_password_does_not_delete(): void
    {
        $token = JWTAuth::fromUser($this->client());

        $this->as($token)->deleteJson('/api/v1/client/profile')->assertStatus(422);
        $this->as($token)->deleteJson('/api/v1/client/profile', ['password' => 'wrong-pass'])->assertStatus(422);

        $this->assertNull($this->client()->deleted_at);
    }

    public function test_deletion_anonymises_frees_unique_values_and_blocks_login(): void
    {
        $user  = $this->client();
        $id    = $user->id;
        $token = JWTAuth::fromUser($user);

        $this->as($token)->deleteJson('/api/v1/client/profile', ['password' => '12345678'])->assertOk();

        $row = DB::table('users')->where('id', $id)->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertNull($row->email);
        $this->assertNull($row->phone);
        $this->assertNull($row->birth_date);
        $this->assertNull($row->password);
        $this->assertSame('Deleted user', $row->full_name);

        # the email and phone can be used by a new account
        User::create(['full_name' => 'New', 'email' => 'client@info.com', 'phone' => '966500000003', 'user_type' => 'client']);

        # old token and a fresh login both fail
        $this->as($token)->getJson('/api/v1/client/profile')->assertUnauthorized();
        $this->as()->postJson('/api/v1/client/auth/login', ['login' => 'client@info.com', 'password' => '12345678'])->assertStatus(422);
    }

    public function test_password_less_account_confirms_with_confirm_flag(): void
    {
        $user = $this->client();
        $user->forceFill(['password' => null])->save();
        $token = JWTAuth::fromUser($user);

        $this->as($token)->deleteJson('/api/v1/client/profile')->assertStatus(422);
        $this->as($token)->deleteJson('/api/v1/client/profile', ['confirm' => true])->assertOk();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_registered_erasers_run_and_a_failure_rolls_everything_back(): void
    {
        $ran = false;
        AccountEraser::add('probe', function (User $u) use (&$ran) {
            $ran = true;
        });

        $token = JWTAuth::fromUser($this->client());
        $this->as($token)->deleteJson('/api/v1/client/profile', ['password' => '12345678'])->assertOk();
        $this->assertTrue($ran);

        AccountEraser::add('probe', fn () => throw new \RuntimeException('boom'));
        $other = User::create(['full_name' => 'Other', 'email' => 'o@x.com', 'password' => 'secret123', 'user_type' => 'client', 'is_active' => true]);

        $this->as(JWTAuth::fromUser($other))->deleteJson('/api/v1/client/profile', ['password' => 'secret123'])->assertStatus(500);
        $this->assertNull($other->fresh()->deleted_at);
        $this->assertSame('o@x.com', $other->fresh()->email);

        AccountEraser::add('probe', fn () => null);
    }

    public function test_admin_and_super_admin_cannot_self_delete(): void
    {
        foreach (['admin@info.com', 'supervisor@info.com'] as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $this->as(JWTAuth::fromUser($user))
                ->deleteJson('/api/v1/client/profile', ['password' => '12345678'])
                ->assertForbidden();

            $this->assertNull($user->fresh()->deleted_at);
        }
    }

    public function test_purge_respects_the_window(): void
    {
        $old    = User::create(['full_name' => 'Old', 'user_type' => 'client']);
        $recent = User::create(['full_name' => 'Recent', 'user_type' => 'client']);
        $live   = User::create(['full_name' => 'Live', 'user_type' => 'client']);

        $old->delete();
        $recent->delete();
        DB::table('users')->where('id', $old->id)->update(['deleted_at' => now()->subDays(31)]);
        DB::table('users')->where('id', $recent->id)->update(['deleted_at' => now()->subDays(29)]);

        $this->artisan('users:purge-deleted')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $old->id]);
        $this->assertDatabaseHas('users', ['id' => $recent->id]);
        $this->assertDatabaseHas('users', ['id' => $live->id]);

        config(['account.purge_after_days' => 10]);
        $this->artisan('users:purge-deleted')->assertSuccessful();
        $this->assertDatabaseMissing('users', ['id' => $recent->id]);
    }
}
