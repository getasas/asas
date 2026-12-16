<?php

declare(strict_types=1);

namespace App\Infrastructure\Audit;

use App\Contracts\Audit\AuditServiceInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * No-op audit service, the default binding of AuditServiceInterface.
 *
 * The optional audit module replaces it with the database-backed service. Without that module,
 * everything that calls the contract (save and delete pipeline pipes, manual logAdminAction calls)
 * keeps working and simply records nothing.
 *
 * @see AuditServiceInterface
 */
class NullAuditService implements AuditServiceInterface
{
    public function logChange(Model $model): void {}

    public function logDeletion(Model $model): void {}

    public function logAdminAction(string $action, array $context = []): void {}
}
