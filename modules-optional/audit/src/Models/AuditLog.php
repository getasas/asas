<?php

declare(strict_types=1);

namespace Modules\Audit\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Audit\Services\AuditService;

/**
 * Audit log entry recording model changes and admin actions.
 *
 * Each entry captures what changed (old/new values), who made the change,
 * and request context (IP, user agent, correlation ID). Used by the admin
 * audit log viewer and for compliance/debugging.
 *
 * @package Modules\Audit\Models
 *
 * @see AuditService
 *
 * @property int $id
 * @property string $auditable_type
 * @property int $auditable_id
 * @property string $action
 * @property array|null $old_values
 * @property array|null $new_values
 * @property int|null $actor_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $correlation_id
 * @property string $created_at
 */
class AuditLog extends Model
{
    # ── Configuration ─────────────────────────────────────────────────────────

    /** @var bool Disable updated_at — audit logs are append-only */
    public $timestamps = false;

    protected $fillable = [
        'auditable_type',
        'auditable_id',
        'action',
        'old_values',
        'new_values',
        'actor_id',
        'ip_address',
        'user_agent',
        'correlation_id',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    # ── Relationships ─────────────────────────────────────────────────────────

    /**
     * The user who performed the action.
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * The model that was audited (polymorphic).
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    # ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Filter by auditable model type.
     */
    public function scopeForModel($query, string $modelClass): void
    {
        $query->where('auditable_type', $modelClass);
    }

    /**
     * Filter by actor (who made the change).
     */
    public function scopeByActor($query, int $actorId): void
    {
        $query->where('actor_id', $actorId);
    }

    /**
     * Filter by action type.
     */
    public function scopeOfAction($query, string $action): void
    {
        $query->where('action', $action);
    }

    /**
     * Filter by date range.
     */
    public function scopeDateRange($query, ?string $from, ?string $to): void
    {
        if ($from) {
            $query->where('created_at', '>=', $from);
        }
        if ($to) {
            $query->where('created_at', '<=', $to);
        }
    }
}
