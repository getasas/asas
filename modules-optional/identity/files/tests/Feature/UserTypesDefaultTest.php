<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Auth\UserTypes;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** With no extra user type (the default, pinned in phpunit.xml) the project is as it was: no route added. */
class UserTypesDefaultTest extends TestCase
{
    public function test_no_extra_type_adds_nothing(): void
    {
        $this->requiresIdentity();

        $this->assertSame([], UserTypes::all());

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/-accounts\./', (string) $route->getName());
        }
    }
}
