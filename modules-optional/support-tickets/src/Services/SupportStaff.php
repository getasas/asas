<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Services;

use App\Models\User;
use App\Support\Auth\PermissionHolders;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** Who answers tickets: the staff who hold the permission to reply. */
final class SupportStaff
{
    public const PERMISSION = 'admin.support-tickets.reply';

    /**
     * @return Collection<int, User> the holders; with $orSuperAdmins the super admins too. Empty before permissions:sync.
     */
    public function all(bool $orSuperAdmins = false): Collection
    {
        try {
            return PermissionHolders::for(self::PERMISSION, $orSuperAdmins)->values();
        } catch (InvalidArgumentException) {
            return collect();
        }
    }

    /** Who hears about a ticket: the holders, or the super admins while nobody holds the permission, so it is never unseen. */
    public function inbox(): Collection
    {
        $holders = $this->all();

        return $holders->isNotEmpty() ? $holders : $this->all(true);
    }

    public function canBeAssigned(int $userId): bool
    {
        return $this->all(true)->contains(fn (User $user) => (int) $user->getKey() === $userId);
    }
}
