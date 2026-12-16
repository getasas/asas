<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Services;

use App\Models\User;
use App\Support\Auth\SignInPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Exceptions\SocialLoginException;
use Modules\SocialLogin\Jobs\RevokeAppleToken;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Models\SocialNonce;
use Modules\SocialLogin\Notifications\SocialAccountLinkedNotification;
use Modules\SocialLogin\Verification\SocialIdentity;
use Modules\Verification\Channels\SmsChannel;

/** The provider accounts of a user: the rows, linking, unlinking and what happens on account deletion. */
class SocialLinks
{
    /** Apple's "Hide My Email" addresses: mail to them arrives only from senders registered with Apple. */
    private const APPLE_RELAY = '@privaterelay.appleid.com';

    public function __construct(
        private readonly TokenProof $proof,
        private readonly AppleTokens $apple,
    ) {}

    /** @return Collection<int, SocialAccount> */
    public function of(User $user): Collection
    {
        return SocialAccount::query()->where('user_id', $user->id)->orderBy('provider')->get();
    }

    /**
     * Link a provider to the signed-in user. The request already asked for the password of an account that
     * has one.
     *
     * @param  array<string, mixed>  $data
     */
    public function link(User $user, Provider $provider, array $data): void
    {
        if ($user->isAdminAccount()) {
            throw SocialLoginException::adminUsesPassword();
        }

        $identity = $this->proof->check($provider, $data['id_token'], $data['nonce'] ?? null, SocialNonce::LINK, $user->id);
        $account  = $this->find($identity);

        if ($account && $account->user_id !== $user->id) {
            throw SocialLoginException::linkedElsewhere($provider);
        }

        if (! $account && $this->has($user, $provider)) {
            throw SocialLoginException::providerAlreadyLinked($provider);
        }

        $new = $account === null;

        try {
            $this->store($account ?? new SocialAccount, $user, $identity, $this->appleToken($identity, $data));
        } catch (UniqueConstraintViolationException) {
            throw SocialLoginException::linkedElsewhere($provider);
        }

        if ($new) {
            $this->announce($user, $provider);
        }
    }

    public function unlink(User $user, Provider $provider): void
    {
        DB::transaction(function () use ($user, $provider): void {
            # Two unlinks at once must not both see the other link as the remaining way in.
            $locked  = User::query()->lockForUpdate()->findOrFail($user->id);
            $account = SocialAccount::query()->where('user_id', $user->id)->where('provider', $provider->value)->first();

            if (! $account) {
                throw SocialLoginException::notLinked($provider);
            }

            if (! $this->hasAnotherWayIn($locked, $account)) {
                throw SocialLoginException::lastSignIn();
            }

            $this->remove($account);
        });
    }

    /**
     * Would the user still get in without this link? Only what works today counts: another link whose provider
     * is on; a password with an email or phone the sign-in option accepts; or such a contact that is verified
     * and can receive identity's reset code.
     */
    public function hasAnotherWayIn(User $user, SocialAccount $account): bool
    {
        $other = SocialAccount::query()->where('user_id', $user->id)->whereKeyNot($account->id)->get()
            ->contains(fn (SocialAccount $a) => $a->provider->isOn());

        if ($other) {
            return true;
        }

        foreach (SignInPolicy::acceptedFields() as $field) {
            if (blank($user->{$field})) {
                continue;
            }

            if ($user->password !== null) {
                return true;
            }

            if ($user->{$field.'_verified_at'} !== null && ! ($field === 'email' && str_ends_with((string) $user->email, self::APPLE_RELAY))) {
                return true;
            }
        }

        return false;
    }

    /** Account deletion: every link goes, and Apple is told. */
    public function forget(User $user): void
    {
        SocialAccount::query()->where('user_id', $user->id)->get()->each(fn (SocialAccount $a) => $this->remove($a));
    }

    public function find(SocialIdentity $identity): ?SocialAccount
    {
        return SocialAccount::query()->where('provider', $identity->provider->value)->where('subject', $identity->subject)->first();
    }

    public function has(User $user, Provider $provider): bool
    {
        return SocialAccount::query()->where('user_id', $user->id)->where('provider', $provider->value)->exists();
    }

    /** Write or refresh a link. A newer Apple token replaces the stored one; contacts of the user are never touched. */
    public function store(SocialAccount $account, User $user, SocialIdentity $identity, ?string $appleToken = null): void
    {
        $account->forceFill([
            'user_id'      => $user->id,
            'provider'     => $identity->provider,
            'subject'      => $identity->subject,
            'email'        => $identity->email ?? $account->email,
            'last_used_at' => now(),
        ] + ($appleToken === null ? [] : ['refresh_token' => $appleToken, 'client_id' => $identity->audience]))->save();
    }

    /**
     * A call to Apple, so made outside a transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function appleToken(SocialIdentity $identity, array $data): ?string
    {
        $code = $data['authorization_code'] ?? null;

        if ($identity->provider !== Provider::Apple || ! $code || ! $this->apple->isConfigured()) {
            return null;
        }

        return $this->apple->exchange($code, $identity->audience);
    }

    /** A notice that fails to send does not undo or fail the link. */
    public function announce(User $user, Provider $provider): void
    {
        $channel = match (true) {
            filled($user->email) && $user->email_verified_at !== null => 'mail',
            filled($user->phone) && $user->phone_verified_at !== null => 'sms',
            default                                                   => null,
        };

        if ($channel === null) {
            return;
        }

        rescue(fn () => Notification::route(
            $channel === 'sms' ? SmsChannel::class : 'mail',
            $channel === 'sms' ? ['number' => $user->phone, 'phone_code' => $user->phone_code] : $user->email,
        )->notify((new SocialAccountLinkedNotification($provider->label(), $channel))->locale($user->preferredLocale())));
    }

    private function remove(SocialAccount $account): void
    {
        if ($account->refresh_token !== null && $account->client_id !== null) {
            RevokeAppleToken::dispatch($account->refresh_token, $account->client_id)->afterCommit();
        }

        $account->delete();
    }
}
