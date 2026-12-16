<?php

namespace App\Console\Commands;

use App\Support\Auth\PermissionSync;
use Illuminate\Console\Command;

class PermissionsSyncCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Create one permission per protected admin route and remove stale ones';

    public function handle(PermissionSync $sync): int
    {
        ['created' => $created, 'removed' => $removed] = $sync->sync();
        $this->info("Permissions synced: {$created} created, {$removed} removed.");

        return self::SUCCESS;
    }
}
