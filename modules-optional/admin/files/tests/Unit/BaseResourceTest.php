<?php

namespace Tests\Unit;

use App\Http\Resources\BaseResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BaseResourceTest extends TestCase
{
    /**
     * @return array<int, array{string}>
     */
    public static function resourceClasses(): array
    {
        return [
            ['App\\Http\\Resources\\Admin\\Role\\RoleResource'],
            ['App\\Http\\Resources\\Admin\\Role\\RoleDetailsResource'],
            ['App\\Http\\Resources\\Admin\\Supervisor\\SupervisorResource'],
            ['App\\Http\\Resources\\Admin\\Supervisor\\SupervisorDetailsResource'],
            ['App\\Http\\Resources\\Admin\\User\\UserResource'],
            ['App\\Http\\Resources\\Admin\\User\\UserDetailsResource'],
        ];
    }

    #[DataProvider('resourceClasses')]
    public function test_admin_resource_classes_extend_the_base_resource(string $resourceClass): void
    {
        $this->assertTrue(class_exists($resourceClass));
        $this->assertTrue(is_subclass_of($resourceClass, BaseResource::class));
    }
}
