<?php

declare(strict_types=1);

namespace Kit\Catalog;

/**
 * The "no migration from the future" check of `kit catalog --lint`: Laravel runs migrations in file-name order, and a
 * developer's `make:migration` is named with today's date and time. A kit migration dated after today sorts after it, so
 * a migration a developer writes today that changes a kit table runs before the table exists and `migrate:fresh` fails.
 * Twenty-three kit migrations had dates up to 2027_01_22 until 2026-12-16.
 *
 *   L_MIGRATION_DATE   a migration file of a module or of the template whose name starts with a date later than today (UTC)
 *
 * Use the date of the day you write the migration, never a later one; to keep an order, use a higher sequence number
 * inside the day (docs/MODULE-CONVENTIONS.md, section 2).
 */
final class MigrationDateLint
{
    public function __construct(private readonly string $kitRoot, private readonly ?string $today = null) {}

    /** @return list<string> one line per problem: "L_MIGRATION_DATE  <path>: ..." */
    public function run(): array
    {
        $today = $this->today ?? gmdate('Y_m_d');
        $root = rtrim(str_replace('\\', '/', $this->kitRoot), '/');
        $patterns = [
            '/modules-optional/*/database/migrations/*.php',
            '/modules-optional/*/*/database/migrations/*.php',
            '/modules-optional/*/files/database/migrations/*.php',
            '/template/backend/database/migrations/*.php',
            '/template/backend/modules/*/database/migrations/*.php',
        ];
        $problems = [];
        foreach ($patterns as $pattern) {
            foreach (glob($root.$pattern) ?: [] as $file) {
                $file = str_replace('\\', '/', $file);
                if (preg_match('~^(\d{4}_\d{2}_\d{2})_~', basename($file), $m) === 1 && strcmp($m[1], $today) > 0) {
                    $problems[] = 'L_MIGRATION_DATE  '.substr($file, strlen($root) + 1).": dated {$m[1]}, after today ($today). Name it with today's date or earlier and keep the order with a higher sequence number inside the day";
                }
            }
        }
        sort($problems);

        return array_values(array_unique($problems));
    }
}
