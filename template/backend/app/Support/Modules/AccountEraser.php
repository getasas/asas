<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Registry of per-module cleanups that run when a user deletes their account.
 *
 * A module registers its eraser in its provider boot:
 *
 *   AccountEraser::add('devices', fn (User $user) => $user->devices()->delete());
 *
 * Every eraser runs inside the deletion transaction, so a failure rolls the whole deletion back.
 * Erasers delete or anonymise the module's own personal data; the core anonymises the user row itself.
 */
final class AccountEraser
{
    /** @var array<string, Closure(Model): void> */
    private static array $erasers = [];

    public static function add(string $name, Closure $eraser): void
    {
        self::$erasers[$name] = $eraser;
    }

    public static function has(string $name): bool
    {
        return isset(self::$erasers[$name]);
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_keys(self::$erasers);
    }

    public static function run(Model $user): void
    {
        foreach (self::$erasers as $eraser) {
            $eraser($user);
        }
    }
}
