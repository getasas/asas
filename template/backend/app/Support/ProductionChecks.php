<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Audit\AuditServiceInterface;
use App\Infrastructure\Audit\NullAuditService;
use Closure;

/**
 * Settings a production server must not run with. Each one boots fine and fails quietly later.
 *
 * A module adds its own in its provider boot; the closure returns one sentence per problem, naming the
 * .env key and what goes wrong:
 *
 *   ProductionChecks::add('payments', fn (): array => [...]);
 */
final class ProductionChecks
{
    /** @var array<string, Closure(): array<int, string>> */
    private static array $checks = [];

    public static function add(string $name, Closure $check): void
    {
        self::$checks[$name] = $check;
    }

    /** @var array<string, Closure(): array<int, string>> */
    private static array $warnings = [];

    /** Same as add(), for things worth knowing that do not stop a deploy. */
    public static function addWarning(string $name, Closure $warning): void
    {
        self::$warnings[$name] = $warning;
    }

    /** @return array<int, string> things that must be fixed */
    public static function problems(): array
    {
        $problems = self::core();

        foreach (self::$checks as $check) {
            $problems = array_merge($problems, $check());
        }

        return $problems;
    }

    /** @return array<int, string> things worth knowing that do not stop a deploy */
    public static function warnings(): array
    {
        $warnings = [];

        foreach (self::$warnings as $warning) {
            $warnings = array_merge($warnings, $warning());
        }

        if (app(AuditServiceInterface::class) instanceof NullAuditService) {
            $warnings[] = 'No audit trail is stored (module audit is not installed).';
        }

        if (in_array('*', (array) config('cors.allowed_origins'), true)) {
            $warnings[] = 'CORS allows every origin. If a web dashboard calls this API, list its origins in config/cors.php.';
        }

        if (config('queue.default') === 'sync') {
            $warnings[] = 'QUEUE_CONNECTION is `sync`: codes and notifications are sent while the request waits.';
        }

        return $warnings;
    }

    /**
     * The shell's own checks, without the ones a layer adds.
     *
     * @return array<int, string>
     */
    public static function core(): array
    {
        $problems = [];

        if (config('app.env') !== 'production') {
            $problems[] = 'APP_ENV is `'.config('app.env').'`: set production. Development shortcuts stay on otherwise.';
        }

        if (config('app.debug')) {
            $problems[] = 'APP_DEBUG is on: error responses show internal details.';
        }

        if (in_array((string) config('app.name'), ['', 'Laravel'], true)) {
            $problems[] = 'APP_NAME is the default: cache and queue prefixes are shared with other projects on the server.';
        }

        $key     = (string) config('app.key');
        $decoded = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;

        if (strlen($decoded) < 32) {
            $problems[] = 'APP_KEY is missing or short: run php artisan key:generate.';
        }

        if (in_array((string) config('mail.default'), ['', 'log', 'array'], true)) {
            $problems[] = 'MAIL_MAILER is `'.config('mail.default').'`: email codes are never delivered.';
        }

        if (config('verification.fixed_code')) {
            $problems[] = 'VERIFICATION_FIXED_CODE is set: remove it from the server .env.';
        }

        if (in_array('*', (array) config('cors.allowed_origins'), true) && config('cors.supports_credentials')) {
            $problems[] = 'CORS allows every origin together with credentials: list the origins in config/cors.php.';
        }

        return $problems;
    }
}
