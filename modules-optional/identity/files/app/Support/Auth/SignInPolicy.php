<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Modules\Verification\Support\ContactNormalizer;

/**
 * Decides which sign-in fields the app accepts, from config/identity.php.
 */
final class SignInPolicy
{
    private const MODES = ['email', 'phone', 'both'];

    /**
     * The configured mode; an unknown value falls back to the narrowest, email.
     */
    public static function mode(): string
    {
        $mode = config('identity.login_field');

        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : 'email';
    }

    /**
     * Fields a login, verify or forgot-password value may be.
     *
     * @return list<string>
     */
    public static function acceptedFields(): array
    {
        return match (self::mode()) {
            'phone' => ['phone'],
            'both'  => ['email', 'phone'],
            default => ['email'],
        };
    }

    /**
     * Fields a registration may use.
     *
     * @return list<string>
     */
    public static function registerFields(): array
    {
        return match (self::mode()) {
            'phone' => ['phone'],
            'both'  => ['email', 'phone'],
            default => ['email'],
        };
    }

    /**
     * The value as stored and compared, in every mode: a phone as international digits (9665XXXXXXXX), an email
     * trimmed and lowercased. A phone that is not a mobile number of an accepted country gives '' (matches nothing).
     * `$phoneCode` is the optional country code an app sends beside a number it typed without one.
     */
    public static function normalize(string $field, ?string $value, ?string $phoneCode = null): string
    {
        return $field === 'phone'
            ? (ContactNormalizer::phone($value, $phoneCode) ?? '')
            : ContactNormalizer::email($value);
    }

    /**
     * Registration is open only when the value is exactly `open`; anything else is closed.
     */
    public static function registrationOpen(): bool
    {
        return config('identity.registration') === 'open';
    }

    /**
     * How the admin panel signs in: password, code or both; anything else counts as password.
     */
    public static function adminLoginMode(): string
    {
        $mode = config('identity.admin_login');

        return is_string($mode) && in_array($mode, ['password', 'code', 'both'], true) ? $mode : 'password';
    }

    /** The admin password route exists unless the admin panel signs in by code only. */
    public static function adminPasswordLogin(): bool
    {
        return self::adminLoginMode() !== 'code';
    }

    /** The admin code routes exist with `code` and `both`. */
    public static function adminCodeLogin(): bool
    {
        return self::adminLoginMode() !== 'password';
    }

    /**
     * Code sign-in is on only when the value is exactly `on`; anything else is off.
     */
    public static function codeSignInEnabled(): bool
    {
        return config('identity.code_signin') === 'on';
    }

    /**
     * Sign-up and sign-in by one-time code and no password: only when the value is exactly `code`.
     */
    public static function signUpByCode(): bool
    {
        return config('identity.signup') === 'code';
    }

    /**
     * The sign-in by code routes (login-code, login-code/verify) exist when sign-up is by code or `code-signin` is on.
     */
    public static function codeLoginRoutes(): bool
    {
        return self::signUpByCode() || self::codeSignInEnabled();
    }

    /**
     * The field a login value is, or null when the mode does not accept it.
     */
    public static function field(?string $login): ?string
    {
        $field = detectLoginField($login);

        return $field !== null && in_array($field, self::acceptedFields(), true) ? $field : null;
    }
}
