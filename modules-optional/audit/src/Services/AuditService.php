<?php

declare(strict_types=1);

namespace Modules\Audit\Services;

use App\Contracts\Audit\AuditServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Models\AuditLog;

/**
 * Core audit service for tracking model changes and admin actions.
 *
 * Automatically captures old/new values on model mutations, excludes
 * sensitive fields (passwords, tokens), and records actor identity
 * with request metadata for full traceability.
 *
 * @package Modules\Audit\Services
 *
 * @see AuditServiceInterface
 * @see AuditLog
 *
 * @example
 * // Automatically called by the AuditChange pipeline pipe:
 * app(AuditServiceInterface::class)->logChange($order);
 *
 * // Manual admin action logging:
 * app(AuditServiceInterface::class)->logAdminAction('user.banned', ['user_id' => 42, 'reason' => 'spam']);
 */
class AuditService implements AuditServiceInterface
{
    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * {@inheritdoc}
     */
    public function logChange(Model $model): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        # Determine action based on model state
        $action = $model->wasRecentlyCreated ? 'created' : 'updated';

        # For updates, only log if something actually changed
        if ($action === 'updated' && empty($model->getChanges())) {
            return;
        }

        $oldValues = $action === 'updated'
            ? $this->filterSensitive(collect($model->getOriginal())->only(array_keys($model->getChanges()))->toArray())
            : null;

        $newValues = $this->filterSensitive(
            $action === 'created' ? $model->getAttributes() : $model->getChanges()
        );

        AuditLog::create([
            'auditable_type' => get_class($model),
            'auditable_id'   => $model->getKey(),
            'action'         => $action,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'actor_id'       => auth()->id(),
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'correlation_id' => request()->attributes->get('correlation_id'),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function logDeletion(Model $model): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        AuditLog::create([
            'auditable_type' => get_class($model),
            'auditable_id'   => $model->getKey(),
            'action'         => 'deleted',
            'old_values'     => $this->filterSensitive($model->getAttributes()),
            'new_values'     => null,
            'actor_id'       => auth()->id(),
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'correlation_id' => request()->attributes->get('correlation_id'),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function logAdminAction(string $action, array $context = []): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        AuditLog::create([
            'auditable_type' => 'admin_action',
            'auditable_id'   => 0,
            'action'         => 'admin_action',
            'old_values'     => null,
            'new_values'     => ['action' => $action, ...$context],
            'actor_id'       => auth()->id(),
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'correlation_id' => request()->attributes->get('correlation_id'),
        ]);
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Check if auditing is enabled via config.
     *
     * @return bool
     */
    private function isEnabled(): bool
    {
        return (bool) config('audit.enabled', true);
    }

    /**
     * Remove sensitive fields from the audit data.
     *
     * @param  array  $data  Raw attribute data
     * @return array Data with sensitive fields excluded
     */
    private function filterSensitive(array $data): array
    {
        $sensitiveFields = config('audit.sensitive_fields', [
            'password', 'token', 'secret', 'api_key', 'remember_token',
        ]);

        return array_diff_key($data, array_flip($sensitiveFields));
    }
}
