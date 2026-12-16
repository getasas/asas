<?php

declare(strict_types=1);

namespace App\Providers;

use App\Notifications\Channels\InboxDatabaseChannel;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\ServiceProvider;

/**
 * Wiring of the notifications module. Registered by folder (bootstrap/providers.php), so it arrives
 * and leaves with the module. The inbox rows carry the id of the admin message they came from.
 */
class NotificationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->instance(DatabaseChannel::class, new InboxDatabaseChannel);
    }
}
