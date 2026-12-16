<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

class PurgeDeletedUsersCommand extends Command
{
    protected $signature = 'users:purge-deleted {--days= : Override account.purge_after_days}';

    protected $description = 'Hard-delete accounts that were soft-deleted more than the configured number of days ago';

    public function handle(): int
    {
        $days   = max(0, (int) ($this->option('days') ?? config('account.purge_after_days', 30)));
        $cutoff = now()->subDays($days);
        $purged = 0;

        User::onlyTrashed()->where('deleted_at', '<', $cutoff)->each(function (User $user) use (&$purged): void {
            try {
                $user->forceDelete();
                $purged++;
            } catch (Throwable $e) {
                log_activity('users:purge-deleted', ['user_id' => $user->id, 'error' => $e->getMessage()], 'error');
            }
        });

        $this->info("Purged {$purged} accounts deleted more than {$days} days ago.");

        return self::SUCCESS;
    }
}
