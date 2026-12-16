<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\ProductionChecks;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeededAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function safeSettings(): void
    {
        config([
            'app.env'                         => 'production',
            'app.debug'                       => false,
            'app.name'                        => 'acme',
            'app.key'                         => 'base64:'.base64_encode(str_repeat('k', 32)),
            'jwt.secret'                      => str_repeat('s', 40),
            'sms.driver'                      => 'acme',
            'sms.drivers'                     => ['acme' => ['class' => 'AcmeDriver']],
            'mail.default'                    => 'smtp',
            'verification.fixed_code'         => null,
            'payments.driver'                 => 'moyasar',
            'payments.drivers.moyasar.tested' => true,
        ]);
    }

    public function test_seeding_roles_again_adds_none_and_keeps_admin_changes(): void
    {
        $this->seed(RoleSeeder::class);
        $roles = Role::query()->count();
        Role::query()->where('slug', 'supervisor')->update(['is_active' => false]);

        $this->seed(RoleSeeder::class);

        $this->assertSame($roles, Role::query()->count());
        $this->assertFalse((bool) Role::query()->where('slug', 'supervisor')->value('is_active'));
    }

    public function test_the_four_sample_accounts_are_seeded_in_testing(): void
    {
        $this->seed();

        $this->assertSame(4, User::query()->whereIn('email', UserSeeder::FIXED_EMAILS)->count());
    }

    public function test_outside_local_and_testing_no_sample_account_is_seeded_but_roles_are(): void
    {
        app()->detectEnvironment(fn () => 'production');

        (new RoleSeeder)->run();
        (new UserSeeder)->run();

        $this->assertSame(0, User::query()->count());
        $this->assertGreaterThan(0, Role::query()->count());
    }

    public function test_the_production_check_names_sample_accounts_only_when_they_exist(): void
    {
        $this->safeSettings();

        $this->assertSame([], ProductionChecks::problems());

        $this->seed();

        $problems = ProductionChecks::problems();

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('Sample accounts', $problems[0]);
    }
}
