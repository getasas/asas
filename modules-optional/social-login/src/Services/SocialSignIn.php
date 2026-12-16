<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Services;

use App\Enums\UserType;
use App\Http\Resources\Shared\LoginResource;
use App\Models\User;
use App\Services\Shared\Auth\AuthService;
use App\Support\Auth\SignInPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Exceptions\SocialLoginException;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Models\SocialNonce;
use Modules\SocialLogin\Verification\SocialIdentity;

/**
 * Sign-in and sign-up with a provider's ID token. A provider account is found by its subject, never by its
 * email: the email matters only the first time, to decide whether this is someone the project already has.
 * The session and the answer are identity's own.
 */
class SocialSignIn
{
    public function __construct(
        private readonly TokenProof $proof,
        private readonly SocialLinks $links,
        private readonly AuthService $auth,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function signIn(Provider $provider, array $data): JsonResponse
    {
        $identity = $this->proof->check($provider, $data['id_token'], $data['nonce'] ?? null, SocialNonce::SIGN_IN);

        try {
            [$user, $linked] = $this->resolve($identity, $data);
        } catch (UniqueConstraintViolationException) {
            # Two first sign-ins at once: the other one wrote the account, so it is found now.
            [$user, $linked] = $this->resolve($identity, $data);
        }

        if ($linked) {
            $this->links->announce($user, $provider);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->auth->registerDevice($user, $data);

        # Set after the last save: `token` is not a column.
        $user->token = auth('api')->login($user);

        return json(LoginResource::make($user), __('You logged in successfully'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{User, bool} the user, and whether an existing account was linked just now
     */
    private function resolve(SocialIdentity $identity, array $data): array
    {
        $account = $this->links->find($identity);

        if ($account) {
            $user = $account->user ?? throw SocialLoginException::unavailable();

            $this->assertMaySignIn($user);
            $this->links->store($account, $user, $identity, $this->links->appleToken($identity, $data));

            return [$user, false];
        }

        if (! $identity->emailVerified || $identity->email === null) {
            throw SocialLoginException::emailUnverified();
        }

        $existing = User::withTrashed()->where('email', $identity->email)->first();

        if ($existing) {
            $this->assertMayLinkByEmail($existing, $identity);
        } elseif (! SignInPolicy::registrationOpen()) {
            throw SocialLoginException::registrationClosed();
        }

        $appleToken = $this->links->appleToken($identity, $data);

        $user = DB::transaction(function () use ($existing, $identity, $data, $appleToken): User {
            $user = $existing ?? $this->createClient($identity, $data);
            $this->links->store(new SocialAccount, $user, $identity, $appleToken);

            return $user;
        });

        return [$user, $existing !== null];
    }

    private function assertMaySignIn(User $user): void
    {
        match (true) {
            $user->isAdminAccount()             => throw SocialLoginException::adminUsesPassword(),
            (bool) $user->is_ban                => throw SocialLoginException::banned(),
            ! $user->is_active                  => throw SocialLoginException::deactivated(),
            (bool) $user->role?->isInActiveRole => throw SocialLoginException::roleDeactivated(),
            default                             => null,
        };
    }

    /**
     * An email alone never hands over an account. With email-match=link, both sides must have proved it: the
     * provider runs that mailbox, and the user verified it here. Anything else is told to sign in and link.
     */
    private function assertMayLinkByEmail(User $user, SocialIdentity $identity): void
    {
        if ($user->trashed()) {
            throw SocialLoginException::unavailable();
        }

        $allowed = config('social-login.email_match') === 'link'
            && $identity->isAuthoritativeForEmail()
            && $user->email_verified_at !== null
            && $user->user_type === UserType::CLIENT->value
            && ! $user->isAdminAccount()
            && $user->is_active && ! $user->is_ban && ! $user->role?->isInActiveRole
            && ! $this->links->has($user, $identity->provider);

        if (! $allowed) {
            throw SocialLoginException::linkRequired($identity->provider);
        }
    }

    /**
     * A client like identity's verify makes, without a password: the provider's verified email is the only
     * contact. A phone is added later with identity's confirm-by-code endpoints.
     *
     * @param  array<string, mixed>  $data
     */
    private function createClient(SocialIdentity $identity, array $data): User
    {
        $user = new User;
        $user->forceFill([
            # Apple puts the name in the app's first sign-in only, never in the token.
            'full_name'         => $identity->name ?? trim((string) ($data['name'] ?? '')),
            'email'             => $identity->email,
            'email_verified_at' => now(),
            'user_type'         => UserType::CLIENT->value,
            'is_active'         => true,
        ])->save();

        return $user;
    }
}
