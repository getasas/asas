<?php

declare(strict_types=1);

namespace App\DTO\Notifications;

use Illuminate\Database\Eloquent\Model;

/**
 * Immutable context object carrying notification metadata through the pipeline.
 *
 * Encapsulates the actor (who triggered the event), the entity (what changed),
 * and arbitrary meta for channel-specific rendering.
 *
 * @package App\DTO\Notifications
 *
 * @example
 * $context = NotificationContext::fromModel(
 *     actor: $user,
 *     entity: $order,
 *     meta: ['notification_type' => 'order']
 * );
 */
class NotificationContext
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        public readonly ?int $actorId,
        public readonly ?string $actorName,
        public readonly string $entityType,
        public readonly int $entityId,
        public readonly array $meta = [],
    ) {}

    # ── Factory ───────────────────────────────────────────────────────────────

    /**
     * Build a context from the acting user and the affected model.
     *
     * @param  Model|null  $actor  The user who triggered the event (nullable for system/seeder)
     * @param  Model  $entity  The model that was created/updated/deleted
     * @param  array  $meta  Arbitrary metadata for channel rendering
     * @return static
     */
    public static function fromModel(?Model $actor, Model $entity, array $meta = []): static
    {
        return new static(
            actorId: $actor?->getKey(),
            actorName: $actor?->getAttribute('full_name'),
            entityType: $entity->getMorphClass(),
            entityId: $entity->getKey(),
            meta: $meta,
        );
    }

    # ── Serialization ─────────────────────────────────────────────────────────

    /**
     * Convert the context to an array for logging or queue serialization.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'actor_id'    => $this->actorId,
            'actor_name'  => $this->actorName,
            'entity_type' => $this->entityType,
            'entity_id'   => $this->entityId,
            'meta'        => $this->meta,
        ];
    }
}
