<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UsersPhoneIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    private function insertUser(string $name, ?string $phone): void
    {
        DB::table('users')->insert([
            'full_name' => $name,
            'phone' => $phone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_two_users_cannot_share_a_phone(): void
    {
        $this->insertUser('One', '966500000001');

        $this->expectException(QueryException::class);

        $this->insertUser('Two', '966500000001');
    }

    public function test_many_users_may_have_no_phone(): void
    {
        $this->insertUser('One', null);
        $this->insertUser('Two', null);
        $this->insertUser('Three', null);

        $this->assertSame(3, DB::table('users')->whereNull('phone')->count());
    }

    public function test_the_migration_refuses_to_run_over_duplicates_and_changes_nothing(): void
    {
        $migration = require base_path('database/migrations/2026_12_09_000001_add_unique_phone_to_users_table.php');

        Schema::table('users', fn ($table) => $table->dropUnique(['phone']));
        $this->insertUser('One', '966500000001');
        $this->insertUser('Two', '966500000001');

        $this->assertSame(['966500000001'], $migration::duplicatePhones()->all());

        try {
            $migration->up();
            $this->fail('The migration should have thrown.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('1 phone value', $e->getMessage());
        }

        $this->assertSame(2, DB::table('users')->where('phone', '966500000001')->count());
    }
}
