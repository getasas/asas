<?php

declare(strict_types=1);

namespace App\Contracts\Audit;

use App\Infrastructure\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;

/**
 * Contract for the audit trail system.
 *
 * Defines the interface for logging model changes, deletions, and
 * administrative actions. Implementations handle storage, sensitive
 * field exclusion, and retention policies.
 *
 * @package App\Contracts\Audit
 *
 * @see AuditService
 *
 * @example
 * app(AuditServiceInterface::class)->logChange($order); // After status update
 * app(AuditServiceInterface::class)->logAdminAction('user.banned', ['user_id' => 42]);
 */
interface AuditServiceInterface
{
    /**
     * Log a model change (create or update) with old and new values.
     *
     * Sensitive fields (passwords, tokens) are automatically excluded.
     *
     * @param  Model  $model  The model that was created or updated
     * @return void
     */
    public function logChange(Model $model): void;

    /**
     * Log a model deletion.
     *
     * @param  Model  $model  The model that was deleted
     * @return void
     */
    public function logDeletion(Model $model): void;

    /**
     * Log a custom administrative action.
     *
     * Used for non-model actions like "user banned", "system maintenance enabled", etc.
     *
     * @param  string  $action  Action identifier (e.g., "user.banned", "settings.updated")
     * @param  array  $context  Contextual data to store with the audit entry
     * @return void
     */
    public function logAdminAction(string $action, array $context = []): void;
}
