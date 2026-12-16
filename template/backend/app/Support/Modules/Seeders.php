<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Database\Seeder;

/**
 * Registry of the seeders each layer brings, so DatabaseSeeder never names a layer's seeder.
 * A layer registers in its provider boot, with an order (lower runs first):
 *
 *   Seeders::add(PermissionSeeder::class, 10);   # admin
 *   Seeders::add(RoleSeeder::class, 20);         # identity
 *
 * Orders in use: 10 permissions, 20 roles, 30 users, 40 content.
 */
final class Seeders
{
    /** @var array<class-string<Seeder>, int> */
    private static array $seeders = [];

    /**
     * @param  class-string<Seeder>  $seeder
     */
    public static function add(string $seeder, int $order): void
    {
        self::$seeders[$seeder] = $order;
    }

    /**
     * @return array<int, class-string<Seeder>>
     */
    public static function ordered(): array
    {
        $seeders = self::$seeders;
        asort($seeders);

        return array_keys($seeders);
    }
}
