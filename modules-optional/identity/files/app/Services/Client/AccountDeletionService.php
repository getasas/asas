<?php

declare(strict_types=1);

namespace App\Services\Client;

use App\Contracts\Audit\AuditServiceInterface;
use App\Core\Exceptions\AccountDeletionForbidden;
use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a client account the way stores and privacy law expect: personal data is anonymised and the
 * unique values (email, phone) are freed in one transaction, then the row is soft-deleted. Every JWT of
 * the user stops working because a soft-deleted user is no longer found by the guard.
 * users:purge-deleted removes the row for good after account.purge_after_days.
 */
class AccountDeletionService
{
    public function __construct(private readonly AuditServiceInterface $audit) {}

    public function isProtected(User $user): bool
    {
        return $user->isAdminAccount();
    }

    /**
     * @throws AccountDeletionForbidden
     */
    public function erase(User $user): void
    {
        if ($this->isProtected($user)) {
            throw new AccountDeletionForbidden;
        }

        DB::transaction(function () use ($user): void {
            AccountEraser::run($user);

            $user->forceFill([
                'full_name'               => 'Deleted user',
                'email'                   => null,
                'phone_code'              => null,
                'phone'                   => null,
                'gender'                  => null,
                'birth_date'              => null,
                'lat'                     => null,
                'lng'                     => null,
                'referral_code'           => null,
                'ban_reason'              => null,
                'password'                => null,
                'remember_token'          => null,
                'is_active'               => false,
                'allow_notifications'     => false,
                'email_verified_at'       => null,
                'phone_verified_at'       => null,
                'last_password_change_at' => null,
            ])->save();

            $user->delete();

            # No personal data: the id is enough to trace the event.
            $this->audit->logAdminAction('account.deleted', ['user_id' => $user->id]);
        });
    }
}
