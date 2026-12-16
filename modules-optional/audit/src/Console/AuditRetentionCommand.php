<?php

declare(strict_types=1);

namespace Modules\Audit\Console;

use Illuminate\Console\Command;
use Modules\Audit\Models\AuditLog;

/**
 * Prunes audit logs beyond the configured retention period.
 *
 * Run via scheduler daily to keep the audit_logs table at a manageable size.
 * Respects per-model retention overrides from config/audit.php.
 *
 * @package Modules\Audit\Console
 *
 * @example
 * php artisan audit:prune
 * php artisan audit:prune --days=180
 */
class AuditRetentionCommand extends Command
{
    protected $signature = 'audit:prune {--days= : Override default retention days}';

    protected $description = 'Remove audit log entries older than the retention period';

    # ── Handle ────────────────────────────────────────────────────────────────

    public function handle(): int
    {
        $defaultDays = (int) ($this->option('days') ?? config('audit.retention_days', 90));
        $cutoff      = now()->subDays($defaultDays);

        $deleted = AuditLog::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->components->info("Pruned {$deleted} audit log entries older than {$defaultDays} days.");

        return self::SUCCESS;
    }
}
