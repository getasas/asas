<?php

declare(strict_types=1);

namespace Modules\Providers\Services;

use App\Infrastructure\Sms\PhoneNumber;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Providers\Events\ProviderInviteCreated;
use Modules\Providers\Exceptions\InviteInvalid;
use Modules\Providers\Exceptions\LastOwner;
use Modules\Providers\Exceptions\MembersDisabled;
use Modules\Providers\Exceptions\ProviderConflict;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderInvite;
use Modules\Providers\Models\ProviderMember;

/**
 * Members of a provider and the invitations that add them (option members=team).
 *
 * An invitation is a long random token (only its SHA-256 hash is stored), bound to the invited phone or email.
 * Accepting needs a logged-in user whose own VERIFIED phone or email is that identifier: a stolen link is
 * useless to anyone else, and a recycled phone number cannot claim an old invitation without verifying the number.
 */
class MemberService
{
    public static function teamEnabled(): bool
    {
        return config('providers.members') === 'team';
    }

    /**
     * Issues an invitation. An older open one for the same identifier is revoked, so only the newest token works.
     *
     * @return array{0: ProviderInvite, 1: string} the invitation and its plain token (shown once, never stored)
     */
    public function invite(Provider $provider, User $by, string $role, ?string $phone, ?string $email): array
    {
        $this->assertTeam();

        if (! in_array($role, [ProviderMember::MANAGER, ProviderMember::STAFF], true)) {
            throw new InvalidArgumentException('An invitation is for a manager or staff.');
        }

        $phone = $phone === null || $phone === '' ? null : self::digits($phone);
        $email = $email === null || $email === '' ? null : strtolower(trim($email));

        if (($phone === null) === ($email === null)) {
            throw new InvalidArgumentException('Invite by a phone or an email, not both and not neither.');
        }

        $existing = $this->usersFor($phone, $email)->pluck('id');

        if ($existing->isNotEmpty() && ProviderMember::query()->where('provider_id', $provider->getKey())->whereIn('user_id', $existing)->exists()) {
            throw new ProviderConflict('PROVIDER_ALREADY_MEMBER', __('This person is already a member.'));
        }

        $token = Str::random(48);

        $invite = DB::transaction(function () use ($provider, $by, $role, $phone, $email, $token): ProviderInvite {
            ProviderInvite::query()->open()->where('provider_id', $provider->getKey())
                ->when($phone !== null, fn (Builder $q) => $q->where('phone', $phone), fn (Builder $q) => $q->where('email', $email))
                ->update(['revoked_at' => now()]);

            return ProviderInvite::query()->forceCreate([
                'provider_id' => $provider->getKey(),
                'role'        => $role,
                'phone'       => $phone,
                'email'       => $email,
                'token_hash'  => ProviderInvite::hash($token),
                'invited_by'  => $by->getKey(),
                'expires_at'  => now()->addDays((int) config('providers.invite_ttl_days', 7)),
            ]);
        });

        event(new ProviderInviteCreated($invite, $token));

        return [$invite, $token];
    }

    public function revoke(ProviderInvite $invite): ProviderInvite
    {
        if (! $invite->isOpen()) {
            throw new ProviderConflict('PROVIDER_INVITE_CLOSED', __('This invitation is no longer open.'));
        }

        $invite->forceFill(['revoked_at' => now()])->save();

        return $invite;
    }

    public function acceptByToken(User $user, string $token): ProviderMember
    {
        $invite = ProviderInvite::query()->where('token_hash', ProviderInvite::hash($token))->first();

        return $this->accept($user, $invite);
    }

    /** From "my invitations": no token needed, the verified identifier is the proof. */
    public function acceptById(User $user, int $inviteId): ProviderMember
    {
        return $this->accept($user, ProviderInvite::query()->find($inviteId));
    }

    /** Open invitations meant for this user (their verified phone or email). */
    public function invitesFor(User $user): Builder
    {
        $phone = $user->phone_verified_at !== null && $user->phone ? self::userDigits($user) : null;
        $email = $user->email_verified_at !== null && $user->email ? strtolower(trim($user->email)) : null;

        return ProviderInvite::query()->open()->with('provider')
            ->where(function (Builder $q) use ($phone, $email): void {
                $q->whereRaw('1 = 0'); // nothing verified, nothing offered

                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }

                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
            });
    }

    /** The user leaves. The last owner cannot. */
    public function leave(Provider $provider, User $user): void
    {
        $this->removeMember($provider, ProviderMember::query()->where('provider_id', $provider->getKey())->where('user_id', $user->getKey())->firstOrFail());
    }

    public function removeMember(Provider $provider, ProviderMember $member): void
    {
        DB::transaction(function () use ($provider, $member): void {
            // Lock the provider's members so two owners leaving at once cannot both pass the "last owner" check.
            $members = ProviderMember::query()->where('provider_id', $provider->getKey())->lockForUpdate()->get();
            $target  = $members->firstWhere('id', $member->getKey());

            if ($target === null) {
                return;
            }

            if ($target->isOwner() && $members->where('role', ProviderMember::OWNER)->count() <= 1) {
                throw new LastOwner;
            }

            $target->delete();
        });
    }

    private function accept(User $user, ?ProviderInvite $found): ProviderMember
    {
        $this->assertTeam();

        if ($found === null) {
            throw new InviteInvalid;
        }

        return DB::transaction(function () use ($user, $found): ProviderMember {
            $invite = ProviderInvite::query()->whereKey($found->getKey())->lockForUpdate()->first(); // single use under concurrency

            if ($invite === null || ! $invite->isOpen() || ! $this->isMeantFor($invite, $user)) {
                throw new InviteInvalid;
            }

            if (ProviderMember::query()->where('provider_id', $invite->provider_id)->where('user_id', $user->getKey())->exists()) {
                throw new ProviderConflict('PROVIDER_ALREADY_MEMBER', __('You are already a member.'));
            }

            $member = ProviderMember::query()->forceCreate(['provider_id' => $invite->provider_id, 'user_id' => $user->getKey(), 'role' => $invite->role]);
            $invite->forceFill(['accepted_at' => now(), 'accepted_by' => $user->getKey()])->save();

            return $member;
        });
    }

    /** The user's own identifier must match AND be verified (phone_verified_at / email_verified_at). */
    private function isMeantFor(ProviderInvite $invite, User $user): bool
    {
        if ($invite->phone !== null) {
            return $user->phone_verified_at !== null && $user->phone !== null
                                                     && hash_equals($invite->phone, self::userDigits($user));
        }

        return $invite->email !== null && $user->email_verified_at !== null && $user->email !== null
                                       && hash_equals($invite->email, strtolower(trim($user->email)));
    }

    /** Users that could be the invited identifier (a stored phone may be national, with or without its country code). */
    private function usersFor(?string $phone, ?string $email): Builder
    {
        if ($email !== null) {
            return User::query()->where('email', $email);
        }

        $national = preg_replace('/^'.preg_quote((string) config('sms.default_country_code', '966'), '/').'/', '', (string) $phone);

        return User::query()->whereIn('phone', array_unique([$phone, $national, '0'.$national]));
    }

    /** A phone as the full international digits (identity keeps phone + phone_code apart or together). */
    public static function digits(string $phone, ?string $phoneCode = null): string
    {
        return preg_replace('/\D/', '', PhoneNumber::international($phone, $phoneCode)) ?? '';
    }

    private static function userDigits(User $user): string
    {
        return self::digits((string) $user->phone, $user->phone_code);
    }

    private function assertTeam(): void
    {
        if (! self::teamEnabled()) {
            throw new MembersDisabled;
        }
    }
}
