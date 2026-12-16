<?php

declare(strict_types=1);

namespace App\Support\Auth;

use InvalidArgumentException;

/**
 * The extra user types this project was installed with (option identity.user-types, env IDENTITY_USER_TYPES):
 * `none`, or a list such as `driver:self,courier:admin,manager:staff`.
 *
 *   self   an app user who signs up:       /api/v1/<type>/auth/* and /api/v1/<type>/profile
 *   admin  an app user an admin creates:   the same, without register
 *   staff  works in the admin panel:       signs in at admin/auth/login, rbac.auto like a supervisor
 *
 * The four built-in types stay in App\Enums\UserType. An extra type is a plain `users.user_type` string,
 * always set by the server, never from a request. App\Support\Auth\TypeAccess keeps each to its own routes.
 */
final class UserTypes
{
    public const SELF = 'self';

    public const ADMIN = 'admin';

    public const STAFF = 'staff';

    public const BUILT_IN = ['super_admin', 'supervisor', 'client', 'guest'];

    /** A built-in type, or a first segment that route names and URLs already use. The kit's plan check has the same list. */
    public const RESERVED = [
        'none', 'admin', 'api', 'auth', 'client', 'config', 'files', 'guest', 'health', 'media', 'notifications',
        'profile', 'provider', 'providers', 'shared', 'super-admin', 'supervisor', 'supervisors', 'user', 'users', 'webhooks',
    ];

    /**
     * @return array<string, string> type name => self|admin|staff
     *
     * @throws InvalidArgumentException when the value cannot be read: a project must not run with a guessed list
     */
    public static function all(): array
    {
        return self::parse((string) config('identity.user_types', 'none'));
    }

    /** @return list<string> the extra app user types (self and admin) */
    public static function app(): array
    {
        return array_keys(array_filter(self::all(), fn (string $by): bool => $by !== self::STAFF));
    }

    /** @return list<string> the extra staff types */
    public static function staff(): array
    {
        return array_keys(array_filter(self::all(), fn (string $by): bool => $by === self::STAFF));
    }

    public static function createdBy(string $type): ?string
    {
        return self::all()[$type] ?? null;
    }

    /** The extra type whose own routes (`<type>.*`) a route name belongs to, or null. */
    public static function ownerOf(?string $routeName): ?string
    {
        foreach (array_keys(self::all()) as $type) {
            if (str_starts_with((string) $routeName, $type.'.')) {
                return $type;
            }
        }

        return null;
    }

    /** The sign-in door of the current request: an extra type on its own routes, otherwise the client door. */
    public static function door(): string
    {
        return self::ownerOf(request()->route()?->getName()) ?? 'client';
    }

    /**
     * Whether an account of this type signs up, resets its password and confirms codes through this door.
     * The client door takes every account except the extra app types, as it always has.
     */
    public static function atDoor(?string $userType, string $door): bool
    {
        return $door === 'client' ? ! in_array($userType, self::app(), true) : $userType === $door;
    }

    /**
     * @return array<string, string>
     *
     * @throws InvalidArgumentException
     */
    public static function parse(string $value): array
    {
        $value = trim($value);

        if ($value === '' || $value === 'none') {
            return [];
        }

        $types = [];

        foreach (explode(',', $value) as $entry) {
            if (preg_match('/^([a-z][a-z-]{1,29}):(self|admin|staff)$/', trim($entry), $match) !== 1) {
                throw new InvalidArgumentException("IDENTITY_USER_TYPES: `{$entry}` is not name:self, name:admin or name:staff.");
            }

            [, $name, $by] = $match;

            if (in_array($name, self::RESERVED, true)) {
                throw new InvalidArgumentException("IDENTITY_USER_TYPES: `{$name}` is a reserved name.");
            }

            if (isset($types[$name])) {
                throw new InvalidArgumentException("IDENTITY_USER_TYPES: `{$name}` is listed twice.");
            }

            $types[$name] = $by;
        }

        return $types;
    }
}
