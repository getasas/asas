<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Exceptions;

use App\Core\Exceptions\DomainException;
use Modules\SocialLogin\Enums\Provider;

/** Every refusal of the social-login module: a machine code, a message and the HTTP status. */
final class SocialLoginException extends DomainException
{
    public static function providerOff(): self
    {
        return new self('SOCIAL_PROVIDER_OFF', __('This sign-in method is not available.'), 422);
    }

    /** One answer for every reason a token is not believed; the reason goes to the log. */
    public static function invalidToken(): self
    {
        return new self('SOCIAL_TOKEN_INVALID', __('We could not confirm this sign-in. Please try again.'), 422);
    }

    public static function invalidNonce(): self
    {
        return new self('SOCIAL_NONCE_INVALID', __('This sign-in request has expired. Please try again.'), 422);
    }

    public static function emailUnverified(): self
    {
        return new self('SOCIAL_EMAIL_UNVERIFIED', __('There is no verified email on this account. Please sign in another way.'), 422);
    }

    public static function linkRequired(Provider $provider): self
    {
        return new self('SOCIAL_LINK_REQUIRED', __('An account with this email already exists. Sign in to it, then link :provider from your profile.', ['provider' => $provider->label()]), 409);
    }

    public static function unavailable(): self
    {
        return new self('SOCIAL_ACCOUNT_UNAVAILABLE', __('This account is not available.'), 403);
    }

    public static function registrationClosed(): self
    {
        return new self('SOCIAL_REGISTRATION_CLOSED', __('Registration is closed.'), 403);
    }

    public static function adminUsesPassword(): self
    {
        return new self('SOCIAL_ADMIN_PASSWORD', __('Admin accounts sign in with a password.'), 403);
    }

    public static function banned(): self
    {
        return new self('SOCIAL_BANNED', __('Your account has been banned.'), 403);
    }

    public static function deactivated(): self
    {
        return new self('SOCIAL_DEACTIVATED', __('Your account has been deactivated, contact with the administrator.'), 403);
    }

    public static function roleDeactivated(): self
    {
        return new self('SOCIAL_DEACTIVATED', __('Your role has been deactivated, contact with the administrator.'), 403);
    }

    public static function linkedElsewhere(Provider $provider): self
    {
        return new self('SOCIAL_LINKED_ELSEWHERE', __('This :provider account is linked to another user.', ['provider' => $provider->label()]), 409);
    }

    public static function providerAlreadyLinked(Provider $provider): self
    {
        return new self('SOCIAL_PROVIDER_ALREADY_LINKED', __('Another :provider account is already linked. Unlink it first.', ['provider' => $provider->label()]), 409);
    }

    public static function notLinked(Provider $provider): self
    {
        return new self('SOCIAL_NOT_LINKED', __(':provider is not linked to your account.', ['provider' => $provider->label()]), 404);
    }

    public static function lastSignIn(): self
    {
        return new self('SOCIAL_LAST_SIGN_IN', __('This is your only way to sign in. Set a password or verify an email or phone first.'), 422);
    }
}
