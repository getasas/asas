<?php

declare(strict_types=1);

namespace Modules\Exports\Tests;

use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Exports\Testing\ExportsHelpers;
use Tests\TestCase;

/** The admin who asked is told when the file is ready. */
final class ExportsNotificationsLinkTest extends TestCase
{
    use ExportsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootExports();
    }

    public function test_the_admin_is_notified_when_the_export_is_ready(): void
    {
        Notification::fake();
        $admin = $this->superAdmin();

        $this->export($admin, 'users')->assertCreated();

        Notification::assertSentTo($admin, GeneralNotification::class);
    }
}
