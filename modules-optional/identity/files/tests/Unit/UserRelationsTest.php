<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Support\Modules\UserRelations;
use Tests\TestCase;

final class UserRelationsTest extends TestCase
{
    public function test_user_model_does_not_reference_devices(): void
    {
        $source = file_get_contents((new \ReflectionClass(User::class))->getFileName());

        $this->assertStringNotContainsString('Device', $source);
    }

    public function test_unregistered_relation_is_absent_and_core_relations_still_work(): void
    {
        $this->assertFalse(UserRelations::has('no_such_relation'));
        $this->assertFalse((new User)->isRelation('no_such_relation'));
        $this->assertTrue((new User)->isRelation('role'));
    }

    public function test_registry_adds_a_relation_to_user(): void
    {
        UserRelations::add('probe_relation', fn (User $user) => $user->hasMany(User::class, 'role_id'));

        $this->assertTrue(UserRelations::has('probe_relation'));
        $this->assertTrue((new User)->isRelation('probe_relation'));
    }
}
