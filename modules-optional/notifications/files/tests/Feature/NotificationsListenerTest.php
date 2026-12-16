<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\UserRegistered;
use App\Listeners\SendUserRegisteredNotification;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Accounts announces a new account; notifications reacts through its discovered listener.
 */
final class NotificationsListenerTest extends TestCase
{
    public function test_notifications_listens_for_it(): void
    {
        Event::fake();

        Event::assertListening(UserRegistered::class, SendUserRegisteredNotification::class);
    }
}
