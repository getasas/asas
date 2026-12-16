<?php

namespace Tests;

use App\Support\Modules\RouteGroups;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * For tests of a module's admin screens: skipped when the admin module is not installed,
     * failed when it is installed but its route group is missing.
     */
    protected function requiresAdmin(): void
    {
        $this->requiresIdentity();

        if (! is_file(app_path('Providers/AdminServiceProvider.php'))) {
            $this->markTestSkipped('admin module not installed');
        }

        $this->assertNotNull(RouteGroups::middleware('admin'), 'admin is installed but its route group is not defined');
    }

    /**
     * For tests that need users: skipped when the identity module is not installed, failed when it is
     * installed but its client route group is missing.
     */
    protected function requiresIdentity(): void
    {
        if (! is_file(app_path('Providers/IdentityServiceProvider.php'))) {
            $this->markTestSkipped('identity module not installed');
        }

        $this->assertNotNull(RouteGroups::middleware('client'), 'identity is installed but its client route group is not defined');
    }
}
